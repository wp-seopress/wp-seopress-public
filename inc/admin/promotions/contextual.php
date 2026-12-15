<?php
/**
 * Contextual Ads Renderer.
 *
 * Inline promotions for specific settings pages (e.g., Redirections -> PRO feature).
 *
 * @package SEOPress
 * @subpackage Promotions
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

/**
 * Render a contextual promotion by location.
 *
 * @since 9.6.0
 *
 * @param string $location The promotion location (e.g., 'settings_redirections', 'settings_schemas').
 *
 * @return void
 */
function seopress_render_contextual_promo( $location ) {
	// White-label checks.
	if ( is_plugin_active( 'wp-seopress-pro/seopress-pro.php' ) ) {
		if ( method_exists( seopress_get_service( 'ToggleOption' ), 'getToggleWhiteLabel' )
			&& '1' === seopress_get_service( 'ToggleOption' )->getToggleWhiteLabel() ) {
			return;
		}
	}

	if ( defined( 'SEOPRESS_WL_ADMIN_HEADER' ) && false === SEOPRESS_WL_ADMIN_HEADER ) {
		return;
	}

	// Get promotion for this location.
	$promotion = seopress_get_service( 'PromotionService' )->getPromotion( $location );

	if ( ! $promotion ) {
		return;
	}

	// Get styling.
	$bg_color   = isset( $promotion['styling']['background_color'] ) ? $promotion['styling']['background_color'] : '';
	$text_color = isset( $promotion['styling']['text_color'] ) ? $promotion['styling']['text_color'] : '';

	$style = '';
	if ( $bg_color ) {
		$style .= 'background-color: ' . esc_attr( $bg_color ) . ';';
	}
	if ( $text_color ) {
		$style .= 'color: ' . esc_attr( $text_color ) . ';';
	}
	?>
	<div class="seopress-contextual-promo"
		 data-promo-id="<?php echo esc_attr( $promotion['id'] ); ?>"
		 <?php if ( $style ) : ?>style="<?php echo esc_attr( $style ); ?>"<?php endif; ?>>
		<div class="promo-content">
			<?php if ( ! empty( $promotion['content']['icon'] ) ) : ?>
				<div class="promo-icon">
					<span class="dashicons dashicons-<?php echo esc_attr( $promotion['content']['icon'] ); ?>"></span>
				</div>
			<?php endif; ?>

			<div class="promo-text">
				<?php if ( ! empty( $promotion['content']['title'] ) ) : ?>
					<h4 class="promo-title"><?php echo esc_html( $promotion['content']['title'] ); ?></h4>
				<?php endif; ?>

				<?php if ( ! empty( $promotion['content']['body'] ) ) : ?>
					<p class="promo-body"><?php echo esc_html( $promotion['content']['body'] ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $promotion['content']['cta_url'] ) && ! empty( $promotion['content']['cta_text'] ) ) : ?>
				<a href="<?php echo esc_url( $promotion['content']['cta_url'] ); ?>"
				   class="btn btnPrimary promo-cta"
				   target="_blank"
				   rel="noopener noreferrer">
					<?php echo esc_html( $promotion['content']['cta_text'] ); ?>
				</a>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $promotion['dismissible'] ) ) : ?>
			<button type="button"
					class="promo-dismiss"
					data-promo-id="<?php echo esc_attr( $promotion['id'] ); ?>"
					data-dismiss-duration="<?php echo esc_attr( $promotion['dismiss_duration_days'] ?? 30 ); ?>"
					aria-label="<?php esc_attr_e( 'Dismiss', 'wp-seopress' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Check if there are any contextual promotions for the current admin page.
 *
 * @since 9.6.0
 *
 * @return bool True if promotions are available.
 */
function seopress_has_contextual_promos() {
	// Get current page from URL.
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore

	if ( empty( $page ) || strpos( $page, 'seopress' ) === false ) {
		return false;
	}

	// Map pages to locations.
	$page_locations = array(
		'seopress-redirections' => 'settings_redirections',
		'seopress-schemas'      => 'settings_schemas',
		'seopress-analytics'    => 'settings_analytics',
		'seopress-sitemap'      => 'settings_sitemap',
	);

	if ( ! isset( $page_locations[ $page ] ) ) {
		return false;
	}

	$promotion = seopress_get_service( 'PromotionService' )->getPromotion( $page_locations[ $page ] );

	return ! empty( $promotion );
}
