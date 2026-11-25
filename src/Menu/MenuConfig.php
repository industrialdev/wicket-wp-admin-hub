<?php

declare(strict_types=1);

namespace WicketAdminHub\Menu;

// No direct access
defined('ABSPATH') || exit;

/**
 * The saved Hub menu: one autoloaded option per site (stories 1.11, 7.1).
 *
 * - No option means the Wicket default (DefaultMenu). Reset deletes the
 *   option; it never writes a copy of the default.
 * - `version` is the schema version, not a history. A stored menu with
 *   another version reads as the default until a migration is added here.
 * - save() sanitizes the whole menu and drops malformed entries. Role keys in
 *   `hidden_for` are not checked against RoleCatalog: a key the MDP no longer
 *   lists is kept, so a failed or partial fetch never wipes chip settings.
 * - The menu stores the roles that can't see an item (`hidden_for`), not the
 *   ones that can. A new or unconfigured role sees every item.
 * - `icon` is accepted and kept for story 1.6. Nothing renders it yet.
 *
 * Shape (see docs/plans/menus-tab.md, "Saved data"):
 *
 *     version: 1
 *     groups:   list<{id, heading, show_heading, items: list<Item>}>
 *     Item:     {key, label, hub, icon, hidden_for, children: list<Child>}
 *     Child:    {key, label, hidden_for}
 *     advanced: list<item key>
 *     known:    list<item key>
 */
final class MenuConfig
{
    /** Autoloaded option holding the saved menu. */
    public const OPTION = 'wicket_admin_hub_menu';

    /** Current schema version. */
    public const VERSION = 1;

    /** @var array<string, mixed>|null The menu for this request, cleared on save and reset. */
    private static ?array $memo = null;

    /**
     * The saved menu, or the Wicket default when none is saved.
     *
     * @return array{version: int, groups: list<array<string, mixed>>, advanced: list<string>, known: list<string>}
     */
    public static function get(): array
    {
        if (self::$memo === null) {
            $stored = get_option(self::OPTION, null);

            self::$memo = is_array($stored) && ($stored['version'] ?? null) === self::VERSION
                ? self::sanitize($stored)
                : DefaultMenu::get();
        }

        return self::$memo;
    }

    /**
     * Whether a menu is saved, so the site does not use the Wicket default.
     *
     * @return bool
     */
    public static function isSaved(): bool
    {
        return get_option(self::OPTION, null) !== null;
    }

    /**
     * Sanitizes and saves the whole menu. Returns what was stored.
     *
     * @param mixed $menu The menu in the saved shape; `version` is ignored and set.
     * @return array{version: int, groups: list<array<string, mixed>>, advanced: list<string>, known: list<string>}
     */
    public static function save($menu): array
    {
        $clean = self::sanitize($menu);

        update_option(self::OPTION, $clean, true);
        self::$memo = null;

        return $clean;
    }

    /**
     * Reset to the Wicket default: deletes the saved option.
     *
     * @return void
     */
    public static function reset(): void
    {
        delete_option(self::OPTION);
        self::$memo = null;
    }

    /**
     * The menu in the saved shape, with malformed entries dropped.
     *
     * A key (group id, item key or sub-item key) used twice keeps its first
     * entry. Sub-items one level deep only. A non-array menu is an empty menu.
     *
     * @param mixed $menu
     * @return array{version: int, groups: list<array<string, mixed>>, advanced: list<string>, known: list<string>}
     */
    public static function sanitize($menu): array
    {
        $menu = is_array($menu) ? $menu : [];
        $groups = [];
        $groupIds = [];
        $itemKeys = [];

        foreach (self::listOf($menu['groups'] ?? null) as $group) {
            $id = is_array($group) && is_string($group['id'] ?? null) ? sanitize_key($group['id']) : '';

            if ($id === '' || isset($groupIds[$id])) {
                continue;
            }

            $groupIds[$id] = true;
            $items = [];

            foreach (self::listOf($group['items'] ?? null) as $item) {
                $item = self::item($item, $itemKeys);

                if ($item !== null) {
                    $items[] = $item;
                }
            }

            $groups[] = [
                'id' => $id,
                'heading' => is_string($group['heading'] ?? null) ? sanitize_text_field($group['heading']) : '',
                'show_heading' => ($group['show_heading'] ?? true) !== false,
                'items' => $items,
            ];
        }

        return [
            'version' => self::VERSION,
            'groups' => $groups,
            'advanced' => self::keys($menu['advanced'] ?? null),
            'known' => self::keys($menu['known'] ?? null),
        ];
    }

    /**
     * One top-level item, or null when malformed or its key is taken.
     *
     * @param mixed $item
     * @param array<string, true> $seen Item and sub-item keys used so far.
     * @return array<string, mixed>|null
     */
    private static function item($item, array &$seen): ?array
    {
        $key = is_array($item) ? self::key($item['key'] ?? null) : null;

        if ($key === null || isset($seen[$key])) {
            return null;
        }

        $seen[$key] = true;
        $children = [];

        foreach (self::listOf($item['children'] ?? null) as $child) {
            $childKey = is_array($child) ? self::key($child['key'] ?? null) : null;

            if ($childKey === null || isset($seen[$childKey])) {
                continue;
            }

            $seen[$childKey] = true;
            $children[] = [
                'key' => $childKey,
                'label' => self::label($child['label'] ?? null),
                'hidden_for' => self::keys($child['hidden_for'] ?? null),
            ];
        }

        return [
            'key' => $key,
            'label' => self::label($item['label'] ?? null),
            'hub' => ($item['hub'] ?? false) === true,
            'icon' => self::label($item['icon'] ?? null),
            'hidden_for' => self::keys($item['hidden_for'] ?? null),
            'children' => $children,
        ];
    }

    /**
     * A display label: plain text, or null to keep the plugin's own name.
     *
     * @param mixed $label
     * @return string|null
     */
    private static function label($label): ?string
    {
        if (! is_string($label)) {
            return null;
        }

        $label = sanitize_text_field($label);

        return $label === '' ? null : $label;
    }

    /**
     * A menu or role key: kept as written (slugs hold `.`, `?`, `=`; role keys
     * are case-sensitive), trimmed. Null when empty or holding control characters.
     *
     * @param mixed $key
     * @return string|null
     */
    private static function key($key): ?string
    {
        if (! is_string($key)) {
            return null;
        }

        $key = trim($key);

        return $key === '' || preg_match('/[\x00-\x1F\x7F]/', $key) ? null : $key;
    }

    /**
     * A list of unique keys, malformed ones dropped.
     *
     * @param mixed $keys
     * @return list<string>
     */
    private static function keys($keys): array
    {
        $list = [];

        foreach (self::listOf($keys) as $key) {
            $key = self::key($key);

            if ($key !== null) {
                $list[$key] = true;
            }
        }

        return array_map('strval', array_keys($list));
    }

    /**
     * The values of an array, or none for anything else.
     *
     * @param mixed $value
     * @return list<mixed>
     */
    private static function listOf($value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
