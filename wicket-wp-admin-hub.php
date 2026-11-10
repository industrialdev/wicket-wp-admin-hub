<?php

/**
 * Plugin Name:       Wicket Hub
 * Plugin URI:        https://wicket.io
 * Description:       The Wicket Hub. A leaner, Wicket-branded WordPress admin that declutters the dashboard, tames the sidebar, and keeps content front and center for your team.
 * Version:           0.1.0
 * Author:            Wicket Inc.
 * Text Domain:       wicket-wp-admin-hub
 * Domain Path:       /languages
 * Requires at least: 6.6
 * Requires PHP:      8.2
 * Requires Plugins:  wicket-wp-base-plugin, wicket-wp-account-centre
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

/*
|--------------------------------------------------------------------------
| Dependency: wicket-wp-account-centre
|--------------------------------------------------------------------------
|
| This plugin requires wicket-wp-account-centre to be active. That plugin
| provides the HyperFields\ namespace that the Hub relies on. This plugin
| does not vendor the library itself.
|
| On activation we abort with a clear message if the dependency is missing.
| After activation we bail out of the bootstrap and show an admin notice if
| the dependency is deactivated while the Hub is still active.
|
*/

if (! function_exists('wicket_hub_check_account_centre_dependency')) {
    /**
     * Returns true when wicket-wp-account-centre is active.
     */
    function wicket_hub_check_account_centre_dependency(): bool
    {
        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active('wicket-wp-account-centre/class-wicket-acc-main.php');
    }
}

if (! function_exists('wicket_hub_dependency_missing_notice')) {
    /**
     * Renders the admin notice shown when the required plugin is inactive.
     */
    function wicket_hub_dependency_missing_notice(): void
    {
        echo '<div class="notice notice-error"><p>';
        echo esc_html__(
            'Wicket Hub requires the Wicket Account Centre plugin to be installed and activated.',
            'wicket-wp-admin-hub'
        );
        echo '</p></div>';
    }
}

register_activation_hook(__FILE__, static function (): void {
    if (! wicket_hub_check_account_centre_dependency()) {
        deactivate_plugins(WICKET_ADMIN_HUB_BASENAME);
        wp_die(
            esc_html__(
                'Wicket Hub requires the Wicket Account Centre plugin to be installed and activated. Please activate it before enabling this plugin.',
                'wicket-wp-admin-hub'
            ),
            esc_html__('Plugin activation failed', 'wicket-wp-admin-hub'),
            ['back_link' => true]
        );
    }
});

// Initialize the plugin, deferred to plugins_loaded so account-centre's
// autoloader is in place before any HyperFields class is touched.
add_action('plugins_loaded', static function (): void {
    if (! wicket_hub_check_account_centre_dependency()) {
        add_action('admin_notices', 'wicket_hub_dependency_missing_notice');

        return;
    }

    WicketAdminHub\WicketAdminHub::get_instance()->plugin_setup();
});
