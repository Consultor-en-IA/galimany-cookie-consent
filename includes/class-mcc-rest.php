<?php
if (!defined('ABSPATH')) { exit; }

class MCC_Rest {

    public static function init() {
        add_action('rest_api_init', array(__CLASS__, 'register_routes'));
    }

    public static function register_routes() {
        // Compatibility: if REST is disabled or WP is very old, avoid fatals.
        if (!function_exists('register_rest_route')) {
            return;
        }

        register_rest_route('mcc/v1', '/collect-client-cookies', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'collect_client_cookies'),
            // Avoid type-hints here for maximum compatibility.
            'permission_callback' => function () {
                return MCC_Utils::current_user_can_manage();
            },
        ));

        register_rest_route('mcc/v1', '/ping', array(
            'methods' => 'GET',
            'callback' => function () { return rest_ensure_response(array('ok' => true, 'version' => MCC_VERSION)); },
            'permission_callback' => '__return_true',
        ));
    }

    public static function collect_client_cookies($req) {
        if (!is_object($req) || !method_exists($req, 'get_param')) {
            return rest_ensure_response(array('ok' => false, 'error' => 'bad_request'));
        }
        $cookies = $req->get_param('cookies');
        if (!is_array($cookies)) { $cookies = array(); }

        $count = 0;
        foreach ($cookies as $c) {
            $name = sanitize_text_field((string) $c);
            if ($name === '') { continue; }
            $parsed = array(
                'name' => $name,
                'domain' => '',
                'path' => '',
                'expires' => '',
                'max_age' => '',
                'secure' => false,
                'httponly' => false,
                'samesite' => '',
                'duration' => 'Desconocida',
            );
            MCC_Scanner::upsert_cookie_record($parsed, 'client', '');
            $count++;
        }

        return rest_ensure_response(array('ok' => true, 'saved' => $count));
    }
}
