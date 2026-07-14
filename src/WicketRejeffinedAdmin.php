<?php

declare(strict_types=1);

namespace WicketRejeffinedAdmin;

/**
 * Main Wicket Rejeffined Admin plugin class.
 *
 * @method \WicketRejeffinedAdmin\Assets Assets()
 * @method \WicketRejeffinedAdmin\Settings Settings()
 * @method \WicketRejeffinedAdmin\Admin\SettingsPage SettingsPage()
 * @method \WicketRejeffinedAdmin\Admin\LeanAdmin LeanAdmin()
 * @method \WicketRejeffinedAdmin\Admin\DashboardWidgets DashboardWidgets()
 */
final class WicketRejeffinedAdmin
{
    /**
     * Singleton instance.
     */
    protected static ?WicketRejeffinedAdmin $instance = null;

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
        }
    }

    /**
     * Magic method to access services as methods (e.g. WicketRejeffinedAdmin::get_instance()->Assets()).
     */
    public function __call(string $name, array $arguments)
    {
        if (isset($this->instances[$name])) {
            return $this->instances[$name];
        }
        throw new \BadMethodCallException("Service '{$name}' does not exist in Wicket Rejeffined Admin instances.");
    }
}
