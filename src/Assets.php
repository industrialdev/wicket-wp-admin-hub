<?php

declare(strict_types=1);

namespace WicketRejeffinedAdmin;

/**
 * Enqueues global admin assets to style and clean the wp-admin area, and the
 * login page assets + branding.
 *
 * Login branding (CSS + logo link/title) is always-on: wp-login.php has no
 * current user, so the redesign is a site-level concern. Admin-area assets are
 * gated by Settings::isEnabledForUser() so opted-out / role-excluded users get
 * the stock WordPress admin stylesheet pipeline.
 */
class Assets
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
        add_action('login_enqueue_scripts', [$this, 'enqueue_login_assets']);

        // Login branding is global (no user context on wp-login.php).
        add_filter('login_headerurl', [$this, 'login_logo_url']);
        add_filter('login_headertext', [$this, 'login_logo_title']);
    }

    /**
     * Enqueue styles + scripts on all admin pages.
     *
     * Skipped entirely for users the redesign is disabled for.
     */
    public function enqueue_admin_assets(string $hook): void
    {
        if (!Settings::isEnabledForUser()) {
            return;
        }

        wp_register_style('wicket-rejeffined-admin', WICKET_REJEFFINED_ADMIN_URL . 'assets/css/admin.css', [], WICKET_REJEFFINED_ADMIN_VERSION);
        wp_register_script('wicket-rejeffined-admin', WICKET_REJEFFINED_ADMIN_URL . 'assets/js/admin.js', [], WICKET_REJEFFINED_ADMIN_VERSION, true);

        wp_enqueue_style('wicket-rejeffined-admin');
        wp_enqueue_script('wicket-rejeffined-admin');

        // Advanced landing page: styles + filter script, only on that page.
        if ($hook === 'toplevel_page_wicket-advanced') {
            wp_enqueue_style(
                'wicket-advanced-index',
                WICKET_REJEFFINED_ADMIN_URL . 'assets/css/advanced-page.css',
                ['wicket-rejeffined-admin'],
                WICKET_REJEFFINED_ADMIN_VERSION
            );
            wp_enqueue_script(
                'wicket-advanced-index',
                WICKET_REJEFFINED_ADMIN_URL . 'assets/js/advanced-page.js',
                [],
                WICKET_REJEFFINED_ADMIN_VERSION,
                true
            );
        }
    }

    /**
     * Enqueue admin bar styles on front-end when admin bar is active.
     */
    public function enqueue_frontend_assets(): void
    {
        if (!is_admin_bar_showing() || !Settings::isEnabledForUser()) {
            return;
        }

        wp_register_style('wicket-rejeffined-admin', WICKET_REJEFFINED_ADMIN_URL . 'assets/css/admin.css', [], WICKET_REJEFFINED_ADMIN_VERSION);
        wp_enqueue_style('wicket-rejeffined-admin');
    }

    /**
     * Enqueue styles on the login page for brand alignment.
     */
    public function enqueue_login_assets(): void
    {
        wp_register_style('wicket-rejeffined-admin-login', WICKET_REJEFFINED_ADMIN_URL . 'assets/css/login.css', [], WICKET_REJEFFINED_ADMIN_VERSION);
        wp_enqueue_style('wicket-rejeffined-admin-login');
    }

    /**
     * Redirect login logo link to Wicket website.
     */
    public function login_logo_url(): string
    {
        return 'https://wicket.io';
    }

    /**
     * Customize login logo hover text.
     */
    public function login_logo_title(): string
    {
        return __('Powered by Wicket', 'wicket-wp-rejeffined-admin');
    }
}
