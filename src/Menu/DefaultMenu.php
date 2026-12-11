<?php

declare(strict_types=1);

namespace WicketAdminHub\Menu;

// No direct access
defined('ABSPATH') || exit;

/**
 * The Wicket default menu (stories 1.1, 1.7, 1.9): what a site gets when no
 * menu is saved. See docs/plans/menus-tab.md, "Wicket default menu".
 *
 * - Keys are the registered slugs, checked on the local stack with every
 *   plugin active (HM-05). A sub-item key is `parent|slug` with its original
 *   parent. A top-level item shown as a sub-item (News under Posts) keeps its
 *   top-level key. Keys hold `&`, not `&amp;` (M0 finding 8), and use the
 *   canonical slug where WooCommerce has two (MenuKeys).
 * - Roles: the prototype's five role keys, stored as `hidden_for`. Every
 *   other role sees every default item; capabilities still apply. On a site
 *   without the five roles, the default hides nothing by role.
 * - `label: null` keeps the plugin's own name. Labels are translated, so call
 *   get() after `init`.
 * - `known` holds every registered key the default places, so the first run
 *   on an existing site sends everything else to New pages (decided
 *   2026-11-25). Hub item keys are not registered, so they are not in it.
 * - Items of inactive plugins stay in the default. The renderer skips them.
 */
final class DefaultMenu
{
    /** Prototype role keys (OP, SM, CE, CM, SA), in this order in `hidden_for`. */
    public const ROLE_ORDERS = 'wicket_orders';
    public const ROLE_STORE = 'wicket_store';
    public const ROLE_CONTENT = 'wicket_content';
    public const ROLE_CONTENT_MANAGER = 'wicket_content_manager';
    public const ROLE_SITE_ADMIN = 'wicket_site_admin';

    /** @var list<string> */
    public const PROTOTYPE_ROLES = [
        self::ROLE_ORDERS,
        self::ROLE_STORE,
        self::ROLE_CONTENT,
        self::ROLE_CONTENT_MANAGER,
        self::ROLE_SITE_ADMIN,
    ];

    /** Hub item keys. */
    public const HUB_PRODUCT_SETUP = 'wicket-hub-item-product-setup';
    public const HUB_MEMBERSHIP_SETUP = 'wicket-hub-item-membership-setup';
    public const HUB_SITE_SETTINGS = 'wicket-hub-item-site-settings';

    /** Items on the Advanced page by default: Plugins, Tools, Comments, ACF, HFCM, User Role Editor. */
    public const ADVANCED = [
        'plugins.php',
        'tools.php',
        'edit-comments.php',
        'edit.php?post_type=acf-field-group',
        'hfcm-list',
        'users.php|users-user-role-editor.php',
    ];

    /**
     * @return array{version: int, groups: list<array<string, mixed>>, advanced: list<string>, known: list<string>}
     */
    public static function get(): array
    {
        $groups = self::groups();

        return [
            'version' => MenuConfig::VERSION,
            'groups' => $groups,
            'advanced' => self::ADVANCED,
            'known' => self::known($groups),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function groups(): array
    {
        $op = self::ROLE_ORDERS;
        $sm = self::ROLE_STORE;
        $ce = self::ROLE_CONTENT;
        $cm = self::ROLE_CONTENT_MANAGER;
        $sa = self::ROLE_SITE_ADMIN;

        $orders = [$op, $sa];
        $memberships = [$op, $sa];
        $users = [$op, $ce, $cm, $sa];
        $products = [$op, $sa];
        $productSetup = [$sm, $sa];
        $events = [$op, $sm, $sa];
        $accountCentre = [$sm, $ce, $cm, $sa];
        $content = [$ce, $cm, $sa];
        $siteAdmin = [$sa];

        return [
            self::group('dashboard', '', false, [
                self::item('index.php', null, self::PROTOTYPE_ROLES),
            ]),
            self::group('members-orders', __('Members & orders', 'wicket-wp-admin-hub'), true, [
                self::item('woocommerce', __('Order Management', 'wicket-wp-admin-hub'), $orders, [
                    self::child('woocommerce|wc-orders', null, $orders),
                    self::child('woocommerce|wc-orders--shop_subscription', null, $orders),
                    self::child('woocommerce|wc-admin&path=/customers', null, $orders),
                    self::child('woocommerce-marketing|edit.php?post_type=shop_coupon', null, $orders),
                ]),
                self::item('wicket_member_wp', __('Memberships', 'wicket-wp-admin-hub'), $memberships, [
                    self::child('wicket_member_wp|individual_member_list', null, $memberships),
                    self::child('wicket_member_wp|org_member_list', null, $memberships),
                ]),
                self::item('users.php', null, $users, [
                    self::child('users.php|users.php', null, $users),
                    self::child('users.php|profile.php', __('My profile', 'wicket-wp-admin-hub'), $users),
                ]),
            ]),
            self::group('store', __('Store', 'wicket-wp-admin-hub'), true, [
                self::item('edit.php?post_type=product', null, $products, [
                    self::child('edit.php?post_type=product|edit.php?post_type=product', null, $products),
                ]),
                self::hubItem(self::HUB_PRODUCT_SETUP, __('Product set-up', 'wicket-wp-admin-hub'), $productSetup, [
                    self::child('edit.php?post_type=product|edit-tags.php?taxonomy=product_brand&post_type=product', null, $productSetup),
                    self::child('edit.php?post_type=product|edit-tags.php?taxonomy=product_cat&post_type=product', null, $productSetup),
                    self::child('edit.php?post_type=product|edit-tags.php?taxonomy=product_tag&post_type=product', null, $productSetup),
                    self::child('edit.php?post_type=product|product_attributes', null, $productSetup),
                    self::child('edit.php?post_type=csp_rules', __('Role Based Pricing', 'wicket-wp-admin-hub'), $productSetup),
                ]),
                self::item('automatewoo', __('Ecommerce Automations', 'wicket-wp-admin-hub'), $productSetup),
                self::item('wc-admin&path=/analytics/overview', __('Ecommerce Analytics', 'wicket-wp-admin-hub'), $orders),
            ]),
            self::group('events-forms-jobs', __('Events, forms & jobs', 'wicket-wp-admin-hub'), true, [
                self::item('gf_edit_forms', null, $events, [
                    self::child('gf_edit_forms|gf_edit_forms', null, $events),
                    self::child('gf_edit_forms|gf_entries', null, $events),
                ]),
                self::item('edit.php?post_type=tribe_events', null, $events, [
                    self::child('edit.php?post_type=tribe_events|edit.php?post_type=tribe_events', null, $events),
                    self::child('edit.php?post_type=tribe_events|edit.php?post_type=tribe_venue', null, $events),
                    self::child('edit.php?post_type=tribe_events|edit.php?post_type=tribe_organizer', null, $events),
                ]),
                self::item('tec-tickets', null, $events, [
                    self::child('tec-tickets|tec-tickets-admin-tickets', null, $events),
                    self::child('tec-tickets|edit.php?post_type=ticket-meta-fieldset', null, $events),
                ]),
                self::item('edit.php?post_type=job_listing', __('Jobs', 'wicket-wp-admin-hub'), $events, [
                    self::child('edit.php?post_type=job_listing|edit.php?post_type=job_listing', __('Job listings', 'wicket-wp-admin-hub'), $events),
                    self::child('edit.php?post_type=job_listing|edit.php?post_type=job_alert', null, $events),
                ]),
                self::item('edit.php?post_type=give_forms', __('Donations', 'wicket-wp-admin-hub'), $events, [
                    self::child('edit.php?post_type=give_forms|give-campaigns', null, $events),
                    self::child('edit.php?post_type=give_forms|give-payment-history', null, $events),
                    self::child('edit.php?post_type=give_forms|give-donors', null, $events),
                    self::child('edit.php?post_type=give_forms|give-reports', null, $events),
                ]),
            ]),
            self::group('content', __('Content', 'wicket-wp-admin-hub'), true, [
                self::item('edit.php?post_type=my-account', null, $accountCentre),
                self::item('edit.php?post_type=page', null, $content, [
                    self::child('edit.php?post_type=page|edit.php?post_type=page', null, $content),
                    self::child('edit.php?post_type=page|post-new.php?post_type=page', null, $content),
                ]),
                self::item('edit.php', null, $content, [
                    self::child('edit.php|edit.php', __('Posts', 'wicket-wp-admin-hub'), $content),
                    self::child('edit.php?post_type=news', null, $content),
                    self::child('edit.php?post_type=resources', null, $content),
                    self::child('edit.php?post_type=blog', __('Blog', 'wicket-wp-admin-hub'), $content),
                ]),
                self::item('upload.php', null, $content),
            ]),
            self::group('configuration', __('Configuration', 'wicket-wp-admin-hub'), true, [
                self::hubItem(self::HUB_MEMBERSHIP_SETUP, __('Membership setup', 'wicket-wp-admin-hub'), $siteAdmin, [
                    self::child('wicket_member_wp|edit.php?post_type=wicket_mship_config', __('Configs', 'wicket-wp-admin-hub'), $siteAdmin),
                    self::child('wicket_member_wp|edit.php?post_type=wicket_mship_tier', __('Tiers', 'wicket-wp-admin-hub'), $siteAdmin),
                ]),
                self::hubItem(self::HUB_SITE_SETTINGS, __('Site settings', 'wicket-wp-admin-hub'), $siteAdmin, [
                    self::child('woocommerce|wc-settings', __('WooCommerce settings', 'wicket-wp-admin-hub'), $siteAdmin),
                    self::child('wicket-settings|wicket-settings', __('Wicket settings', 'wicket-wp-admin-hub'), $siteAdmin),
                    self::child('wicket-settings|wicket-admin-hub-settings', __('Wicket Hub', 'wicket-wp-admin-hub'), $siteAdmin),
                    self::child('themes.php', null, $siteAdmin),
                    self::child('acf-options-global', null, $siteAdmin),
                    self::child('options-general.php', __('WordPress settings', 'wicket-wp-admin-hub'), $siteAdmin),
                ]),
            ]),
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array<string, mixed>
     */
    private static function group(string $id, string $heading, bool $showHeading, array $items): array
    {
        return [
            'id' => $id,
            'heading' => $heading,
            'show_heading' => $showHeading,
            'items' => $items,
        ];
    }

    /**
     * A registered top-level item.
     *
     * @param list<string> $visibleTo Prototype roles that see it.
     * @param list<array<string, mixed>> $children
     * @return array<string, mixed>
     */
    private static function item(string $key, ?string $label, array $visibleTo, array $children = []): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'hub' => false,
            'icon' => null,
            'hidden_for' => self::hiddenFor($visibleTo),
            'children' => $children,
        ];
    }

    /**
     * A Hub item: a display-only parent that groups the sub-items under it.
     *
     * @param list<string> $visibleTo
     * @param list<array<string, mixed>> $children
     * @return array<string, mixed>
     */
    private static function hubItem(string $key, string $label, array $visibleTo, array $children): array
    {
        $item = self::item($key, $label, $visibleTo, $children);
        $item['hub'] = true;

        return $item;
    }

    /**
     * @param list<string> $visibleTo
     * @return array<string, mixed>
     */
    private static function child(string $key, ?string $label, array $visibleTo): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'hidden_for' => self::hiddenFor($visibleTo),
        ];
    }

    /**
     * The prototype roles not in $visibleTo, in PROTOTYPE_ROLES order.
     *
     * @param list<string> $visibleTo
     * @return list<string>
     */
    private static function hiddenFor(array $visibleTo): array
    {
        return array_values(array_diff(self::PROTOTYPE_ROLES, $visibleTo));
    }

    /**
     * Every registered key the default places: items, sub-items and Advanced.
     *
     * @param list<array<string, mixed>> $groups
     * @return list<string>
     */
    private static function known(array $groups): array
    {
        $keys = [];

        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if (! $item['hub']) {
                    $keys[] = $item['key'];
                }

                foreach ($item['children'] as $child) {
                    $keys[] = $child['key'];
                }
            }
        }

        return array_values(array_unique(array_merge($keys, self::ADVANCED)));
    }
}
