<?php

declare(strict_types=1);

namespace WicketAdminHub;

/**
 * Central decision layer for whether the Admin Hub redesign runs for a user.
 *
 * Two inputs, one answer:
 *   1. Per-user opt-out (profile checkbox) -> user meta `wicket_admin_hub_enabled`.
 *      Absent means ON (redesign enabled by default). '0' means opted out.
 *   2. Per-role disable (Settings page) -> option `wicket_admin_hub_disabled_roles`,
 *      an array of role keys. A user in any disabled role gets the redesign off.
 *
 * The composition root (WicketAdminHub::setup) calls isEnabledForUser() once and
 * skips registering LeanAdmin when it returns false. Login-page branding has
 * no user context and stays global, so it is not routed through here.
 */
final class Settings
{
    /** User meta key: '1' enabled, '0' opted out, absent = enabled (default). */
    public const META_ENABLED = 'wicket_admin_hub_enabled';

    /** User meta key: theme mode preference ('default', 'dark', 'light', 'system'). */
    public const META_THEME_MODE = 'wicket_admin_hub_theme_mode';

    /** Option key: array of role keys the redesign is disabled for. */
    public const OPTION_DISABLED_ROLES = 'wicket_admin_hub_disabled_roles';

    /** Option key: default colour mode for the site ('dark', 'light', 'system'). */
    public const OPTION_COLOR_MODE = 'wicket_admin_hub_color_mode';

    /** Nonce action for the profile field. */
    private const PROFILE_NONCE_ACTION = 'wicket_admin_hub_profile';

    /** Nonce field name for the profile field. */
    private const PROFILE_NONCE_NAME = 'wicket_admin_hub_profile_nonce';

    /** Nonce action for the settings page. */
    public const SETTINGS_NONCE_ACTION = 'wicket_admin_hub_settings';

    /** Nonce field name for the settings page. */
    public const SETTINGS_NONCE_NAME = 'wicket_admin_hub_settings_nonce';

    /** Nonce action for theme switching AJAX. */
    public const THEME_NONCE_ACTION = 'wicket_admin_hub_theme';

    /**
     * Memoized result of isEnabledForUser() per request.
     *
     * @var array<int,bool> keyed by user id
     */
    private static array $cache = [];

    public function __construct()
    {
        // Per-user opt-out field on the user's own profile and on edit-user.
        add_action('show_user_profile', [$this, 'renderProfileField']);
        add_action('edit_user_profile', [$this, 'renderProfileField']);

        // Persist the per-user opt-out.
        add_action('personal_options_update', [$this, 'saveProfileField']);
        add_action('edit_user_profile_update', [$this, 'saveProfileField']);

        // Ajax endpoint to switch theme mode live.
        add_action('wp_ajax_wicket_admin_hub_set_theme', [$this, 'handleAjaxSetTheme']);
    }

    /**
     * Does the current user get the Admin Hub redesign?
     *
     * Returns true by default. False only when the user explicitly opted out
     * OR their role is on the disabled list. Memoized per user per request.
     */
    public static function isEnabledForUser(?int $userId = null): bool
    {
        $userId = $userId ?? get_current_user_id();

        // No user (login page, cron, REST unauthenticated) -> nothing to disable.
        if ($userId <= 0) {
            return true;
        }

        if (isset(self::$cache[$userId])) {
            return self::$cache[$userId];
        }

        $enabled = self::userEnabled($userId) && !self::userRoleDisabled($userId);
        self::$cache[$userId] = $enabled;

        return $enabled;
    }

    /**
     * Per-user choice. Absent meta = enabled (default on).
     */
    public static function userEnabled(int $userId): bool
    {
        $value = get_user_meta($userId, self::META_ENABLED, true);

        // Empty (not set yet) defaults to enabled.
        return $value !== '0';
    }

    /**
     * Is any of the user's roles on the disabled list?
     */
    public static function userRoleDisabled(int $userId): bool
    {
        $user = get_userdata($userId);
        if (!$user instanceof \WP_User || empty($user->roles)) {
            return false;
        }

        $disabled = self::getDisabledRoles();

        return (bool) array_intersect(array_values($user->roles), $disabled);
    }

    /**
     * List of role keys the redesign is disabled for.
     *
     * @return string[]
     */
    public static function getDisabledRoles(): array
    {
        $roles = get_option(self::OPTION_DISABLED_ROLES, []);
        if (!is_array($roles)) {
            return [];
        }

        // Normalize: keep only non-empty string values.
        $clean = [];
        foreach ($roles as $role) {
            if (is_string($role) && $role !== '') {
                $clean[] = $role;
            }
        }

        return $clean;
    }

    /**
     * Get site default colour mode ('dark', 'light', 'system').
     */
    public static function getColorMode(): string
    {
        $mode = get_option(self::OPTION_COLOR_MODE, 'dark');
        return in_array($mode, ['dark', 'light', 'system'], true) ? $mode : 'dark';
    }

    /**
     * Get user colour mode preference.
     *
     * Returns 'default' if user inherits site default, or 'dark', 'light', 'system'.
     */
    public static function getUserColorMode(?int $userId = null): string
    {
        $userId = $userId ?? get_current_user_id();
        if ($userId <= 0) {
            return 'default';
        }

        $meta = get_user_meta($userId, self::META_THEME_MODE, true);
        return in_array($meta, ['dark', 'light', 'system'], true) ? $meta : 'default';
    }

    /**
     * Get resolved color mode for a user ('dark', 'light', or 'system').
     */
    public static function getEffectiveColorMode(?int $userId = null): string
    {
        $userMode = self::getUserColorMode($userId);
        if ($userMode !== 'default') {
            return $userMode;
        }

        return self::getColorMode();
    }

    /**
     * Handle AJAX request to switch current user's theme mode.
     */
    public function handleAjaxSetTheme(): void
    {
        check_ajax_referer(self::THEME_NONCE_ACTION, 'nonce');

        $userId = get_current_user_id();
        if ($userId <= 0) {
            wp_send_json_error(['message' => __('Not logged in', 'wicket-wp-admin-hub')], 403);
        }

        $theme = sanitize_text_field(wp_unslash($_POST['theme'] ?? ''));
        if (!in_array($theme, ['dark', 'light', 'system'], true)) {
            wp_send_json_error(['message' => __('Invalid theme mode', 'wicket-wp-admin-hub')], 400);
        }

        update_user_meta($userId, self::META_THEME_MODE, $theme);

        wp_send_json_success(['theme' => $theme]);
    }

    /**
     * Render the per-user opt-out checkbox and theme mode preference on the profile screen.
     *
     * @param \WP_User $user
     */
    public function renderProfileField(\WP_User $user): void
    {
        // Only offer the toggle where it can take effect: users who actually
        // see wp-admin. Super admins on multisite still see it.
        if (!user_can($user, 'read')) {
            return;
        }

        $enabled = self::userEnabled((int) $user->ID);
        $themeMode = self::getUserColorMode((int) $user->ID);
        ?>
		<h2><?php echo esc_html__('Wicket Admin Hub', 'wicket-wp-admin-hub'); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="wicket_admin_hub_enabled"><?php echo esc_html__('Use Wicket admin redesign', 'wicket-wp-admin-hub'); ?></label>
				</th>
				<td>
					<?php wp_nonce_field(self::PROFILE_NONCE_ACTION, self::PROFILE_NONCE_NAME); ?>
					<label for="wicket_admin_hub_enabled">
						<input
							type="checkbox"
							id="wicket_admin_hub_enabled"
							name="<?php echo esc_attr(self::META_ENABLED); ?>"
							value="1"
							<?php checked($enabled); ?>
						>
						<?php echo esc_html__('Apply the lean, Wicket-branded admin experience. Uncheck to use the default WordPress admin.', 'wicket-wp-admin-hub'); ?>
					</label>
					<?php if (self::userRoleDisabled((int) $user->ID)) : ?>
						<p class="description">
							<?php
                            echo esc_html__(
                                'Note: your role is currently disabled from the redesign in the Wicket Hub settings, so unchecking this has no effect until that is lifted.',
                                'wicket-wp-admin-hub'
                            );
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="wicket_admin_hub_theme_mode"><?php echo esc_html__('Colour mode preference', 'wicket-wp-admin-hub'); ?></label>
				</th>
				<td>
					<select id="wicket_admin_hub_theme_mode" name="<?php echo esc_attr(self::META_THEME_MODE); ?>">
						<option value="default" <?php selected($themeMode, 'default'); ?>><?php echo esc_html__('Follow site default', 'wicket-wp-admin-hub'); ?></option>
						<option value="dark" <?php selected($themeMode, 'dark'); ?>><?php echo esc_html__('Dark Mode', 'wicket-wp-admin-hub'); ?></option>
						<option value="light" <?php selected($themeMode, 'light'); ?>><?php echo esc_html__('Light Mode', 'wicket-wp-admin-hub'); ?></option>
						<option value="system" <?php selected($themeMode, 'system'); ?>><?php echo esc_html__('Match Browser', 'wicket-wp-admin-hub'); ?></option>
					</select>
					<p class="description">
						<?php echo esc_html__('Choose whether you prefer Dark Mode or Light Mode across the WordPress admin.', 'wicket-wp-admin-hub'); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
    }

    /**
     * Persist the per-user opt-out and theme mode.
     *
     * @param int $userId
     */
    public function saveProfileField(int $userId): void
    {
        if (!current_user_can('edit_user', $userId)) {
            return;
        }

        if (
            !isset($_POST[self::PROFILE_NONCE_NAME])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::PROFILE_NONCE_NAME])), self::PROFILE_NONCE_ACTION)
        ) {
            return;
        }

        $enabled = isset($_POST[self::META_ENABLED]) ? '1' : '0';
        update_user_meta($userId, self::META_ENABLED, $enabled);

        if (isset($_POST[self::META_THEME_MODE])) {
            $mode = sanitize_text_field(wp_unslash($_POST[self::META_THEME_MODE]));
            if (in_array($mode, ['default', 'dark', 'light', 'system'], true)) {
                update_user_meta($userId, self::META_THEME_MODE, $mode);
            }
        }

        // Invalidate the memoized value for this user on save.
        unset(self::$cache[$userId]);
    }
}
