<?php

/**
 * Plugin Name:       Wicket Admin Hub
 * Plugin URI:        https://wicket.io
 * Description:       The Wicket Hub. A leaner, Wicket-branded WordPress admin that declutters the dashboard, tames the sidebar, and keeps content front and center for your team.
 * Version:           0.1.0
 * Author:            Wicket Inc.
 * Text Domain:       wicket-wp-admin-hub
 * Domain Path:       /languages
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Requires Plugins:  wicket-wp-base-plugin.
 */
if (!defined('ABSPATH')) {
    exit;
}

// Constants
define('WICKET_ADMIN_HUB_VERSION', get_file_data(__FILE__, ['Version' => 'Version'])['Version']);
define('WICKET_ADMIN_HUB_PATH', plugin_dir_path(__FILE__));
define('WICKET_ADMIN_HUB_URL', plugin_dir_url(__FILE__));
define('WICKET_ADMIN_HUB_BASENAME', plugin_basename(__FILE__));

// Cache-busted asset version: plugin version + newest asset mtime, so CSS/JS
// changes bust the browser cache on every deploy without hand bumps.
$wicket_hub_asset_files = array_merge(
    glob(WICKET_ADMIN_HUB_PATH . 'assets/css/*.css') ?: [],
    glob(WICKET_ADMIN_HUB_PATH . 'assets/js/*.js') ?: [],
    glob(WICKET_ADMIN_HUB_PATH . 'assets/js/modules/*.js') ?: [],
);
$wicket_hub_asset_latest = 0;
foreach ($wicket_hub_asset_files as $wicket_hub_asset_file) {
    $wicket_hub_mtime = (int) filemtime($wicket_hub_asset_file);
    if ($wicket_hub_mtime > $wicket_hub_asset_latest) {
        $wicket_hub_asset_latest = $wicket_hub_mtime;
    }
}
unset($wicket_hub_asset_files, $wicket_hub_asset_file, $wicket_hub_mtime);
define('WICKET_ADMIN_HUB_ASSET_VER', WICKET_ADMIN_HUB_VERSION . '.' . $wicket_hub_asset_latest);

// Composer Autoloader
if (file_exists(WICKET_ADMIN_HUB_PATH . 'vendor/autoload.php')) {
    require_once WICKET_ADMIN_HUB_PATH . 'vendor/autoload.php';
}

// Initialize the plugin
add_action('plugins_loaded', [WicketAdminHub\WicketAdminHub::get_instance(), 'plugin_setup']);
