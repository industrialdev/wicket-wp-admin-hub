<?php

declare(strict_types=1);

namespace WicketAdminHub\Admin;

use HyperFields\HyperFields;
use WicketAdminHub\Settings;

/**
 * Wicket Admin Hub settings page, hosted by a HyperFields AdminPage.
 *
 * Registered under the Wicket parent (parent_slug: wicket-settings), same as
 * the Wicket Importer. manage_options gated. One tab ("Roles") lets an admin
 * pick which roles are exempt from the Admin Hub redesign.
 *
 * The AdminPage host owns the sticky header + nav; the tab callback owns the
 * form. Persistence is handled by an admin_post handler, not HyperFields form
 * fields, mirroring how wicket-wp-importer keeps page logic in the callback.
 */
class SettingsPage
{
    /**
     * Register hooks.
     */
    public function __construct()
    {
        // Priority 21 so the Wicket parent menu (registered ~p10) exists first.
        add_action('admin_menu', [$this, 'registerMenu'], 21);

        // Save handler.
        add_action('admin_post_wicket_admin_hub_save_settings', [$this, 'saveSettings']);
    }

    /**
     * Register the HyperFields AdminPage under the Wicket parent.
     */
    public function registerMenu(): void
    {
        $page = HyperFields::makeAdminPage(__('Wicket Hub', 'wicket-wp-admin-hub'), 'wicket-admin-hub-settings')
            ->setMenuTitle(__('Hub', 'wicket-wp-admin-hub'))
            ->setParentSlug('wicket-settings')
            ->setCapability('manage_options')
            ->addTab('appearance', __('Appearance', 'wicket-wp-admin-hub'), function (): void {
                $this->renderAppearanceTab();
            })
            ->addTab('roles', __('Roles', 'wicket-wp-admin-hub'), function (): void {
                $this->renderRolesTab();
            });

        $page->register();
    }

    /**
     * Appearance tab: configure default site color mode and theming.
     */
    private function renderAppearanceTab(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $colorMode = Settings::getColorMode();
        $saved = isset($_GET['wicket-admin-hub-saved']) ? (int) $_GET['wicket-admin-hub-saved'] : 0;
        ?>
		<div class="wrap wicket-admin-hub-settings">
			<?php if ($saved === 1) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__('Settings saved.', 'wicket-wp-admin-hub'); ?></p>
				</div>
			<?php endif; ?>

			<div class="wicket-settings-section-header">
				<h2><?php echo esc_html__('Appearance', 'wicket-wp-admin-hub'); ?></h2>
				<div class="wicket-settings-accent-bar"></div>
			</div>

			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="wicket_admin_hub_save_settings">
				<input type="hidden" name="tab" value="appearance">
				<?php wp_nonce_field(Settings::SETTINGS_NONCE_ACTION, Settings::SETTINGS_NONCE_NAME); ?>

				<div class="wicket-settings-card">
					<div class="wicket-settings-card__row">
						<div class="wicket-settings-card__label"><?php echo esc_html__('Default colour mode', 'wicket-wp-admin-hub'); ?></div>
						<div class="wicket-settings-card__control" role="radiogroup" aria-label="<?php echo esc_attr__('Default colour mode', 'wicket-wp-admin-hub'); ?>">
							<label class="wicket-radio-label">
								<input type="radio" name="wicket_admin_hub_color_mode" value="light" <?php checked($colorMode, 'light'); ?>>
								<span><?php echo esc_html__('Light Mode', 'wicket-wp-admin-hub'); ?></span>
							</label>
							<label class="wicket-radio-label">
								<input type="radio" name="wicket_admin_hub_color_mode" value="dark" <?php checked($colorMode, 'dark'); ?>>
								<span><?php echo esc_html__('Dark Mode', 'wicket-wp-admin-hub'); ?></span>
							</label>
							<label class="wicket-radio-label">
								<input type="radio" name="wicket_admin_hub_color_mode" value="system" <?php checked($colorMode, 'system'); ?>>
								<span><?php echo esc_html__('Match Browser', 'wicket-wp-admin-hub'); ?></span>
							</label>
							<div class="wicket-settings-desc">
								<?php echo esc_html__('Sets the colour mode admin users see by default. "Match Browser" follows each user\'s browser or operating-system setting.', 'wicket-wp-admin-hub'); ?>
							</div>
						</div>
					</div>
				</div>

				<?php submit_button(__('Save Changes', 'wicket-wp-admin-hub'), 'primary'); ?>
			</form>
		</div>
		<?php
    }

    /**
     * Roles tab: per-role checkboxes to disable the redesign.
     */
    private function renderRolesTab(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $roles = $this->getAllRoles();
        $disabled = Settings::getDisabledRoles();
        $saved = isset($_GET['wicket-admin-hub-saved']) ? (int) $_GET['wicket-admin-hub-saved'] : 0;
        ?>
		<div class="wrap wicket-admin-hub-settings">
			<?php if ($saved === 1) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__('Settings saved.', 'wicket-wp-admin-hub'); ?></p>
				</div>
			<?php endif; ?>

			<p><?php echo esc_html__('Disable the Wicket admin redesign for specific roles. Users in a disabled role see the default WordPress admin regardless of their personal preference. Individual users can also opt out from their own profile.', 'wicket-wp-admin-hub'); ?></p>

			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="wicket_admin_hub_save_settings">
				<?php wp_nonce_field(Settings::SETTINGS_NONCE_ACTION, Settings::SETTINGS_NONCE_NAME); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__('Disabled roles', 'wicket-wp-admin-hub'); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html__('Roles to disable the redesign for', 'wicket-wp-admin-hub'); ?></legend>
								<?php foreach ($roles as $key => $name) : ?>
									<label for="wicket-admin-hub-role-<?php echo esc_attr($key); ?>">
										<input
											type="checkbox"
											id="wicket-admin-hub-role-<?php echo esc_attr($key); ?>"
											name="wicket_admin_hub_roles[]"
											value="<?php echo esc_attr($key); ?>"
											<?php checked(in_array($key, $disabled, true)); ?>
										>
										<?php echo esc_html($name); ?>
										<span class="description">(<?php echo esc_html($key); ?>)</span>
									</label><br>
								<?php endforeach; ?>

								<?php if ($roles === []) : ?>
									<p class="description"><?php echo esc_html__('No roles found.', 'wicket-wp-admin-hub'); ?></p>
								<?php endif; ?>
							</fieldset>
							<p class="description"><?php echo esc_html__('Checked roles will not get the lean admin, color scheme, or cleaned menus.', 'wicket-wp-admin-hub'); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(__('Save Settings', 'wicket-wp-admin-hub')); ?>
			</form>
		</div>
		<?php
    }

    /**
     * Save the disabled-roles list.
     */
    public function saveSettings(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You are not allowed to do this.', 'wicket-wp-admin-hub'), 403);
        }

        if (
            !isset($_POST[Settings::SETTINGS_NONCE_NAME])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[Settings::SETTINGS_NONCE_NAME])), Settings::SETTINGS_NONCE_ACTION)
        ) {
            wp_die(esc_html__('Security check failed.', 'wicket-wp-admin-hub'), 403);
        }

        // If appearance settings submitted:
        if (isset($_POST['wicket_admin_hub_color_mode'])) {
            $mode = sanitize_text_field(wp_unslash($_POST['wicket_admin_hub_color_mode']));
            if (in_array($mode, ['dark', 'light', 'system'], true)) {
                update_option(Settings::OPTION_COLOR_MODE, $mode);
            }
        }

        // If roles submitted or roles tab was saved:
        if (isset($_POST['wicket_admin_hub_roles']) || (isset($_POST['tab']) && $_POST['tab'] === 'roles')) {
            // Whitelist: only keep role keys that actually exist.
            $valid = $this->getAllRoles();
            $submitted = isset($_POST['wicket_admin_hub_roles']) ? (array) wp_unslash($_POST['wicket_admin_hub_roles']) : [];
            $clean = [];
            foreach ($submitted as $role) {
                $role = sanitize_text_field((string) $role);
                if (isset($valid[$role])) {
                    $clean[] = $role;
                }
            }
            update_option(Settings::OPTION_DISABLED_ROLES, $clean);
        }

        $redirect = add_query_arg(
            'wicket-admin-hub-saved',
            '1',
            wp_get_referer() ?: admin_url('admin.php?page=wicket-admin-hub-settings')
        );

        wp_safe_redirect($redirect);
        exit;
    }

    /**
     * All roles on this site, keyed by role key.
     *
     * @return array<string,string> role_key => display name
     */
    private function getAllRoles(): array
    {
        $wp_roles = wp_roles();
        $names = $wp_roles->get_names();

        return is_array($names) ? $names : [];
    }
}
