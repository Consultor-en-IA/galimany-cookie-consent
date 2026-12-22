<?php
if (!defined('ABSPATH')) { exit; }

class MCC_Admin {

    public static function init() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_admin_assets'));

        add_action('admin_post_mcc_save_settings', array(__CLASS__, 'handle_save_settings'));
        add_action('admin_post_mcc_scan_now', array(__CLASS__, 'handle_scan_now'));
        add_action('admin_post_mcc_clear_cookies', array(__CLASS__, 'handle_clear_cookies'));
        add_action('admin_post_mcc_save_cookie_meta', array(__CLASS__, 'handle_save_cookie_meta'));
        add_action('admin_post_mcc_toggle_browser_scan', array(__CLASS__, 'handle_toggle_browser_scan'));

        // Optional browser scan: collect client-side cookies while the admin browses the site.
        add_action('wp_enqueue_scripts', array(__CLASS__, 'maybe_enqueue_browser_scan'), 50);
    }

    public static function menu() {
        add_options_page(
            'Galimany Cookies',
            'Galimany Cookies',
            'manage_options',
            'mcc-settings',
            array(__CLASS__, 'render_page')
        );
    }

    public static function enqueue_admin_assets($hook) {
        if ($hook !== 'settings_page_mcc-settings') { return; }
        wp_enqueue_style('mcc-admin', MCC_URL . 'assets/admin.css', array(), MCC_VERSION);
        wp_enqueue_script('mcc-admin', MCC_URL . 'assets/admin.js', array(), MCC_VERSION, true);

        $payload = array(
            'nonce' => wp_create_nonce('mcc_admin'),
            'restEndpoint' => esc_url_raw(rest_url('mcc/v1/collect-client-cookies')),
            'restNonce' => wp_create_nonce('wp_rest'),
        );
        wp_localize_script('mcc-admin', 'MCC_ADMIN', $payload);
    }

    public static function maybe_enqueue_browser_scan() {
        if (!is_user_logged_in() || !current_user_can('manage_options')) { return; }
        if (is_admin() || wp_doing_ajax()) { return; }

        $until = (int) get_transient('mcc_browser_scan_until');
        if ($until <= time()) { return; }

        wp_register_script('mcc-scan', MCC_URL . 'assets/scan.js', array(), MCC_VERSION, true);
        wp_enqueue_script('mcc-scan');
        wp_localize_script('mcc-scan', 'MCC_SCAN', array(
            'endpoint' => esc_url_raw(rest_url('mcc/v1/collect-client-cookies')),
            'nonce' => wp_create_nonce('wp_rest'),
            'intervalMs' => 3000,
        ));
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) { return; }

        $settings = MCC_Utils::get_settings();
        $cookies = get_option(MCC_OPT_COOKIES);
        if (!is_array($cookies)) { $cookies = array(); }
        $last_scan = get_option('mcc_last_scan');

        $policy = MCC_Utils::normalize_policy_url((string) ($settings['banner']['policy_url'] ?? '/politica-de-cookies/'));

        $scan_until = (int) get_transient('mcc_browser_scan_until');
        $scan_active = $scan_until > time();

        $cats = MCC_Utils::consent_categories();

        echo '<div class="wrap mcc-admin">';
        echo '<h1>Galimany Cookie Consent <small>v' . esc_html(MCC_VERSION) . '</small></h1>';
        echo '<p class="mcc-note">Esto es una CMP ligera. El escaneo de cookies es "best-effort": detecta cookies por cabecera Set-Cookie y, opcionalmente, cookies client-side mientras navegas en modo escaneo. No existe un escaneo 100% perfecto sin navegador headless.</p>';

        if (isset($_GET['mcc_notice'])) {
            $n = sanitize_text_field((string) $_GET['mcc_notice']);
            if ($n === 'saved') { echo '<div class="notice notice-success"><p>Ajustes guardados.</p></div>'; }
            elseif ($n === 'scanned') { echo '<div class="notice notice-success"><p>Escaneo ejecutado.</p></div>'; }
            elseif ($n === 'cleared') { echo '<div class="notice notice-success"><p>Listado de cookies limpiado.</p></div>'; }
        }

        echo '<div class="mcc-grid">';

        // Left: settings
        echo '<div class="mcc-card">';
        echo '<h2>Banner</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mcc_save_settings">';
        wp_nonce_field('mcc_save_settings');

        echo '<table class="form-table" role="presentation">';
        echo '<tr><th scope="row">Activar</th><td><label><input type="checkbox" name="banner_enabled" value="1"' . checked(!empty($settings['banner']['enabled']), true, false) . '> Mostrar banner</label></td></tr>';

        echo '<tr><th scope="row">Posición</th><td>';
        echo '<select name="banner_position">';
        echo '<option value="bottom"' . selected(($settings['banner']['position'] ?? 'bottom'), 'bottom', false) . '>Abajo</option>';
        echo '<option value="top"' . selected(($settings['banner']['position'] ?? 'bottom'), 'top', false) . '>Arriba</option>';
        echo '</select>';
        echo '</td></tr>';

        echo '<tr><th scope="row">Título</th><td><input class="regular-text" name="banner_title" value="' . esc_attr((string) ($settings['banner']['title'] ?? 'Cookies')) . '"></td></tr>';
        echo '<tr><th scope="row">Mensaje</th><td><textarea class="large-text" rows="3" name="banner_message">' . esc_textarea((string) ($settings['banner']['message'] ?? '')) . '</textarea></td></tr>';
        echo '<tr><th scope="row">Política de cookies</th><td><input class="regular-text" name="policy_url" value="' . esc_attr($policy) . '"><p class="description">Por defecto: /politica-de-cookies/</p></td></tr>';

        echo '<tr><th scope="row">Botón gestionar</th><td><label><input type="checkbox" name="show_manage_button" value="1"' . checked(!empty($settings['banner']['show_manage_button']), true, false) . '> Mostrar botón flotante</label></td></tr>';
        echo '<tr><th scope="row">Texto botón</th><td><input class="regular-text" name="manage_button_text" value="' . esc_attr((string) ($settings['banner']['manage_button_text'] ?? 'Cookies')) . '"></td></tr>';

        echo '<tr><th scope="row">Validez consentimiento</th><td><input type="number" min="1" max="24" name="consent_valid_months" value="' . esc_attr((string) ($settings['banner']['consent_valid_months'] ?? 12)) . '"> meses <p class="description">Buena práctica: no superior a 24 meses.</p></td></tr>';

        echo '<tr><th scope="row">Opciones</th><td>';
        echo '<label><input type="checkbox" name="respect_dnt" value="1"' . checked(!empty($settings['consent']['respect_dnt']), true, false) . '> Respetar DNT (no activar nada por defecto)</label><br>';
        echo '<label><input type="checkbox" name="hide_for_logged_in" value="1"' . checked(!empty($settings['consent']['hide_for_logged_in']), true, false) . '> Ocultar banner a usuarios logueados</label>';
        echo '</td></tr>';
        echo '</table>';

        submit_button('Guardar ajustes');
        echo '</form>';
        echo '</div>';

        // Right: scanner + blocking
        echo '<div class="mcc-card">';
        echo '<h2>Escáner</h2>';

        if (is_array($last_scan)) {
            echo '<p class="mcc-muted">Último escaneo: ' . esc_html((string) ($last_scan['finished_at'] ?? '')) . ' | URLs: ' . esc_html((string) ($last_scan['scanned_urls'] ?? '')) . ' | Cookies: ' . esc_html((string) ($last_scan['cookies_found'] ?? '')) . '</p>';
            if (isset($last_scan['cookies_found']) && (int) $last_scan['cookies_found'] === 0) {
                echo '<div class="notice notice-warning inline"><p>No se han detectado cookies en la respuesta del servidor. En WooCommerce es normal si no se inicia sesión de carrito. Prueba a ejecutar de nuevo y/o activa el modo escaneo en navegador y navega por tienda, carrito y checkout (y añade un producto al carrito).</p></div>';
            }
            if (!empty($last_scan['error_samples']) && is_array($last_scan['error_samples'])) {
                echo '<details style="margin:10px 0 0 0"><summary>Ver errores de escaneo</summary><ul>';
                foreach ($last_scan['error_samples'] as $e) {
                    $u = isset($e['url']) ? (string) $e['url'] : '';
                    $m = isset($e['error']) ? (string) $e['error'] : '';
                    echo '<li><code>' . esc_html($u) . '</code><br><span class="mcc-muted">' . esc_html($m) . '</span></li>';
                }
                echo '</ul></details>';
            }
        } else {
            echo '<p class="mcc-muted">Aún no hay escaneos.</p>';
        }

        echo '<div class="mcc-row">';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mcc_scan_now">';
        wp_nonce_field('mcc_scan_now');
        submit_button('Escanear ahora', 'secondary', 'submit', false);
        echo '</form>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mcc_clear_cookies">';
        wp_nonce_field('mcc_clear_cookies');
        submit_button('Limpiar listado', 'delete', 'submit', false);
        echo '</form>';
        echo '</div>';

        echo '<p style="margin:10px 0 0 0">';
        echo '<button type="button" class="button" id="mcc-import-browser-cookies">Importar cookies activas de este navegador</button>';
        echo '<span class="mcc-muted" style="display:block;margin-top:6px">Esto registra cookies creadas por JavaScript (por ejemplo, sbjs_*). No podemos deducir duración automáticamente: completa la duración y finalidad en la tabla.</span>';
        echo '</p>';

        echo '<h3>Modo escaneo en navegador (admin)</h3>';
        echo '<p class="mcc-muted">Actívalo y navega por la web para detectar cookies client-side (document.cookie). Se desactiva solo.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mcc_toggle_browser_scan">';
        wp_nonce_field('mcc_toggle_browser_scan');
        echo '<input type="hidden" name="enabled" value="' . esc_attr($scan_active ? '0' : '1') . '">';
        if ($scan_active) {
            submit_button('Desactivar modo escaneo', 'secondary', 'submit', false);
            echo '<span class="mcc-pill">Activo hasta: ' . esc_html(date_i18n('Y-m-d H:i:s', $scan_until)) . '</span>';
        } else {
            submit_button('Activar modo escaneo', 'secondary', 'submit', false);
        }
        echo '</form>';

        echo '<hr>';

        echo '<h2>Auto-bloqueo de scripts</h2>';
        echo '<p class="mcc-muted">Bloquea scripts/iframes cuyo src coincida con patrones (subcadenas). Esto es necesario si quieres evitar que terceros instalen cookies antes del consentimiento.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mcc_save_settings">';
        wp_nonce_field('mcc_save_settings');

        echo '<p><label><input type="checkbox" name="blocking_enabled" value="1"' . checked(!empty($settings['blocking']['enabled']), true, false) . '> Activar auto-bloqueo</label></p>';

        foreach (array('analytics' => 'Analíticas', 'marketing' => 'Marketing', 'preferences' => 'Preferencias') as $k => $label) {
            $lines = '';
            $arr = $settings['blocking']['patterns'][$k] ?? array();
            if (is_array($arr)) { $lines = implode("\n", array_map('trim', $arr)); }
            echo '<p><strong>' . esc_html($label) . '</strong></p>';
            echo '<textarea class="large-text code" rows="4" name="patterns_' . esc_attr($k) . '">' . esc_textarea($lines) . '</textarea>';
        }

        submit_button('Guardar bloqueo');
        echo '</form>';

        echo '</div>'; // card
        echo '</div>'; // grid

        // Cookies table
        echo '<div class="mcc-card mcc-card--full">';
        echo '<h2>Cookies detectadas (' . esc_html((string) count($cookies)) . ')</h2>';
        echo '<p class="mcc-muted">Clasifica y documenta. Si dejas cookies "sin clasificar", tu banner se ve mal y tu cumplimiento es débil.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="mcc_save_cookie_meta">';
        wp_nonce_field('mcc_save_cookie_meta');

        echo '<table class="widefat striped mcc-table">';
        echo '<thead><tr>';
        echo '<th>Cookie</th><th>Dominio</th><th>Origen</th><th>Categoría</th><th>Proveedor</th><th>Finalidad</th><th>Duración</th><th>Última detección</th>';
        echo '</tr></thead><tbody>';

        foreach ($cookies as $key => $c) {
            if (!is_array($c)) { continue; }
            $name = esc_html((string) ($c['name'] ?? ''));
            $domain = esc_html((string) ($c['domain'] ?? ''));
            $source = esc_html((string) ($c['source'] ?? ''));
            $category = (string) ($c['category'] ?? 'unclassified');
            $provider = (string) ($c['provider'] ?? '');
            $purpose = (string) ($c['purpose'] ?? '');
            $duration = (string) ($c['duration'] ?? '');
            $last = !empty($c['last_seen']) ? date_i18n('Y-m-d H:i:s', (int) $c['last_seen']) : '';

            echo '<tr>';
            echo '<td><code>' . $name . '</code><input type="hidden" name="cookie_keys[]" value="' . esc_attr((string) $key) . '"></td>';
            echo '<td>' . $domain . '</td>';
            echo '<td>' . $source . '</td>';
            echo '<td><select name="cookie_category[' . esc_attr((string) $key) . ']">';
            foreach ($cats as $ck => $meta) {
                if ($ck === 'necessary' || $ck === 'preferences' || $ck === 'analytics' || $ck === 'marketing' || $ck === 'unclassified') {
                    echo '<option value="' . esc_attr($ck) . '"' . selected($category, $ck, false) . '>' . esc_html($meta['label']) . '</option>';
                }
            }
            echo '</select></td>';
            echo '<td><input class="regular-text" name="cookie_provider[' . esc_attr((string) $key) . ']" value="' . esc_attr($provider) . '"></td>';
            echo '<td><input class="regular-text" name="cookie_purpose[' . esc_attr((string) $key) . ']" value="' . esc_attr($purpose) . '"></td>';
            echo '<td><input class="regular-text" name="cookie_duration[' . esc_attr((string) $key) . ']" value="' . esc_attr($duration) . '" placeholder="Ej: 30 días / Sesión"></td>';
            echo '<td>' . esc_html($last) . '</td>';
            echo '</tr>';
        }

        if (empty($cookies)) {
            echo '<tr><td colspan="8">No hay cookies detectadas todavía. Ejecuta "Escanear ahora" y/o activa el modo escaneo en navegador.</td></tr>';
        }

        echo '</tbody></table>';
        submit_button('Guardar clasificación y metadatos');
        echo '</form>';

        echo '</div>'; // full card

        echo '<div class="mcc-card mcc-card--full">';
        echo '<h2>Ayuda rápida</h2>';
        echo '<ol class="mcc-ol">';
        echo '<li>Asegúrate de tener la página de política en <code>' . esc_html($policy) . '</code>.</li>';
        echo '<li>Ejecuta un escaneo y luego activa el modo escaneo en navegador para capturar cookies client-side.</li>';
        echo '<li>Clasifica cada cookie (y su finalidad). Sin esto, tu banner no informa bien.</li>';
        echo '<li>Si usas scripts de terceros (Analytics/Ads), activa el auto-bloqueo y añade patrones.</li>';
        echo '<li>Comprueba en incógnito: antes de aceptar, no deben cargarse scripts bloqueados ni instalar cookies no necesarias.</li>';
        echo '</ol>';
        echo '</div>';

        echo '</div>';
    }

    public static function handle_save_settings() {
        if (!current_user_can('manage_options')) { wp_die('No autorizado'); }
        check_admin_referer('mcc_save_settings');

        $settings = MCC_Utils::get_settings();

        $settings['banner']['enabled'] = !empty($_POST['banner_enabled']);
        $settings['banner']['position'] = (isset($_POST['banner_position']) && $_POST['banner_position'] === 'top') ? 'top' : 'bottom';
        $settings['banner']['title'] = sanitize_text_field((string) wp_unslash($_POST['banner_title'] ?? $settings['banner']['title']));
        $settings['banner']['message'] = sanitize_text_field((string) wp_unslash($_POST['banner_message'] ?? $settings['banner']['message']));
        $settings['banner']['policy_url'] = MCC_Utils::normalize_policy_url((string) wp_unslash($_POST['policy_url'] ?? $settings['banner']['policy_url']));
        $settings['banner']['show_manage_button'] = !empty($_POST['show_manage_button']);
        $settings['banner']['manage_button_text'] = sanitize_text_field((string) wp_unslash($_POST['manage_button_text'] ?? $settings['banner']['manage_button_text']));

        $settings['banner']['consent_valid_months'] = MCC_Utils::safe_int($_POST['consent_valid_months'] ?? $settings['banner']['consent_valid_months'], 1, 24, 12);

        $settings['consent']['respect_dnt'] = !empty($_POST['respect_dnt']);
        $settings['consent']['hide_for_logged_in'] = !empty($_POST['hide_for_logged_in']);

        // Blocking
        if (isset($_POST['blocking_enabled'])) {
            $settings['blocking']['enabled'] = !empty($_POST['blocking_enabled']);
        }

        foreach (array('analytics', 'marketing', 'preferences') as $cat) {
            $field = 'patterns_' . $cat;
            if (isset($_POST[$field])) {
                $lines = explode("\n", (string) wp_unslash($_POST[$field]));
                $clean = array();
                foreach ($lines as $ln) {
                    $ln = trim($ln);
                    if ($ln === '') { continue; }
                    $clean[] = $ln;
                }
                $settings['blocking']['patterns'][$cat] = $clean;
            }
        }

        MCC_Utils::update_settings($settings);

        wp_safe_redirect(add_query_arg(array('page' => 'mcc-settings', 'mcc_notice' => 'saved'), admin_url('options-general.php')));
        exit;
    }

    public static function handle_scan_now() {
        if (!current_user_can('manage_options')) { wp_die('No autorizado'); }
        check_admin_referer('mcc_scan_now');

        MCC_Scanner::run_scan('manual');

        wp_safe_redirect(add_query_arg(array('page' => 'mcc-settings', 'mcc_notice' => 'scanned'), admin_url('options-general.php')));
        exit;
    }

    public static function handle_clear_cookies() {
        if (!current_user_can('manage_options')) { wp_die('No autorizado'); }
        check_admin_referer('mcc_clear_cookies');

        MCC_Scanner::clear_discovered();

        wp_safe_redirect(add_query_arg(array('page' => 'mcc-settings', 'mcc_notice' => 'cleared'), admin_url('options-general.php')));
        exit;
    }

    public static function handle_save_cookie_meta() {
        if (!current_user_can('manage_options')) { wp_die('No autorizado'); }
        check_admin_referer('mcc_save_cookie_meta');

        $cookies = get_option(MCC_OPT_COOKIES);
        if (!is_array($cookies)) { $cookies = array(); }

        $keys = isset($_POST['cookie_keys']) ? (array) $_POST['cookie_keys'] : array();

        foreach ($keys as $key) {
            $key = sanitize_text_field((string) $key);
            if (!isset($cookies[$key]) || !is_array($cookies[$key])) { continue; }

            $cat = wp_unslash($_POST['cookie_category'][$key] ?? ($cookies[$key]['category'] ?? 'unclassified'));
            $prov = wp_unslash($_POST['cookie_provider'][$key] ?? ($cookies[$key]['provider'] ?? ''));
            $purp = wp_unslash($_POST['cookie_purpose'][$key] ?? ($cookies[$key]['purpose'] ?? ''));
            $dur = wp_unslash($_POST['cookie_duration'][$key] ?? ($cookies[$key]['duration'] ?? ''));

            $cookies[$key]['category'] = MCC_Utils::sanitize_category((string) $cat);
            $cookies[$key]['provider'] = sanitize_text_field((string) $prov);
            $cookies[$key]['purpose'] = sanitize_text_field((string) $purp);
            $cookies[$key]['duration'] = sanitize_text_field((string) $dur);
        }

        update_option(MCC_OPT_COOKIES, $cookies, false);

        wp_safe_redirect(add_query_arg(array('page' => 'mcc-settings', 'mcc_notice' => 'saved'), admin_url('options-general.php')));
        exit;
    }

    public static function handle_toggle_browser_scan() {
        if (!current_user_can('manage_options')) { wp_die('No autorizado'); }
        check_admin_referer('mcc_toggle_browser_scan');

        $settings = MCC_Utils::get_settings();
        $minutes = (int) ($settings['scanner']['browser_scan_minutes'] ?? 15);
        if ($minutes < 1) { $minutes = 1; }
        if ($minutes > 120) { $minutes = 120; }

        $enabled = isset($_POST['enabled']) ? (string) $_POST['enabled'] : '0';
        if ($enabled === '1') {
            set_transient('mcc_browser_scan_until', time() + ($minutes * 60), $minutes * 60);
        } else {
            delete_transient('mcc_browser_scan_until');
        }

        wp_safe_redirect(add_query_arg(array('page' => 'mcc-settings'), admin_url('options-general.php')));
        exit;
    }
}
