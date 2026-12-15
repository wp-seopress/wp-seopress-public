<?php // phpcs:ignore

namespace SEOPress\Services\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes every SEOPress option ("Reset all settings").
 */
class ResetSettings {

	/**
	 * Reset all settings.
	 *
	 * Every option goes through delete_option(). Its action on the role map is
	 * what revokes the seopress_manage_* capabilities it granted
	 * (CustomCapabilities::revoke_managed_capabilities_on_reset), and it clears
	 * the per-option cache of options that are not autoloaded, as imports
	 * write them: a raw DELETE did neither.
	 *
	 * @return void
	 */
	public function handle() {
		global $wpdb;

		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", 'seopress_%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}
}
