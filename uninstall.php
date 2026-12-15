<?php
/**
 * Uninstall SEOPress
 *
 * @package Uninstall
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

/**
 * Uninstall SEOPress
 *
 * @since 6.2
 *
 * @author Benjamin, inspired by Polylang
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { // If uninstall not called from WordPress exit.
	exit;
}

/**
 * SEOPRESS_Uninstall
 */
class SEOPRESS_Uninstall {

	/**
	 * Constructor: manages uninstall for multisite
	 *
	 * @since 6.2
	 */
	public function __construct() {
		global $wpdb;

		// Don't do anything except if the constant SEOPRESS_UNINSTALL is explicitely defined and true.
		if ( ! defined( 'SEOPRESS_UNINSTALL' ) || ! SEOPRESS_UNINSTALL ) {
			return;
		}

		// Check if it is a multisite uninstall - if so, run the uninstall function for each blog id.
		if ( is_multisite() ) {
			foreach ( $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs" ) as $blog_id ) {
				switch_to_blog( $blog_id );
				$this->uninstall();
			}
			restore_current_blog();
		} else {
			$this->uninstall();
		}
	}

	/**
	 * Delete all entries in the DB related to SEOPress Free AND PRO:
	 * Transients, post / term / user meta, options, custom tables, cron events, capabilities,
	 * and the uploads/seopress/ folder
	 *
	 * SEOPress PRO has no uninstall routine of its own: its data is removed here too.
	 *
	 * @since 6.2
	 * @updated 10.5
	 */
	public function uninstall() {
		global $wpdb;

		do_action( 'seopress_uninstall' );

		// LIKE patterns: "_" is a wildcard in SQL, escape it so only our own keys match.
		$prefix            = $wpdb->esc_like( 'seopress_' ) . '%';
		$underscore_prefix = $wpdb->esc_like( '_seopress_' ) . '%';

		// SEOPress Insights shares the seopress_ prefix and has its own opt-in uninstall
		// (SEOPRESS_INSIGHTS_UNINSTALL): its keys are left to it.
		$insights_prefix = $wpdb->esc_like( 'seopress_insights_' ) . '%';

		// Delete post meta, term meta and user meta (with or without the leading underscore).
		foreach ( array( $wpdb->postmeta, $wpdb->termmeta, $wpdb->usermeta ) as $meta_table ) {
			//phpcs:ignore
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ( meta_key LIKE %s OR meta_key LIKE %s ) AND meta_key NOT LIKE %s AND meta_key <> %s', $meta_table, $underscore_prefix, $prefix, $insights_prefix, 'seopress_backlinks_data' ) );
		}

		// Delete the PRO product barcode fields, stored without the seopress prefix.
		//phpcs:ignore
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ( %s, %s )", 'sp_wc_barcode_field', 'sp_wc_barcode_type_field' ) );

		// Delete user options, stored in user meta behind the table prefix of the site.
		//phpcs:ignore
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like( $wpdb->get_blog_prefix() . 'seopress_' ) . '%' ) );

		// Delete redirections / 404 errors, schemas and broken links.
		foreach ( array( 'seopress_404', 'seopress_schemas', 'seopress_bot' ) as $post_type ) {
			//phpcs:ignore
			$wpdb->query(
				$wpdb->prepare(
					"DELETE `posts`, `pm`
					FROM {$wpdb->posts} AS `posts`
					LEFT JOIN {$wpdb->postmeta} AS `pm` ON `pm`.`post_id` = `posts`.`ID`
					WHERE `posts`.`post_type` = %s",
					$post_type
				)
			);
		}

		// Delete global settings and widget options.
		//phpcs:ignore
		$options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_name NOT LIKE %s", $prefix, $wpdb->esc_like( 'widget_seopress_' ) . '%', $insights_prefix ) );
		array_map( 'delete_option', $options );

		// Delete transients. Named ones first, for sites with a persistent object cache.
		delete_transient( '_seopress_sitemap_ids_video' );
		delete_transient( 'seopress_results_page_speed' );
		delete_transient( 'seopress_results_page_speed_desktop' );
		delete_transient( 'seopress_results_google_analytics' );
		delete_transient( 'seopress_results_matomo' );
		delete_transient( 'seopress_prevent_title_redirection_already_exist' );

		// Then every other transient stored in the options table.
		//phpcs:ignore
		$transients = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_name NOT LIKE %s", $wpdb->esc_like( '_transient_seopress_' ) . '%', $wpdb->esc_like( '_transient__seopress_' ) . '%', $wpdb->esc_like( '_transient_seopress_insights_' ) . '%' ) );
		foreach ( $transients as $option_name ) {
			delete_transient( substr( $option_name, strlen( '_transient_' ) ) );
		}

		// Translation registry of PRO.
		delete_site_transient( 't15s-registry-wp-seopress-pro' );

		// Delete custom tables.
		$tables = array(
			'seopress_significant_keywords',
			'seopress_content_analysis',
			'seopress_seo_issues',
			'seopress_instant_indexing_history',
			'seopress_site_audit_history', // PRO.
			'seopress_ai_conversations', // PRO.
			'seopress_magic_fix_changes', // PRO.
		);
		foreach ( $tables as $table ) {
			//phpcs:ignore
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $table ) );
		}

		// Clear CRON. wp_unschedule_hook() also removes the events scheduled with arguments.
		$hooks = array(
			'seopress_xml_sitemaps_ping_cron',
			'seopress_404_cron_cleaning',
			'seopress_404_background_cleanup',
			'seopress_404_email_alerts_cron',
			'seopress_google_analytics_cron',
			'seopress_matomo_analytics_cron',
			'seopress_page_speed_insights_cron',
			'seopress_insights_gsc_cron',
			'seopress_alerts_cron',
			'seopress_broken_links_run_task_cron',
			'seopress_broken_links_watchdog_cron',
			'seopress_site_audit_run_task_cron',
			'seopress_site_audit_watchdog_cron',
			'seopress_cleanup_import_files_cron',
			'seopress_license_validation_cron',
			'seopress_pro_process_youtube_video_data_queue',
			'seopress_magic_fix_run_batch', // PRO.
		);
		foreach ( $hooks as $hook ) {
			wp_unschedule_hook( $hook );
		}

		// Remove the seopress_manage_* capabilities granted to roles.
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array_keys( (array) $role->capabilities ) as $capability ) {
				if ( 0 === strpos( $capability, 'seopress_manage_' ) ) {
					$role->remove_cap( $capability );
				}
			}
		}

		$this->delete_upload_folder();

		// Meta and posts were deleted with raw queries: drop the copies a persistent object cache still holds.
		// A full wp_cache_flush() could empty a cache server shared with other sites, so only groups are flushed.
		if ( wp_cache_supports( 'flush_group' ) ) {
			foreach ( array( 'post_meta', 'term_meta', 'user_meta', 'posts' ) as $group ) {
				wp_cache_flush_group( $group );
			}
		}
	}

	/**
	 * Delete the uploads/seopress/ folder of the current site.
	 *
	 * It holds the social images PRO generates for posts without one, which
	 * nothing else removes. A link inside the folder is deleted, never followed,
	 * so nothing outside the folder is touched. On a network, uninstall() runs
	 * once per site, and each site has its own uploads folder.
	 *
	 * @since 10.5
	 *
	 * @return void
	 */
	private function delete_upload_folder() {
		$uploads = wp_upload_dir( null, false );

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}

		$folder = trailingslashit( $uploads['basedir'] ) . 'seopress';

		if ( is_link( $folder ) || ! is_dir( $folder ) ) {
			return;
		}

		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $folder, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $items as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				rmdir( $item->getPathname() ); //phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Emptied just before, children come first.
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}

		rmdir( $folder ); //phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Emptied above.
	}
}

new SEOPRESS_Uninstall();
