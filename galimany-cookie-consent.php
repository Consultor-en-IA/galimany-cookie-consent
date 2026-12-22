<?php
/**
 * Plugin Name: Galimany Cookie Consent
 * Description: Banner RGPD ligero con consentimiento granular, escáner de cookies (servidor y navegador) y auto-bloqueo de scripts e iframes sin dependencias SaaS.
 * Version: 1.1.0
 * Author: Francesc Galimany
 * Author URI: https://meridianset.com/
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: galimany-cookie-consent
 */

if (!defined('ABSPATH')) { exit; }

define('MCC_VERSION', '1.1.0');
define('MCC_PATH', plugin_dir_path(__FILE__));
define('MCC_URL', plugin_dir_url(__FILE__));
define('MCC_OPT_SETTINGS', 'mcc_settings');
define('MCC_OPT_COOKIES', 'mcc_discovered_cookies');

require_once MCC_PATH . 'includes/class-mcc-utils.php';
require_once MCC_PATH . 'includes/class-mcc-scanner.php';
require_once MCC_PATH . 'includes/class-mcc-rest.php';
require_once MCC_PATH . 'includes/class-mcc-banner.php';
require_once MCC_PATH . 'includes/class-mcc-admin.php';

register_activation_hook(__FILE__, function () {
    $defaults = MCC_Utils::default_settings();
    $existing = get_option(MCC_OPT_SETTINGS);
    if (!is_array($existing)) {
        // Avoid autoloading large option payloads.
        add_option(MCC_OPT_SETTINGS, $defaults, '', 'no');
    } else {
        // Merge new defaults without overwriting existing keys.
        update_option(MCC_OPT_SETTINGS, array_replace_recursive($defaults, $existing), 'no');
    }

    if (!is_array(get_option(MCC_OPT_COOKIES))) {
        add_option(MCC_OPT_COOKIES, array(), '', 'no');
    }

    // Ensure this plugin's own cookies exist in the registry so the banner can document them.
    $cookies = get_option(MCC_OPT_COOKIES);
    if (!is_array($cookies)) { $cookies = array(); }
    $plugin_provider = 'Galimany Cookie Consent';
    $plugin_purpose = 'Guardar y aplicar las preferencias de consentimiento de cookies.';

    $k1 = MCC_Scanner::cookie_key('mcc_consent', '');
    if (empty($cookies[$k1])) {
        $cookies[$k1] = array(
            'key' => $k1,
            'name' => 'mcc_consent',
            'domain' => '',
            'path' => '/',
            'expires' => '',
            'max_age' => '',
            'secure' => false,
            'httponly' => false,
            'samesite' => 'Lax',
            'source' => 'plugin',
            'first_seen' => time(),
            'last_seen' => time(),
            'last_seen_url' => '',
            'provider' => $plugin_provider,
            'purpose' => $plugin_purpose,
            'duration' => 'Hasta 24 meses (según configuración).',
            'category' => 'necessary',
        );
    }

    $k2 = MCC_Scanner::cookie_key('mcc_optout', '');
    if (empty($cookies[$k2])) {
        $cookies[$k2] = array(
            'key' => $k2,
            'name' => 'mcc_optout',
            'domain' => '',
            'path' => '/',
            'expires' => '',
            'max_age' => '',
            'secure' => false,
            'httponly' => false,
            'samesite' => 'Lax',
            'source' => 'plugin',
            'first_seen' => time(),
            'last_seen' => time(),
            'last_seen_url' => '',
            'provider' => $plugin_provider,
            'purpose' => 'Recordar el rechazo de cookies no necesarias.',
            'duration' => '12 meses.',
            'category' => 'necessary',
        );
    }

    update_option(MCC_OPT_COOKIES, $cookies, false);

    // Schedule a best-effort scan shortly after activation.
    if (!wp_next_scheduled('mcc_run_initial_scan')) {
        wp_schedule_single_event(time() + 90, 'mcc_run_initial_scan');
    }
});

register_deactivation_hook(__FILE__, function () {
    $ts = wp_next_scheduled('mcc_run_initial_scan');
    if ($ts) {
        wp_unschedule_event($ts, 'mcc_run_initial_scan');
    }
});

add_action('plugins_loaded', function () {
    MCC_Rest::init();
    MCC_Banner::init();

    if (is_admin()) {
        MCC_Admin::init();
    }
});

add_action('mcc_run_initial_scan', function () {
    $settings = MCC_Utils::get_settings();
    if (!empty($settings['scanner']['auto_scan_on_activation'])) {
        MCC_Scanner::run_scan('activation');
    }
});
