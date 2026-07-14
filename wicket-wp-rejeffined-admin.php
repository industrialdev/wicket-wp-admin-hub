<?php

/**
 * Plugin Name:       Wicket Rejeffined Admin
 * Plugin URI:        https://wicket.io
 * Description:       WordPress admin, rejeffined. A leaner, Wicket-branded workspace that declutters the dashboard, tames the sidebar, and keeps content front and center for your team.
 * Version:           1.0.0
 * Author:            Wicket Inc.
 * Text Domain:       wicket-wp-rejeffined-admin
 * Domain Path:       /languages
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Requires Plugins:  wicket-wp-base-plugin.
 */
if (!defined('ABSPATH')) {
    exit;
}

// Constants
define('WICKET_REJEFFINED_ADMIN_VERSION', get_file_data(__FILE__, ['Version' => 'Version'])['Version']);
define('WICKET_REJEFFINED_ADMIN_PATH', plugin_dir_path(__FILE__));
define('WICKET_REJEFFINED_ADMIN_URL', plugin_dir_url(__FILE__));
define('WICKET_REJEFFINED_ADMIN_BASENAME', plugin_basename(__FILE__));

// Composer Autoloader
if (file_exists(WICKET_REJEFFINED_ADMIN_PATH . 'vendor/autoload.php')) {
    require_once WICKET_REJEFFINED_ADMIN_PATH . 'vendor/autoload.php';
}

// Initialize the plugin
add_action('plugins_loaded', [WicketRejeffinedAdmin\WicketRejeffinedAdmin::get_instance(), 'plugin_setup']);
