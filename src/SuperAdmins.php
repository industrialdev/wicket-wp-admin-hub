<?php

declare(strict_types=1);

namespace WicketAdminHub;

use WP_User;

// No direct access
defined('ABSPATH') || exit;

/**
 * Wicket Hub super-admins: the people who may configure the Hub menu.
 *
 * A user is a super-admin when either is true:
 *
 * 1. They hold one of the ROLES. The base plugin copies MDP roles to the
 *    WordPress user at CAS login, so MDP `super_admin` and `administrator`
 *    arrive here as WP roles of the same name.
 * 2. Their email is in the WICKET_HUB_SUPER_ADMINS constant in wp-config.php:
 *    a comma-separated string or an array. This covers Wicket staff on local,
 *    staging and test sites without an MDP role. Matching ignores case and
 *    surrounding spaces. Nothing saves or edits the list.
 *
 *     define('WICKET_HUB_SUPER_ADMINS', 'a@wicket.io, b@wicket.io');
 *     define('WICKET_HUB_SUPER_ADMINS', ['a@wicket.io', 'b@wicket.io']);
 */
final class SuperAdmins
{
    public const CONSTANT = 'WICKET_HUB_SUPER_ADMINS';

    /** WP role keys that make a user a super-admin. */
    public const ROLES = ['super_admin', 'administrator'];

    /** @var array<string, true>|null Normalized emails, memoized for the request. */
    private static ?array $emails = null;

    /**
     * Whether the user holds a super-admin role or is listed in WICKET_HUB_SUPER_ADMINS.
     *
     * @param WP_User $user
     * @return bool
     */
    public static function isSuperAdmin(WP_User $user): bool
    {
        return self::hasSuperAdminRole($user) || self::isListedByEmail($user);
    }

    /**
     * @param WP_User $user
     * @return bool
     */
    private static function hasSuperAdminRole(WP_User $user): bool
    {
        $roles = is_array($user->roles) ? $user->roles : [];

        return array_intersect(self::ROLES, $roles) !== [];
    }

    /**
     * @param WP_User $user
     * @return bool
     */
    private static function isListedByEmail(WP_User $user): bool
    {
        $email = self::normalize($user->user_email);

        if ($email === '') {
            return false;
        }

        return isset(self::emails()[$email]);
    }

    /**
     * Parsed constant as a lookup set. Read once per request.
     *
     * @return array<string, true>
     */
    private static function emails(): array
    {
        if (self::$emails !== null) {
            return self::$emails;
        }

        $raw = defined(self::CONSTANT) ? constant(self::CONSTANT) : null;

        if (is_string($raw)) {
            $entries = explode(',', $raw);
        } elseif (is_array($raw)) {
            $entries = $raw;
        } else {
            $entries = [];
        }

        $emails = [];

        foreach ($entries as $entry) {
            if (! is_string($entry)) {
                continue;
            }

            $email = self::normalize($entry);

            if ($email !== '') {
                $emails[$email] = true;
            }
        }

        self::$emails = $emails;

        return self::$emails;
    }

    /**
     * @param mixed $email
     * @return string
     */
    private static function normalize($email): string
    {
        return is_string($email) ? strtolower(trim($email)) : '';
    }
}
