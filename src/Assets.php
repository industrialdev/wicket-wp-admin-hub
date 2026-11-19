<?php

declare(strict_types=1);

namespace WicketAdminHub;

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
        add_action('admin_head', [$this, 'print_early_theme_script'], 1);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_frontend_assets']);
        add_action('login_enqueue_scripts', [$this, 'enqueue_login_assets']);

        // Login branding is global (no user context on wp-login.php).
        add_filter('login_headerurl', [$this, 'login_logo_url']);
        add_filter('login_headertext', [$this, 'login_logo_title']);
    }

    /**
     * Determine if the current admin screen is loading the Gutenberg block editor.
     *
     * Used to completely step away from the Gutenberg editor so custom styles,
     * scripts, and color schemes do not interfere with block editor live previews or UI.
     */
    public static function isBlockEditor(): bool
    {
        if (!function_exists('get_current_screen')) {
            return false;
        }

        $screen = get_current_screen();
        if (!$screen instanceof \WP_Screen) {
            return false;
        }

        // FSE Site editor screen
        if ($screen->base === 'site-editor') {
            return true;
        }

        // Standard WordPress method since 5.0 (covers edit-form-blocks, widgets-form-blocks)
        if (method_exists($screen, 'is_block_editor') && $screen->is_block_editor()) {
            return true;
        }

        return false;
    }

    /**
     * Print early script in <head> to set data-wk-theme immediately and prevent FOUC.
     */
    public function print_early_theme_script(): void
    {
        if (!Settings::isEnabledForUser() || self::isBlockEditor()) {
            return;
        }

        $userPref = Settings::getUserColorMode();
        $siteDefault = Settings::getColorMode();
        $effective = Settings::getEffectiveColorMode();
        ?>
        <script id="wicket-admin-hub-early-theme">
            (function() {
                try {
                    var pref = <?php echo json_encode($userPref); ?>;
                    var siteDefault = <?php echo json_encode($siteDefault); ?>;
                    var base = (pref && pref !== 'default') ? pref : siteDefault;
                    var local = localStorage.getItem('wicket_admin_hub_theme');
                    var theme = local || base;
                    if (theme === 'system') {
                        theme = (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) ? 'light' : 'dark';
                    }
                    if (theme === 'light') {
                        document.documentElement.setAttribute('data-wk-theme', 'light');
                    } else {
                        document.documentElement.removeAttribute('data-wk-theme');
                    }
                } catch (e) {}
            })();
        </script>
        <?php
    }

    /**
     * Enqueue styles + scripts on all admin pages.
     *
     * Skipped entirely for users the redesign is disabled for or when the Gutenberg block editor is active.
     */
    public function enqueue_admin_assets(string $hook): void
    {
        if (!Settings::isEnabledForUser() || self::isBlockEditor()) {
            return;
        }

        // Modular CSS Design System Handles
        wp_register_style('wicket-admin-hub-master', WICKET_ADMIN_HUB_URL . 'assets/css/master.css', [], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-tokens', WICKET_ADMIN_HUB_URL . 'assets/css/master.css', [], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-base', WICKET_ADMIN_HUB_URL . 'assets/css/base.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-adminbar', WICKET_ADMIN_HUB_URL . 'assets/css/adminbar.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-sidebar', WICKET_ADMIN_HUB_URL . 'assets/css/sidebar.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-menu-visibility', WICKET_ADMIN_HUB_URL . 'assets/css/menu-visibility.css', ['wicket-admin-hub-sidebar'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-cards', WICKET_ADMIN_HUB_URL . 'assets/css/cards.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-dashboard', WICKET_ADMIN_HUB_URL . 'assets/css/dashboard.css', ['wicket-admin-hub-cards'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-tables', WICKET_ADMIN_HUB_URL . 'assets/css/tables.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-buttons', WICKET_ADMIN_HUB_URL . 'assets/css/buttons.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-forms', WICKET_ADMIN_HUB_URL . 'assets/css/forms.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-settings', WICKET_ADMIN_HUB_URL . 'assets/css/settings.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-notices', WICKET_ADMIN_HUB_URL . 'assets/css/notices.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-third-party', WICKET_ADMIN_HUB_URL . 'assets/css/third-party.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);
        wp_register_style('wicket-admin-hub-footer', WICKET_ADMIN_HUB_URL . 'assets/css/footer.css', ['wicket-admin-hub-master'], WICKET_ADMIN_HUB_ASSET_VER);

        // Aggregate Main Admin Stylesheet with explicit dependencies on all modules
        wp_register_style('wicket-admin-hub', WICKET_ADMIN_HUB_URL . 'assets/css/admin.css', [
            'wicket-admin-hub-master',
            'wicket-admin-hub-base',
            'wicket-admin-hub-adminbar',
            'wicket-admin-hub-sidebar',
            'wicket-admin-hub-menu-visibility',
            'wicket-admin-hub-cards',
            'wicket-admin-hub-dashboard',
            'wicket-admin-hub-tables',
            'wicket-admin-hub-buttons',
            'wicket-admin-hub-forms',
            'wicket-admin-hub-settings',
            'wicket-admin-hub-notices',
            'wicket-admin-hub-third-party',
            'wicket-admin-hub-footer',
        ], WICKET_ADMIN_HUB_ASSET_VER);

        // Modular JS Script Handles
        wp_register_script('wicket-admin-hub-theme', WICKET_ADMIN_HUB_URL . 'assets/js/modules/theme-switcher.js', [], WICKET_ADMIN_HUB_ASSET_VER, true);
        wp_register_script('wicket-admin-hub-notices', WICKET_ADMIN_HUB_URL . 'assets/js/modules/notice-drawer.js', [], WICKET_ADMIN_HUB_ASSET_VER, true);
        wp_register_script('wicket-admin-hub-dashboard', WICKET_ADMIN_HUB_URL . 'assets/js/modules/dashboard.js', [], WICKET_ADMIN_HUB_ASSET_VER, true);
        wp_register_script(
            'wicket-admin-hub',
            WICKET_ADMIN_HUB_URL . 'assets/js/admin.js',
            ['wicket-admin-hub-theme', 'wicket-admin-hub-notices', 'wicket-admin-hub-dashboard'],
            WICKET_ADMIN_HUB_ASSET_VER,
            true
        );

        wp_localize_script('wicket-admin-hub', 'wicketAdminHubConfig', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'themeNonce' => wp_create_nonce(Settings::THEME_NONCE_ACTION),
            'themePref' => Settings::getUserColorMode(),
            'siteDefaultTheme' => Settings::getColorMode(),
            'effectiveTheme' => Settings::getEffectiveColorMode(),
        ]);

        wp_enqueue_style('wicket-admin-hub');
        wp_enqueue_script('wicket-admin-hub');

        // Advanced landing page: styles + filter script, only on that page.
        if ($hook === 'toplevel_page_wicket-advanced') {
            wp_enqueue_style(
                'wicket-advanced-index',
                WICKET_ADMIN_HUB_URL . 'assets/css/advanced-page.css',
                ['wicket-admin-hub'],
                WICKET_ADMIN_HUB_ASSET_VER
            );
            wp_enqueue_script(
                'wicket-advanced-index',
                WICKET_ADMIN_HUB_URL . 'assets/js/advanced-page.js',
                [],
                WICKET_ADMIN_HUB_ASSET_VER,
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

        wp_register_style('wicket-admin-hub-bar', WICKET_ADMIN_HUB_URL . 'assets/css/adminbar.css', [], WICKET_ADMIN_HUB_ASSET_VER);
        wp_enqueue_style('wicket-admin-hub-bar');
    }

    /**
     * Enqueue styles on the login page for brand alignment.
     */
    public function enqueue_login_assets(): void
    {
        wp_register_style('wicket-admin-hub-login', WICKET_ADMIN_HUB_URL . 'assets/css/login.css', [], WICKET_ADMIN_HUB_ASSET_VER);
        wp_enqueue_style('wicket-admin-hub-login');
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
        return __('Powered by Wicket', 'wicket-wp-admin-hub');
    }
}
