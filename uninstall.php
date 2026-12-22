<?php
if (!defined('WP_UNINSTALL_PLUGIN')) exit;
delete_option('mcc_settings');
delete_option('mcc_discovered_cookies');
delete_option('mcc_last_scan');
delete_transient('mcc_browser_scan_until');
wp_clear_scheduled_hook('mcc_run_initial_scan');
