<?php
if (!defined('ABSPATH')) { exit; }

class MCC_Banner {

    public static function init() {
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_assets'));
        add_action('wp_footer', array(__CLASS__, 'render_banner'), 30);

        add_shortcode('mcc_cookie_settings', array(__CLASS__, 'shortcode_manage_link'));
        add_shortcode('galimany_cookie_settings', array(__CLASS__, 'shortcode_manage_link'));

        add_action('template_redirect', array(__CLASS__, 'maybe_start_buffer'), 0);
    }

    public static function enqueue_assets() {
        if (is_admin() || wp_doing_ajax() || self::is_rest_request()) { return; }

        $settings = MCC_Utils::get_settings();
        if (empty($settings['banner']['enabled'])) { return; }

        if (!empty($settings['consent']['hide_for_logged_in']) && is_user_logged_in()) { return; }

        wp_register_style('mcc-banner', MCC_URL . 'assets/banner.css', array(), MCC_VERSION);
        wp_register_script('mcc-banner', MCC_URL . 'assets/banner.js', array(), MCC_VERSION, true);

        $can_manage = current_user_can('manage_options');

        $payload = array(
            'version' => MCC_VERSION,
            'canManage' => $can_manage,
            'banner' => $settings['banner'],
            'consent' => array(
                'cookieName' => (string) ($settings['consent']['cookie_name'] ?? 'mcc_consent'),
                'optoutCookieName' => (string) ($settings['consent']['optout_cookie_name'] ?? 'mcc_optout'),
                'respectDNT' => !empty($settings['consent']['respect_dnt']),
                'dnt' => MCC_Utils::is_dnt_enabled(),
            ),
            'categories' => MCC_Utils::consent_categories(),
            'discoveredCookies' => self::public_cookie_list(),
            'blockingEnabled' => !empty($settings['blocking']['enabled']),
        );

        if ($can_manage) {
            $payload['restEndpoint'] = esc_url_raw(rest_url('mcc/v1/collect-client-cookies'));
            $payload['restNonce'] = wp_create_nonce('wp_rest');
        }

        wp_enqueue_style('mcc-banner');
        wp_enqueue_script('mcc-banner');
        wp_localize_script('mcc-banner', 'MCC', $payload);
    }

    private static function public_cookie_list() {
        $cookies = get_option(MCC_OPT_COOKIES);
        if (!is_array($cookies)) { return array(); }

        $out = array();
        foreach ($cookies as $k => $c) {
            if (!is_array($c) || empty($c['name'])) { continue; }
            $out[] = array(
                'name' => (string) ($c['name'] ?? ''),
                'domain' => (string) ($c['domain'] ?? ''),
                'path' => (string) ($c['path'] ?? ''),
                'expires' => (string) ($c['expires'] ?? ''),
                'maxAge' => (string) ($c['max_age'] ?? ''),
                'secure' => !empty($c['secure']),
                'httpOnly' => !empty($c['httponly']),
                'sameSite' => (string) ($c['samesite'] ?? ''),
                'source' => (string) ($c['source'] ?? ''),
                'provider' => (string) ($c['provider'] ?? ''),
                'purpose' => (string) ($c['purpose'] ?? ''),
                'duration' => (string) ($c['duration'] ?? ''),
                'category' => (string) ($c['category'] ?? 'unclassified'),
                'firstSeen' => (int) ($c['first_seen'] ?? 0),
                'lastSeen' => (int) ($c['last_seen'] ?? 0),
            );
        }

        return $out;
    }

    public static function render_banner() {
        if (is_admin() || wp_doing_ajax() || self::is_rest_request()) { return; }

        $settings = MCC_Utils::get_settings();
        if (empty($settings['banner']['enabled'])) { return; }
        if (!empty($settings['consent']['hide_for_logged_in']) && is_user_logged_in()) { return; }

        $policy = MCC_Utils::normalize_policy_url((string) ($settings['banner']['policy_url'] ?? '/politica-de-cookies/'));
        $pos = ($settings['banner']['position'] ?? 'bottom') === 'top' ? 'top' : 'bottom';

        // Robust fallbacks: treat empty strings as missing.
        $raw_title = trim((string) ($settings['banner']['title'] ?? ''));
        if ($raw_title === '') { $raw_title = 'Cookies'; }
        $title = esc_html($raw_title);

        $raw_msg = (string) ($settings['banner']['message'] ?? '');
        $valid_months = (int) ($settings['banner']['consent_valid_months'] ?? 12);
        if ($valid_months < 1) { $valid_months = 12; }
        if ($valid_months > 24) { $valid_months = 24; }

        // Banner copy:
        // - Must clearly state cookie usage.
        // - Must offer Accept / Reject / Configure.
        // - Must include purpose and consent duration.
        $base_msg = trim((string) $raw_msg);
        if ($base_msg === '') {
            $base_msg = 'Esta web utiliza cookies propias y de terceros para garantizar el funcionamiento, analizar el tráfico y mejorar tu experiencia. Puedes aceptar, rechazar o configurar tus preferencias.';
        }

        $append = array();
        if (stripos($base_msg, 'Finalidad') === false) {
            $append[] = 'Finalidad: necesarias, preferencias, analíticas y marketing.';
        }
        if (stripos($base_msg, 'Duración') === false) {
            $append[] = 'Duración del consentimiento: ' . $valid_months . ' meses.';
        }

        $final_msg = $base_msg;
        if (!empty($append)) {
            $final_msg .= ' ' . implode(' ', $append);
        }

        $msg = esc_html($final_msg);

        $accept_raw = trim((string) ($settings['banner']['accept_text'] ?? ''));
        if ($accept_raw === '') { $accept_raw = 'Aceptar'; }
        $accept = esc_html($accept_raw);

        $reject_raw = trim((string) ($settings['banner']['reject_text'] ?? ''));
        if ($reject_raw === '') { $reject_raw = 'Rechazar'; }
        $reject = esc_html($reject_raw);

        $settings_raw = trim((string) ($settings['banner']['settings_text'] ?? ''));
        if ($settings_raw === '') { $settings_raw = 'Configurar'; }
        $settingsText = esc_html($settings_raw);

        $save_raw = trim((string) ($settings['banner']['save_text'] ?? ''));
        if ($save_raw === '') { $save_raw = 'Guardar'; }
        $saveText = esc_html($save_raw);

        $manage_raw = trim((string) ($settings['banner']['manage_button_text'] ?? ''));
        if ($manage_raw === '') { $manage_raw = 'Cookies'; }
        $manageText = esc_html($manage_raw);

        $showManage = !empty($settings['banner']['show_manage_button']);

        // Embed config in HTML as a CSP-friendly fallback (wp_localize_script uses inline JS).
        $can_manage2 = current_user_can('manage_options');
        $cfg = array(
            'version' => MCC_VERSION,
            'canManage' => $can_manage2,
            'banner' => array(
                'consent_valid_months' => (int) ($settings['banner']['consent_valid_months'] ?? 12),
                'close_on_save' => !empty($settings['banner']['close_on_save']),
            ),
            'consent' => array(
                'cookieName' => (string) ($settings['consent']['cookie_name'] ?? 'mcc_consent'),
                'optoutCookieName' => (string) ($settings['consent']['optout_cookie_name'] ?? 'mcc_optout'),
                'respectDNT' => !empty($settings['consent']['respect_dnt']),
                'dnt' => MCC_Utils::is_dnt_enabled(),
            ),
            'categories' => MCC_Utils::consent_categories(),
            'discoveredCookies' => self::public_cookie_list(),
        );

        if ($can_manage2) {
            $cfg['restEndpoint'] = esc_url_raw(rest_url('mcc/v1/collect-client-cookies'));
            $cfg['restNonce'] = wp_create_nonce('wp_rest');
        }
        $cfg_b64 = base64_encode(wp_json_encode($cfg));

        echo '<div id="mcc-root" class="mcc-root" data-pos="' . esc_attr($pos) . '" data-mcc-config="' . esc_attr($cfg_b64) . '" aria-live="polite" aria-label="Consentimiento de cookies">';
        echo '  <div class="mcc-banner" role="dialog" aria-modal="true" aria-labelledby="mcc-title">';
        echo '    <div class="mcc-banner__content">';
        echo '      <div class="mcc-banner__text">';
        echo '        <div id="mcc-title" class="mcc-title">' . $title . '</div>';
        echo '        <div class="mcc-message">' . $msg . ' <a class="mcc-link" href="' . esc_url($policy) . '">Ver política de cookies</a></div>';
        echo '      </div>';
        echo '      <div class="mcc-actions">';
        echo '        <button type="button" class="mcc-btn mcc-btn--ghost" data-mcc-action="reject">' . $reject . '</button>';
        echo '        <button type="button" class="mcc-btn mcc-btn--ghost" data-mcc-action="open">' . $settingsText . '</button>';
        echo '        <button type="button" class="mcc-btn mcc-btn--primary" data-mcc-action="accept">' . $accept . '</button>';
        echo '      </div>';

        // No close/dismiss button on the first banner.
        // The close button only appears in the configuration modal.
        echo '    </div>';
        echo '  </div>';

        // Preferences modal
        echo '  <div class="mcc-modal" role="dialog" aria-modal="true" aria-labelledby="mcc-modal-title" tabindex="-1" hidden>';
        echo '    <div class="mcc-modal__panel">';
        echo '      <div class="mcc-modal__header">';
        echo '        <div id="mcc-modal-title" class="mcc-modal__title">Preferencias de cookies</div>';
        echo '        <button type="button" class="mcc-iconbtn" data-mcc-action="close" aria-label="Cerrar">×</button>';
        echo '      </div>';
        echo '      <div class="mcc-modal__body">';
        echo '        <p class="mcc-muted">Puedes activar o desactivar categorías. Las necesarias siempre están activas.</p>';
        echo '        <div class="mcc-cats" data-mcc-cats></div>';
        echo '        <div class="mcc-cookies-list">';
        echo '          <div class="mcc-section-title">Cookies detectadas</div>';
        echo '          <div class="mcc-muted">Listado de cookies detectadas por el escáner. Revisa y clasifica en el panel de WordPress.</div>';
        echo '          <div class="mcc-cookies" data-mcc-cookies></div>';
        echo '        </div>';
        echo '      </div>';
        echo '      <div class="mcc-modal__footer">';
        echo '        <a class="mcc-link" href="' . esc_url($policy) . '">Ver política de cookies</a>';
        echo '        <div class="mcc-footer-actions">';
        echo '          <button type="button" class="mcc-btn mcc-btn--ghost" data-mcc-action="reject">' . $reject . '</button>';
        echo '          <button type="button" class="mcc-btn mcc-btn--ghost" data-mcc-action="accept">' . $accept . '</button>';
        echo '          <button type="button" class="mcc-btn mcc-btn--primary" data-mcc-action="save">' . $saveText . '</button>';
        echo '        </div>';
        echo '      </div>';
        echo '    </div>';
        echo '  </div>';

        if ($showManage) {
            echo '  <button type="button" class="mcc-manage" data-mcc-action="open" aria-label="Gestionar cookies">' . $manageText . '</button>';
        }

        echo '</div>';
    }

    public static function shortcode_manage_link($atts) {
        $atts = shortcode_atts(array('text' => 'Configurar cookies'), $atts, 'mcc_cookie_settings');
        $text = esc_html((string) $atts['text']);
        return '<button type="button" class="mcc-inline-manage" data-mcc-action="open">' . $text . '</button>';
    }

    public static function maybe_start_buffer() {
        if (is_admin() || wp_doing_ajax() || self::is_rest_request()) { return; }

        $settings = MCC_Utils::get_settings();
        if (empty($settings['blocking']['enabled'])) { return; }

        if (!empty($settings['consent']['hide_for_logged_in']) && is_user_logged_in()) { return; }

        // If user has opted out, do not unblock anything, but still block.
        // If user has accepted everything, no need to buffer.
        $consent_cookie_name = (string) ($settings['consent']['cookie_name'] ?? 'mcc_consent');
        $consent_raw = MCC_Utils::get_cookie($consent_cookie_name);

        if ($consent_raw) {
            $consent = self::parse_consent_cookie($consent_raw);
            if (!empty($consent['analytics']) && !empty($consent['marketing']) && !empty($consent['preferences'])) {
                return;
            }
        }

        ob_start(array(__CLASS__, 'rewrite_html'));
    }

    private static function is_rest_request() {
        if (defined('REST_REQUEST') && REST_REQUEST) { return true; }
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        return (strpos($uri, '/wp-json/') !== false);
    }

    public static function rewrite_html($html) {
        if (!is_string($html) || $html === '') { return $html; }

        $settings = MCC_Utils::get_settings();
        $patterns = $settings['blocking']['patterns'] ?? array();

        if (!is_array($patterns) || empty($patterns)) { return $html; }

        $replaced = self::block_script_tags($html, $patterns);
        $replaced = self::block_inline_scripts($replaced, $patterns);
        $replaced = self::block_iframes($replaced, $patterns);

        return $replaced;
    }

    private static function category_for_src($src, $patterns) {
        $src = (string) $src;
        foreach ($patterns as $category => $list) {
            if (!is_array($list)) { continue; }
            foreach ($list as $pat) {
                $pat = (string) $pat;
                if ($pat === '') { continue; }
                if (strpos($src, $pat) !== false) {
                    return MCC_Utils::sanitize_category((string) $category);
                }
            }
        }
        return '';
    }

    private static function block_script_tags($html, $patterns) {
        $regex = '/<script\b([^>]*?)\bsrc\s*=\s*(["\'])(.*?)\2([^>]*)>\s*<\/script>/is';
        return preg_replace_callback($regex, function ($m) use ($patterns) {
            $before = (string) $m[1];
            $src = (string) $m[3];
            $after = (string) $m[4];

            $cat = self::category_for_src($src, $patterns);
            if ($cat === '' || $cat === 'necessary') { return $m[0]; }

            $attrs_raw = trim($before . ' ' . $after);
            $attrs = self::parse_attrs($attrs_raw);

            // Remove src/type from attrs.
            unset($attrs['src']);
            unset($attrs['type']);

            $attrs_b64 = base64_encode(wp_json_encode($attrs));

            $out = '<script type="text/plain" data-mcc-category="' . esc_attr($cat) . '" data-mcc-src="' . esc_attr($src) . '" data-mcc-attrs="' . esc_attr($attrs_b64) . '"></script>';
            return $out;
        }, $html);
    }

    private static function block_inline_scripts($html, $patterns) {
        // Block inline scripts that contain a known third-party pattern (GTM, Pixel, Hotjar, etc.).
        // This is critical because many trackers are installed via inline loaders that dynamically inject <script src=...>.
        $regex = '/<script\\b([^>]*)>(.*?)<\\/script>/is';
        return preg_replace_callback($regex, function ($m) use ($patterns) {
            $attrs_raw = (string) ($m[1] ?? '');
            $code = (string) ($m[2] ?? '');

            // Skip external scripts (handled elsewhere).
            if (preg_match('/\\bsrc[[:space:]]*=/i', $attrs_raw)) { return $m[0]; }

            // Skip empty bodies.
            if (trim($code) === '') { return $m[0]; }

            // Skip JSON/LD blocks and similar.
            $attrs = self::parse_attrs($attrs_raw);
            $type = isset($attrs['type']) ? strtolower((string) $attrs['type']) : '';
            if ($type !== '' && (strpos($type, 'ld+json') !== false || strpos($type, 'application/json') !== false || strpos($type, 'application/schema+json') !== false)) {
                return $m[0];
            }

            // Decide category by matching any configured pattern inside the script body.
            $cat = self::category_for_inline($code, $patterns);
            if ($cat === '' || $cat === 'necessary') { return $m[0]; }

            // Remove any potentially conflicting attrs.
            unset($attrs['src']);
            unset($attrs['type']);

            $attrs_b64 = base64_encode(wp_json_encode($attrs));
            $code_b64 = base64_encode($code);

            return '<script type="text/plain" data-mcc-inline="1" data-mcc-category="' . esc_attr($cat) . '" data-mcc-code="' . esc_attr($code_b64) . '" data-mcc-attrs="' . esc_attr($attrs_b64) . '"></script>';
        }, $html);
    }

    private static function category_for_inline($code, $patterns) {
        $code = (string) $code;
        foreach ($patterns as $category => $list) {
            if (!is_array($list)) { continue; }
            foreach ($list as $pat) {
                $pat = (string) $pat;
                if ($pat === '') { continue; }
                if (strpos($code, $pat) !== false) {
                    return MCC_Utils::sanitize_category((string) $category);
                }
            }
        }
        return '';
    }

    private static function block_iframes($html, $patterns) {
        $regex = '/<iframe\b([^>]*?)\bsrc\s*=\s*(["\'])(.*?)\2([^>]*)>\s*<\/iframe>/is';
        return preg_replace_callback($regex, function ($m) use ($patterns) {
            $before = (string) $m[1];
            $src = (string) $m[3];
            $after = (string) $m[4];

            $cat = self::category_for_src($src, $patterns);
            if ($cat === '' || $cat === 'necessary') { return $m[0]; }

            $attrs_raw = trim($before . ' ' . $after);
            $attrs = self::parse_attrs($attrs_raw);

            unset($attrs['src']);

            $attrs_b64 = base64_encode(wp_json_encode($attrs));

            $out = '<iframe data-mcc-category="' . esc_attr($cat) . '" data-mcc-src="' . esc_attr($src) . '" data-mcc-attrs="' . esc_attr($attrs_b64) . '" src="about:blank"></iframe>';
            return $out;
        }, $html);
    }

    private static function parse_attrs($attr_string) {
        // Best-effort attribute parsing.
        $attrs = array();
        if (!is_string($attr_string) || trim($attr_string) === '') { return $attrs; }

        $regex = '/([a-zA-Z0-9_:\-]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+)))?/m';
        if (preg_match_all($regex, $attr_string, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $mm) {
                $k = strtolower((string) $mm[1]);
                if ($k === '') { continue; }
                $v = '';
                if (isset($mm[2]) && $mm[2] !== '') { $v = (string) $mm[2]; }
                elseif (isset($mm[3]) && $mm[3] !== '') { $v = (string) $mm[3]; }
                elseif (isset($mm[4]) && $mm[4] !== '') { $v = (string) $mm[4]; }
                else { $v = true; } // boolean attribute
                $attrs[$k] = $v;
            }
        }
        return $attrs;
    }

    private static function parse_consent_cookie($raw) {
        // Format: v1|t=<unix>|necessary=1|preferences=0|analytics=0|marketing=0
        $out = array(
            'necessary' => true,
            'preferences' => false,
            'analytics' => false,
            'marketing' => false,
            't' => 0,
            'v' => 1,
        );

        $raw = (string) $raw;
        $parts = explode('|', $raw);
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '' || $p === 'v1') { continue; }
            if (strpos($p, '=') === false) { continue; }
            list($k, $v) = explode('=', $p, 2);
            $k = trim($k);
            $v = trim($v);
            if ($k === 't') { $out['t'] = (int) $v; }
            elseif (isset($out[$k])) { $out[$k] = ($v === '1'); }
        }
        return $out;
    }
}
