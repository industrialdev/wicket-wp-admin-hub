<?php

declare(strict_types=1);

namespace WicketRejeffinedAdmin\Admin;

use HyperFields\HyperFields;
use WicketRejeffinedAdmin\Settings;

/**
 * Wicket Rejeffined Admin settings page, hosted by a HyperFields AdminPage.
 *
 * Registered under the Wicket parent (parent_slug: wicket-settings), same as
 * the Wicket Importer. manage_options gated. One tab ("Roles") lets an admin
 * pick which roles are exempt from the Rejeffined Admin redesign.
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
        add_action('admin_post_wicket_rejeffined_admin_save_settings', [$this, 'saveSettings']);
    }

    /**
     * Register the HyperFields AdminPage under the Wicket parent.
     */
    public function registerMenu(): void
    {
        $page = HyperFields::makeAdminPage(__('Wicket Rejeffined Admin', 'wicket-wp-rejeffined-admin'), 'wicket-rejeffined-admin-settings')
            ->setMenuTitle(__('Rejeffined Admin', 'wicket-wp-rejeffined-admin'))
            ->setParentSlug('wicket-settings')
            ->setCapability('manage_options')
            ->addTab('roles', __('Roles', 'wicket-wp-rejeffined-admin'), function (): void {
                $this->renderRolesTab();
            });

        $page->register();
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
        $saved = isset($_GET['wicket-rejeffined-admin-saved']) ? (int) $_GET['wicket-rejeffined-admin-saved'] : 0;
        ?>
		<div class="wrap wicket-rejeffined-admin-settings">
			<?php if ($saved === 1) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php echo esc_html__('Settings saved.', 'wicket-wp-rejeffined-admin'); ?></p>
				</div>
			<?php endif; ?>

			<p><?php echo esc_html__('Disable the Wicket admin redesign for specific roles. Users in a disabled role see the default WordPress admin regardless of their personal preference. Individual users can also opt out from their own profile.', 'wicket-wp-rejeffined-admin'); ?></p>

			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="wicket_rejeffined_admin_save_settings">
				<?php wp_nonce_field(Settings::SETTINGS_NONCE_ACTION, Settings::SETTINGS_NONCE_NAME); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__('Disabled roles', 'wicket-wp-rejeffined-admin'); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php echo esc_html__('Roles to disable the redesign for', 'wicket-wp-rejeffined-admin'); ?></legend>
								<?php foreach ($roles as $key => $name) : ?>
									<label for="wicket-rejeffined-admin-role-<?php echo esc_attr($key); ?>">
										<input
											type="checkbox"
											id="wicket-rejeffined-admin-role-<?php echo esc_attr($key); ?>"
											name="wicket_rejeffined_admin_roles[]"
											value="<?php echo esc_attr($key); ?>"
											<?php checked(in_array($key, $disabled, true)); ?>
										>
										<?php echo esc_html($name); ?>
										<span class="description">(<?php echo esc_html($key); ?>)</span>
									</label><br>
								<?php endforeach; ?>

								<?php if ($roles === []) : ?>
									<p class="description"><?php echo esc_html__('No roles found.', 'wicket-wp-rejeffined-admin'); ?></p>
								<?php endif; ?>
							</fieldset>
							<p class="description"><?php echo esc_html__('Checked roles will not get the lean admin, color scheme, or cleaned menus.', 'wicket-wp-rejeffined-admin'); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(__('Save Settings', 'wicket-wp-rejeffined-admin')); ?>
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
            wp_die(esc_html__('You are not allowed to do this.', 'wicket-wp-rejeffined-admin'), 403);
        }

        if (
            !isset($_POST[Settings::SETTINGS_NONCE_NAME])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[Settings::SETTINGS_NONCE_NAME])), Settings::SETTINGS_NONCE_ACTION)
        ) {
            wp_die(esc_html__('Security check failed.', 'wicket-wp-rejeffined-admin'), 403);
        }

        // Whitelist: only keep role keys that actually exist.
        $valid = $this->getAllRoles();
        $submitted = isset($_POST['wicket_rejeffined_admin_roles']) ? (array) wp_unslash($_POST['wicket_rejeffined_admin_roles']) : [];
        $clean = [];
        foreach ($submitted as $role) {
            $role = sanitize_text_field((string) $role);
            if (isset($valid[$role])) {
                $clean[] = $role;
            }
        }

        update_option(Settings::OPTION_DISABLED_ROLES, $clean);

        $redirect = add_query_arg(
            'wicket-rejeffined-admin-saved',
            '1',
            wp_get_referer() ?: admin_url('admin.php?page=wicket-rejeffined-admin-settings')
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
