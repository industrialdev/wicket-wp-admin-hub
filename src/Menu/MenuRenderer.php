<?php

declare(strict_types=1);

namespace WicketAdminHub\Menu;

use WicketAdminHub\Assets;

// No direct access
defined('ABSPATH') || exit;

/**
 * Draws the sidebar from the saved menu (stories 1.1, 1.2, 1.3, 1.5, 1.9).
 *
 * WordPress resolves pages from `$menu` and `$submenu` before the sidebar
 * prints, so the real globals never change (M0 findings 1 and 2; quirk
 * `wp-admin-menu-display-vs-resolution`). Instead:
 *
 * - At the `submenu_file` filter (PHP_INT_MAX), the last hook before the
 *   sidebar prints, a display copy built from the menu replaces the globals,
 *   and `$parent_file`/`$submenu_file` point at the display rows. This runs
 *   after every other `parent_file` and `submenu_file` filter, and before
 *   get_admin_page_parent(), which then finds nothing to overwrite.
 * - At `adminmenu` (PHP_INT_MIN), right after `_wp_menu_output()`, the
 *   originals go back, so no other code sees the copy.
 *
 * The display copy:
 *
 * - Starts from the globals as core pruned them for this user, so an item of
 *   an inactive plugin, or one the user can't open, is skipped. A group
 *   with nothing left is skipped with its heading.
 * - One heading row per group (empty slug, class `wicket-hub-heading`). Core
 *   prints it as an empty `<li>`; an output buffer opened at the swap puts an
 *   `<h2>` with the heading into it. "Show heading" off, or no heading,
 *   prints only the divider (a separator row, hidden from screen readers).
 *   The first group gets no divider when it has no heading (Dashboard).
 * - Leaf slugs are absolute admin URLs and parents use
 *   `wicket-hub-top:<key>`, so core never guesses the current item from a
 *   slug. Every link goes to the item's own screen, computed with its
 *   original parent, wherever the menu puts it.
 * - Sub-items are the ones the menu lists, in its order, under the item the
 *   menu puts them under. A Hub item is a display-only parent; with no sub-item
 *   left it is not shown.
 * - A rename replaces the title's text and keeps its badges and icons.
 * - Registered items the menu does not place follow the groups, after a
 *   divider, in WordPress order, with their sub-items that are not placed
 *   either (HM-10 turns this into New pages). The Advanced page item comes
 *   last. Items on the Advanced list (`advanced[]`) are left out.
 * - `menu-top-first` and `menu-top-last` are set per group.
 *
 * The highlight comes from WordPress's own `$parent_file` and
 * `$submenu_file` (or `$plugin_page`/`$self` when no sub-item is set),
 * looked up by menu key. HM-08 adds the request map.
 */
final class MenuRenderer
{
    /** Display slug prefix of a parent row. Never a screen. */
    public const TOP_PREFIX = 'wicket-hub-top:';

    /** Class on every row the menu places. Legacy hide rules skip it. */
    public const ITEM_CLASS = 'wicket-hub-item';

    /** Class on a group heading row. */
    public const HEADING_CLASS = 'wicket-hub-heading';

    /** Id prefix of a group heading row. */
    public const HEADING_ID = 'wicket-hub-heading-';

    /** The Advanced page (LeanAdmin), kept at the bottom. */
    public const ADVANCED_PAGE = 'wicket-advanced';

    /** Core classes that depend on position; recomputed per group. */
    private const POSITION_CLASSES = ['menu-top-first', 'menu-top-last'];

    /** @var array{0: mixed, 1: mixed, 2: mixed, 3: mixed}|null `$menu`, `$submenu`, `$parent_file`, `$submenu_file` before the swap. */
    private ?array $originals = null;

    /** @var array<string, string> Group id => heading text. */
    private array $headings = [];

    /** Output buffer level opened at the swap, or null. */
    private ?int $bufferLevel = null;

    /** Whether the swap already ran on this request. */
    private bool $swapped = false;

    /** @var array<string, string> Renamed titles, memoized for the request. */
    private static array $renamed = [];

    /**
     * Hooks in on admin page loads only. AJAX requests never print a menu.
     */
    public function __construct()
    {
        if (!is_admin() || wp_doing_ajax()) {
            return;
        }

        add_filter('submenu_file', [$this, 'swap'], PHP_INT_MAX, 2);
        add_action('adminmenu', [$this, 'restore'], PHP_INT_MIN);
    }

    /**
     * Puts the display copy in place of the globals and points the
     * highlight at it.
     *
     * @wp-hook submenu_file PHP_INT_MAX
     * @param mixed $submenuFile The submenu file, after every other filter.
     * @param mixed $parentFile The parent file, after every `parent_file` filter.
     * @return mixed The display submenu slug, or the value unchanged.
     */
    public function swap($submenuFile, $parentFile = '')
    {
        global $menu, $submenu, $parent_file, $plugin_page, $self, $typenow;

        if ($this->swapped
            || did_action('adminmenu')
            || !is_array($menu)
            || (function_exists('is_network_admin') && is_network_admin())
            || (function_exists('is_user_admin') && is_user_admin())
            || Assets::isBlockEditor()
        ) {
            return $submenuFile;
        }

        $this->swapped = true;

        $display = self::display(
            MenuConfig::get(),
            $menu,
            is_array($submenu) ? $submenu : [],
            static fn (string $capability): bool => current_user_can($capability),
            [self::class, 'link']
        );

        // WordPress's own parent first (what core would light), then the
        // filtered value it starts from.
        $filtered = is_string($parentFile) ? $parentFile : '';
        $current = null;
        foreach (array_unique([self::wordpressParent($filtered), $filtered]) as $parent) {
            $current = self::current(
                $display['placed'],
                $parent,
                is_string($submenuFile) ? $submenuFile : null,
                is_string($plugin_page) ? $plugin_page : null,
                is_string($self) ? $self : '',
                is_string($typenow) ? $typenow : ''
            );

            if ($current !== null) {
                break;
            }
        }

        $this->originals = [$menu, $submenu, $parent_file, $submenuFile];
        $this->headings = $display['headings'];

        $menu = $display['menu'];
        $submenu = $display['submenu'];
        $parent_file = $current[0] ?? $parent_file;

        if ($this->headings !== [] && ob_start()) {
            $this->bufferLevel = ob_get_level();
        }

        return $current[1] ?? '';
    }

    /**
     * Puts the original globals back and fills the group headings.
     *
     * @wp-hook adminmenu PHP_INT_MIN
     */
    public function restore(): void
    {
        global $menu, $submenu, $parent_file, $submenu_file;

        if ($this->originals === null) {
            return;
        }

        [$menu, $submenu, $parent_file, $submenu_file] = $this->originals;
        $this->originals = null;

        // Only our own buffer: if another one was opened and left open, the
        // divider shows without text instead of eating that output.
        if ($this->bufferLevel !== null && ob_get_level() === $this->bufferLevel) {
            echo self::fillHeadings((string) ob_get_clean(), $this->headings); // phpcs:ignore WordPress.Security.EscapeOutput -- sidebar HTML printed by core; heading text escaped in fillHeadings().
        }

        $this->bufferLevel = null;
    }

    /**
     * The display copy of the menu.
     *
     * @param array<string, mixed> $config The menu in the saved shape (MenuConfig::get()).
     * @param array<int|string, mixed> $menu `$menu` as core pruned it for this user.
     * @param array<string, mixed> $submenu `$submenu` as core pruned it.
     * @param callable(string): bool $can Whether the user has a capability.
     * @param callable(string): string $link The escaped absolute link for a URL relative to wp-admin.
     * @return array{menu: list<array<int, string>>, submenu: array<string, list<array<int, string>>>, headings: array<string, string>, placed: array<string, array{0: string, 1: string|null}>}
     */
    public static function display(array $config, array $menu, array $submenu, callable $can, callable $link): array
    {
        $registered = self::registered($menu, $submenu);
        $out = ['menu' => [], 'submenu' => [], 'headings' => [], 'placed' => []];

        // Every key the menu places (Hub items aside) or sends to Advanced.
        $taken = array_fill_keys(array_map('strval', (array) ($config['advanced'] ?? [])), true);
        foreach ((array) ($config['groups'] ?? []) as $group) {
            foreach ((array) ($group['items'] ?? []) as $item) {
                if (empty($item['hub'])) {
                    $taken[(string) $item['key']] = true;
                }

                foreach ((array) ($item['children'] ?? []) as $child) {
                    $taken[(string) $child['key']] = true;
                }
            }
        }

        foreach ((array) ($config['groups'] ?? []) as $group) {
            $rows = [];

            foreach ((array) ($group['items'] ?? []) as $item) {
                $row = self::itemRows($item, $registered, $can, $link, $out);

                if ($row !== null) {
                    $rows[] = $row;
                }
            }

            if ($rows === []) {
                continue;
            }

            $id = (string) $group['id'];
            $text = ($group['show_heading'] ?? true) !== false ? trim((string) ($group['heading'] ?? '')) : '';

            if ($text !== '') {
                $out['menu'][] = self::headingRow(self::HEADING_ID . $id, false);
                $out['headings'][$id] = $text;
            } elseif ($out['menu'] !== []) {
                $out['menu'][] = self::headingRow(self::HEADING_ID . $id, true);
            }

            self::appendSection($out['menu'], $rows);
        }

        // What the menu does not place, in WordPress order; Advanced last.
        $rows = [];
        $advanced = null;
        foreach ($registered['tree'] as $key => $childKeys) {
            if (isset($taken[$key])) {
                continue;
            }

            $item = [
                'key' => $key,
                'label' => null,
                'hub' => false,
                'children' => array_map(
                    static fn (string $childKey): array => ['key' => $childKey, 'label' => null],
                    array_values(array_filter($childKeys, static fn (string $childKey): bool => !isset($taken[$childKey])))
                ),
            ];
            $row = self::itemRows($item, $registered, $can, $link, $out, false);

            if ($row === null) {
                continue;
            }

            if ($key === self::ADVANCED_PAGE) {
                $advanced = $row;
            } else {
                $rows[] = $row;
            }
        }

        if ($advanced !== null) {
            $rows[] = $advanced;
        }

        if ($rows !== []) {
            if ($out['menu'] !== []) {
                $out['menu'][] = self::headingRow('wicket-hub-divider-unplaced', true);
            }

            self::appendSection($out['menu'], $rows);
        }

        return $out;
    }

    /**
     * Where the current screen sits in the display copy:
     * [parent display slug, sub-item display slug or null], or null.
     *
     * Tries the sub-item WordPress marks current (`$submenu_file`, else the
     * plugin page or the file, as core does), then the parent alone.
     *
     * @param array<string, array{0: string, 1: string|null}> $placed Key => display position (display()['placed']).
     * @return array{0: string, 1: string|null}|null
     */
    public static function current(array $placed, string $parentFile, ?string $submenuFile, ?string $pluginPage, string $self, string $typenow): ?array
    {
        if ($parentFile === '') {
            return null;
        }

        $subs = [];
        if ($submenuFile !== null && $submenuFile !== '') {
            $subs[] = $submenuFile;
        } else {
            if ($pluginPage !== null && $pluginPage !== '') {
                $subs[] = $pluginPage;
            }

            if ($self !== '' && $typenow !== '') {
                $subs[] = $self . '?post_type=' . $typenow;
            }

            if ($self !== '') {
                $subs[] = $self;
            }
        }

        $keys = array_map(static fn (string $sub): string => MenuSnapshot::keyOf($sub, $parentFile), $subs);
        $keys[] = MenuSnapshot::keyOf($parentFile);

        foreach ($keys as $key) {
            if (isset($placed[$key])) {
                return $placed[$key];
            }
        }

        return null;
    }

    /**
     * A title with its text replaced by $label. Badges, icons and other
     * elements stay where they were (M0 finding 5).
     */
    public static function renameTitle(string $title, string $label): string
    {
        $memo = $title . "\0" . $label;

        if (isset(self::$renamed[$memo])) {
            return self::$renamed[$memo];
        }

        $escaped = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');

        if (!str_contains($title, '<') || !class_exists(\DOMDocument::class)) {
            return self::$renamed[$memo] = $escaped;
        }

        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML(
            '<?xml encoding="utf-8"?><div>' . $title . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $loaded ? $doc->getElementsByTagName('div')->item(0) : null;

        if ($root === null) {
            return self::$renamed[$memo] = $escaped;
        }

        $placed = false;
        self::replaceText($doc, $root, $label, $placed);

        if (!$placed) {
            $root->insertBefore($doc->createTextNode($label), $root->firstChild);
        }

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $doc->saveHTML($child);
        }

        return self::$renamed[$memo] = $html;
    }

    /**
     * Puts each heading's text into its empty heading row.
     *
     * @param array<string, string> $headings Group id => heading text.
     */
    public static function fillHeadings(string $html, array $headings): string
    {
        foreach ($headings as $id => $text) {
            $attr = 'id="' . self::HEADING_ID . $id . '">';
            $html = str_replace(
                $attr . '</li>',
                $attr . '<h2 class="' . self::HEADING_CLASS . '__text">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</h2></li>',
                $html
            );
        }

        return $html;
    }

    /**
     * The escaped absolute link for a URL relative to wp-admin. A URL with a
     * scheme (an external link) is kept.
     */
    public static function link(string $url): string
    {
        return esc_url(preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url) ? $url : admin_url($url));
    }

    /**
     * The parent WordPress itself would light, from the original globals.
     *
     * A post type shown under another menu (`show_in_menu`, such as legacy
     * Orders under WooCommerce or Venues under Events) sets `$parent_file`
     * to its own list screen. Core corrects it in get_admin_page_parent(),
     * which runs after the swap and so only sees the display copy. Running
     * it here, on the originals, gets the same answer. `$parent_file` is put
     * back afterwards.
     */
    private static function wordpressParent(string $parentFile): string
    {
        global $parent_file;

        if ($parentFile === '' || !function_exists('get_admin_page_parent')) {
            return $parentFile;
        }

        $saved = $parent_file;
        $parent_file = $parentFile;
        get_admin_page_parent();
        $found = is_string($parent_file) && $parent_file !== '' ? $parent_file : $parentFile;
        $parent_file = $saved;

        return $found;
    }

    /**
     * The registered items, from the pruned globals.
     *
     * @param array<int|string, mixed> $menu
     * @param array<string, mixed> $submenu
     * @return array{items: array<string, array<string, mixed>>, rows: array<string, array<int, mixed>>, tree: array<string, list<string>>}
     */
    private static function registered(array $menu, array $submenu): array
    {
        $items = [];
        $tree = [];

        foreach (MenuSnapshot::build($menu, $submenu, [], [], false) as $top) {
            $children = $top['children'];
            unset($top['children']);
            $items[$top['key']] = $top;
            $tree[$top['key']] = [];

            foreach ($children as $child) {
                $items[$child['key']] = $child;
                $tree[$top['key']][] = $child['key'];
            }
        }

        // Each top-level row as registered, for its classes, id and icon.
        $rows = [];
        foreach ($menu as $row) {
            if (is_array($row) && isset($row[2]) && is_scalar($row[2]) && trim((string) $row[2]) !== '') {
                $rows[MenuSnapshot::keyOf((string) $row[2])] ??= $row;
            }
        }

        return ['items' => $items, 'rows' => $rows, 'tree' => $tree];
    }

    /**
     * One top-level display row and its sub-item rows (added to $out), or
     * null when nothing of the item can be shown.
     *
     * @param array<string, mixed> $item A menu item in the saved shape.
     * @param array{items: array<string, array<string, mixed>>, rows: array<string, array<int, mixed>>, tree: array<string, list<string>>} $registered
     * @param array{menu: list<array<int, string>>, submenu: array<string, list<array<int, string>>>, headings: array<string, string>, placed: array<string, array{0: string, 1: string|null}>} $out
     * @param bool $byMenu False for an item the menu leaves unplaced: its rows
     *                     get no ITEM_CLASS, so legacy hide rules still apply.
     * @return array<int, string>|null
     */
    private static function itemRows(array $item, array $registered, callable $can, callable $link, array &$out, bool $byMenu = true): ?array
    {
        $key = (string) $item['key'];
        $hub = !empty($item['hub']);
        $label = is_string($item['label'] ?? null) && $item['label'] !== '' ? $item['label'] : null;
        $own = $hub ? null : ($registered['items'][$key] ?? null);

        if (!$hub && ($own === null || !self::canOpen($own, $registered, $can))) {
            return null;
        }

        $parentSlug = self::TOP_PREFIX . $key;
        $subRows = [];
        $childPlaces = [];

        foreach ((array) ($item['children'] ?? []) as $child) {
            $childKey = (string) $child['key'];
            $found = self::lookup($childKey, $registered);

            if ($found === null || !self::canOpen($found, $registered, $can)) {
                continue;
            }

            $childLabel = is_string($child['label'] ?? null) && $child['label'] !== '' ? $child['label'] : null;
            $slug = $link((string) $found['url']);
            $subRows[] = [
                $childLabel === null ? (string) $found['title'] : self::renameTitle((string) $found['title'], $childLabel),
                'read',
                $slug,
                $childLabel ?? (string) $found['name'],
                $byMenu ? self::ITEM_CLASS : '',
            ];
            $childPlaces[$childKey] = $slug;
        }

        if ($hub && $subRows === []) {
            return null;
        }

        $row = $hub
            ? [
                htmlspecialchars($label ?? __('Hub item', 'wicket-wp-admin-hub'), ENT_QUOTES, 'UTF-8'),
                'read',
                '',
                $label ?? '',
                'menu-top ' . self::ITEM_CLASS . ' ' . self::ITEM_CLASS . '--hub',
                $key, // Hub item keys already start with `wicket-hub-item-`.
                'dashicons-screenoptions',
            ]
            : self::ownRow($own, $registered['rows'][$key] ?? null, $label, $byMenu);

        if ($subRows === []) {
            $row[2] = $link((string) $own['url']);
            $out['placed'][$key] = [$row[2], null];

            return $row;
        }

        $row[2] = $parentSlug;
        $out['submenu'][$parentSlug] = $subRows;
        $out['placed'][$key] = [$parentSlug, null];

        foreach ($childPlaces as $childKey => $slug) {
            $out['placed'][$childKey] = [$parentSlug, $slug];
        }

        return $row;
    }

    /**
     * The top-level row of a registered item: its own classes, id and icon,
     * or plain ones for a sub-item shown at the top level.
     *
     * @param array<string, mixed> $item
     * @param array<int, mixed>|null $registeredRow
     * @return array<int, string>
     */
    private static function ownRow(array $item, ?array $registeredRow, ?string $label, bool $byMenu): array
    {
        $classes = $registeredRow === null
            ? ['menu-top']
            : array_diff(preg_split('/\s+/', trim((string) ($registeredRow[4] ?? ''))) ?: [], self::POSITION_CLASSES);

        if ($byMenu) {
            $classes[] = self::ITEM_CLASS;
        }

        return [
            $label === null ? (string) $item['title'] : self::renameTitle((string) $item['title'], $label),
            'read',
            '',
            $label ?? (string) ($registeredRow[3] ?? $item['name']),
            implode(' ', array_filter($classes, static fn (string $c): bool => $c !== '')),
            (string) ($registeredRow[5] ?? 'wicket-hub-item-' . $item['key']),
            (string) ($registeredRow[6] ?? 'dashicons-admin-generic'),
        ];
    }

    /**
     * A registered item or sub-item. A sub-item with the parent's own slug
     * (`x|x`) that core folded into its parent is the parent.
     *
     * @param array{items: array<string, array<string, mixed>>, rows: array<string, array<int, mixed>>, tree: array<string, list<string>>} $registered
     * @return array<string, mixed>|null
     */
    private static function lookup(string $key, array $registered): ?array
    {
        if (isset($registered['items'][$key])) {
            return $registered['items'][$key];
        }

        $parts = explode('|', $key, 2);

        return count($parts) === 2 && $parts[0] === $parts[1] && isset($registered['tree'][$parts[0]])
            ? $registered['items'][$parts[0]]
            : null;
    }

    /**
     * Whether the user can open an item: its capability, or for a top-level
     * item, the capability of one of its sub-items (core then links it there).
     *
     * @param array<string, mixed> $item
     * @param array{items: array<string, array<string, mixed>>, rows: array<string, array<int, mixed>>, tree: array<string, list<string>>} $registered
     */
    private static function canOpen(array $item, array $registered, callable $can): bool
    {
        if ($can((string) $item['capability'])) {
            return true;
        }

        foreach ($item['parent'] === null ? ($registered['tree'][$item['key']] ?? []) : [] as $childKey) {
            if ($can((string) $registered['items'][$childKey]['capability'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * A heading row: core prints an empty `<li>` with this id and class. A
     * divider without text is a separator, hidden from screen readers.
     *
     * @return array<int, string>
     */
    private static function headingRow(string $id, bool $divider): array
    {
        return [
            '',
            'read',
            '',
            '',
            $divider ? self::HEADING_CLASS . ' ' . self::HEADING_CLASS . '--divider wp-menu-separator' : self::HEADING_CLASS,
            $id,
            '',
        ];
    }

    /**
     * Appends a group's rows with `menu-top-first` on its first row and
     * `menu-top-last` on its last.
     *
     * @param list<array<int, string>> $menu
     * @param list<array<int, string>> $rows
     */
    private static function appendSection(array &$menu, array $rows): void
    {
        $last = count($rows) - 1;
        $rows[0][4] .= ' menu-top-first';
        $rows[$last][4] .= ' menu-top-last';

        foreach ($rows as $row) {
            $menu[] = $row;
        }
    }

    /**
     * Replaces the first text of a title with $label and drops the rest of
     * the text, outside badges and icons. Surrounding whitespace is kept.
     */
    private static function replaceText(\DOMDocument $doc, \DOMNode $node, string $label, bool &$placed): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMText) {
                $text = (string) $child->nodeValue;

                if (trim($text) === '') {
                    continue;
                }

                if ($placed) {
                    $node->removeChild($child);
                    continue;
                }

                preg_match('/^(\s*).*?(\s*)$/su', $text, $space);
                $node->replaceChild($doc->createTextNode(($space[1] ?? '') . $label . ($space[2] ?? '')), $child);
                $placed = true;
                continue;
            }

            if ($child instanceof \DOMElement && !MenuSnapshot::isBadge($child)) {
                self::replaceText($doc, $child, $label, $placed);
            }
        }
    }
}
