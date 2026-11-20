<?php

declare(strict_types=1);

namespace WicketAdminHub\Admin;

/**
 * Handles PHP modifications to wp-admin to make it lean, less cluttered, and aligned with Wicket.
 *
 * Hiding menus is done with CSS (assets/css/admin.css), NOT remove_menu_page().
 * remove_menu_page() deletes the parent from $menu, which breaks WordPress page
 * resolution for submenu pages that depend on the parent being present (e.g.
 * WooCommerce wc-orders / wc-admin). CSS keeps every menu registered so pages
 * stay resolvable by URL. This class only does what CSS cannot: render the
 * Advanced landing page, rename menus, and promote WooCommerce screens to
 * top-level.
 */
class LeanAdmin
{
    /** @var array<string,string> Unique menu slug => WooCommerce ?page= target, for redirect entries. */
    private array $wcRedirects = [];

    public function __construct()
    {
        // Hide dashboard widgets
        add_action('wp_dashboard_setup', [$this, 'remove_dashboard_widgets'], 999);

        // Lock the dashboard widget layout to exactly two columns.
        add_filter('get_user_option_screen_layout_dashboard', [$this, 'force_dashboard_single_column']);

        // Customize footer text
        add_filter('admin_footer_text', [$this, 'customize_footer_text']);
        add_filter('update_footer', [$this, 'customize_footer_version'], 999);

        // Clean up admin bar
        add_action('wp_before_admin_bar_render', [$this, 'clean_admin_bar'], 999);

        // Environment marker (staging/local staff affordance). Priority 15
        // slots the node between the logo (10) and the site name (30).
        add_action('admin_bar_menu', [$this, 'add_environment_marker'], 15);

        // Rename menus and promote WooCommerce screens to top-level.
        add_action('admin_menu', [$this, 'reorder_and_rename_menus'], 9999);

        // Register the Advanced landing page (single menu item, no flyout).
        // Hiding of the originals is handled in admin.css.
        add_action('admin_menu', [$this, 'regroup_admin_menus'], 99999);

        // Promote WooCommerce Subscriptions. Must run at PHP_INT_MAX: WCS
        // registers its submenu later than 99999.
        add_action('admin_menu', [$this, 'promote_wc_subscriptions'], PHP_INT_MAX);

        // Register and force official Wicket admin color scheme
        add_action('admin_init', [$this, 'register_wicket_admin_color_scheme']);
        add_filter('get_user_option_admin_color', [$this, 'force_wicket_color_scheme']);
        remove_action('admin_color_scheme_picker', 'admin_color_scheme_picker');

        // Enforce brand-aligned sidebar menu ordering
        add_filter('custom_menu_order', '__return_true');
        add_filter('menu_order', [$this, 'set_menu_order'], 9999);

        // Hide AutomateWoo dashboard widgets by default
        add_filter('get_user_option_automatewoo_dashboard_hidden_widgets', [$this, 'default_hide_automatewoo_widgets']);

        // Control admin bar visibility on frontend
        add_filter('show_admin_bar', [$this, 'control_frontend_admin_bar']);
    }

    /**
     * Remove standard/unnecessary dashboard widgets to reduce clutter.
     */
    public function remove_dashboard_widgets(): void
    {
        // Remove welcome panel
        remove_action('welcome_panel', 'wp_welcome_panel');

        // Remove core dashboard widgets
        remove_meta_box('dashboard_primary', 'dashboard', 'side');     // WordPress Events and News
        remove_meta_box('dashboard_quick_press', 'dashboard', 'side'); // Quick Draft
        remove_meta_box('dashboard_activity', 'dashboard', 'normal');  // Activity
        remove_meta_box('dashboard_right_now', 'dashboard', 'normal'); // At a Glance
        remove_meta_box('dashboard_incoming_links', 'dashboard', 'normal');
        remove_meta_box('dashboard_plugins', 'dashboard', 'normal');

        // Remove WooCommerce dashboard widgets
        remove_meta_box('woocommerce_dashboard_status', 'dashboard', 'normal');
        remove_meta_box('woocommerce_dashboard_recent_reviews', 'dashboard', 'normal');
        remove_meta_box('wc_admin_dashboard_setup', 'dashboard', 'normal');

        // Remove third-party plugin dashboard widgets
        remove_meta_box('wppcp_admin_stats_widget', 'dashboard', 'normal');
        remove_meta_box('give_dashboard_sales_summary', 'dashboard', 'normal');
        remove_meta_box('givewp_reports_widget', 'dashboard', 'normal'); // GiveWP Donations: Reports (v3)
        remove_meta_box('tribe_dashboard_widget', 'dashboard', 'normal');
        remove_meta_box('rg_forms_dashboard', 'dashboard', 'normal');
    }

    /**
     * Force a single-column dashboard.
     *
     * Stacks every Wicket widget in one vertical column so the layout stays
     * consistent regardless of per-user Screen Options.
     *
     * @return int Always 1.
     */
    public function force_dashboard_single_column(): int
    {
        return 1;
    }

    /**
     * Clean up top admin bar to present a lean workspace.
     */
    public function clean_admin_bar(): void
    {
        global $wp_admin_bar;

        // Replace the WordPress logo with the Wicket logo,
        // linking to wicket.io in a new tab. Reuse the wp-logo
        // node id so it keeps its leftmost position, and drop its default
        // dropdown (About WP, WP.org, docs) so it is just a clickable logo.
        foreach ((array) $wp_admin_bar->get_nodes() as $node) {
            if (($node->parent ?? '') === 'wp-logo') {
                $wp_admin_bar->remove_node($node->id);
            }
        }

        $logo_url = defined('WICKET_ADMIN_HUB_URL')
            ? WICKET_ADMIN_HUB_URL . 'assets/images/wicket-logo-20-white.svg'
            : (defined('WICKET_ACC_URL') ? WICKET_ACC_URL . 'assets/images/wicket-logo-20-white.svg' : '');

        $wp_admin_bar->add_node([
            'id' => 'wp-logo',
            'title' => '<img src="' . esc_url($logo_url) . '" alt="' . esc_attr__('Wicket', 'wicket-wp-admin-hub') . '" height="20" width="20" style="vertical-align:middle;" />',
            'href' => 'https://wicket.io',
            'meta' => [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
                'title' => __('Wicket', 'wicket-wp-admin-hub'),
                'class' => 'wicket-adminbar-logo-item',
            ],
        ]);

        $wp_admin_bar->remove_node('comments'); // Remove comments notification
        $wp_admin_bar->remove_node('updates'); // Remove updates count
        $wp_admin_bar->remove_node('new-content'); // Remove "New" menu dropdown
        $wp_admin_bar->remove_node('ate-status-bar'); // Remove WPML status bar
        $wp_admin_bar->remove_node('tribe-events'); // Remove Events Calendar shortcuts
        $wp_admin_bar->remove_node('WPML_ALS'); // Remove WPML language switcher
        $wp_admin_bar->remove_node('gform-forms'); // Remove Gravity Forms shortcuts
        $wp_admin_bar->remove_node('customize'); // Remove Customize customizer link
        $wp_admin_bar->remove_node('search'); // Remove default search input
        $wp_admin_bar->remove_node('give-test-notice'); // GiveWP "Test Mode Active" notice
        $wp_admin_bar->remove_node('breeze-topbar'); // Breeze cache menu (parent + all children)

        // Neuter the site-title dropdown: keep the site-name node itself, but
        // drop every child (Visit Site, Visit Store, Dashboard, Customize, ...)
        // so hovering the title opens no flyout.
        foreach ((array) $wp_admin_bar->get_nodes() as $node) {
            if (($node->parent ?? '') === 'site-name') {
                $wp_admin_bar->remove_node($node->id);
            }
        }

        // Only add admin-specific controls when in the admin area
        if (is_admin()) {
            // Move Command Palette to top-secondary (right-aligned search with kbd shortcut)
            $cmd_palette = $wp_admin_bar->get_node('command-palette');
            if ($cmd_palette) {
                $wp_admin_bar->remove_node('command-palette');
                $wp_admin_bar->add_node([
                    'id' => 'command-palette',
                    'parent' => 'top-secondary',
                    'title' => '<span class="wicket-adminbar-search-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></span><span class="wicket-adminbar-search-kbd">Ctrl+K</span>',
                    'href' => '#',
                    'meta' => [
                        'onclick' => 'if(window.wp && wp.data && wp.data.dispatch) { wp.data.dispatch("core/commands").open(); } return false;',
                        'title' => __('Search', 'wicket-wp-admin-hub'),
                        'class' => 'wicket-adminbar-search-item hide-if-no-js',
                    ],
                ]);
            }

            // Add theme mode switcher (Light / Dark mode toggle)
            $wp_admin_bar->add_node([
                'id' => 'wicket-theme-toggle',
                'parent' => 'top-secondary',
                'title' => '<button type="button" class="wicket-theme-toggle-btn" aria-label="' . esc_attr__('Switch theme mode', 'wicket-wp-admin-hub') . '" data-act="theme">'
                    . '<span class="wicket-theme-icon-sun" aria-hidden="true"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4.5"/><line x1="12" y1="1.5" x2="12" y2="4"/><line x1="12" y1="20" x2="12" y2="22.5"/><line x1="4.2" y1="4.2" x2="5.9" y2="5.9"/><line x1="18.1" y1="18.1" x2="19.8" y2="19.8"/><line x1="1.5" y1="12" x2="4" y2="12"/><line x1="20" y1="12" x2="22.5" y2="12"/><line x1="4.2" y1="19.8" x2="5.9" y2="18.1"/><line x1="18.1" y1="5.9" x2="19.8" y2="4.2"/></svg></span>'
                    . '<span class="wicket-theme-icon-moon" aria-hidden="true"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg></span>'
                    . '</button>',
                'meta' => [
                    'class' => 'wicket-adminbar-theme-item',
                    'title' => __('Switch theme mode', 'wicket-wp-admin-hub'),
                ],
            ]);

            // Notifications bell button
            $wp_admin_bar->add_node([
                'id' => 'wicket-notices',
                'parent' => 'top-secondary',
                'title' => '<button type="button" class="wicket-notices-btn" aria-label="' . esc_attr__('Notifications', 'wicket-wp-admin-hub') . '" aria-expanded="false" data-act="notif">'
                    . '<span class="wicket-notices-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg></span>'
                    . '<span class="wicket-notices-badge" style="display:none;"></span>'
                    . '</button>',
                'meta' => [
                    'class' => 'wicket-adminbar-notices-item',
                    'title' => __('Notifications', 'wicket-wp-admin-hub'),
                ],
            ]);
        }
    }

    /**
     * Add the environment marker pill to the left group of the admin bar.
     *
     * Renders on staging and local only; production callers get no node at
     * all, so customer-facing production bars are untouched.
     */
    public function add_environment_marker(\WP_Admin_Bar $wp_admin_bar): void
    {
        $type = \WicketAdminHub\Environment::type();

        if (!in_array($type, ['staging', 'local'], true)) {
            return;
        }

        $label = $type === 'staging'
            ? __('Staging', 'wicket-wp-admin-hub')
            : __('Local', 'wicket-wp-admin-hub');

        $wp_admin_bar->add_node([
            'id' => 'wicket-env-marker',
            'title' => '<span class="wicket-env-marker wicket-env-marker--' . esc_attr($type) . '">' . esc_html($label) . '</span>',
            'href' => false,
            'meta' => [
                'class' => 'wicket-env-marker-item',
                'title' => sprintf(
                    /* translators: %s: environment type */
                    __('This site is a %s environment. Changes here do not affect production.', 'wicket-wp-admin-hub'),
                    $label
                ),
            ],
        ]);
    }

    /**
     * Set a custom brand-aligned footer text.
     */
    public function customize_footer_text(): string
    {
        return sprintf(
            __('Thank you for creating with <a href="%1$s" target="_blank" rel="noopener noreferrer">Wicket</a>.', 'wicket-wp-admin-hub'),
            'https://wicket.io'
        );
    }

    /**
     * Customize the version text in the footer.
     */
    public function customize_footer_version(): string
    {
        return __('Member Data Platform', 'wicket-wp-admin-hub');
    }

    /**
     * Register Wicket brand theme as an official WordPress admin color scheme.
     */
    public function register_wicket_admin_color_scheme(): void
    {
        wp_admin_css_color(
            'wicket',
            __('Wicket', 'wicket-wp-admin-hub'),
            WICKET_ADMIN_HUB_URL . 'assets/css/admin.css',
            ['#11161A', '#1C222A', '#fade65', '#E6E7E8']
        );
    }

    /**
     * Force the default color scheme to be 'wicket' for all users, except on Gutenberg screens.
     */
    public function force_wicket_color_scheme(string $color_scheme): string
    {
        if (\WicketAdminHub\Assets::isBlockEditor()) {
            return $color_scheme === 'wicket' ? 'fresh' : $color_scheme;
        }

        return 'wicket';
    }

    /**
     * Rename menus and promote WooCommerce screens to top-level.
     */
    public function reorder_and_rename_menus(): void
    {
        // Rename the "Wicket Memberships" top-level to just "Memberships".
        global $menu;
        foreach ($menu as $key => $item) {
            if (($item[2] ?? '') === 'wicket_member_wp') {
                $menu[$key][0] = __('Memberships', 'wicket-wp-admin-hub');
                break;
            }
        }

        // Promote WooCommerce Orders, Subscriptions, and Customers to top-level
        // as redirect entries: a unique menu slug that redirects to the real
        // WooCommerce screen. The slug must NOT be the WC ?page= value, because
        // WordPress auto-adds a duplicate first submenu under any top-level
        // during menu finalization; if our slug matched the WC page, that
        // duplicate would steal resolution and render our redirect page instead
        // of WooCommerce's screen. See add_wc_top_level().
        if (post_type_exists('shop_order')) {
            $this->add_wc_top_level(
                __('Orders', 'wicket-wp-admin-hub'),
                'edit_others_shop_orders',
                'wicket-orders',
                'wc-orders',
                'dashicons-clipboard',
                4
            );

            // Subscriptions is promoted from promote_wc_subscriptions()
            // (admin_menu PHP_INT_MAX), where WCS has registered its submenu.

            // Customers (WooCommerce Analytics).
            $this->add_wc_top_level(
                __('Customers', 'wicket-wp-admin-hub'),
                'view_woocommerce_reports',
                'wicket-customers',
                'wc-admin&path=/customers',
                'dashicons-admin-users',
                6
            );
        }
    }

    /**
     * Add a top-level sidebar entry that redirects to a WooCommerce screen.
     *
     * Uses a UNIQUE menu slug (never the WC ?page= value). WordPress auto-adds
     * a duplicate first submenu under any top-level during menu finalization;
     * if our slug matched the WC page, that duplicate would make WP resolve the
     * WC URL to THIS menu and render the redirect callback forever, instead of
     * WooCommerce's real callback. A unique slug keeps the WC URL resolving to
     * WooCommerce; the redirect lands the user there.
     *
     * @param string $menuSlug Unique menu slug (e.g. 'wicket-orders').
     * @param string $wcTarget The WC ?page= value to redirect to.
     */
    private function add_wc_top_level(string $title, string $capability, string $menuSlug, string $wcTarget, string $icon, int $position): void
    {
        $this->wcRedirects[$menuSlug] = $wcTarget;

        add_menu_page(
            $title,
            $title,
            $capability,
            $menuSlug,
            [$this, 'redirect_to_wc_screen'],
            $icon,
            $position
        );
    }

    /**
     * Redirect a promoted WooCommerce top-level entry to its real screen.
     */
    public function redirect_to_wc_screen(): void
    {
        $page = sanitize_text_field(wp_unslash($_GET['page'] ?? ''));
        $target = $this->wcRedirects[$page] ?? '';

        if ($target !== '') {
            wp_safe_redirect(admin_url('admin.php?page=' . $target));
            exit;
        }
    }

    /**
     * Promote the WooCommerce Subscriptions list to a top-level menu.
     *
     * Runs at admin_menu PHP_INT_MAX because WooCommerce Subscriptions
     * registers its submenu after priority 99999. Orders and Customers do not
     * need this: they are added unconditionally whenever WooCommerce is active.
     */
    public function promote_wc_subscriptions(): void
    {
        global $submenu;

        if (!post_type_exists('shop_order')) {
            return;
        }

        foreach (($submenu['woocommerce'] ?? []) as $sub) {
            if (($sub[2] ?? '') === 'wc-orders--shop_subscription') {
                $this->add_wc_top_level(
                    __('Subscriptions', 'wicket-wp-admin-hub'),
                    'manage_woocommerce',
                    'wicket-subscriptions',
                    'wc-orders--shop_subscription',
                    'dashicons-products',
                    5
                );
                return;
            }
        }
    }

    /**
     * Register the Advanced landing page.
     *
     * The Advanced menu is a single sidebar item that opens an index page of
     * every menu hidden elsewhere: site settings, dev tools, and the orphaned
     * plugin-settings submenus. No flyout. Hovering reveals nothing; clicking
     * opens the page.
     *
     * The original menus are NOT removed here; they are hidden in admin.css so
     * their pages stay resolvable. The catalog on the landing page is filtered
     * by what actually exists, so inactive plugins produce no dead links.
     *
     * Self-gates by capability: requires manage_options, so users who never had
     * the noise menus see no Advanced item at all.
     */
    public function regroup_admin_menus(): void
    {
        add_menu_page(
            __('Advanced', 'wicket-wp-admin-hub'),
            __('Advanced', 'wicket-wp-admin-hub'),
            'manage_options',
            'wicket-advanced',
            [$this, 'render_advanced_page'],
            'dashicons-admin-generic',
            80
        );

        // WordPress auto-creates a duplicate first submenu for every top-level
        // menu, which would render a one-item flyout. Drop it so Advanced is a
        // clean single item.
        remove_submenu_page('wicket-advanced', 'wicket-advanced');
    }

    /**
     * The catalog of hidden menus surfaced on the Advanced landing page,
     * grouped by owning plugin/section in display order.
     *
     * Each item renders only when its target menu exists, so inactive plugins
     * produce no dead links. URLs are explicit admin paths (the same proven
     * style used elsewhere in this plugin) to avoid the file-vs-plugin-page
     * resolution traps of menu_page_url().
     *
     * @return list<array{owner:string,label:string,desc:string,url:string,check:array}>
     */
    private function advanced_catalog(): array
    {
        return [
            // --- WordPress core ---
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Settings', 'wicket-wp-admin-hub'), 'desc' => __('General, reading, writing, permalinks.', 'wicket-wp-admin-hub'), 'url' => 'options-general.php', 'check' => ['kind' => 'top', 'slug' => 'options-general.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Tools', 'wicket-wp-admin-hub'), 'desc' => __('Import, export, and site tools.', 'wicket-wp-admin-hub'), 'url' => 'tools.php', 'check' => ['kind' => 'top', 'slug' => 'tools.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Plugins', 'wicket-wp-admin-hub'), 'desc' => __('Install, activate, and update plugins.', 'wicket-wp-admin-hub'), 'url' => 'plugins.php', 'check' => ['kind' => 'top', 'slug' => 'plugins.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Users', 'wicket-wp-admin-hub'), 'desc' => __('Manage user accounts.', 'wicket-wp-admin-hub'), 'url' => 'users.php', 'check' => ['kind' => 'top', 'slug' => 'users.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Comments', 'wicket-wp-admin-hub'), 'desc' => __('Moderate comments and trackbacks.', 'wicket-wp-admin-hub'), 'url' => 'edit-comments.php', 'check' => ['kind' => 'top', 'slug' => 'edit-comments.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Appearance', 'wicket-wp-admin-hub'), 'desc' => __('Themes and global design.', 'wicket-wp-admin-hub'), 'url' => 'themes.php', 'check' => ['kind' => 'sub', 'parent' => 'themes.php', 'slug' => 'themes.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Customize', 'wicket-wp-admin-hub'), 'desc' => __('Theme customizer.', 'wicket-wp-admin-hub'), 'url' => 'customize.php', 'check' => ['kind' => 'token', 'token' => 'customize.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Widgets', 'wicket-wp-admin-hub'), 'desc' => __('Widget areas and blocks.', 'wicket-wp-admin-hub'), 'url' => 'widgets.php', 'check' => ['kind' => 'sub', 'parent' => 'themes.php', 'slug' => 'widgets.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Fonts', 'wicket-wp-admin-hub'), 'desc' => __('Font library.', 'wicket-wp-admin-hub'), 'url' => 'font-library.php', 'check' => ['kind' => 'sub', 'parent' => 'themes.php', 'slug' => 'font-library.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Menus', 'wicket-wp-admin-hub'), 'desc' => __('Navigation menus.', 'wicket-wp-admin-hub'), 'url' => 'nav-menus.php', 'check' => ['kind' => 'sub', 'parent' => 'themes.php', 'slug' => 'nav-menus.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Updates', 'wicket-wp-admin-hub'), 'desc' => __('WordPress, plugin, and theme updates.', 'wicket-wp-admin-hub'), 'url' => 'update-core.php', 'check' => ['kind' => 'token', 'token' => 'update-core.php']],
            ['owner' => __('WordPress', 'wicket-wp-admin-hub'), 'label' => __('Licenses', 'wicket-wp-admin-hub'), 'desc' => __('Software licenses for extensions.', 'wicket-wp-admin-hub'), 'url' => 'index.php?page=smyles-licenses', 'check' => ['kind' => 'token', 'token' => 'smyles-licenses']],

            // --- Wicket ---
            ['owner' => __('Wicket', 'wicket-wp-admin-hub'), 'label' => __('Wicket Settings', 'wicket-wp-admin-hub'), 'desc' => __('MDP connection and options.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=wicket-settings', 'check' => ['kind' => 'top', 'slug' => 'wicket-settings']],

            // --- WooCommerce ---
            ['owner' => __('WooCommerce', 'wicket-wp-admin-hub'), 'label' => __('WooCommerce Home', 'wicket-wp-admin-hub'), 'desc' => __('Store dashboard.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=wc-admin', 'check' => ['kind' => 'top', 'slug' => 'woocommerce']],
            ['owner' => __('WooCommerce', 'wicket-wp-admin-hub'), 'label' => __('Payments', 'wicket-wp-admin-hub'), 'desc' => __('Payment gateways and checkout.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=wc-settings&tab=checkout&from=PAYMENTS_MENU_ITEM', 'check' => ['kind' => 'top-needle', 'needle' => 'PAYMENTS_MENU_ITEM']],

            // --- ACF ---
            ['owner' => __('Advanced Custom Fields', 'wicket-wp-admin-hub'), 'label' => __('Field Groups', 'wicket-wp-admin-hub'), 'desc' => __('Custom field groups.', 'wicket-wp-admin-hub'), 'url' => 'edit.php?post_type=acf-field-group', 'check' => ['kind' => 'top', 'slug' => 'edit.php?post_type=acf-field-group']],
            ['owner' => __('Advanced Custom Fields', 'wicket-wp-admin-hub'), 'label' => __('Options', 'wicket-wp-admin-hub'), 'desc' => __('Global options page.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=acf-options-global', 'check' => ['kind' => 'top', 'slug' => 'acf-options-global']],

            // --- WPML ---
            ['owner' => __('WPML', 'wicket-wp-admin-hub'), 'label' => __('Languages', 'wicket-wp-admin-hub'), 'desc' => __('Multilingual content settings.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=sitepress-multilingual-cms/menu/languages.php', 'check' => ['kind' => 'top', 'slug' => 'sitepress-multilingual-cms/menu/languages.php']],

            // --- Code Snippets ---
            ['owner' => __('Code Snippets', 'wicket-wp-admin-hub'), 'label' => __('Code Snippets', 'wicket-wp-admin-hub'), 'desc' => __('Header/footer code snippets.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=hfcm-list', 'check' => ['kind' => 'top', 'slug' => 'hfcm-list']],

            // --- Private Content (WPPCP) ---
            ['owner' => __('Private Content', 'wicket-wp-admin-hub'), 'label' => __('Private Content', 'wicket-wp-admin-hub'), 'desc' => __('Content protection and permissions.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=wppcp-settings', 'check' => ['kind' => 'top', 'slug' => 'wppcp-settings']],
            ['owner' => __('Private Content', 'wicket-wp-admin-hub'), 'label' => __('Product Tabs', 'wicket-wp-admin-hub'), 'desc' => __('WooCommerce product tab rules.', 'wicket-wp-admin-hub'), 'url' => 'edit.php?post_type=wppcp_fproduct_tabs', 'check' => ['kind' => 'top', 'slug' => 'edit.php?post_type=wppcp_fproduct_tabs']],

            // --- Developer tools ---
            ['owner' => __('Wicket Hub', 'wicket-wp-admin-hub'), 'label' => __('Wicket Hub', 'wicket-wp-admin-hub'), 'desc' => __('Admin theme and tweaks.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=adminify', 'check' => ['kind' => 'top', 'slug' => 'adminify']],
            ['owner' => __('Role Based Pricing', 'wicket-wp-admin-hub'), 'label' => __('Role Based Pricing', 'wicket-wp-admin-hub'), 'desc' => __('Customer group pricing rules.', 'wicket-wp-admin-hub'), 'url' => 'edit.php?post_type=csp_rules', 'check' => ['kind' => 'top', 'slug' => 'edit.php?post_type=csp_rules']],
            ['owner' => __('AutomateWoo', 'wicket-wp-admin-hub'), 'label' => __('AutomateWoo', 'wicket-wp-admin-hub'), 'desc' => __('Workflows and automations.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=automatewoo-dashboard', 'check' => ['kind' => 'top', 'slug' => 'automatewoo']],

            // --- Events Calendar ---
            ['owner' => __('Events Calendar', 'wicket-wp-admin-hub'), 'label' => __('Settings', 'wicket-wp-admin-hub'), 'desc' => __('Calendar display and options.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tec-events-settings', 'check' => ['kind' => 'token', 'token' => 'tec-events-settings']],
            ['owner' => __('Events Calendar', 'wicket-wp-admin-hub'), 'label' => __('Help Hub', 'wicket-wp-admin-hub'), 'desc' => __('Guides and documentation.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tec-events-help-hub', 'check' => ['kind' => 'token', 'token' => 'tec-events-help-hub']],
            ['owner' => __('Events Calendar', 'wicket-wp-admin-hub'), 'label' => __('Troubleshooting', 'wicket-wp-admin-hub'), 'desc' => __('Diagnostics and fixes.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tec-troubleshooting', 'check' => ['kind' => 'token', 'token' => 'tec-troubleshooting']],
            ['owner' => __('Events Calendar', 'wicket-wp-admin-hub'), 'label' => __('First-Time Setup', 'wicket-wp-admin-hub'), 'desc' => __('Onboarding wizard.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=first-time-setup', 'check' => ['kind' => 'token', 'token' => 'first-time-setup']],
            ['owner' => __('Events Calendar', 'wicket-wp-admin-hub'), 'label' => __('Add-ons', 'wicket-wp-admin-hub'), 'desc' => __('Events add-on store.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tribe-app-shop', 'check' => ['kind' => 'token', 'token' => 'tribe-app-shop']],

            // --- Event Tickets ---
            ['owner' => __('Event Tickets', 'wicket-wp-admin-hub'), 'label' => __('Settings', 'wicket-wp-admin-hub'), 'desc' => __('Ticketing options.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tec-tickets-settings', 'check' => ['kind' => 'token', 'token' => 'tec-tickets-settings']],
            ['owner' => __('Event Tickets', 'wicket-wp-admin-hub'), 'label' => __('Help Hub', 'wicket-wp-admin-hub'), 'desc' => __('Ticket guides.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tec-tickets-help-hub', 'check' => ['kind' => 'token', 'token' => 'tec-tickets-help-hub']],
            ['owner' => __('Event Tickets', 'wicket-wp-admin-hub'), 'label' => __('Troubleshooting', 'wicket-wp-admin-hub'), 'desc' => __('Ticket diagnostics.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tec-tickets-troubleshooting', 'check' => ['kind' => 'token', 'token' => 'tec-tickets-troubleshooting']],
            ['owner' => __('Event Tickets', 'wicket-wp-admin-hub'), 'label' => __('Setup', 'wicket-wp-admin-hub'), 'desc' => __('Ticket onboarding.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=tickets-setup', 'check' => ['kind' => 'token', 'token' => 'tickets-setup']],

            // --- WP Job Manager ---
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Settings', 'wicket-wp-admin-hub'), 'desc' => __('Job listing options.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=job-manager-settings', 'check' => ['kind' => 'token', 'token' => 'job-manager-settings']],
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Field Editor', 'wicket-wp-admin-hub'), 'desc' => __('Customize resume and job fields.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=field-editor-settings', 'check' => ['kind' => 'token', 'token' => 'field-editor-settings']],
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Job Fields', 'wicket-wp-admin-hub'), 'desc' => __('Job submission form fields.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=edit_job_fields', 'check' => ['kind' => 'token', 'token' => 'edit_job_fields']],
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Company Fields', 'wicket-wp-admin-hub'), 'desc' => __('Company information fields.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=edit_company_fields', 'check' => ['kind' => 'token', 'token' => 'edit_company_fields']],
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Applications', 'wicket-wp-admin-hub'), 'desc' => __('Application flow landing.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=job-manager-landing-application', 'check' => ['kind' => 'token', 'token' => 'job-manager-landing-application']],
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Resumes', 'wicket-wp-admin-hub'), 'desc' => __('Resume add-on landing.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=job-manager-landing-resumes', 'check' => ['kind' => 'token', 'token' => 'job-manager-landing-resumes']],
            ['owner' => __('WP Job Manager', 'wicket-wp-admin-hub'), 'label' => __('Add-ons', 'wicket-wp-admin-hub'), 'desc' => __('Job Manager marketplace.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=job-manager-marketplace', 'check' => ['kind' => 'token', 'token' => 'job-manager-marketplace']],

            // --- GiveWP ---
            ['owner' => __('GiveWP', 'wicket-wp-admin-hub'), 'label' => __('Settings', 'wicket-wp-admin-hub'), 'desc' => __('Donation options.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=give-settings', 'check' => ['kind' => 'token', 'token' => 'give-settings']],
            ['owner' => __('GiveWP', 'wicket-wp-admin-hub'), 'label' => __('Tools', 'wicket-wp-admin-hub'), 'desc' => __('Imports, exports, and logs.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=give-tools', 'check' => ['kind' => 'token', 'token' => 'give-tools']],
            ['owner' => __('GiveWP', 'wicket-wp-admin-hub'), 'label' => __('Add-ons', 'wicket-wp-admin-hub'), 'desc' => __('GiveWP extensions.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=give-add-ons', 'check' => ['kind' => 'token', 'token' => 'give-add-ons']],
            ['owner' => __('GiveWP', 'wicket-wp-admin-hub'), 'label' => __('Setup', 'wicket-wp-admin-hub'), 'desc' => __('Onboarding wizard.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=give-setup', 'check' => ['kind' => 'token', 'token' => 'give-setup']],

            // --- Gravity Forms ---
            ['owner' => __('Gravity Forms', 'wicket-wp-admin-hub'), 'label' => __('Settings', 'wicket-wp-admin-hub'), 'desc' => __('Form and add-on settings.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=gf_settings', 'check' => ['kind' => 'token', 'token' => 'gf_settings']],
            ['owner' => __('Gravity Forms', 'wicket-wp-admin-hub'), 'label' => __('Import / Export', 'wicket-wp-admin-hub'), 'desc' => __('Move forms and entries.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=gf_export', 'check' => ['kind' => 'token', 'token' => 'gf_export']],
            ['owner' => __('Gravity Forms', 'wicket-wp-admin-hub'), 'label' => __('Add-ons', 'wicket-wp-admin-hub'), 'desc' => __('Installed add-ons.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=gf_addons', 'check' => ['kind' => 'token', 'token' => 'gf_addons']],
            ['owner' => __('Gravity Forms', 'wicket-wp-admin-hub'), 'label' => __('System Status', 'wicket-wp-admin-hub'), 'desc' => __('Environment and health.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=gf_system_status', 'check' => ['kind' => 'token', 'token' => 'gf_system_status']],
            ['owner' => __('Gravity Forms', 'wicket-wp-admin-hub'), 'label' => __('Help', 'wicket-wp-admin-hub'), 'desc' => __('Docs and support.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=gf_help', 'check' => ['kind' => 'token', 'token' => 'gf_help']],

            // --- User Role Editor ---
            ['owner' => __('User Role Editor', 'wicket-wp-admin-hub'), 'label' => __('User Role Editor', 'wicket-wp-admin-hub'), 'desc' => __('Edit roles and capabilities.', 'wicket-wp-admin-hub'), 'url' => 'users.php?page=users-user-role-editor.php', 'check' => ['kind' => 'token', 'token' => 'users-user-role-editor.php']],

            // --- WooCommerce extensions ---
            ['owner' => __('WooCommerce extensions', 'wicket-wp-admin-hub'), 'label' => __('Paid Listings Packages', 'wicket-wp-admin-hub'), 'desc' => __('Listings package management.', 'wicket-wp-admin-hub'), 'url' => 'admin.php?page=wc_paid_listings_packages', 'check' => ['kind' => 'token', 'token' => 'wc_paid_listings_packages']],
        ];
    }

    /**
     * Does a catalog item's target menu exist (and so should its card show)?
     */
    private function catalog_item_exists(array $check): bool
    {
        $kind = (string)($check['kind'] ?? '');

        return match ($kind) {
            'top' => $this->top_level_menu_exists((string)($check['slug'] ?? '')),
            'top-needle' => $this->top_level_menu_contains((string)($check['needle'] ?? '')),
            'sub' => $this->submenu_exists((string)($check['parent'] ?? ''), (string)($check['slug'] ?? '')),
            'token' => $this->submenu_token_exists((string)($check['token'] ?? '')),
            default => false,
        };
    }

    /**
     * Render the Advanced landing page: a searchable grid of every menu hidden
     * elsewhere, grouped by owning plugin/section.
     */
    public function render_advanced_page(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        // Group by owner, preserving catalog order. Skip items whose menu is
        // absent (inactive plugin) so no dead links are rendered.
        $sections = [];
        foreach ($this->advanced_catalog() as $item) {
            if (!$this->catalog_item_exists($item['check'])) {
                continue;
            }
            $sections[$item['owner']][] = $item;
        }
        ?>
        <div class="wrap wicket-advanced-index">
            <h1><?php echo esc_html__('Advanced', 'wicket-wp-admin-hub'); ?></h1>
            <p class="wicket-advanced-index__intro">
                <?php esc_html_e('Every configuration and developer screen, grouped by the tool that owns it. Use search to jump.', 'wicket-wp-admin-hub'); ?>
            </p>

            <input
                type="search"
                id="wicket-advanced-index-search"
                class="wicket-advanced-index__search"
                placeholder="<?php esc_attr_e('Search menus...', 'wicket-wp-admin-hub'); ?>"
                autocomplete="off"
            >

            <?php if ($sections === []) : ?>
                <p class="wicket-advanced-index__empty"><?php esc_html_e('No advanced menus are available for this site.', 'wicket-wp-admin-hub'); ?></p>
            <?php else : ?>
                <div class="wicket-advanced-index__sections" id="wicket-advanced-index-sections">
                    <?php foreach ($sections as $owner => $items) : ?>
                        <section class="wicket-advanced-index__section" data-owner="<?php echo esc_attr((string)$owner); ?>">
                            <h2 class="wicket-advanced-index__section-title">
                                <?php echo esc_html((string)$owner); ?>
                                <span class="wicket-advanced-index__count"><?php echo (int)count($items); ?></span>
                            </h2>
                            <div class="wicket-advanced-index__grid">
                                <?php foreach ($items as $item) : ?>
                                    <a
                                        class="wicket-advanced-index__card"
                                        href="<?php echo esc_url(admin_url($item['url'])); ?>"
                                        data-search="<?php echo esc_attr(mb_strtolower($item['label'] . ' ' . $item['desc'] . ' ' . $item['owner'])); ?>"
                                    >
                                        <span class="wicket-advanced-index__card-label"><?php echo esc_html($item['label']); ?></span>
                                        <span class="wicket-advanced-index__card-desc"><?php echo esc_html($item['desc']); ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endforeach; ?>
                </div>
                <p class="wicket-advanced-index__empty" id="wicket-advanced-index-empty" hidden><?php esc_html_e('No matching menus.', 'wicket-wp-admin-hub'); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Does a top-level menu with this slug exist?
     */
    private function top_level_menu_exists(string $slug): bool
    {
        global $menu;

        if (empty($menu) || $slug === '') {
            return false;
        }

        foreach ($menu as $item) {
            if (($item[2] ?? '') === $slug) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does any top-level menu slug contain the given needle?
     * For build-dependent slugs (e.g. WooCommerce Payments).
     */
    private function top_level_menu_contains(string $needle): bool
    {
        global $menu;

        if (empty($menu) || $needle === '') {
            return false;
        }

        foreach ($menu as $item) {
            $slug = (string)($item[2] ?? '');
            if ($slug !== '' && str_contains($slug, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does a submenu item exist under the given parent?
     */
    private function submenu_exists(string $parent, string $slug): bool
    {
        global $submenu;

        foreach (($submenu[$parent] ?? []) as $item) {
            if (($item[2] ?? '') === $slug) {
                return true;
            }
        }

        return false;
    }

    /**
     * Does any submenu slug (under any parent) contain the given token?
     * For plugin settings pages whose registered parent varies by version.
     */
    private function submenu_token_exists(string $token): bool
    {
        global $submenu;

        if ($token === '') {
            return false;
        }

        foreach (($submenu ?? []) as $items) {
            foreach ($items as $sub) {
                $slug = (string)($sub[2] ?? '');
                if ($slug !== '' && str_contains($slug, $token)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Enforce a logical, customer-focused order for the sidebar menu items.
     */
    public function set_menu_order(array $menu_order): array
    {
        return [
            'index.php', // Dashboard
            'separator1', // First separator
            'wicket-orders', // Orders (WooCommerce)
            'wicket-subscriptions', // Subscriptions
            'wicket_member_wp', // Memberships
            'wicket-customers', // Customers (WooCommerce Analytics)
            'edit.php?post_type=my-account', // Account Centre
            'edit.php?post_type=wppcp_group', // Groups CPT
            'edit.php?post_type=tribe_events', // Events CPT
            'tec-tickets', // Tickets menu page
            'edit.php?post_type=tribe_wooticket', // Tickets CPT
            'edit.php?post_type=job_listing', // Jobs CPT
            'edit.php?post_type=give_forms', // Donations CPT
            'edit.php?post_type=page', // Pages
            'edit.php?post_type=news', // News CPT
            'edit.php?post_type=resources', // Resources CPT
            'edit.php?post_type=blog', // Blogs CPT (named 'blog')
            'edit.php', // Posts
            'upload.php', // Media
            'gf_edit_forms', // Forms (Gravity Forms)
            'edit.php?post_type=product', // Products CPT
            'admin.php?page=wc-settings&tab=checkout&from=PAYMENTS_MENU_ITEM', // WooCommerce Payments
            'edit.php?post_type=shop_coupon', // Coupons CPT
            'wc-admin', // Ecommerce Analytics / wc-admin
            'wc-admin&path=/analytics/overview', // WooCommerce Analytics Overview
            'marketing', // WooCommerce Marketing
            'woocommerce-marketing', // WooCommerce Marketing alternative
            'separator-last', // Separator before configuration umbrellas
            'wicket-advanced', // Advanced landing page (all hidden config/dev menus)
        ];
    }

    /**
     * Set AutomateWoo dashboard widgets to be hidden by default.
     *
     * @param mixed $value Current user options value.
     * @return array Array of hidden widget slugs.
     */
    public function default_hide_automatewoo_widgets(mixed $value): array
    {
        if (empty($value) || !is_array($value)) {
            return [
                'analytics-workflows-run',
                'chart-workflows-run',
                'analytics-conversions',
                'chart-conversions',
                'analytics-email',
                'chart-email',
                'key-figures',
                'workflows',
                'logs',
                'queue'
            ];
        }
        return $value;
    }

    /**
     * Display the admin bar in the front end only for administrators and editors.
     *
     * @param bool $show Current show status.
     * @return bool Filtered show status.
     */
    public function control_frontend_admin_bar(bool $show): bool
    {
        if (is_admin()) {
            return $show;
        }

        if (!is_user_logged_in()) {
            return false;
        }

        $user = wp_get_current_user();
        $allowed_roles = ['administrator', 'editor'];

        if (array_intersect($allowed_roles, $user->roles)) {
            return $show;
        }

        return false;
    }
}
