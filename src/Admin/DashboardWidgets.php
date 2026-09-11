<?php

declare(strict_types=1);

namespace WicketAdminHub\Admin;

use Throwable;

/**
 * Adds Wicket MDP dashboard widgets to wp-admin.
 *
 * Mirrors the MDP web-admin home (wicket-admin-react):
 *   - Wicket Overview: People / Organizations / Groups stat tiles.
 *   - Touchpoints: total, avg monthly, top month, top service (no chart).
 *   - My To-Do's: the current user's pending MDP todos.
 *
 * Data comes from the MDP API via the base-plugin client
 * (wicket_api_client() / wicket_api_client_current_user()). Every widget
 * caches its result in a transient so the dashboard stays fast and the MDP
 * API is not hit on every load. Failed fetches are never cached.
 *
 * Endpoints mirror the admin-react dashboard:
 *   GET /people?page[size]=1                                  -> meta.page.total_items
 *   GET /people?filter[has_active_membership_assignment]=true  -> active members
 *   same pair against /organizations
 *   GET /group_members?page[size]=1, GET /groups?page[size]=1  -> groups panel
 *   GET /touchpoints_stats?page[size]=12                       -> monthly buckets + meta.totalInPeriod
 *   GET /todos?filter[assigned_to_uuid_eq]=..&filter[status_not_eq]=completed
 */
final class DashboardWidgets
{
    /** Capability required to see the org-wide widgets. */
    private const CAPABILITY = 'manage_options';

    /** Cache window for all MDP widget data (seconds). */
    private const CACHE_TTL = 1800;

    /** How many months of touchpoint buckets to pull. */
    private const TOUCHPOINT_MONTHS = 12;

    /** Max todos to list in the widget. */
    private const TODOS_LIMIT = 20;

    public function __construct()
    {
        add_action('wp_dashboard_setup', [$this, 'register_widgets']);
    }

    /**
     * Register all MDP widgets on the dashboard.
     *
     * LeanAdmin strips the default widgets and forces a 2-column layout, so
     * these three are the whole dashboard and naturally land at the top.
     */
    public function register_widgets(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }

        wp_add_dashboard_widget(
            'wicket-mdp-overview',
            __('Wicket Overview', 'wicket-wp-admin-hub'),
            [$this, 'render_overview'],
            null,
            null,
            'normal',
        );

        wp_add_dashboard_widget(
            'wicket-mdp-launch',
            __('Wicket MDP', 'wicket-wp-admin-hub'),
            [$this, 'render_launch'],
            null,
            null,
            'normal',
        );

        wp_add_dashboard_widget(
            'wicket-mdp-touchpoints',
            __('Touchpoints', 'wicket-wp-admin-hub'),
            [$this, 'render_touchpoints'],
            null,
            null,
            'normal',
        );

        wp_add_dashboard_widget(
            'wicket-mdp-todos',
            __("My To-Do's", 'wicket-wp-admin-hub'),
            [$this, 'render_todos'],
            null,
            null,
            'normal',
        );

        // Force our normal-column widgets into a stable order: Overview,
        // MDP launch, Touchpoints. Saved per-user order only applies to IDs
        // the user already reordered, so fresh widgets follow this list.
        $this->order_normal_widgets([
            'wicket-mdp-overview',
            'wicket-mdp-launch',
            'wicket-mdp-touchpoints',
            'wicket-mdp-todos',
        ]);
    }

    // ---------------------------------------------------------------------
    // MDP launch widget (position 2)
    // ---------------------------------------------------------------------

    public function render_launch(): void
    {
        $url = $this->mdp_admin_url();

        echo '<div class="wicket-mdp-launchpad">';
        
        // Launchpad Header
        echo '<div class="wicket-mdp-launchpad__header">';
        echo '<div class="wicket-mdp-launchpad__title">';
        echo '<span class="dashicons dashicons-controls-play"></span>';
        echo esc_html__('Quick Launchpad', 'wicket-wp-admin-hub');
        echo '</div>';

        if ($url !== '') {
            printf(
                '<a class="button button-primary wicket-mdp-launch__btn" href="%s" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-external"></span> %s</a>',
                esc_url($url),
                esc_html__('Open MDP Web App', 'wicket-wp-admin-hub'),
            );
        }
        echo '</div>';

        // Shortcut tiles
        $tiles = [
            [
                'title' => __('Memberships', 'wicket-wp-admin-hub'),
                'desc' => __('Manage member tiers & renewals', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-id-alt',
                'url' => admin_url('admin.php?page=wicket_member_wp'),
            ],
            [
                'title' => __('Orders', 'wicket-wp-admin-hub'),
                'desc' => __('View & process store transactions', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-clipboard',
                'url' => admin_url('admin.php?page=wc-orders'),
            ],
            [
                'title' => __('Subscriptions', 'wicket-wp-admin-hub'),
                'desc' => __('Recurring member subscriptions', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-update',
                'url' => admin_url('admin.php?page=wc-orders--shop_subscription'),
            ],
            [
                'title' => __('Org Rosters', 'wicket-wp-admin-hub'),
                'desc' => __('Organization roster management', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-groups',
                'url' => admin_url('admin.php?page=wicket-aorm'),
            ],
            [
                'title' => __('Financial Mapping', 'wicket-wp-admin-hub'),
                'desc' => __('GL codes & revenue deferral', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-chart-bar',
                'url' => admin_url('edit.php?post_type=product'),
            ],
            [
                'title' => __('Customers', 'wicket-wp-admin-hub'),
                'desc' => __('View member profiles & history', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-admin-users',
                'url' => admin_url('admin.php?page=wicket-customers'),
            ],
        ];

        echo '<div class="wicket-mdp-launchpad__grid">';
        foreach ($tiles as $tile) {
            printf(
                '<a class="wicket-mdp-tile" href="%s">
                    <div class="wicket-mdp-tile__icon"><span class="dashicons %s"></span></div>
                    <div class="wicket-mdp-tile__label">%s</div>
                    <div class="wicket-mdp-tile__desc">%s</div>
                </a>',
                esc_url($tile['url']),
                esc_attr($tile['icon']),
                esc_html($tile['title']),
                esc_html($tile['desc'])
            );
        }
        echo '</div>'; // .wicket-mdp-launchpad__grid
        echo '</div>'; // .wicket-mdp-launchpad
    }

    /**
     * The active environment's MDP web-admin URL.
     * Resolved via the base plugin's get_wicket_settings(), which honors the
     * selected prod/stage environment. Empty when unset or invalid.
     */
    private function mdp_admin_url(): string
    {
        if (!function_exists('get_wicket_settings')) {
            return '';
        }

        $settings = get_wicket_settings();
        $url = isset($settings['wicket_admin']) && is_string($settings['wicket_admin'])
            ? trim($settings['wicket_admin'])
            : '';

        return $url !== '' && esc_url_raw($url) !== '' ? $url : '';
    }

    /**
     * Reorder the dashboard's normal-column metaboxes to the given sequence.
     *
     * IDs in the list that are not registered are skipped. Any other widgets
     * (third-party) keep their place after ours.
     *
     * @param list<string> $order Widget IDs in display order.
     */
    private function order_normal_widgets(array $order): void
    {
        global $wp_meta_boxes;

        $boxes = $wp_meta_boxes['dashboard']['normal']['core'] ?? [];
        if (!is_array($boxes)) {
            return;
        }

        $reordered = [];
        foreach ($order as $id) {
            if (isset($boxes[$id])) {
                $reordered[$id] = $boxes[$id];
                unset($boxes[$id]);
            }
        }

        foreach ($boxes as $id => $box) {
            $reordered[$id] = $box;
        }

        $wp_meta_boxes['dashboard']['normal']['core'] = $reordered;
    }

    // ---------------------------------------------------------------------
    // Overview widget (People / Organizations / Groups)
    // ---------------------------------------------------------------------

    public function render_overview(): void
    {
        $stats = $this->get_stats();

        $panels = [
            'people' => [
                'title' => __('People', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-admin-users',
                'primary_label' => __('Records', 'wicket-wp-admin-hub'),
                'primary_value' => $stats['people']['total'] ?? null,
                'secondary_label' => __('Active Members', 'wicket-wp-admin-hub'),
                'secondary_value' => $stats['people']['active'] ?? null,
            ],
            'organizations' => [
                'title' => __('Organizations', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-building',
                'primary_label' => __('Records', 'wicket-wp-admin-hub'),
                'primary_value' => $stats['organizations']['total'] ?? null,
                'secondary_label' => __('Active Members', 'wicket-wp-admin-hub'),
                'secondary_value' => $stats['organizations']['active'] ?? null,
            ],
            'groups' => [
                'title' => __('Groups', 'wicket-wp-admin-hub'),
                'icon' => 'dashicons-groups',
                'primary_label' => __('Group Members', 'wicket-wp-admin-hub'),
                'primary_value' => $stats['groups']['totalMembers'] ?? null,
                'secondary_label' => __('Groups Created', 'wicket-wp-admin-hub'),
                'secondary_value' => $stats['groups']['totalGroups'] ?? null,
            ],
        ];

        echo '<div class="wicket-mdp-stats">';
        foreach ($panels as $key => $panel) {
            $total = is_int($panel['primary_value']) ? $panel['primary_value'] : null;
            $active = is_int($panel['secondary_value']) ? $panel['secondary_value'] : null;
            $pct = ($total && $total > 0 && $active !== null) ? min(100, max(5, (int) round(($active / $total) * 100))) : 60;

            echo '<div class="wicket-mdp-stat wicket-mdp-stat--' . esc_attr($key) . '">';
            echo '<div class="wicket-mdp-stat__title">';
            echo '<span class="dashicons ' . esc_attr($panel['icon']) . '"></span>';
            echo '<span>' . esc_html($panel['title']) . '</span>';
            echo '</div>';
            echo '<div class="wicket-mdp-stat__main">';
            echo '<div class="wicket-mdp-stat__count">' . esc_html($this->format_value($panel['primary_value'])) . '</div>';
            echo '<div class="wicket-mdp-stat__sub">' . esc_html($panel['primary_label']) . '</div>';
            echo '</div>';
            echo '<div class="wicket-mdp-stat__progress">';
            echo '<div class="wicket-mdp-stat__progress-fill" style="width:' . (int) $pct . '%;"></div>';
            echo '</div>';
            echo '<div class="wicket-mdp-stat__foot">';
            echo esc_html($panel['secondary_label']) . ': <strong>' . esc_html($this->format_value($panel['secondary_value'])) . '</strong>';
            echo '</div>';
            echo '</div>';
        }
        echo '</div>';

        $this->render_cache_disclaimer();
    }

    /**
     * Fetch and cache the three overview panels.
     *
     * @return array<string,array<string,int|null>>|[] Empty when the client is unavailable.
     */
    private function get_stats(): array
    {
        $cached = get_transient('wicket_admin_hub_mdp_stats');
        if (is_array($cached)) {
            return $cached;
        }

        $client = $this->client();
        if ($client === null) {
            return [];
        }

        $stats = [
            'people' => $this->fetch_panel_stats($client, '/people'),
            'organizations' => $this->fetch_panel_stats($client, '/organizations'),
            'groups' => $this->fetch_group_stats($client),
        ];

        set_transient('wicket_admin_hub_mdp_stats', $stats, self::CACHE_TTL);

        return $stats;
    }

    /**
     * Two calls: total records, then active members (has_active_membership_assignment).
     *
     * @param mixed $client \Wicket\Client instance.
     * @return array{total:int|null,active:int|null}
     */
    private function fetch_panel_stats($client, string $endpoint): array
    {
        $result = ['total' => null, 'active' => null];

        try {
            $result['total'] = $this->total_items(
                $client->get($endpoint . '?page[size]=1'),
            );
            $result['active'] = $this->total_items(
                $client->get($endpoint . '?filter[has_active_membership_assignment]=true&page[size]=1'),
            );
        } catch (Throwable $e) {
            // Leave nulls; widget shows dashes.
        }

        return $result;
    }

    /**
     * @return array{totalMembers:int|null,totalGroups:int|null}
     */
    private function fetch_group_stats($client): array
    {
        $result = ['totalMembers' => null, 'totalGroups' => null];

        try {
            $result['totalMembers'] = $this->total_items(
                $client->get('/group_members?page[size]=1'),
            );
            $result['totalGroups'] = $this->total_items(
                $client->get('/groups?page[size]=1'),
            );
        } catch (Throwable $e) {
            // Leave nulls.
        }

        return $result;
    }

    // ---------------------------------------------------------------------
    // Touchpoints widget (stats only)
    // ---------------------------------------------------------------------

    public function render_touchpoints(): void
    {
        $data = $this->get_touchpoints();

        $cells = [
            __('Total interactions', 'wicket-wp-admin-hub') => $data['total'] ?? null,
            __('Avg. Monthly Interactions', 'wicket-wp-admin-hub') => $data['avg'] ?? null,
            __('Top month', 'wicket-wp-admin-hub') => $data['topMonth'] ?? null,
            __('Top service', 'wicket-wp-admin-hub') => $data['topService'] ?? null,
        ];

        echo '<div class="wicket-mdp-touchpoints">';
        foreach ($cells as $label => $value) {
            echo '<div class="wicket-mdp-touchpoints__cell">';
            echo '<div class="wicket-mdp-touchpoints__value">' . esc_html($this->format_value($value)) . '</div>';
            echo '<div class="wicket-mdp-touchpoints__label">' . esc_html($label) . '</div>';
            echo '</div>';
        }
        echo '</div>';

        $this->render_cache_disclaimer();
    }

    /**
     * Fetch and cache touchpoint summary stats.
     *
     * The PHP API client returns raw snake_case attributes
     * (attributes.total_count, top_service_count, top_service_name) and
     * meta.total_in_period. Avg, top month, and top service are derived the
     * same way the admin-react TouchpointSummary container derives them
     * (without mirroring its latent top-month bug).
     *
     * @return array{total:int,avg:int,topMonth:string|null,topService:string|null}|[]
     */
    private function get_touchpoints(): array
    {
        $cached = get_transient('wicket_admin_hub_mdp_touchpoints');
        if (is_array($cached)) {
            return $cached;
        }

        $client = $this->client();
        if ($client === null) {
            return [];
        }

        try {
            $response = $client->get('/touchpoints_stats?page[number]=1&page[size]=' . self::TOUCHPOINT_MONTHS);
        } catch (Throwable $e) {
            return [];
        }

        $items = $response['data'] ?? [];
        if (!is_array($items) || $items === []) {
            return [];
        }

        $sum = 0;
        $topMonthDate = null;
        $topMonthValue = -1;
        $topServiceName = null;
        $topServiceValue = -1;

        foreach ($items as $item) {
            $attrs = $item['attributes'] ?? [];

            // The PHP client returns raw snake_case attributes (admin-react
            // receives camelCase via a JS transform). Use snake_case here.
            $count = is_numeric($attrs['total_count'] ?? null) ? (int) $attrs['total_count'] : 0;
            $sum += $count;

            // Busiest month = highest total_count (first wins on ties).
            if ($count > $topMonthValue) {
                $topMonthValue = $count;
                $topMonthDate = $attrs['date'] ?? null;
            }

            // Top service mirrors admin-react: the leader of the month whose
            // top-service count is highest.
            $svcCount = is_numeric($attrs['top_service_count'] ?? null) ? (int) $attrs['top_service_count'] : 0;
            if ($svcCount > $topServiceValue) {
                $topServiceValue = $svcCount;
                $topServiceName = $attrs['top_service_name'] ?? null;
            }
        }

        $data = [
            'total' => is_numeric($response['meta']['total_in_period'] ?? null)
                ? (int) $response['meta']['total_in_period']
                : $sum,
            'avg' => (int) round($sum / count($items)),
            'topMonth' => $this->format_top_month($topMonthDate),
            'topService' => $topServiceName,
        ];

        set_transient('wicket_admin_hub_mdp_touchpoints', $data, self::CACHE_TTL);

        return $data;
    }

    // ---------------------------------------------------------------------
    // My To-Do's widget (current user)
    // ---------------------------------------------------------------------

    public function render_todos(): void
    {
        $personUuid = function_exists('wicket_current_person_uuid')
            ? wicket_current_person_uuid()
            : '';

        if ($personUuid === '' || !is_string($personUuid)) {
            echo '<p class="wicket-mdp-empty">' . esc_html__('No Wicket person linked to your account.', 'wicket-wp-admin-hub') . '</p>';
            return;
        }

        $todos = $this->get_todos($personUuid);

        if ($todos === []) {
            echo '<p class="wicket-mdp-empty">' . esc_html__("You don't currently have any to-do's assigned to you.", 'wicket-wp-admin-hub') . '</p>';
            $this->render_cache_disclaimer();
            return;
        }

        echo '<ul class="wicket-mdp-todos">';
        foreach ($todos as $todo) {
            $title = $todo['title'] ?? '';
            $due = isset($todo['due_on']) && $todo['due_on'] !== '' ? $todo['due_on'] : null;
            $status = $todo['status'] ?? '';

            echo '<li class="wicket-mdp-todos__item">';
            echo '<span class="wicket-mdp-todos__title">' . esc_html($title !== '' ? $title : __('(untitled)', 'wicket-wp-admin-hub')) . '</span>';
            echo '<span class="wicket-mdp-todos__meta">';
            if ($due !== null) {
                echo '<span class="wicket-mdp-todos__due">' . esc_html(sprintf(
                    /* translators: 1: due date. */
                    __('Due %s', 'wicket-wp-admin-hub'),
                    $this->format_month($due),
                )) . '</span>';
            }
            if ($status !== '' && $status !== 'completed') {
                echo '<span class="wicket-mdp-todos__status">' . esc_html(ucfirst($status)) . '</span>';
            }
            echo '</span>';
            echo '</li>';
        }
        echo '</ul>';

        $this->render_cache_disclaimer();
    }

    /**
     * Fetch and cache the current user's pending todos (per user, per UUID).
     *
     * @return array<int,array{title:string,due_on:?string,status:string}>|[]
     */
    private function get_todos(string $personUuid): array
    {
        $cacheKey = 'wicket_admin_hub_mdp_todos_' . $personUuid;
        $cached = get_transient($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $client = $this->client_current_user();
        if ($client === null) {
            return [];
        }

        $url = '/todos?filter[assigned_to_uuid_eq]=' . rawurlencode($personUuid)
            . '&filter[status_not_eq]=completed'
            . '&sort=due_on'
            . '&page[size]=' . self::TODOS_LIMIT;

        try {
            $response = $client->get($url);
        } catch (Throwable $e) {
            return [];
        }

        $items = $response['data'] ?? [];
        $todos = [];

        foreach ($items as $item) {
            $attrs = $item['attributes'] ?? [];
            $todos[] = [
                'title' => is_string($attrs['title'] ?? null) ? $attrs['title'] : (string) ($attrs['note'] ?? ''),
                'due_on' => is_string($attrs['due_on'] ?? null) && $attrs['due_on'] !== '' ? $attrs['due_on'] : null,
                'status' => is_string($attrs['status'] ?? null) ? $attrs['status'] : '',
            ];
        }

        set_transient($cacheKey, $todos, self::CACHE_TTL);

        return $todos;
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    /**
     * Org-wide service client. Null when the base plugin is not configured.
     */
    private function client()
    {
        if (!function_exists('wicket_api_client')) {
            return null;
        }

        $client = wicket_api_client();

        return $client === false ? null : $client;
    }

    /**
     * Current-user-scoped client. Null when unavailable or unlinked.
     */
    private function client_current_user()
    {
        if (!function_exists('wicket_api_client_current_user')) {
            return null;
        }

        $client = wicket_api_client_current_user();

        return ($client === false || $client === null) ? null : $client;
    }

    /**
     * Read meta.page.total_items from a JSON:API list response.
     */
    private function total_items(mixed $response): ?int
    {
        $total = $response['meta']['page']['total_items'] ?? null;

        return is_numeric($total) ? (int) $total : null;
    }

    /**
     * Render one stat cell. Null becomes a dash, numbers are localized.
     */
    private function render_stat_cell(string $label, mixed $value): void
    {
        echo '<div class="wicket-mdp-stat__cell">';
        echo '<div class="wicket-mdp-stat__count">' . esc_html($this->format_value($value)) . '</div>';
        echo '<div class="wicket-mdp-stat__sub">' . esc_html($label) . '</div>';
        echo '</div>';
    }

    /**
     * Numbers localized, null/empty become an em dash. Strings pass through.
     */
    private function format_value(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '--';
        }

        if (is_int($value)) {
            return number_format_i18n($value);
        }

        return (string) $value;
    }

    /**
     * Format a YYYY-MM[-dd] string as a localized month label.
     * Returns '--' when the input is empty or unparseable.
     */
    private function format_month(?string $date): string
    {
        if ($date === null || $date === '') {
            return '--';
        }

        $ts = strtotime($date);

        return $ts !== false
            ? wp_date(get_option('date_format') ?: 'M Y', $ts)
            : '--';
    }

    /**
     * Format a touchpoint bucket date (YYYY-MM-DD) as a month label for the
     * "Top month" cell. Returns '--' when empty or unparseable.
     */
    private function format_top_month(?string $date): string
    {
        if ($date === null || $date === '') {
            return '--';
        }

        $ts = strtotime($date);

        return $ts !== false ? wp_date('M Y', $ts) : '--';
    }

    /**
     * Shown when the MDP client is unavailable (base plugin not configured).
     */
    private function render_unavailable(): void
    {
        echo '<p class="wicket-mdp-empty">' . esc_html__('Wicket MDP data is unavailable. Check the Wicket connection in Wicket settings.', 'wicket-wp-admin-hub') . '</p>';
    }

    /**
     * Small note that widget data is cached, so clients know it is not live.
     * Duration is derived from CACHE_TTL so the two never drift apart.
     */
    private function render_cache_disclaimer(): void
    {
        printf(
            '<p class="wicket-mdp-disclaimer">%s</p>',
            esc_html(sprintf(
                /* translators: 1: cache duration in minutes. */
                __('Data is cached and refreshed every %d minutes.', 'wicket-wp-admin-hub'),
                (int) (self::CACHE_TTL / 60),
            )),
        );
    }
}
