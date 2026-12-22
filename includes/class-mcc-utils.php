<?php
if (!defined('ABSPATH')) { exit; }

class MCC_Utils {

    public static function duration_label_from_attrs($expires, $max_age) {
        $expires = trim((string) $expires);
        $max_age = trim((string) $max_age);

        // Prefer Max-Age (seconds) when present.
        if ($max_age !== '' && is_numeric($max_age)) {
            $sec = (int) $max_age;
            if ($sec <= 0) { return ''; }
            return self::human_duration_from_seconds($sec);
        }

        if ($expires !== '') {
            $ts = strtotime($expires);
            if ($ts && $ts > time()) {
                $sec = $ts - time();
                return self::human_duration_from_seconds($sec);
            }
        }

        // If neither is present, it's typically a session cookie.
        return 'Sesión';
    }

    public static function human_duration_from_seconds($seconds) {
        $seconds = (int) $seconds;
        if ($seconds <= 0) { return ''; }

        $minute = 60;
        $hour = 60 * $minute;
        $day = 24 * $hour;
        $month = 30 * $day;
        $year = 365 * $day;

        if ($seconds >= $year) {
            $y = (int) round($seconds / $year);
            return $y === 1 ? '1 año' : ($y . ' años');
        }
        if ($seconds >= $month) {
            $m = (int) round($seconds / $month);
            return $m === 1 ? '1 mes' : ($m . ' meses');
        }
        if ($seconds >= $day) {
            $d = (int) round($seconds / $day);
            return $d === 1 ? '1 día' : ($d . ' días');
        }
        if ($seconds >= $hour) {
            $h = (int) round($seconds / $hour);
            return $h === 1 ? '1 hora' : ($h . ' horas');
        }
        if ($seconds >= $minute) {
            $mn = (int) round($seconds / $minute);
            return $mn === 1 ? '1 minuto' : ($mn . ' minutos');
        }
        return $seconds . ' s';
    }

    public static function default_settings() {
        return array(
            'banner' => array(
                'enabled' => true,
                'position' => 'bottom', // bottom|top
                'title' => 'Cookies',
                'message' => 'Usamos cookies para mejorar tu experiencia y para analizar el tráfico. Puedes aceptar, rechazar o configurar tus preferencias.',
                'policy_url' => '/politica-de-cookies/',
                'show_manage_button' => true,
                'manage_button_text' => 'Cookies',
                'accept_text' => 'Aceptar todas',
                'reject_text' => 'Rechazar',
                'settings_text' => 'Configurar',
                'save_text' => 'Guardar selección',
                'close_on_save' => true,
                'consent_valid_months' => 12, // good practice <= 24
            ),
            'consent' => array(
                'cookie_name' => 'mcc_consent',
                'optout_cookie_name' => 'mcc_optout',
                'respect_dnt' => true,
                'hide_for_logged_in' => false,
            ),
            'scanner' => array(
                'auto_scan_on_activation' => true,
                'max_urls' => 25,
                'include_posts' => true,
                'include_pages' => true,
                'include_home' => true,
                'include_archives' => false,
                'user_agent' => 'GalimanyCookieScanner/1.1 (+https://meridianset.com)',
                'browser_scan_minutes' => 15,
            ),
            'blocking' => array(
                'enabled' => true,
                // Simple substring patterns. If URL contains any pattern, it will be blocked under that category.
                'patterns' => array(
                    'analytics' => array(
                        'googletagmanager.com/gtag/js',
                        'googletagmanager.com/gtm.js',
                        'google-analytics.com/analytics.js',
                        'google-analytics.com/g/collect',
                        'cdn.segment.com/analytics.js',
                        'plausible.io/js/script',
                        'static.hotjar.com',
                        'script.hotjar.com',
                    ),
                    'marketing' => array(
                        'connect.facebook.net',
                        'static.ads-twitter.com',
                        'snap.licdn.com',
                        'bat.bing.com',
                        'tiktok.com',
                        'doubleclick.net',
                    ),
                    'preferences' => array(),
                ),
            ),
        );
    }

    public static function get_settings() {
        $s = get_option(MCC_OPT_SETTINGS);
        if (!is_array($s)) {
            $s = self::default_settings();
        }
        return $s;
    }

    public static function update_settings($settings) {
        if (!is_array($settings)) { return false; }
        update_option(MCC_OPT_SETTINGS, $settings, 'no');
        return true;
    }

    public static function current_user_can_manage() {
        return current_user_can('manage_options');
    }

    public static function is_dnt_enabled() {
        if (empty(self::get_settings()['consent']['respect_dnt'])) { return false; }
        $dnt = isset($_SERVER['HTTP_DNT']) ? trim((string) $_SERVER['HTTP_DNT']) : '';
        return $dnt === '1';
    }

    public static function normalize_policy_url($url) {
        $url = trim((string) $url);
        if ($url === '') { $url = '/politica-de-cookies/'; }
        if (strpos($url, 'http://') === 0 || strpos($url, 'https://') === 0) {
            return esc_url_raw($url);
        }
        if ($url[0] !== '/') { $url = '/' . $url; }
        return $url;
    }

    public static function get_cookie($name) {
        return isset($_COOKIE[$name]) ? (string) wp_unslash($_COOKIE[$name]) : '';
    }

    public static function set_cookie($name, $value, $expires_ts) {
        // Use SameSite=Lax by default. WordPress setcookie doesn't support SameSite pre-6.5, so use header.
        $secure = is_ssl();
        $path = COOKIEPATH ? COOKIEPATH : '/';
        $domain = COOKIE_DOMAIN ? COOKIE_DOMAIN : '';
        $expires = (int) $expires_ts;

        // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
        setcookie($name, $value, array(
            'expires' => $expires,
            'path' => $path,
            'domain' => $domain,
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ));
    }

    public static function delete_cookie($name) {
        $secure = is_ssl();
        $path = COOKIEPATH ? COOKIEPATH : '/';
        $domain = COOKIE_DOMAIN ? COOKIE_DOMAIN : '';
        // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
        setcookie($name, '', array(
            'expires' => time() - 3600,
            'path' => $path,
            'domain' => $domain,
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ));
        unset($_COOKIE[$name]);
    }

    public static function parse_set_cookie_header($set_cookie) {
        // Best-effort parsing of "Set-Cookie: name=value; Expires=...; Max-Age=...; Path=/; Domain=...; Secure; HttpOnly; SameSite=Lax"
        $raw = trim((string) $set_cookie);
        if ($raw === '') { return null; }
        $parts = array_map('trim', explode(';', $raw));
        $nv = array_shift($parts);
        if (strpos($nv, '=') === false) { return null; }
        list($name, $value) = explode('=', $nv, 2);
        $cookie = array(
            'name' => trim($name),
            'value' => $value,
            'domain' => '',
            'path' => '',
            'expires' => '',
            'max_age' => '',
            'secure' => false,
            'httponly' => false,
            'samesite' => '',
        );
        foreach ($parts as $p) {
            if ($p === '') { continue; }
            $kv = explode('=', $p, 2);
            $k = strtolower(trim($kv[0]));
            $v = isset($kv[1]) ? trim($kv[1]) : '';
            if ($k === 'domain') { $cookie['domain'] = $v; }
            elseif ($k === 'path') { $cookie['path'] = $v; }
            elseif ($k === 'expires') { $cookie['expires'] = $v; }
            elseif ($k === 'max-age') { $cookie['max_age'] = $v; }
            elseif ($k === 'samesite') { $cookie['samesite'] = $v; }
            elseif ($k === 'secure') { $cookie['secure'] = true; }
            elseif ($k === 'httponly') { $cookie['httponly'] = true; }
            else {
                // flags like Secure/HttpOnly may appear without "=".
                if ($k === 'secure') { $cookie['secure'] = true; }
                if ($k === 'httponly') { $cookie['httponly'] = true; }
            }
        }
        return $cookie;
    }

    public static function consent_categories() {
        return array(
            'necessary' => array('label' => 'Necesarias', 'desc' => 'Imprescindibles para el funcionamiento básico.'),
            'preferences' => array('label' => 'Preferencias', 'desc' => 'Recuerdan tus opciones (idioma, región).'),
            'analytics' => array('label' => 'Analíticas', 'desc' => 'Miden el uso del sitio para mejorar contenidos.'),
            'marketing' => array('label' => 'Marketing', 'desc' => 'Personalizan anuncios y miden campañas.'),
            'unclassified' => array('label' => 'Sin clasificar', 'desc' => 'Detectadas pero aún no clasificadas.'),
        );
    }

    public static function sanitize_category($cat) {
        $cat = strtolower(trim((string) $cat));
        $allowed = array_keys(self::consent_categories());
        if (!in_array($cat, $allowed, true)) { return 'unclassified'; }
        return $cat;
    }

    public static function safe_int($val, $min, $max, $fallback) {
        $i = (int) $val;
        if ($i < $min || $i > $max) { return (int) $fallback; }
        return $i;
    }
}
