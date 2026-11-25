<?php

declare(strict_types=1);

namespace WicketAdminHub;

use Throwable;

// No direct access
defined('ABSPATH') || exit;

/**
 * The role list behind the Menus tab chips, fetched from the MDP.
 *
 * Roles differ between environments, so they come from MDP `GET /roles`, not
 * from code. Every unique role name is kept, system and organization-scoped
 * alike, because the base plugin's login sync copies both kinds to WordPress.
 *
 * - The option OPTION holds the last good fetch: the unique MDP names and when
 *   they were fetched. It is the cache too: younger than CACHE_TTL is fresh.
 *   A failed or partial fetch never overwrites it.
 * - Ignore Roles, the WP key rule and the `wicket_admin_hub_roles` filter run
 *   when the list is read, so a settings change applies without a refetch.
 * - cached() never calls the MDP and is safe on every admin page load.
 *   load() fetches only when the list is missing or stale, or on refresh;
 *   only the Menus tab and "Refresh roles" call it.
 * - The Hub creates no WP roles and changes no capabilities.
 */
final class RoleCatalog
{
    /** Filter on the role list: list<array{key: string, name: string}>. */
    public const FILTER = 'wicket_admin_hub_roles';

    /** Autoloaded option: {names: list<string>, fetched_at: int}. */
    public const OPTION = 'wicket_admin_hub_role_catalog';

    /** Base plugin "Ignore Roles" setting (comma-separated MDP role names). */
    public const IGNORE_ROLES_SETTING = 'wicket_admin_settings_wpcassify_ignore_roles';

    /** A fetched list younger than this is used without asking the MDP again. */
    public const CACHE_TTL = 86400;

    public const PAGE_SIZE = 100;

    /** Stops a looping or runaway paginator. 100 pages × 100 = 10k role rows. */
    private const MAX_PAGES = 100;

    /** @var list<array{key: string, name: string, super_admin: bool}>|null */
    private static ?array $memo = null;

    /**
     * The role list from the last good fetch. Never calls the MDP.
     *
     * Empty until the Menus tab has fetched the list once.
     *
     * @return list<array{key: string, name: string, super_admin: bool}>
     */
    public static function cached(): array
    {
        if (self::$memo === null) {
            self::$memo = self::build(self::stored()['names']);
        }

        return self::$memo;
    }

    /**
     * The role list for the Menus tab. Fetches from the MDP when the stored
     * list is missing or older than CACHE_TTL, or when $refresh is true.
     * A failed fetch keeps and returns the last good list.
     *
     * @param bool $refresh Fetch again even when the stored list is fresh ("Refresh roles").
     * @return array{roles: list<array{key: string, name: string, super_admin: bool}>, fetched_at: int|null, fetch_failed: bool}
     */
    public static function load(bool $refresh = false): array
    {
        $stored = self::stored();
        $fresh = $stored['fetched_at'] !== null && (time() - $stored['fetched_at']) < self::CACHE_TTL;
        $failed = false;

        if ($refresh || ! $fresh) {
            $names = self::fetch();

            if ($names === null) {
                $failed = true;
            } else {
                $stored = ['names' => $names, 'fetched_at' => time()];
                update_option(self::OPTION, $stored, true);
                self::$memo = null;
            }
        }

        return [
            'roles' => self::cached(),
            'fetched_at' => $stored['fetched_at'],
            'fetch_failed' => $failed,
        ];
    }

    /**
     * WP role key for an MDP role name: the base plugin login sync's rule
     * (wicket-cas-role-sync.php), spaces become underscores.
     *
     * @param string $name
     * @return string
     */
    public static function keyFor(string $name): string
    {
        return str_replace(' ', '_', $name);
    }

    /**
     * Every unique role name from MDP GET /roles, following every page.
     * Null when any page fails, so a partial list is never stored.
     *
     * @return list<string>|null
     */
    private static function fetch(): ?array
    {
        if (! function_exists('wicket_api_client')) {
            return null;
        }

        try {
            $client = wicket_api_client();

            if (! $client) {
                return null;
            }

            $names = [];
            $page = 1;

            do {
                $response = $client->get('/roles?page[number]=' . $page . '&page[size]=' . self::PAGE_SIZE);

                if (! is_array($response) || ! isset($response['data']) || ! is_array($response['data'])) {
                    return null;
                }

                foreach ($response['data'] as $role) {
                    $name = is_array($role) ? ($role['attributes']['name'] ?? null) : null;
                    $name = is_string($name) ? trim($name) : '';

                    if ($name !== '') {
                        $names[$name] = true;
                    }
                }

                $totalPages = $response['meta']['page']['total_pages'] ?? 1;
                $totalPages = is_numeric($totalPages) ? (int) $totalPages : 1;
                $page++;
            } while ($page <= $totalPages && $page <= self::MAX_PAGES);
        } catch (Throwable $e) {
            return null;
        }

        return array_map('strval', array_keys($names));
    }

    /**
     * Names to the role list: drop Ignore Roles, map keys, run the filter,
     * then drop malformed and duplicate entries the filter may have added.
     *
     * @param list<string> $names
     * @return list<array{key: string, name: string, super_admin: bool}>
     */
    private static function build(array $names): array
    {
        $ignored = array_flip(self::ignoredNames());
        $roles = [];

        foreach ($names as $name) {
            if (! isset($ignored[$name])) {
                $roles[] = ['key' => self::keyFor($name), 'name' => $name];
            }
        }

        $roles = apply_filters(self::FILTER, $roles);
        $list = [];
        $seen = [];

        foreach (is_array($roles) ? $roles : [] as $role) {
            $key = is_array($role) ? ($role['key'] ?? null) : null;

            if (! is_string($key) || $key === '' || isset($seen[$key])) {
                continue;
            }

            $name = is_string($role['name'] ?? null) && $role['name'] !== '' ? $role['name'] : $key;
            $seen[$key] = true;
            $list[] = [
                'key' => $key,
                'name' => $name,
                // Super-admins see every item, so this role's chip has no effect.
                'super_admin' => in_array($key, SuperAdmins::ROLES, true),
            ];
        }

        return $list;
    }

    /**
     * The base plugin's Ignore Roles setting, read the way its login sync reads it.
     *
     * @return list<string>
     */
    private static function ignoredNames(): array
    {
        if (function_exists('wicket_get_option')) {
            $raw = wicket_get_option(self::IGNORE_ROLES_SETTING, '');
        } else {
            $settings = get_option('wicket_settings', []);
            $raw = is_array($settings) ? ($settings[self::IGNORE_ROLES_SETTING] ?? '') : '';
        }

        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
    }

    /**
     * The stored last good fetch, with a malformed option read as none.
     *
     * @return array{names: list<string>, fetched_at: int|null}
     */
    private static function stored(): array
    {
        $raw = get_option(self::OPTION, []);
        $names = is_array($raw) && is_array($raw['names'] ?? null) ? $raw['names'] : [];
        $fetchedAt = is_array($raw) && is_int($raw['fetched_at'] ?? null) ? $raw['fetched_at'] : null;

        return [
            'names' => array_values(array_filter($names, static fn ($n): bool => is_string($n) && $n !== '')),
            'fetched_at' => $fetchedAt,
        ];
    }
}
