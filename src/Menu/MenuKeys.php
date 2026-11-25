<?php

declare(strict_types=1);

namespace WicketAdminHub\Menu;

// No direct access
defined('ABSPATH') || exit;

/**
 * One key per screen, whatever slug the plugin registered it under.
 *
 * Some screens register under a different slug depending on site settings.
 * The menu stores one key for each, so a saved menu keeps working when the
 * setting changes. The snapshot (HM-06) and the request map (HM-11) pass every
 * registered key through canonical() before they compare it with the menu.
 *
 * Checked on the local stack (WooCommerce 10.9.4, WordPress 6.9.4):
 *
 * - Orders: HPOS registers `woocommerce|wc-orders`; legacy post storage
 *   registers `woocommerce|edit.php?post_type=shop_order`.
 * - Subscriptions: HPOS `woocommerce|wc-orders--shop_subscription`; legacy
 *   `woocommerce|edit.php?post_type=shop_subscription`.
 * - Coupons: with WooCommerce's Marketing feature on, Coupons sits under
 *   `woocommerce-marketing`; with it off, under `woocommerce`.
 *
 * The HPOS and Marketing slugs are the canonical ones: they are WooCommerce's
 * defaults on a new site.
 */
final class MenuKeys
{
    /** Registered key => the key the menu stores. */
    public const ALIASES = [
        'woocommerce|edit.php?post_type=shop_order' => 'woocommerce|wc-orders',
        'woocommerce|edit.php?post_type=shop_subscription' => 'woocommerce|wc-orders--shop_subscription',
        'woocommerce|edit.php?post_type=shop_coupon' => 'woocommerce-marketing|edit.php?post_type=shop_coupon',
    ];

    /**
     * The key the menu stores for a registered item or sub-item key.
     *
     * @param string $key Top-level slug, or `parent|slug` for a sub-item.
     * @return string
     */
    public static function canonical(string $key): string
    {
        return self::ALIASES[$key] ?? $key;
    }
}
