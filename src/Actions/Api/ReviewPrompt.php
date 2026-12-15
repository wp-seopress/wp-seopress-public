<?php // phpcs:ignore

namespace SEOPress\Actions\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use SEOPress\Core\Hooks\ExecuteHooksRestApi;
use SEOPress\Helpers\InstallDate;
use SEOPress\Helpers\WhiteLabel;

/**
 * REST endpoint backing the "Rate SEOPress 5 stars" prompt.
 *
 * The prompt itself is a React notice rendered inside the SEOPress settings
 * layout, so it only ever appears on our own screens. This endpoint persists a
 * per-user choice (reviewed / no thanks / maybe later) so the notice never nags.
 *
 * @since 10.0.0
 */
class ReviewPrompt implements ExecuteHooksRestApi {

	/**
	 * User meta flag set once the prompt is permanently dismissed.
	 *
	 * @var string
	 */
	const META_DISMISSED = 'seopress_review_prompt_dismissed';

	/**
	 * User meta holding the timestamp until which the prompt stays hidden.
	 *
	 * @var string
	 */
	const META_SNOOZE = 'seopress_review_prompt_snooze';

	/**
	 * How long "Maybe later" hides the prompt (14 days, in seconds).
	 *
	 * @var int
	 */
	const SNOOZE_SECONDS = 1209600;

	/**
	 * Minimum number of days the user must be eligible before the prompt shows.
	 *
	 * @var int
	 */
	const MIN_INSTALL_DAYS = 7;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'register' ) );
	}

	/**
	 * Permission check — settings-level capability.
	 *
	 * @return bool
	 */
	public function permissionCheck() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Register the REST route.
	 *
	 * @return void
	 */
	public function register() {
		register_rest_route(
			'seopress/v1',
			'/review-prompt',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'process' ),
				'permission_callback' => array( $this, 'permissionCheck' ),
				'args'                => array(
					'action' => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'reviewed', 'dismiss', 'snooze' ),
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Persist the user's choice.
	 *
	 * @param \WP_REST_Request $request The REST request.
	 *
	 * @return \WP_REST_Response
	 */
	public function process( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$action  = (string) $request->get_param( 'action' );

		if ( 'snooze' === $action ) {
			update_user_meta( $user_id, self::META_SNOOZE, time() + self::SNOOZE_SECONDS );
		} else {
			// 'reviewed' and 'dismiss' both hide it for good.
			update_user_meta( $user_id, self::META_DISMISSED, '1' );
			delete_user_meta( $user_id, self::META_SNOOZE );
		}

		return new \WP_REST_Response( array( 'action' => $action ) );
	}

	/**
	 * Whether the review prompt should be shown to the current user.
	 *
	 * Read server-side and passed to the settings app, so the notice is gated
	 * before it ever renders.
	 *
	 * @return bool
	 */
	public static function should_show() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$user_id = get_current_user_id();

		// Permanently dismissed (reviewed or "no thanks").
		if ( '1' === get_user_meta( $user_id, self::META_DISMISSED, true ) ) {
			return false;
		}

		// Snoozed and still within the window.
		$snooze = (int) get_user_meta( $user_id, self::META_SNOOZE, true );
		if ( $snooze && time() < $snooze ) {
			return false;
		}

		// Let the user actually use the plugin before asking.
		if ( ! self::is_old_enough() ) {
			return false;
		}

		// White Label: there is no way to ask for a review without naming the
		// product — the wordpress.org link alone gives it away — so the prompt
		// is suppressed rather than renamed. Kept as the filter default so an
		// explicit opt-in still wins.
		$show = ! WhiteLabel::isEnabled();

		// A top banner promotion (Black Friday for example) already takes the
		// top of the screen: keep a single notice there. The prompt comes back
		// once the promotion leaves the feed or the user dismisses it.
		if ( $show && self::has_top_banner() ) {
			$show = false;
		}

		/**
		 * Filter whether the 5-star review prompt is shown.
		 *
		 * Defaults to false while White Label is on or while a top banner
		 * promotion is displayed.
		 *
		 * @since 10.0.0
		 *
		 * @param bool $show    Whether to show the prompt.
		 * @param int  $user_id Current user ID.
		 */
		return (bool) apply_filters( 'seopress_show_review_prompt', $show, $user_id );
	}

	/**
	 * Whether enough time has passed since install to show the prompt.
	 *
	 * Uses the shared, persistent install timestamp (see InstallDate) rather
	 * than `seopress_activated`, which is a one-shot activation flag deleted on
	 * the first admin load, not an install date.
	 *
	 * @return bool
	 */
	private static function is_old_enough() {
		return InstallDate::daysSince() >= self::MIN_INSTALL_DAYS;
	}

	/**
	 * Whether a top banner promotion is displayed to the current user.
	 *
	 * Same source as the admin header banner (see ModuleAdminHeader), so both
	 * agree on campaigns, conditions and dismissals.
	 *
	 * @return bool
	 */
	private static function has_top_banner() {
		// The constant hides the SEOPress chrome, banner included. Return
		// early so an expired feed cache does not trigger a remote request.
		if ( defined( 'SEOPRESS_WL_ADMIN_HEADER' ) && false === SEOPRESS_WL_ADMIN_HEADER ) {
			return false;
		}

		$service = seopress_get_service( 'PromotionService' );
		if ( ! $service || ! method_exists( $service, 'getPromotion' ) ) {
			return false;
		}

		return null !== $service->getPromotion( 'top_banner' );
	}
}
