<?php
if (!defined('ABSPATH')) { exit; }

class MCC_Scanner {

    public static function run_scan($reason = 'manual') {
        if (!MCC_Utils::current_user_can_manage() && $reason === 'manual') {
            return new WP_Error('forbidden', 'No autorizado');
        }

        $settings = MCC_Utils::get_settings();
        $max_urls = (int) ($settings['scanner']['max_urls'] ?? 25);
        if ($max_urls < 5) { $max_urls = 5; }
        if ($max_urls > 200) { $max_urls = 200; }

        $urls = self::build_url_list($settings, $max_urls);
        $ua = (string) ($settings['scanner']['user_agent'] ?? 'GalimanyCookieScanner/1.1');

        $found = 0;
        $errors = 0;

        $error_samples = array();

        foreach ($urls as $url) {
            $current = $url;
            $hops = 0;

            // Follow redirects manually so we don't lose Set-Cookie headers on intermediate hops.
            while ($current && $hops <= 3) {
                $res = wp_remote_get($current, array(
                    'timeout' => 12,
                    'redirection' => 0,
                    'user-agent' => $ua,
                    'sslverify' => apply_filters('https_local_ssl_verify', false),
                ));

                if (is_wp_error($res)) {
                    $errors++;
                    if (count($error_samples) < 5) {
                        $error_samples[] = array(
                            'url' => $current,
                            'error' => $res->get_error_message(),
                        );
                    }
                    break;
                }

                // Robust Set-Cookie extraction (case-insensitive, multi-value).
                $set_cookie = wp_remote_retrieve_header($res, 'set-cookie');
                if (empty($set_cookie)) {
                    $headers = wp_remote_retrieve_headers($res);
                    if (is_object($headers) && method_exists($headers, 'getValues')) {
                        $vals = $headers->getValues('set-cookie');
                        if (!empty($vals)) { $set_cookie = $vals; }
                    } elseif (is_object($headers) && method_exists($headers, 'getAll')) {
                        $all = $headers->getAll();
                        foreach ($all as $hk => $hv) {
                            if (strtolower((string) $hk) === 'set-cookie') { $set_cookie = $hv; break; }
                        }
                    } elseif (is_array($headers)) {
                        foreach ($headers as $hk => $hv) {
                            if (strtolower((string) $hk) === 'set-cookie') { $set_cookie = $hv; break; }
                        }
                    }
                }

                if (!empty($set_cookie)) {
                    $items = is_array($set_cookie) ? $set_cookie : array((string) $set_cookie);
                    foreach ($items as $sc) {
                        $parsed = MCC_Utils::parse_set_cookie_header($sc);
                        if (!$parsed || empty($parsed['name'])) { continue; }
                        self::upsert_cookie_record($parsed, 'server', $current);
                        $found++;
                    }
                }

                $code = (int) wp_remote_retrieve_response_code($res);
                if ($code >= 300 && $code < 400) {
                    $loc = wp_remote_retrieve_header($res, 'location');
                    $loc = is_array($loc) ? (string) reset($loc) : (string) $loc;
                    $loc = trim($loc);
                    if ($loc !== '') {
                        // Handle relative redirects.
                        if (strpos($loc, 'http://') !== 0 && strpos($loc, 'https://') !== 0) {
                            if (strpos($loc, '/') === 0) {
                                $loc = home_url($loc);
                            } else {
                                $loc = home_url('/' . $loc);
                            }
                        }
                        $current = esc_url_raw($loc);
                        $hops++;
                        continue;
                    }
                }

                break;
            }
        }

        $summary = array(
            'reason' => $reason,
            'scanned_urls' => count($urls),
            'cookies_found' => $found,
            'errors' => $errors,
            'error_samples' => $error_samples,
            'finished_at' => current_time('mysql'),
        );

        update_option('mcc_last_scan', $summary, false);

        return $summary;
    }

    private static function build_url_list($settings, $max_urls) {
        $urls = array();

        $home = home_url('/');
        if (!empty($settings['scanner']['include_home'])) {
            $urls[] = $home;
        }

        $seen = array();
        $seen[$home] = true;

        $remaining = $max_urls - count($urls);

        if ($remaining <= 0) { return $urls; }

        // WooCommerce: add a few deterministic URLs and optionally trigger a cart/session.
        if (class_exists('WooCommerce') || function_exists('WC')) {
            $wc_urls = array();

            if (function_exists('wc_get_page_permalink')) {
                $shop = wc_get_page_permalink('shop');
                $cart = wc_get_page_permalink('cart');
                $checkout = wc_get_page_permalink('checkout');
                $account = wc_get_page_permalink('myaccount');

                if ($shop) { $wc_urls[] = $shop; }
                if ($cart) { $wc_urls[] = $cart; }
                if ($checkout) { $wc_urls[] = $checkout; }
                if ($account) { $wc_urls[] = $account; }
            }

            // Trigger Woo fragments (may set session cookies).
            $wc_urls[] = add_query_arg('wc-ajax', 'get_refreshed_fragments', home_url('/'));

            // Best-effort: add-to-cart for a published product (sets Woo session + cart cookies).
            if (post_type_exists('product')) {
                $pid = 0;
                $p = get_posts(array(
                    'post_type' => 'product',
                    'post_status' => 'publish',
                    'numberposts' => 1,
                    'orderby' => 'modified',
                    'order' => 'DESC',
                    'suppress_filters' => true,
                    'fields' => 'ids',
                ));
                if (!empty($p) && is_array($p)) {
                    $pid = (int) $p[0];
                }
                if ($pid > 0) {
                    // Using home URL keeps it simple and reliable.
                    $wc_urls[] = add_query_arg('add-to-cart', $pid, home_url('/'));
                }
            }

            foreach ($wc_urls as $u) {
                $u = esc_url_raw($u);
                if ($u && empty($seen[$u])) {
                    $urls[] = $u;
                    $seen[$u] = true;
                    if (count($urls) >= $max_urls) { break; }
                }
            }

            $remaining = $max_urls - count($urls);
            if ($remaining <= 0) { return $urls; }
        }

        // Prefer WordPress known URLs rather than crawling, to be fast and predictable.
        $types = array();

        if (!empty($settings['scanner']['include_pages'])) { $types[] = 'page'; }
        if (!empty($settings['scanner']['include_posts'])) { $types[] = 'post'; }

        if (!empty($types)) {
            $posts = get_posts(array(
                'post_type' => $types,
                'post_status' => 'publish',
                'numberposts' => min(50, $remaining),
                'orderby' => 'modified',
                'order' => 'DESC',
                'suppress_filters' => true,
            ));

            foreach ($posts as $p) {
                $u = get_permalink($p);
                if ($u && empty($seen[$u])) {
                    $urls[] = $u;
                    $seen[$u] = true;
                    if (count($urls) >= $max_urls) { break; }
                }
            }
        }

        // Optionally include some archive URLs.
        if (!empty($settings['scanner']['include_archives']) && count($urls) < $max_urls) {
            $urls[] = get_post_type_archive_link('post');
            $urls[] = get_permalink(get_option('page_for_posts'));
        }

        // Trim and sanitize.
        $out = array();
        foreach ($urls as $u) {
            $u = esc_url_raw($u);
            if ($u) { $out[] = $u; }
            if (count($out) >= $max_urls) { break; }
        }
        return $out;
    }

    public static function upsert_cookie_record($parsed_cookie, $source, $url = '') {
        $name = sanitize_text_field($parsed_cookie['name']);
        if ($name === '') { return; }

        $key = self::cookie_key($name, (string) ($parsed_cookie['domain'] ?? ''));

        $cookies = get_option(MCC_OPT_COOKIES);
        if (!is_array($cookies)) { $cookies = array(); }

        $now = time();

        $existing = isset($cookies[$key]) && is_array($cookies[$key]) ? $cookies[$key] : array();

        $category = $existing['category'] ?? 'unclassified';

        // Duration label priority:
        // 1) duration passed by caller (client-side import)
        // 2) existing duration (manual)
        // 3) derive from Set-Cookie attrs (expires/max-age)
        $duration = '';
        if (!empty($parsed_cookie['duration'])) {
            $duration = sanitize_text_field((string) $parsed_cookie['duration']);
        } elseif (!empty($existing['duration'])) {
            $duration = sanitize_text_field((string) $existing['duration']);
        } else {
            $duration = MCC_Utils::duration_label_from_attrs((string) ($parsed_cookie['expires'] ?? ''), (string) ($parsed_cookie['max_age'] ?? ''));
        }

        $cookies[$key] = array(
            'key' => $key,
            'name' => $name,
            'domain' => sanitize_text_field((string) ($parsed_cookie['domain'] ?? '')),
            'path' => sanitize_text_field((string) ($parsed_cookie['path'] ?? '')),
            'expires' => sanitize_text_field((string) ($parsed_cookie['expires'] ?? '')),
            'max_age' => sanitize_text_field((string) ($parsed_cookie['max_age'] ?? '')),
            'secure' => !empty($parsed_cookie['secure']),
            'httponly' => !empty($parsed_cookie['httponly']),
            'samesite' => sanitize_text_field((string) ($parsed_cookie['samesite'] ?? '')),
            'source' => sanitize_text_field((string) $source),
            'first_seen' => isset($existing['first_seen']) ? (int) $existing['first_seen'] : $now,
            'last_seen' => $now,
            'last_seen_url' => esc_url_raw($url),
            'provider' => sanitize_text_field((string) ($existing['provider'] ?? '')),
            'purpose' => sanitize_text_field((string) ($existing['purpose'] ?? '')),
            'duration' => sanitize_text_field((string) $duration),
            'category' => MCC_Utils::sanitize_category((string) $category),
        );

        update_option(MCC_OPT_COOKIES, $cookies, false);
    }

    public static function cookie_key($name, $domain) {
        $d = trim((string) $domain);
        $n = trim((string) $name);
        return strtolower($n . '|' . $d);
    }

    public static function clear_discovered() {
        if (!MCC_Utils::current_user_can_manage()) { return false; }
        update_option(MCC_OPT_COOKIES, array(), false);
        return true;
    }
}
