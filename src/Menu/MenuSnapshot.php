<?php

declare(strict_types=1);

namespace WicketAdminHub\Menu;

// No direct access
defined('ABSPATH') || exit;

/**
 * Every registered admin menu item, as a keyed tree (stories 1.1, 1.8).
 *
 * capture() copies `$menu` and `$submenu` at `admin_menu` PHP_INT_MAX, after
 * every plugin has registered its pages. The copy is taken before core prunes
 * the menu by capability, so a super-admin's snapshot holds every item. The
 * tree is built from the copy on first use. Nothing here changes the globals
 * or what anyone sees. MenuRenderer (HM-07) runs the same build() over the
 * pruned globals, without sources, to draw the sidebar.
 *
 * Item shape (top-level items in sidebar position order, sub-items in
 * registration order):
 *
 *     key:        top-level slug, or `parent|slug` (MenuKeys::canonical())
 *     slug:       the registered slug, entities decoded
 *     title:      the registered title HTML, badges included
 *     name:       the plain name: title text without badges, icons or markup
 *     capability: the registered capability
 *     url:        where WordPress links it, relative to wp-admin
 *     parent:     parent item key, or null for a top-level item
 *     source:     {type: core|plugin|mu-plugin|theme, id}, or null if unknown
 *     children:   list<Item> (top-level items only)
 *
 * Key rules (docs/plans/menus-tab.md, "Saved data", and M0 finding 8):
 *
 * - HTML entities are decoded (`&amp;` becomes `&`) and the `return` argument
 *   is dropped (`customize.php?return=…` changes on every request).
 * - Keys go through MenuKeys::canonical(), so HPOS and legacy order screens
 *   share one key. When two entries end up with the same key, the first wins.
 * - Separators, entries with an empty slug or no visible name, and sub-items
 *   whose parent is not a top-level item are left out: none of them shows in
 *   the sidebar.
 *
 * Source plugin, first match:
 *
 * 1. A plugin page: the file of its page callback (callbackFile()).
 * 2. A link to a plugin page by URL (`admin.php?page=…`): the same, for the
 *    page named in `page`.
 * 3. A post type or taxonomy screen: the file that called
 *    register_post_type() or register_taxonomy(), recorded as each registers.
 *    Built-in types and taxonomies are core.
 * 4. A file in wp-admin: core. A file in the plugins folder (old-style
 *    plugin pages such as WPML's): that plugin.
 * 5. A top-level item with no source of its own takes its first sub-item's.
 *
 * `id` is the plugin basename for an active plugin (`woocommerce/woocommerce.php`),
 * else the plugin folder; the first path part for an mu-plugin; the theme
 * folder for a theme; `wordpress` for core.
 *
 * Limits: page callbacks are only hooked for users who can open the page, so
 * other users get fewer sources. A page rendered by a shared library
 * reports the plugin whose copy of the library loaded first (the Hub's own
 * settings page, drawn by HyperFields, can report Account Centre), and
 * `wc-admin` pages report WooCommerce.
 */
final class MenuSnapshot
{
    /** Classes that mark a title element as a badge, not part of the name. */
    private const BADGE_CLASSES = ['awaiting-mod', 'update-plugins'];

    /** Title elements whose text is never part of the name. */
    private const SKIP_TAGS = ['svg', 'img', 'script', 'style'];

    /** @var array<int|string, array<int, mixed>>|null `$menu` at capture. */
    private ?array $menu = null;

    /** @var array<string, array<int|string, array<int, mixed>>> `$submenu` at capture. */
    private array $submenu = [];

    /** @var array<string, string> Post type => file that registered it. */
    private array $postTypeFiles = [];

    /** @var array<string, string> Taxonomy => file that registered it. */
    private array $taxonomyFiles = [];

    /** @var array<string, bool> Filesystem checks, memoized for the request. */
    private static array $fs = [];

    /** @var list<array{0: string, 1: string}>|null [source type, folder] pairs, memoized for the request. */
    private static ?array $roots = null;

    /** @var list<mixed>|null Active plugin basenames, memoized for the request. */
    private static ?array $activePlugins = null;

    /** @var array<string, array{type: string, id: string}|null> File => source, memoized for the request. */
    private static array $sources = [];

    /** @var array<string, string>|null Symlink target => plugin folder path, memoized for the request. */
    private static ?array $pluginPaths = null;

    /** @var list<array<string, mixed>>|null Built tree, memoized. */
    private ?array $tree = null;

    /** @var array<string, array<string, mixed>>|null Key => item, memoized. */
    private ?array $items = null;

    /**
     * Hooks in on admin page loads only. AJAX requests never build a menu.
     */
    public function __construct()
    {
        if (!is_admin() || wp_doing_ajax()) {
            return;
        }

        add_action('registered_post_type', [$this, 'record_post_type']);
        add_action('registered_taxonomy', [$this, 'record_taxonomy']);
        add_action('admin_menu', [$this, 'capture'], PHP_INT_MAX);
    }

    /**
     * Records which file registered a post type, for its source plugin.
     *
     * @wp-hook registered_post_type
     */
    public function record_post_type($postType): void
    {
        $file = self::callerOf('register_post_type');

        if ($file !== null && is_string($postType)) {
            $this->postTypeFiles[$postType] = $file;
        }
    }

    /**
     * Records which file registered a taxonomy, for its source plugin.
     *
     * @wp-hook registered_taxonomy
     */
    public function record_taxonomy($taxonomy): void
    {
        $file = self::callerOf('register_taxonomy');

        if ($file !== null && is_string($taxonomy)) {
            $this->taxonomyFiles[$taxonomy] = $file;
        }
    }

    /**
     * Copies the registered menus. The tree is built on first use.
     *
     * @wp-hook admin_menu PHP_INT_MAX
     */
    public function capture(): void
    {
        global $menu, $submenu;

        $this->menu = is_array($menu) ? $menu : [];
        $this->submenu = is_array($submenu) ? $submenu : [];
        $this->tree = null;
        $this->items = null;
    }

    /**
     * Whether the menus were captured on this request.
     */
    public function isCaptured(): bool
    {
        return $this->menu !== null;
    }

    /**
     * Top-level items in sidebar position order, each with its sub-items.
     * Empty before `admin_menu` has run.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        if ($this->tree === null) {
            $this->tree = $this->menu === null
                ? []
                : self::build($this->menu, $this->submenu, $this->postTypeFiles, $this->taxonomyFiles);
        }

        return $this->tree;
    }

    /**
     * Every item and sub-item by key, in tree order. Sub-items have no
     * `children`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function items(): array
    {
        if ($this->items === null) {
            $this->items = [];

            foreach ($this->tree() as $item) {
                $children = $item['children'];
                unset($item['children']);
                $this->items[$item['key']] = $item;

                foreach ($children as $child) {
                    $this->items[$child['key']] = $child;
                }
            }
        }

        return $this->items;
    }

    /**
     * One item or sub-item by key, or null if it is not registered.
     *
     * @return array<string, mixed>|null
     */
    public function item(string $key): ?array
    {
        return $this->items()[$key] ?? null;
    }

    /**
     * Builds the tree from `$menu` and `$submenu` in the shape WordPress
     * registers them. Reads `$admin_page_hooks`, `$_wp_real_parent_file` and
     * `$wp_filter` for plugin pages; changes nothing.
     *
     * @param array<int|string, mixed> $menu
     * @param array<string, mixed> $submenu
     * @param array<string, string> $postTypeFiles Post type => registering file.
     * @param array<string, string> $taxonomyFiles Taxonomy => registering file.
     * @param bool $withSources False skips source detection (`source` is null):
     *                          the renderer needs keys, titles and URLs only.
     * @return list<array<string, mixed>>
     */
    public static function build(array $menu, array $submenu, array $postTypeFiles = [], array $taxonomyFiles = [], bool $withSources = true): array
    {
        // Sidebar order: WordPress sorts positions with strnatcasecmp() after admin_menu.
        uksort($menu, static fn ($a, $b): int => strnatcasecmp((string) $a, (string) $b));

        $files = ['post_type' => $postTypeFiles, 'taxonomy' => $taxonomyFiles];
        $seen = [];
        $tree = [];

        foreach ($menu as $row) {
            if (!is_array($row) || !self::isMenuRow($row) || str_contains((string) ($row[4] ?? ''), 'wp-menu-separator')) {
                continue;
            }

            $slug = (string) $row[2];
            $name = self::plainName((string) ($row[0] ?? ''));
            $key = self::keyOf($slug);

            if ($name === '' || isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $subRows = array_values(array_filter(
                is_array($submenu[$slug] ?? null) ? $submenu[$slug] : [],
                static fn ($sub): bool => is_array($sub) && self::isMenuRow($sub)
            ));

            // Like _wp_menu_output(): a parent links to its first sub-item,
            // and that sub-item decides whether the parent's plugin pages
            // load under admin.php.
            $first = isset($subRows[0][2]) ? (string) $subRows[0][2] : null;
            $adminIsParent = $first !== null
                ? self::isPluginPage($first, $slug)
                : self::isPluginPage($slug, 'admin.php');
            $linkSlug = $first ?? $slug;

            $children = [];
            foreach ($subRows as $sub) {
                $subSlug = (string) $sub[2];
                $subName = self::plainName((string) ($sub[0] ?? ''));
                $subKey = self::keyOf($subSlug, $slug);

                if ($subName === '' || isset($seen[$subKey])) {
                    continue;
                }

                $seen[$subKey] = true;
                $children[] = [
                    'key' => $subKey,
                    'slug' => self::decode($subSlug),
                    'title' => (string) ($sub[0] ?? ''),
                    'name' => $subName,
                    'capability' => (string) ($sub[1] ?? ''),
                    'url' => self::subItemUrl($subSlug, $slug, $adminIsParent),
                    'parent' => $key,
                    'source' => $withSources ? self::source($subSlug, $slug, $files) : null,
                ];
            }

            $source = $withSources ? self::source($slug, 'admin.php', $files) : null;
            if ($source === null && $withSources) {
                foreach ($children as $child) {
                    if ($child['source'] !== null) {
                        $source = $child['source'];
                        break;
                    }
                }
            }

            $tree[] = [
                'key' => $key,
                'slug' => self::decode($slug),
                'title' => (string) ($row[0] ?? ''),
                'name' => $name,
                'capability' => (string) ($row[1] ?? ''),
                'url' => self::decode($adminIsParent ? 'admin.php?page=' . $linkSlug : $linkSlug),
                'parent' => null,
                'source' => $source,
                'children' => $children,
            ];
        }

        return $tree;
    }

    /**
     * The menu key of a registered entry: the top-level slug, or
     * `parent|slug` for a sub-item, normalized and canonical.
     *
     * @param string $slug The entry's registered slug.
     * @param string|null $parent The registered parent slug, for a sub-item.
     */
    public static function keyOf(string $slug, ?string $parent = null): string
    {
        $key = self::normalizeSlug($slug);

        return MenuKeys::canonical($parent === null ? $key : self::normalizeSlug($parent) . '|' . $key);
    }

    /**
     * A menu key from a registered slug: entities decoded, `return` dropped.
     */
    public static function normalizeSlug(string $slug): string
    {
        $slug = trim(self::decode($slug));
        $pos = strpos($slug, '?');

        if ($pos === false) {
            return $slug;
        }

        $args = array_filter(
            explode('&', substr($slug, $pos + 1)),
            static fn (string $arg): bool => $arg !== '' && strtok($arg, '=') !== 'return'
        );

        return substr($slug, 0, $pos) . ($args === [] ? '' : '?' . implode('&', $args));
    }

    /**
     * The plain name of a menu title: its text without badges, icons or
     * markup, whitespace collapsed.
     */
    public static function plainName(string $title): string
    {
        // Decode first: core esc_attr()s post type menu names, so a badge in
        // one arrives as `&lt;span …&gt;`.
        $title = self::decode($title);

        if (!str_contains($title, '<')) {
            return self::collapse($title);
        }

        if (!class_exists(\DOMDocument::class)) {
            return self::collapse(strip_tags($title));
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

        return $root === null
            ? self::collapse(strip_tags($title))
            : self::collapse(self::textWithoutBadges($root));
    }

    /**
     * Whether a row has the slug WordPress needs to print it.
     *
     * @param array<int, mixed> $row
     */
    private static function isMenuRow(array $row): bool
    {
        return isset($row[2]) && is_scalar($row[2]) && trim((string) $row[2]) !== '';
    }

    /**
     * Text of a title node, minus badge, icon and script elements.
     */
    private static function textWithoutBadges(\DOMNode $node): string
    {
        $text = '';

        foreach ($node->childNodes as $child) {
            if ($child instanceof \DOMText) {
                $text .= $child->nodeValue;
                continue;
            }

            if (!$child instanceof \DOMElement || self::isBadge($child)) {
                continue;
            }

            $text .= ' ' . self::textWithoutBadges($child) . ' ';
        }

        return $text;
    }

    /**
     * Count bubbles (`awaiting-mod`, `update-plugins`, `*-count`, `*-badge`),
     * icons and scripts: title elements that are not part of the name. The
     * renderer keeps them when it renames an item.
     */
    public static function isBadge(\DOMElement $el): bool
    {
        if (in_array(strtolower($el->tagName), self::SKIP_TAGS, true)) {
            return true;
        }

        foreach (preg_split('/\s+/', $el->getAttribute('class')) ?: [] as $class) {
            $class = strtolower($class);

            if (in_array($class, self::BADGE_CLASSES, true) || preg_match('/(^|-)(count|counter|badge)(-|$)/', $class)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where core's `_wp_menu_output()` links a sub-item, relative to wp-admin.
     */
    private static function subItemUrl(string $slug, string $parent, bool $adminIsParent): string
    {
        if (!self::isPluginPage($slug, $parent)) {
            return self::decode($slug);
        }

        $parentFile = self::fileOf($parent);
        $underParent = ($parentFile !== '' && self::exists(ABSPATH . 'wp-admin/' . $parentFile))
            || (!$adminIsParent && self::exists(WP_PLUGIN_DIR . '/' . $parentFile) && !self::exists(WP_PLUGIN_DIR . '/' . $parent, true));

        $base = $underParent ? self::decode($parent) : 'admin.php';

        return $base . (str_contains($base, '?') ? '&' : '?') . 'page=' . self::decode($slug);
    }

    /**
     * Core's test for a page that loads through `?page=`: a hooked plugin
     * page, or a file in the plugins folder that is not a wp-admin file.
     */
    private static function isPluginPage(string $slug, string $parent): bool
    {
        if (self::pageHook($slug, $parent) !== null) {
            return true;
        }

        $file = self::fileOf($slug);

        return $slug !== 'index.php'
            && $file !== ''
            && !self::exists(ABSPATH . 'wp-admin/' . $file)
            && self::exists(WP_PLUGIN_DIR . '/' . $file);
    }

    /**
     * The page hook name, if a callback is hooked to it. Mirrors
     * get_plugin_page_hookname() without guessing the current page's parent,
     * which would write `$parent_file` during admin_menu.
     */
    private static function pageHook(string $slug, string $parent): ?string
    {
        global $admin_page_hooks, $_wp_real_parent_file, $wp_filter;

        $hooks = is_array($admin_page_hooks) ? $admin_page_hooks : [];

        if ($parent !== '' && $parent !== 'admin.php' && is_array($_wp_real_parent_file)) {
            $parent = $_wp_real_parent_file[$parent] ?? $parent;
        }

        $type = isset($hooks[$slug]) ? 'toplevel' : ($hooks[$parent] ?? 'admin');
        $hook = $type . '_page_' . preg_replace('!\.php!', '', $slug);

        return isset($wp_filter[$hook]) && !empty($wp_filter[$hook]->callbacks) ? $hook : null;
    }

    /**
     * The source of one entry, or null if it can't be told.
     *
     * @param array{post_type: array<string, string>, taxonomy: array<string, string>} $files
     * @return array{type: string, id: string}|null
     */
    private static function source(string $slug, string $parent, array $files): ?array
    {
        $hook = self::pageHook($slug, $parent);
        if ($hook !== null) {
            return self::sourceOfFile(self::callbackFile($hook));
        }

        $args = [];
        $decoded = self::decode($slug);
        $pos = strpos($decoded, '?');
        if ($pos !== false) {
            parse_str(substr($decoded, $pos + 1), $args);
        }

        // A link to a plugin page by URL (`admin.php?page=wc-settings&tab=…`).
        $page = $args['page'] ?? null;
        if (is_string($page) && $page !== '') {
            $hook = self::anyPageHook($page);

            return $hook !== null ? self::sourceOfFile(self::callbackFile($hook)) : null;
        }

        // A taxonomy screen belongs to its taxonomy first, then its post type:
        // Tags under Events is The Events Calendar's, not core's. Core only
        // when every type named is built in. A type nobody recorded is
        // unknown, not core.
        $named = 0;
        $builtin = 0;
        foreach (['taxonomy' => 'get_taxonomy', 'post_type' => 'get_post_type_object'] as $arg => $getter) {
            $name = $args[$arg] ?? null;

            if (!is_string($name) || $name === '') {
                continue;
            }

            $named++;
            $object = function_exists($getter) ? $getter($name) : null;
            if (is_object($object) && !empty($object->_builtin)) {
                $builtin++;
                continue;
            }

            if (isset($files[$arg][$name])) {
                return self::sourceOfFile($files[$arg][$name]);
            }
        }

        if ($named > 0) {
            return $builtin === $named ? self::core() : null;
        }

        $file = self::fileOf($slug);

        if ($file === '') {
            return null;
        }

        if (self::exists(ABSPATH . 'wp-admin/' . $file)) {
            return self::core();
        }

        // An old-style plugin page: the slug is a file in the plugins folder.
        return defined('WP_PLUGIN_DIR') && self::exists(WP_PLUGIN_DIR . '/' . $file) && !self::exists(WP_PLUGIN_DIR . '/' . $file, true)
            ? self::sourceOfFile(WP_PLUGIN_DIR . '/' . $file)
            : null;
    }

    /**
     * The hooked page hook for a `?page=` value under any parent, or null.
     */
    private static function anyPageHook(string $page): ?string
    {
        global $admin_page_hooks, $wp_filter;

        $name = preg_replace('!\.php!', '', $page);
        $types = array_unique(array_merge(['toplevel'], array_values(is_array($admin_page_hooks) ? $admin_page_hooks : []), ['admin']));

        foreach ($types as $type) {
            $hook = $type . '_page_' . $name;

            if (isset($wp_filter[$hook]) && !empty($wp_filter[$hook]->callbacks)) {
                return $hook;
            }
        }

        return null;
    }

    /**
     * The file that holds a page hook's page callback.
     *
     * add_menu_page() and add_submenu_page() hook it at priority 10 when the
     * page registers, during admin_menu. Plugins that listen on the same
     * page hook add theirs earlier (WooCommerce Subscriptions on `wc-status`),
     * so the page callback is the last one at priority 10. With nothing at
     * 10, the first callback at any priority.
     */
    private static function callbackFile(string $hook): ?string
    {
        global $wp_filter;

        $byPriority = (array) $wp_filter[$hook]->callbacks;
        $entries = isset($byPriority[10]) && is_array($byPriority[10])
            ? array_reverse($byPriority[10])
            : (array) reset($byPriority);
        $entry = reset($entries);
        $callback = is_array($entry) ? ($entry['function'] ?? null) : null;

        try {
            if (is_string($callback) && str_contains($callback, '::')) {
                $callback = explode('::', $callback, 2);
            }

            if ($callback instanceof \Closure || (is_string($callback) && function_exists($callback))) {
                return (new \ReflectionFunction($callback))->getFileName() ?: null;
            }

            if (is_array($callback) && count($callback) === 2 && (is_object($callback[0]) || is_string($callback[0]))) {
                return (new \ReflectionMethod($callback[0], (string) $callback[1]))->getFileName() ?: null;
            }

            if (is_object($callback) && method_exists($callback, '__invoke')) {
                return (new \ReflectionMethod($callback, '__invoke'))->getFileName() ?: null;
            }
        } catch (\ReflectionException) {
            return null;
        }

        return null;
    }

    /**
     * Who owns a PHP file: core, a plugin, an mu-plugin or a theme.
     *
     * @return array{type: string, id: string}|null
     */
    private static function sourceOfFile(?string $file): ?array
    {
        if ($file === null || $file === '') {
            return null;
        }

        if (array_key_exists($file, self::$sources)) {
            return self::$sources[$file];
        }

        return self::$sources[$file] = self::resolveSource($file);
    }

    /**
     * sourceOfFile() without the memo.
     *
     * @return array{type: string, id: string}|null
     */
    private static function resolveSource(string $file): ?array
    {
        $file = self::unSymlink(self::path($file));

        if (self::$roots === null) {
            $dirs = [
                ['mu-plugin', defined('WPMU_PLUGIN_DIR') ? WPMU_PLUGIN_DIR : null],
                ['plugin', defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : null],
                ['theme', function_exists('get_theme_root') ? get_theme_root() : null],
                ['core', ABSPATH . 'wp-includes'],
                ['core', ABSPATH . 'wp-admin'],
            ];

            // PHP reports a file by its resolved path, so a folder behind a
            // symlink is matched by its real path too.
            self::$roots = [];
            foreach ($dirs as [$type, $dir]) {
                if (!is_string($dir) || $dir === '') {
                    continue;
                }

                foreach (array_unique([$dir, (string) realpath($dir)]) as $path) {
                    if ($path !== '') {
                        self::$roots[] = [$type, rtrim(self::path($path), '/') . '/'];
                    }
                }
            }
        }

        foreach (self::$roots as [$type, $root]) {
            if (!str_starts_with($file, $root)) {
                continue;
            }

            if ($type === 'core') {
                return self::core();
            }

            $first = explode('/', substr($file, strlen($root)), 2)[0];

            return ['type' => $type, 'id' => $type === 'plugin' ? self::pluginBasename($first) : $first];
        }

        return null;
    }

    /**
     * The active plugin basename in a plugin folder, or the folder (or
     * single-file plugin) itself.
     */
    private static function pluginBasename(string $first): string
    {
        if (self::$activePlugins === null) {
            self::$activePlugins = (array) get_option('active_plugins', []);

            if (function_exists('is_multisite') && is_multisite() && function_exists('get_site_option')) {
                self::$activePlugins = array_merge(self::$activePlugins, array_keys((array) get_site_option('active_sitewide_plugins', [])));
            }
        }

        foreach (self::$activePlugins as $basename) {
            if (is_string($basename) && ($basename === $first || str_starts_with($basename, $first . '/'))) {
                return $basename;
            }
        }

        return $first;
    }

    /**
     * Maps a resolved path back into the plugins folder for symlinked
     * plugins, as plugin_basename() does.
     */
    private static function unSymlink(string $file): string
    {
        global $wp_plugin_paths;

        if (self::$pluginPaths === null) {
            self::$pluginPaths = [];
            $paths = is_array($wp_plugin_paths) ? $wp_plugin_paths : [];
            arsort($paths);

            foreach ($paths as $dir => $realDir) {
                self::$pluginPaths[rtrim(self::path((string) $realDir), '/') . '/'] = rtrim(self::path((string) $dir), '/') . '/';
            }
        }

        foreach (self::$pluginPaths as $realDir => $dir) {
            if (str_starts_with($file, $realDir)) {
                return $dir . substr($file, strlen($realDir));
            }
        }

        return $file;
    }

    /**
     * The file that called $function, from the current stack.
     */
    private static function callerOf(string $function): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            if (($frame['function'] ?? '') === $function && !isset($frame['class'])) {
                return $frame['file'] ?? null;
            }
        }

        return null;
    }

    /**
     * file_exists() (or is_dir() with $dir), memoized for the request. The
     * build asks about the same few files once per sub-item.
     */
    private static function exists(string $path, bool $dir = false): bool
    {
        $key = ($dir ? 'd:' : 'f:') . $path;

        return self::$fs[$key] ??= $dir ? is_dir($path) : file_exists($path);
    }

    /** @return array{type: string, id: string} */
    private static function core(): array
    {
        return ['type' => 'core', 'id' => 'wordpress'];
    }

    /** The file part of a slug: everything before `?`. */
    private static function fileOf(string $slug): string
    {
        $pos = strpos($slug, '?');

        return $pos === false ? $slug : substr($slug, 0, $pos);
    }

    /** Forward slashes, no doubled slashes (wp_normalize_path(), trimmed). */
    private static function path(string $path): string
    {
        return (string) preg_replace('|(?<=.)/+|', '/', str_replace('\\', '/', $path));
    }

    private static function decode(string $value): string
    {
        return html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function collapse(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
