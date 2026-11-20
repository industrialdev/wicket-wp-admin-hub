<?php

declare(strict_types=1);

namespace WicketAdminHub;

// No direct access
defined('ABSPATH') || exit;

/**
 * Resolves the site environment type for staff-facing surfaces.
 *
 * Production is the default: the marker and anything else keyed on this
 * class must only render when a positive signal says the site is NOT
 * production, never the other way around. Customers must never see
 * environment chrome on production sites.
 */
final class Environment
{
    /** @var string|null Memoized result for the life of the request. */
    private static ?string $type = null;

    /**
     * Environment type: 'production', 'staging', or 'local'.
     *
     * @return string
     */
    public static function type(): string
    {
        if (isset(self::$type)) {
            return self::$type;
        }

        $type = self::detect();

        $filtered = apply_filters('wicket_admin_hub_environment_type', $type);

        self::$type = in_array($filtered, ['production', 'staging', 'local'], true) ? $filtered : $type;

        return self::$type;
    }

    /**
     * Core environment first; host sniffing only when core says nothing known.
     *
     * An explicit WP_ENVIRONMENT_TYPE=production beats a staging-looking
     * domain on purpose.
     *
     * @return string
     */
    private static function detect(): string
    {
        $core = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';

        // Core conflates an unset default with an explicit production pin,
        // so 'production' and unknown values both fall through to host
        // sniffing; explicit staging/local/development still win outright.
        if (in_array($core, ['staging', 'local', 'development'], true)) {
            return $core === 'development' ? 'local' : $core;
        }

        // parse_url keeps IPv6 brackets in the host ([::1]); strip them.
        $host = strtolower(trim((string) (wp_parse_url(home_url(), PHP_URL_HOST) ?? ''), '[]'));

        if ($host === '' ) {
            return 'production';
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || in_array($host, ['127.0.0.1', '::1'], true)) {
            return 'local';
        }

        if (str_ends_with($host, '.ind.ninja')) {
            return 'staging';
        }

        return 'production';
    }
}
