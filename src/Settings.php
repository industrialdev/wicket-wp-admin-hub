<?php

declare(strict_types=1);

namespace WicketRejeffinedAdmin;

/**
 * Central decision layer for whether the Rejeffined Admin redesign runs for a user.
 *
 * Two inputs, one answer:
 *   1. Per-user opt-out (profile checkbox) -> user meta `wicket_rejeffined_admin_enabled`.
 *      Absent means ON (redesign enabled by default). '0' means opted out.
 *   2. Per-role disable (Settings page) -> option `wicket_rejeffined_admin_disabled_roles`,
 *      an array of role keys. A user in any disabled role gets the redesign off.
 *
 * The composition root (WicketRejeffinedAdmin::setup) calls isEnabledForUser() once and
 * skips registering LeanAdmin when it returns false. Login-page branding has
 * no user context and stays global, so it is not routed through here.
 */
final class Settings
{
    /** User meta key: '1' enabled, '0' opted out, absent = enabled (default). */
    public const META_ENABLED = 'wicket_rejeffined_admin_enabled';

    /** Option key: array of role keys the redesign is disabled for. */
    public const OPTION_DISABLED_ROLES = 'wicket_rejeffined_admin_disabled_roles';

    /** Nonce action for the profile field. */
    private const PROFILE_NONCE_ACTION = 'wicket_rejeffined_admin_profile';

    /** Nonce field name for the profile field. */
    private const PROFILE_NONCE_NAME = 'wicket_rejeffined_admin_profile_nonce';

    /** Nonce action for the settings page. */
    public const SETTINGS_NONCE_ACTION = 'wicket_rejeffined_admin_settings';

    /** Nonce field name for the settings page. */
    public const SETTINGS_NONCE_NAME = 'wicket_rejeffined_admin_settings_nonce';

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
    }

    /**
     * Does the current user get the Rejeffined Admin redesign?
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
     * Render the per-user opt-out checkbox on the profile screen.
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
        ?>
		<h2><?php echo esc_html__('Wicket Admin Redesign', 'wicket-wp-rejeffined-admin'); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="wicket_rejeffined_admin_enabled"><?php echo esc_html__('Use Wicket admin redesign', 'wicket-wp-rejeffined-admin'); ?></label>
				</th>
				<td>
					<?php wp_nonce_field(self::PROFILE_NONCE_ACTION, self::PROFILE_NONCE_NAME); ?>
					<label for="wicket_rejeffined_admin_enabled">
						<input
							type="checkbox"
							id="wicket_rejeffined_admin_enabled"
							name="<?php echo esc_attr(self::META_ENABLED); ?>"
							value="1"
							<?php checked($enabled); ?>
						>
						<?php echo esc_html__('Apply the lean, Wicket-branded admin experience. Uncheck to use the default WordPress admin.', 'wicket-wp-rejeffined-admin'); ?>
					</label>
					<?php if (self::userRoleDisabled((int) $user->ID)) : ?>
						<p class="description">
							<?php
                            echo esc_html__(
                                'Note: your role is currently disabled from the redesign in the Wicket Rejeffined Admin settings, so unchecking this has no effect until that is lifted.',
                                'wicket-wp-rejeffined-admin'
                            );
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
    }

    /**
     * Persist the per-user opt-out.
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

        // Invalidate the memoized value for this user on save.
        unset(self::$cache[$userId]);
    }
}
