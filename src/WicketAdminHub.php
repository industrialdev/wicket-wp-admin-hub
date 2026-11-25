<?php

declare(strict_types=1);

namespace WicketAdminHub;

/**
 * Main Wicket Admin Hub plugin class.
 *
 * @method \WicketAdminHub\Assets Assets()
 * @method \WicketAdminHub\Settings Settings()
 * @method \WicketAdminHub\Admin\SettingsPage SettingsPage()
 * @method \WicketAdminHub\Admin\LeanAdmin LeanAdmin()
 * @method \WicketAdminHub\Admin\DashboardWidgets DashboardWidgets()
 * @method \WicketAdminHub\Menu\MenuSnapshot MenuSnapshot()
 */
final class WicketAdminHub
{
    /**
     * Singleton instance.
     */
    protected static ?WicketAdminHub $instance = null;

    /**
     * Service instances registered in the plugin.
     */
    private array $instances = [];

    /**
     * Get the singleton instance.
     */
    public static function get_instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Setup and register all services and hooks.
     *
     * Settings + Assets + the SettingsPage always register: the resolver
     * needs its profile hooks, login branding is global (no user context),
     * and admins must be able to configure the plugin. LeanAdmin (the admin
     * tweaks) only registers when Settings::isEnabledForUser() is true, so an
     * opted-out or role-excluded user gets the stock WordPress admin with
     * zero hooks added.
     *
     * @wp-hook plugins_loaded
     */
    public function plugin_setup(): void
    {
        $this->instances = [
            'Settings'     => new Settings(),
            'Assets'       => new Assets(),
            'SettingsPage' => new Admin\SettingsPage(),
        ];

        if (Settings::isEnabledForUser()) {
            $this->instances['LeanAdmin']        = new Admin\LeanAdmin();
            $this->instances['DashboardWidgets'] = new Admin\DashboardWidgets();

            // After LeanAdmin: both hook admin_menu at PHP_INT_MAX, and
            // equal priorities run in the order they were added, so the
            // snapshot sees promote_wc_subscriptions()'s entry. Read-only.
            $this->instances['MenuSnapshot'] = new Menu\MenuSnapshot();
        }
    }

    /**
     * Magic method to access services as methods (e.g. WicketAdminHub::get_instance()->Assets()).
     */
    public function __call(string $name, array $arguments)
    {
        if (isset($this->instances[$name])) {
            return $this->instances[$name];
        }
        throw new \BadMethodCallException("Service '{$name}' does not exist in Wicket Admin Hub instances.");
    }
}
