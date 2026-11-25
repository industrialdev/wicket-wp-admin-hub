<?php

declare(strict_types=1);

namespace WicketAdminHub\Menu;

// No direct access
defined('ABSPATH') || exit;

/**
 * The Wicket default menu (story 1.1): what a site gets when no menu is saved.
 *
 * Placeholder until HM-05 defines the groups, items and Advanced list. It
 * already has the saved-menu shape, so MenuConfig::get() returns a valid
 * menu either way.
 */
final class DefaultMenu
{
    /**
     * @return array{version: int, groups: list<array<string, mixed>>, advanced: list<string>, known: list<string>}
     */
    public static function get(): array
    {
        return [
            'version' => MenuConfig::VERSION,
            'groups' => [],
            'advanced' => [],
            'known' => [],
        ];
    }
}
