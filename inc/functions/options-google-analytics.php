<?php
/**
 * Options google analytics
 *
 * @package Functions
 */

defined( 'ABSPATH' ) || exit( 'Please don&rsquo;t call the plugin directly. Thanks :)' );

/**
 * Cookies user consent scripts
 *
 * Printed first thing in the head, identically for every visitor: the defaults
 * deny everything, and the browser immediately upgrades them from its own
 * cookie. Reading the cookie server-side here is what used to break behind a
 * full-page cache, because the answer of whoever primed the cache was then
 * served to everyone. See inc/functions/user-consent-state.php.
 *
 * @return void
 */
function seopress_cookies_user_consent_scripts() {
	if ( '1' !== seopress_get_service( 'GoogleAnalyticsOption' )->getEnableOption() ) {
		return;
	}

	if ( '' === seopress_get_service( 'GoogleAnalyticsOption' )->getGA4() ) {
		return;
	}

	$js = '
    <script>
    window.dataLayer = window.dataLayer || [];
    function gtag() { dataLayer.push(arguments); }';

	// Configure the early consent stub before its own initialization command.
	$linker = seopress_get_service( 'GoogleAnalyticsOption' )->get_linker_configuration();
	if ( ! empty( $linker ) ) {
		$js .= "gtag('set', 'linker', " . wp_json_encode( $linker, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ");\n";
	}

	// Default.
	$consent = "
    gtag('consent', 'default', {
        'ad_user_data': 'denied',
        'ad_personalization': 'denied',
        'ad_storage': 'denied',
        'analytics_storage': 'denied',
        'wait_for_update': 500,
      }); \n";

	$consent = apply_filters( 'seopress_user_consent', $consent );

	$js .= $consent;

	// Synchronous, on the very next line, so the update lands well inside the
	// wait_for_update window above. Each signal follows the category it belongs
	// to, read from the visitor's own cookie.
	$js .= seopress_user_consent_gtag_update_js();

	$js .= "gtag('js', new Date()); \n";

	$js .=
	'</script>';

	echo $js; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Third-party tracking snippet, printed verbatim on purpose.
}

/**
 * Cookies user consent html
 *
 * @return void
 */
function seopress_cookies_user_consent_html() {
	$granular       = seopress_get_service( 'GoogleAnalyticsOption' )->is_granular_consent_enabled();
	$no_advertising = seopress_get_service( 'GoogleAnalyticsOption' )->is_advertising_disabled();

	if ( ! empty( seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutMsg() ) ) {
		$msg = seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutMsg();
	} elseif ( $granular && $no_advertising && get_option( 'wp_page_for_privacy_policy' ) ) {
		$msg = __( 'This site uses cookies for analytics. Accept them, decline them, or choose what you allow. Learn more in our <a href="[seopress_privacy_page]">privacy policy</a>.', 'wp-seopress' );
	} elseif ( $granular && $no_advertising ) {
		$msg = __( 'This site uses cookies for analytics. Accept them, decline them, or choose what you allow.', 'wp-seopress' );
	} elseif ( $granular && get_option( 'wp_page_for_privacy_policy' ) ) {
		$msg = __( 'This site uses cookies for analytics and advertising. Accept them all, decline them all, or choose which ones you allow. Learn more in our <a href="[seopress_privacy_page]">privacy policy</a>.', 'wp-seopress' );
	} elseif ( $granular ) {
		$msg = __( 'This site uses cookies for analytics and advertising. Accept them all, decline them all, or choose which ones you allow.', 'wp-seopress' );
	} elseif ( get_option( 'wp_page_for_privacy_policy' ) ) {
		$msg = __( 'This site uses cookies for analytics and to improve your experience. By clicking Accept, you consent to our use of cookies. Learn more in our <a href="[seopress_privacy_page]">privacy policy</a>.', 'wp-seopress' );
	} else {
		$msg = __( 'This site uses cookies for analytics and to improve your experience. By clicking Accept, you consent to our use of cookies.', 'wp-seopress' );
	}

	if ( get_option( 'wp_page_for_privacy_policy' ) && '' !== $msg ) {
		$seopress_privacy_page = esc_url( get_permalink( get_option( 'wp_page_for_privacy_policy' ) ) );
		$msg                   = str_replace( '[seopress_privacy_page]', $seopress_privacy_page, $msg );
	}

	$msg = apply_filters( 'seopress_rgpd_message', $msg );

	$consent_btn = seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutMessageOk();
	if ( empty( $consent_btn ) || ! $consent_btn ) {
		$consent_btn = $granular ? __( 'Accept all', 'wp-seopress' ) : __( 'Accept', 'wp-seopress' );
	}

	$close_btn = seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutMessageClose();
	if ( empty( $close_btn ) || ! $close_btn ) {
		$close_btn = $granular ? __( 'Decline all', 'wp-seopress' ) : __( 'Decline', 'wp-seopress' );
	}

	$categories_html = '';
	$granular_btns   = '';

	if ( $granular ) {
		$categories_html = seopress_cookies_user_consent_categories_html();

		$customize_btn = seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutMessageCustomize();
		if ( empty( $customize_btn ) ) {
			$customize_btn = __( 'Customize', 'wp-seopress' );
		}

		$granular_btns = '
            <button type="button" id="seopress-user-consent-customize" aria-expanded="false" aria-controls="seopress-user-consent-categories">' . esc_html( $customize_btn ) . '</button>
            <button type="button" id="seopress-user-consent-save" class="seopress-user-consent-hide">' . esc_html__( 'Save my choices', 'wp-seopress' ) . '</button>';
	}

	$user_msg = '<div data-nosnippet class="seopress-user-consent seopress-user-message seopress-user-consent-hide">
        <p>' . $msg . '</p>' . $categories_html . '
        <p>
            <button id="seopress-user-consent-accept" type="button">' . $consent_btn . '</button>
            <button type="button" id="seopress-user-consent-close">' . $close_btn . '</button>' . $granular_btns . '
        </p>
    </div>';

	$backdrop = '<div class="seopress-user-consent-backdrop seopress-user-consent-hide"></div>';

	$user_msg = apply_filters( 'seopress_rgpd_full_message', $user_msg, $msg, $consent_btn, $close_btn, $backdrop );

	echo $user_msg . $backdrop; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Consent banner markup assembled above, filterable by third parties.
}

/**
 * The per-category choices, folded inside the banner until asked for.
 *
 * Every box starts unchecked: the browser checks the ones the visitor granted
 * when they reopen their choices, so the cached HTML is the same for everyone.
 *
 * @since 10.4.0
 *
 * @return string
 */
function seopress_cookies_user_consent_categories_html() {
	$html = '
        <fieldset id="seopress-user-consent-categories" class="seopress-user-consent-categories seopress-user-consent-hide">
            <legend>' . esc_html__( 'Choose which cookies you allow', 'wp-seopress' ) . '</legend>';

	$offered = seopress_user_consent_offered_category_slugs();

	foreach ( seopress_user_consent_categories() as $slug => $category ) {
		if ( ! in_array( $slug, $offered, true ) ) {
			continue;
		}

		$id = 'seopress-user-consent-category-' . $slug;

		$text = '<span class="seopress-user-consent-category-text"><strong>' . esc_html( $category['label'] ) . '</strong>
                    <span id="' . esc_attr( $id ) . '-desc">' . esc_html( $category['description'] ) . '</span></span>';

		if ( 'necessary' === $slug ) {
			$html .= '
            <div class="seopress-user-consent-category">' . $text . '
                <span class="seopress-user-consent-category-always">' . esc_html__( 'Always active', 'wp-seopress' ) . '</span>
            </div>';
			continue;
		}

		$html .= '
            <label class="seopress-user-consent-category" for="' . esc_attr( $id ) . '">' . $text . '
                <input type="checkbox" id="' . esc_attr( $id ) . '" name="seopress-user-consent-category" value="' . esc_attr( $slug ) . '" aria-describedby="' . esc_attr( $id ) . '-desc">
            </label>';
	}

	return $html . '
        </fieldset>';
}

/**
 * Cookies edit choice html
 *
 * @return void
 */
function seopress_cookies_edit_choice_html() {
	$opt_out_edit_choice = seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutEditChoice();
	if ( '1' !== $opt_out_edit_choice ) {
		return;
	}

	$edit_cookie_btn = seopress_get_service( 'GoogleAnalyticsOption' )->getOptOutMessageEdit();
	if ( empty( $edit_cookie_btn ) || ! $edit_cookie_btn ) {
		$edit_cookie_btn = __( 'Cookie preferences', 'wp-seopress' );
	}

	$user_msg = '<div data-nosnippet class="seopress-user-consent seopress-edit-choice">
        <p>
            <button id="seopress-user-consent-edit" type="button">' . $edit_cookie_btn . '</button>
        </p>
    </div>';

	$user_msg = apply_filters( 'seopress_rgpd_edit_message', $user_msg, $edit_cookie_btn );

	echo $user_msg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Consent banner markup assembled above, filterable by third parties.
}

/**
 * Cookies user consent styles
 *
 * @return void
 */
function seopress_cookies_user_consent_styles() {
	// Width.
	$width = \SEOPress\Helpers\CssValue::width( seopress_get_service( 'GoogleAnalyticsOption' )->getCbWidth() );

	// Determine if full-width bar mode (100% width) or modal mode
	// Default to full-width if no width is set (more universal and less intrusive).
	$is_full_width = ( empty( $width ) || '100%' === $width || '100' === $width );

	// The id lets CSS optimisers be told to leave this block alone, see
	// seopress_cookies_user_consent_rucss_exclusions(). A block replaced through
	// seopress_rgpd_full_message_styles is matched by its content instead.
	$styles = '<style id="seopress-user-consent-css">.seopress-user-consent {position: fixed;z-index: 8000;display: inline-flex;flex-direction: column;justify-content: center;border: none;box-sizing: border-box;';

	// Alignment (only for modal mode).
	$alignment = seopress_get_service( 'GoogleAnalyticsOption' )->getCbAlign();
	if ( empty( $alignment ) ) {
		$alignment = 'center';
	}

	// Full-width bar mode vs Modal mode.
	if ( $is_full_width ) {
		// Full-width bar mode (improved traditional style).
		$styles .= 'left: 0;right: 0;width: 100%;max-width: 100vw;padding: 18px 24px;';
		// The background spans the screen, the content stays in a centered column
		// as wide as the theme's wide width, 960px when the theme sets none.
		$styles .= '--seopress-user-consent-content-width: var(--wp--style--global--wide-size, 960px);';
		$styles .= 'padding-left: max(24px, calc((100% - var(--seopress-user-consent-content-width)) / 2));';
		$styles .= 'padding-right: max(24px, calc((100% - var(--seopress-user-consent-content-width)) / 2));';
	} else {
		// Modal mode (new modern style).
		$styles .= 'padding: 24px 28px;max-width:100%;';

		$needle = '%';

		if ( false !== strpos( $width, $needle ) ) {
			$unit = '';
		} else {
			$unit = 'px';
		}

		$styles .= 'width: ' . $width . $unit . ';';

		// Apply horizontal alignment.
		if ( 'left' === $alignment ) {
			$styles .= 'left: 20px;right: auto;';
		} elseif ( 'right' === $alignment ) {
			$styles .= 'right: 20px;left: auto;';
		} else {
			// Center (default).
			$styles .= 'left: 50%;';
		}
	}

	// Position.
	$position = seopress_get_service( 'GoogleAnalyticsOption' )->getCbPos();
	if ( $is_full_width ) {
		// Full-width bar positioning.
		if ( 'top' === $position ) {
			$styles .= 'top:0;';
		} elseif ( 'center' === $position ) {
			$styles .= 'top:50%;transform: translateY(-50%);';
		} else {
			$styles .= 'bottom:0;';
		}
	} else {
		// Modal positioning.
		if ( 'top' === $position ) {
			$styles .= 'top:20px;';
		} elseif ( 'center' === $position ) {
			$styles .= 'top:50%;';
		} else {
			$styles .= 'bottom:20px;';
		}

		// Apply transform based on alignment.
		if ( 'left' === $alignment || 'right' === $alignment ) {
			// No horizontal transform for left/right alignment.
			if ( 'center' === $position ) {
				$styles .= 'transform: translateY(-50%);';
			}
		} else {
			// Center alignment uses translateX.
			if ( 'top' === $position || 'bottom' === $position ) {
				$styles .= 'transform: translateX(-50%);';
			} else {
				$styles .= 'transform: translate(-50%, -50%);';
			}
		}
	}

	// Text alignment.
	$txt_align = seopress_get_service( 'GoogleAnalyticsOption' )->getCbTxtAlign();
	if ( 'left' === $txt_align ) {
		$styles .= 'text-align:left;';
	} elseif ( 'right' === $txt_align ) {
		$styles .= 'text-align:right;';
	} else {
		$styles .= 'text-align:center;';
	}

	// Background color.
	$bg_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBg() );
	if ( ! empty( $bg_color ) ) {
		$styles .= 'background:' . $bg_color . ';';
	} else {
		// Modern white background for both modes.
		$styles .= 'background:#FFFFFF;';
	}

	// Modern enhancements - only apply in modal mode.
	if ( ! $is_full_width ) {
		$styles .= 'border-radius: 12px;';
		$styles .= 'box-shadow: 0 4px 24px rgba(0, 0, 0, 0.15), 0 2px 8px rgba(0, 0, 0, 0.1);';
	} else {
		// Full-width bar gets subtle shadow instead of border.
		if ( 'bottom' === $position || empty( $position ) ) {
			$styles .= 'box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.08);';
		} else {
			$styles .= 'box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);';
		}
	}

	$styles .= '}';

	// Responsive improvements.
	if ( ! $is_full_width ) {
		// Modal mode responsive - always center horizontally on mobile.
		$styles .= '@media (max-width: 782px) {.seopress-user-consent {';
		$styles .= 'width: calc(100% - 32px) !important;';
		$styles .= 'max-width: calc(100% - 32px) !important;';
		$styles .= 'left: 50% !important;';
		$styles .= 'right: auto !important;';
		$styles .= 'transform: translateX(-50%) !important;';
		$styles .= 'bottom: 16px !important;';
		$styles .= 'top: auto !important;';
		$styles .= 'padding: 20px;';
		$styles .= '}}';
	} else {
		// Full-width mode responsive - stack buttons below text on mobile.
		$styles .= '@media (max-width: 782px) {';
		$styles .= '.seopress-user-consent {padding: 16px;}';
		$styles .= '.seopress-user-consent.seopress-user-message {flex-direction: column !important;align-items: stretch;gap: 16px;}';
		$styles .= '.seopress-user-consent.seopress-user-message p:first-child {margin: 0 !important;text-align: center;}';
		$styles .= '.seopress-user-consent.seopress-user-message p:last-child {width: 100%; flex-direction: column;justify-content: stretch;gap: 10px;}';
		$styles .= '.seopress-user-consent.seopress-user-message button {width: 100% !important;min-width: auto !important;}';
		$styles .= '}';
	}

	// Paragraph styling with better spacing.
	if ( ! $is_full_width ) {
		// Modal mode - vertical layout.
		$styles .= '.seopress-user-consent.seopress-user-message p:first-child {margin: 0 0 16px 0;line-height: 1.6;}';
	} else {
		// Full-width mode - text on left, buttons on right on desktop.
		$styles .= '.seopress-user-consent.seopress-user-message p:first-child {margin: 0;line-height: 1.6;flex: 1;}';
	}
	$styles .= '.seopress-user-consent p {margin: 0;font-size: 15px;line-height: 1.6;';

	// Text color.
	$txt_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbTxtCol() );
	if ( ! empty( $txt_color ) ) {
		$styles .= 'color:' . $txt_color . ';';
	} else {
		$styles .= 'color:#2c3e50;';
	}

	$styles .= '}';

	// Link styling.
	$link_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbLkCol() );
	if ( ! empty( $link_color ) ) {
		$styles .= '.seopress-user-consent a{color:' . $link_color . ';';
	} else {
		$styles .= '.seopress-user-consent a{color:#1a1a1a;';
	}
	$styles .= 'text-decoration: underline;font-weight: 500;}';
	$styles .= '.seopress-user-consent a:hover{text-decoration: none;opacity: 0.7;}';

	// Button container for better layout.
	if ( ! $is_full_width ) {
		// Modal mode - centered buttons below text.
		$styles .= '.seopress-user-consent.seopress-user-message p:last-child {display: flex;gap: 12px;justify-content: center;flex-wrap: wrap;margin: 0;}';
	} else {
		// Full-width mode - inline buttons to the right on desktop.
		$styles .= '.seopress-user-consent.seopress-user-message {flex-direction: row;align-items: center;gap: 24px;}';
		$styles .= '.seopress-user-consent.seopress-user-message p:last-child {display: flex;gap: 12px;justify-content: flex-end;flex-wrap: nowrap;margin: 0;flex-shrink: 0;}';
	}

	// Modern button styling.
	$styles .= '.seopress-user-consent button {';
	$styles .= 'padding: 12px 24px;';
	$styles .= 'border: none;';
	$styles .= 'border-radius: 6px;';
	$styles .= 'font-size: 15px;';
	$styles .= 'font-weight: 600;';
	$styles .= 'cursor: pointer;';
	$styles .= 'transition: all 0.2s ease;';
	$styles .= 'flex: 0 1 auto;';
	$styles .= 'min-width: 120px;';

	// Btn background color.
	$btn_bg_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnBg() );
	if ( ! empty( $btn_bg_color ) ) {
		$styles .= 'background:' . $btn_bg_color . ';';
	} else {
		// Modern primary button color.
		$styles .= 'background:#1a1a1a;';
	}

	// Btn text color.
	$btn_txt_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnCol() );
	if ( ! empty( $btn_txt_color ) ) {
		$styles .= 'color:' . $btn_txt_color . ';';
	} else {
		$styles .= 'color:#ffffff;';
	}

	$styles .= '}';

	// Button hover state.
	$styles .= '.seopress-user-consent button:hover{';
	$styles .= 'transform: translateY(-1px);';
	$styles .= 'box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);';

	// Background hover color.
	$bg_hover_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnBgHov() );
	if ( ! empty( $bg_hover_color ) ) {
		$styles .= 'background:' . $bg_hover_color . ';';
	} else {
		$styles .= 'background:#000000;';
	}

	// Text hover color.
	$txt_hover_color = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnColHov() );
	if ( ! empty( $txt_hover_color ) ) {
		$styles .= 'color:' . $txt_hover_color . ';';
	}

	$styles .= '}';

	// Secondary button (Decline).
	$styles .= '#seopress-user-consent-close,#seopress-user-consent-save{';
	$styles .= 'border: 2px solid #d1d5db !important;';

	// Background secondary button.
	$bg_secondary_btn = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnSecBg() );
	if ( ! empty( $bg_secondary_btn ) ) {
		$styles .= 'background:' . $bg_secondary_btn . ';';
	} else {
		$styles .= 'background:#ffffff;';
	}

	// Color secondary button.
	$color_secondary_btn = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnSecCol() );
	if ( ! empty( $color_secondary_btn ) ) {
		$styles .= 'color:' . $color_secondary_btn . ';';
	} else {
		$styles .= 'color:#374151;';
	}

	$styles .= '}';

	// Secondary button hover.
	$styles .= '#seopress-user-consent-close:hover,#seopress-user-consent-save:hover{';

	// Background secondary button hover.
	$bg_secondary_btn_hover = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnSecBgHov() );
	if ( ! empty( $bg_secondary_btn_hover ) ) {
		$styles .= 'background:' . $bg_secondary_btn_hover . ';';
	} else {
		$styles .= 'background:#f9fafb;';
		$styles .= 'border-color: #9ca3af !important;';
	}

	// Color secondary button hover.
	$color_secondary_btn_hover = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBtnSecColHov() );
	if ( ! empty( $color_secondary_btn_hover ) ) {
		$styles .= 'color:' . $color_secondary_btn_hover . ';';
	} else {
		$styles .= 'color:#1f2937;';
	}

	$styles .= '}';

	// Mobile button adjustments.
	$styles .= '@media (max-width: 480px) {';
	$styles .= '.seopress-user-consent.seopress-user-message p:last-child {flex-direction: column;}';
	$styles .= '.seopress-user-consent button {width: 100%;min-width: auto;}';
	$styles .= '}';

	// Per-category choices.
	if ( seopress_get_service( 'GoogleAnalyticsOption' )->is_granular_consent_enabled() ) {
		$accent = ! empty( $btn_bg_color ) ? $btn_bg_color : '#1a1a1a';
		$muted  = ! empty( $txt_color ) ? $txt_color : '#646970';

		// Unfolded, the choices need the full width, whatever the bar layout.
		$styles .= '.seopress-user-consent.seopress-user-message.seopress-user-consent-expanded{flex-direction:column;align-items:stretch;max-height:calc(100vh - 40px);overflow-y:auto;}';
		if ( $is_full_width ) {
			// Unfolded in the bar, the choices are read line by line: narrow the
			// column to the theme's content width so each box stays near its label.
			$styles .= '.seopress-user-consent.seopress-user-message.seopress-user-consent-expanded{--seopress-user-consent-content-width:var(--wp--style--global--content-size, var(--wp--style--global--wide-size, 960px));}';
		}
		$styles .= '.seopress-user-consent.seopress-user-message.seopress-user-consent-expanded p:first-child{flex:none;margin:0 0 16px 0;}';
		$styles .= '.seopress-user-consent-expanded p:last-child{justify-content:center;flex-wrap:wrap;}';
		$styles .= '.seopress-user-consent-categories{border:0;margin:0 0 16px 0;padding:0;min-width:0;text-align:left;}';
		$styles .= '.seopress-user-consent-categories legend{padding:0;margin:0 0 8px 0;font-size:16px;font-weight:600;color:inherit;}';
		$styles .= '.seopress-user-consent-category{display:flex;gap:12px;align-items:flex-start;justify-content:space-between;padding:12px 0;border-top:1px solid rgba(0,0,0,.1);font-size:15px;line-height:1.5;cursor:pointer;}';
		$styles .= 'div.seopress-user-consent-category{cursor:default;}';
		// Necessary is a div and the other categories are labels: :first-of-type
		// would match one of each, so only the category right after the legend.
		$styles .= '.seopress-user-consent-categories legend + .seopress-user-consent-category{border-top:0;}';
		$styles .= '.seopress-user-consent-category-text{display:flex;flex-direction:column;gap:2px;}';
		$styles .= '.seopress-user-consent-category-text span,.seopress-user-consent-category-always{font-size:13px;opacity:.85;color:' . $muted . ';}';
		$styles .= '.seopress-user-consent-category-always{white-space:nowrap;}';
		$styles .= '.seopress-user-consent-category input{width:20px;height:20px;margin:2px 0 0 0;flex-shrink:0;cursor:pointer;accent-color:' . $accent . ';}';
		$styles .= '.seopress-user-consent-category input:focus-visible{outline:2px solid ' . $accent . ';outline-offset:2px;}';
		$styles .= '#seopress-user-consent-customize{background:none;border:none;box-shadow:none;transform:none;min-width:0;padding:12px 8px;text-decoration:underline;color:inherit;}';
		$styles .= '#seopress-user-consent-customize:hover{background:none;color:inherit;box-shadow:none;transform:none;text-decoration:none;}';
		$styles .= '.seopress-user-consent button:focus-visible{outline:2px solid ' . $accent . ';outline-offset:2px;}';
	}

	$cb_backdrop = seopress_get_service( 'GoogleAnalyticsOption' )->getCbBackdrop();
	if ( ! empty( $cb_backdrop ) ) {
		$bg_backdrop = \SEOPress\Helpers\CssValue::color( seopress_get_service( 'GoogleAnalyticsOption' )->getCbBackdropBg() );
		if ( empty( $bg_backdrop ) || ! $bg_backdrop ) {
			$bg_backdrop = 'rgba(0,0,0,.5)';
		}

		$styles .= '.seopress-user-consent-backdrop{';
		$styles .= 'display: flex;';
		$styles .= '-webkit-box-align: center;';
		$styles .= '-webkit-align-items: center;';
		$styles .= '-ms-flex-align: center;';
		$styles .= 'align-items: center;';
		$styles .= 'background: ' . $bg_backdrop . ';';
		$styles .= 'backdrop-filter: blur(2px);';
		$styles .= 'bottom: 0;';
		$styles .= '-webkit-box-orient: vertical;';
		$styles .= '-webkit-box-direction: normal;';
		$styles .= '-webkit-flex-direction: column;';
		$styles .= '-ms-flex-direction: column;';
		$styles .= 'flex-direction: column;';
		$styles .= 'left: 0;';
		$styles .= '-webkit-overflow-scrolling: touch;';
		$styles .= 'overflow-y: auto;';
		$styles .= 'position: fixed;';
		$styles .= 'right: 0;';
		$styles .= '-webkit-tap-highlight-color: transparent;';
		$styles .= 'top: 0;';
		$styles .= 'z-index: 7998;';
		$styles .= '}';
	}

	$styles .= '.seopress-user-consent-hide{display:none !important;}';

	$styles .= '.seopress-edit-choice{
        background: none;
        justify-content: flex-start;
        align-items: flex-start;
        z-index: 7999;
        border: none;
        width: auto;
        transform: none !important;
        left: 20px !important;
        right: auto !important;
        bottom: 20px;
        top: auto;
        box-shadow: none;
        padding: 0;
    }';

	$styles .= '</style>';

	$styles = apply_filters( 'seopress_rgpd_full_message_styles', $styles );

	echo $styles; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inline stylesheet assembled above.
}

/**
 * Everything the browser needs to start the deferred trackers itself.
 *
 * Built as if consent had been granted, whoever is asking for the page: the
 * result is embedded inert and only ever executed by a browser holding the
 * acceptance cookie, so it is the same for every visitor and safe to cache.
 *
 * @return array The tracking snippets, keyed by where they belong.
 */
function seopress_user_consent_payload() {
	seopress_user_consent_building_payload( true );

	$payload = array(
		'gtag_js'        => seopress_google_analytics_js( false ),
		'matomo_js'      => seopress_matomo_js( false ),
		'clarity_js'     => seopress_clarity_js( false ),
		'custom'         => apply_filters( 'seopress_custom_tracking', '' ),
		'head_js'        => seopress_google_analytics_head_code( false ),
		'body_js'        => seopress_google_analytics_body_code( false ),
		'matomo_body_js' => seopress_matomo_body_js( false ),
		'footer_js'      => seopress_google_analytics_footer_code( false ),
	);

	seopress_user_consent_building_payload( false );

	/**
	 * Filter the tracking snippets held back until the visitor accepts.
	 *
	 * @since 10.3.0
	 *
	 * @param array $payload The snippets, keyed by where they belong.
	 */
	$payload = apply_filters( 'seopress_user_consent_payload', $payload );

	// Builders return null when their tracker is off; nothing to hand over.
	return array_filter( (array) $payload );
}

/**
 * Print the deferred trackers as an inert JSON island.
 *
 * The alternative, asking admin-ajax for them on every page view, is one
 * uncached PHP request per page for every visitor who accepted -- on a site
 * running a page cache, precisely what the cache was installed to avoid.
 *
 * @return void
 */
function seopress_cookies_user_consent_payload_html() {
	// Auto-accept prints the trackers on every page already: nothing is deferred.
	if ( '1' === seopress_get_service( 'GoogleAnalyticsOption' )->getHalfDisable() ) {
		return;
	}

	$payload = seopress_user_consent_payload();

	if ( empty( $payload ) ) {
		return;
	}

	// JSON_HEX_TAG keeps a "</script>" inside a snippet from closing the block.
	echo '<script type="application/json" id="seopress-user-consent-payload">' . wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode with JSON_HEX_TAG cannot break out of the block.
}

/**
 * Keep the banner styles out of WP Rocket's Remove Unused CSS.
 *
 * RUCSS empties every inline style block and serves only the rules matching
 * elements present when it built the page's used CSS. The banner swaps its
 * markup in the browser: the "Cookie preferences" button, the backdrop, the
 * categories, the hidden state. A rule dropped for one of them,
 * .seopress-edit-choice above all, leaves the preferences button with the full
 * banner styles, stacked over the Accept and Decline buttons.
 *
 * @param array $exclusions Patterns matched against inline style attributes.
 *
 * @return array The patterns, with the banner block's id.
 */
function seopress_cookies_user_consent_rucss_exclusions( $exclusions ) {
	$exclusions   = (array) $exclusions;
	$exclusions[] = 'seopress-user-consent-css';

	return $exclusions;
}

/**
 * Keep the banner styles out of WP Rocket's Remove Unused CSS, by content.
 *
 * The seopress_rgpd_full_message_styles filter can return a whole new block
 * without the id, as the documented example does. Matching the banner class in
 * the content keeps that block too.
 *
 * @param array $exclusions Patterns matched against inline style contents.
 *
 * @return array The patterns, with the banner class.
 */
function seopress_cookies_user_consent_rucss_content_exclusions( $exclusions ) {
	$exclusions   = (array) $exclusions;
	$exclusions[] = '.seopress-user-consent';

	return $exclusions;
}

/**
 * Cookies user consent render
 *
 * @return void
 */
function seopress_cookies_user_consent_render() {
	$hook = seopress_get_service( 'GoogleAnalyticsOption' )->getHook();
	if ( empty( $hook ) || ! $hook ) {
		$hook = 'wp_head';
	}

	add_action( $hook, 'seopress_cookies_user_consent_html' );
	add_action( $hook, 'seopress_cookies_edit_choice_html' );
	add_action( $hook, 'seopress_cookies_user_consent_styles' );

	add_filter( 'rocket_rucss_inline_atts_exclusions', 'seopress_cookies_user_consent_rucss_exclusions' );
	add_filter( 'rocket_rucss_inline_content_exclusions', 'seopress_cookies_user_consent_rucss_content_exclusions' );

	// Ahead of anything that pushes to window.dataLayer, so the queue and the
	// consent defaults exist before the first gtag() call reaches them.
	add_action( 'wp_head', 'seopress_cookies_user_consent_scripts', 1 );
	add_action( 'wp_head', 'seopress_cookies_user_consent_payload_html', 2 );
}

if ( '1' === seopress_get_service( 'GoogleAnalyticsOption' )->getDisable() ) {
	if ( is_user_logged_in() ) {
		global $wp_roles;

		// Get current user role.
		if ( isset( wp_get_current_user()->roles[0] ) ) {
			$seopress_user_role = wp_get_current_user()->roles[0];
			// If current user role matchs values from SEOPress GA settings then apply.
			if ( ! empty( seopress_get_service( 'GoogleAnalyticsOption' )->getRoles() ) ) {
				if ( array_key_exists( $seopress_user_role, seopress_get_service( 'GoogleAnalyticsOption' )->getRoles() ) ) {
					// Do nothing.
				} else {
					seopress_cookies_user_consent_render();
				}
			} else {
				seopress_cookies_user_consent_render();
			}
		} else {
			seopress_cookies_user_consent_render();
		}
	} else {
		seopress_cookies_user_consent_render();
	}
}

// Build Custom GA.
function seopress_google_analytics_js( $echo ) {
	if ( '' !== seopress_get_service( 'GoogleAnalyticsOption' )->getGA4() && '1' === seopress_get_service( 'GoogleAnalyticsOption' )->getEnableOption() ) {
		// Init.
		$tracking_id                      = seopress_get_service( 'GoogleAnalyticsOption' )->getGA4();
		$seopress_google_analytics_config = array();
		$seopress_google_analytics_event  = array();

		$seopress_google_analytics_html = "\n";

		$consent_state = seopress_user_consent_state();

		if ( 'decline' !== $consent_state ) {
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Vendor tracking snippet: the loader must sit inline, right before the gtag() config block printed below.
			$seopress_google_analytics_html .= '<script async src="' . esc_url( 'https://www.googletagmanager.com/gtag/js?id=' . $tracking_id ) . '"></script>';
		}

		$seopress_google_analytics_html .= '<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}';

		// Consent mode v2.
		//
		// Nothing here on a page render: the defaults belong to the block
		// printed at the top of the head, which every visitor gets, and the
		// browser updates them from its own cookie. This snippet only carries
		// a decision when it is built for a browser that already has one --
		// the deferred payload, or the admin-ajax endpoints.
		//
		// The payload runs in any browser that granted at least one category,
		// so it reads which ones from the cookie rather than assuming all.
		$consent = '';

		if ( seopress_user_consent_building_payload() ) {
			$consent = seopress_user_consent_gtag_update_js();
		} elseif ( 'unknown' !== $consent_state ) {
			$consent = seopress_user_consent_gtag_update_for( seopress_user_consent_granted_categories() );
		}

		$consent = apply_filters( 'seopress_user_consent', $consent );

		$seopress_google_analytics_html .= $consent;

		$linker = seopress_get_service( 'GoogleAnalyticsOption' )->get_linker_configuration();
		if ( ! empty( $linker ) ) {
			$seopress_google_analytics_html .= "gtag('set', 'linker', " . wp_json_encode( $linker, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ");\n";
		}

		$seopress_google_analytics_html .= "gtag('js', new Date());\n";

		if ( is_ssl() ) {
			// Set cookie domain to auto (prevent issues with subdomains).
			$seopress_google_analytics_html .= "gtag('set', 'cookie_domain', 'auto');\n";
			// Set cookie flags to SameSite=None;Secure (prevent issues with subdomains).
			$seopress_google_analytics_html .= "gtag('set', 'cookie_flags', 'SameSite=None;Secure');\n";
		}

		$features = '';

		if ( 'decline' !== $consent_state ) {
			// Dimensions.
			$seopress_google_analytics_config['cd']['cd_hook'] = apply_filters( 'seopress_gtag_cd_hook_cf', isset( $seopress_google_analytics_config['cd']['cd_hook'] ) );
			if ( ! has_filter( 'seopress_gtag_cd_hook_cf' ) ) {
				unset( $seopress_google_analytics_config['cd']['cd_hook'] );
			}

			$seopress_google_analytics_event['cd_hook'] = apply_filters( 'seopress_gtag_cd_hook_ev', isset( $seopress_google_analytics_event['cd_hook'] ) );
			if ( ! has_filter( 'seopress_gtag_cd_hook_ev' ) ) {
				unset( $seopress_google_analytics_config['cd']['cd_hook'] );
			}

			$cd_author_option         = seopress_get_service( 'GoogleAnalyticsOption' )->getCdAuthor();
			$cd_category_option       = seopress_get_service( 'GoogleAnalyticsOption' )->getCdCategory();
			$cd_tag_option            = seopress_get_service( 'GoogleAnalyticsOption' )->getCdTag();
			$cd_post_type_option      = seopress_get_service( 'GoogleAnalyticsOption' )->getCdPostType();
			$cd_logged_in_user_option = seopress_get_service( 'GoogleAnalyticsOption' )->getCdLoggedInUser();
			if ( ( ! empty( $cd_author_option ) && 'none' !== $cd_author_option )
					|| ( ! empty( $cd_category_option ) && 'none' !== $cd_category_option )
					|| ( ! empty( $cd_tag_option ) && 'none' !== $cd_tag_option )
					|| ( ! empty( $cd_post_type_option ) && 'none' !== $cd_post_type_option )
					|| ( ! empty( $cd_logged_in_user_option ) && 'none' !== $cd_logged_in_user_option )
					|| ( '' !== isset( $seopress_google_analytics_config['cd']['cd_hook'] ) && '' !== isset( $seopress_google_analytics_event['cd_hook'] ) )
				) {
				$seopress_google_analytics_config['cd']['cd_start'] = '{';
			} else {
				unset( $seopress_google_analytics_config['cd'] );
			}

			if ( ! empty( $cd_author_option ) ) {
				if ( 'none' !== $cd_author_option ) {
					if ( is_singular() ) {
						$seopress_google_analytics_config['cd']['cd_author'] = seopress_js_string( $cd_author_option ) . ": 'cd_author',";

						$seopress_google_analytics_event['cd_author'] = "gtag('event', " . seopress_js_string( __( 'Authors', 'wp-seopress' ) ) . ", {'cd_author': " . seopress_js_string( get_the_author() ) . ", 'non_interaction': true});";

						$seopress_google_analytics_config['cd']['cd_author'] = apply_filters( 'seopress_gtag_cd_author_cf', $seopress_google_analytics_config['cd']['cd_author'] );

						$seopress_google_analytics_event['cd_author'] = apply_filters( 'seopress_gtag_cd_author_ev', $seopress_google_analytics_event['cd_author'] );
					}
				}
			}
			if ( ! empty( $cd_category_option ) ) {
				if ( 'none' !== $cd_category_option ) {
					if ( is_single() && has_category() ) {
						$categories = get_the_category();

						if ( ! empty( $categories ) ) {
							// Encoded at the point of use; esc_html() here produced entities a <script> never decodes.
							$get_first_category = $categories[0]->name;
						}

						$seopress_google_analytics_config['cd']['cd_categories'] = seopress_js_string( $cd_category_option ) . ": 'cd_categories',";

						$seopress_google_analytics_event['cd_categories'] = "gtag('event', " . seopress_js_string( __( 'Categories', 'wp-seopress' ) ) . ", {'cd_categories': " . seopress_js_string( $get_first_category ) . ", 'non_interaction': true});";

						$seopress_google_analytics_config['cd']['cd_categories'] = apply_filters( 'seopress_gtag_cd_categories_cf', $seopress_google_analytics_config['cd']['cd_categories'] );

						$seopress_google_analytics_event['cd_categories'] = apply_filters( 'seopress_gtag_cd_categories_ev', $seopress_google_analytics_event['cd_categories'] );
					}
				}
			}

			if ( ! empty( $cd_tag_option ) && 'none' !== $cd_tag_option ) {
				if ( is_single() && has_tag() ) {
					$tags = get_the_tags();
					if ( ! empty( $tags ) ) {
						$seopress_comma_count = count( $tags );
						$get_tags             = '';
						foreach ( $tags as $key => $value ) {
							$get_tags .= $value->name;
							if ( $key < $seopress_comma_count - 1 ) {
								$get_tags .= ', ';
							}
						}
					}

					$seopress_google_analytics_config['cd']['cd_tags'] = seopress_js_string( $cd_tag_option ) . ": 'cd_tags',";

					$seopress_google_analytics_event['cd_tags'] = "gtag('event', " . seopress_js_string( __( 'Tags', 'wp-seopress' ) ) . ", {'cd_tags': " . seopress_js_string( $get_tags ) . ", 'non_interaction': true});";

					$seopress_google_analytics_config['cd']['cd_tags'] = apply_filters( 'seopress_gtag_cd_tags_cf', $seopress_google_analytics_config['cd']['cd_tags'] );

					$seopress_google_analytics_event['cd_tags'] = apply_filters( 'seopress_gtag_cd_tags_ev', $seopress_google_analytics_event['cd_tags'] );
				}
			}

			if ( ! empty( $cd_post_type_option ) && 'none' !== $cd_post_type_option ) {
				if ( is_single() ) {
					$seopress_google_analytics_config['cd']['cd_cpt'] = seopress_js_string( $cd_post_type_option ) . ": 'cd_cpt',";

					$seopress_google_analytics_event['cd_cpt'] = "gtag('event', " . seopress_js_string( __( 'Post types', 'wp-seopress' ) ) . ", {'cd_cpt': " . seopress_js_string( get_post_type() ) . ", 'non_interaction': true});";

					$seopress_google_analytics_config['cd']['cd_cpt'] = apply_filters( 'seopress_gtag_cd_cpt_cf', $seopress_google_analytics_config['cd']['cd_cpt'] );

					$seopress_google_analytics_event['cd_cpt'] = apply_filters( 'seopress_gtag_cd_cpt_ev', $seopress_google_analytics_event['cd_cpt'] );
				}
			}

			if ( ! empty( $cd_logged_in_user_option ) && 'none' !== $cd_logged_in_user_option ) {
				if ( wp_get_current_user()->ID ) {
					$seopress_google_analytics_config['cd']['cd_logged_in'] = seopress_js_string( $cd_logged_in_user_option ) . ": 'cd_logged_in',";

					$seopress_google_analytics_event['cd_logged_in'] = "gtag('event', " . seopress_js_string( __( 'Connected users', 'wp-seopress' ) ) . ", {'cd_logged_in': " . seopress_js_string( wp_get_current_user()->ID ) . ", 'non_interaction': true});";

					$seopress_google_analytics_config['cd']['cd_logged_in'] = apply_filters( 'seopress_gtag_cd_logged_in_cf', $seopress_google_analytics_config['cd']['cd_logged_in'] );

					$seopress_google_analytics_event['cd_logged_in'] = apply_filters( 'seopress_gtag_cd_logged_in_ev', $seopress_google_analytics_event['cd_logged_in'] );
				}
			}

			if ( ! empty( $seopress_google_analytics_config['cd']['cd_logged_in'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_cpt'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_tags'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_categories'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_author'] ) ||
					( ! empty( $seopress_google_analytics_config['cd']['cd_hook'] ) && ! empty( $seopress_google_analytics_event['cd_hook'] ) ) ) {
				$seopress_google_analytics_config['cd']['cd_end'] = '}, ';
			} else {
				$seopress_google_analytics_config['cd']['cd_start'] = '';
			}

			// External links.
			if ( ! empty( seopress_get_service( 'GoogleAnalyticsOption' )->getLinkTrackingEnable() ) ) {
				$seopress_google_analytics_click_event['link_tracking'] =
				"window.addEventListener('load', function () {
    var links = document.querySelectorAll('a');
    for (let i = 0; i < links.length; i++) {
        links[i].addEventListener('click', function(e) {
            var n = this.href.includes(" . seopress_js_string( wp_parse_url( get_home_url(), PHP_URL_HOST ) ) . ");
            if (n == false) {
                gtag('event', 'click', {'event_category': 'external links','event_label' : this.href});
            }
        });
        }
    });
    ";
				$seopress_google_analytics_click_event['link_tracking'] = apply_filters( 'seopress_gtag_link_tracking_ev', $seopress_google_analytics_click_event['link_tracking'] );
				$seopress_google_analytics_html                        .= $seopress_google_analytics_click_event['link_tracking'];
			}

			// Downloads tracking.
			if ( ! empty( seopress_get_service( 'GoogleAnalyticsOption' )->getDownloadTrackingEnable() ) ) {
				$download_tracking_option = seopress_tracking_patterns_regex( seopress_get_service( 'GoogleAnalyticsOption' )->getDownloadTracking(), '/.' );
				if ( ! empty( $download_tracking_option ) ) {
					$seopress_google_analytics_click_event['download_tracking'] =
					"window.addEventListener('load', function () {
        var donwload_links = document.querySelectorAll('a');
        for (let j = 0; j < donwload_links.length; j++) {
            donwload_links[j].addEventListener('click', function(e) {
                var down = this.href.match(new RegExp(" . seopress_js_string( '.*\\.(' . $download_tracking_option . ')(\\?.*)?$' ) . ", 'i'));
                if (down != null) {
                    gtag('event', 'click', {'event_category': 'downloads','event_label' : this.href});
                }
            });
            }
        });
    ";
					$seopress_google_analytics_click_event['download_tracking'] = apply_filters( 'seopress_gtag_download_tracking_ev', $seopress_google_analytics_click_event['download_tracking'] );
					$seopress_google_analytics_html                            .= $seopress_google_analytics_click_event['download_tracking'];
				}
			}

			// Affiliate tracking.
			if ( ! empty( seopress_get_service( 'GoogleAnalyticsOption' )->getAffiliateTrackingEnable() ) ) {
				$affiliate_tracking_option = seopress_tracking_patterns_regex( seopress_get_service( 'GoogleAnalyticsOption' )->getAffiliateTracking() );
				if ( ! empty( $affiliate_tracking_option ) ) {
					$seopress_google_analytics_click_event['outbound_tracking'] =
					"window.addEventListener('load', function () {
        var outbound_links = document.querySelectorAll('a');
        for (let k = 0; k < outbound_links.length; k++) {
            outbound_links[k].addEventListener('click', function(e) {
                var out = this.href.match(new RegExp(" . seopress_js_string( '/(?:' . $affiliate_tracking_option . ')/' ) . ", 'gi'));
                if (out != null) {
                    gtag('event', 'click', {'event_category': 'outbound/affiliate','event_label' : this.href});
                }
            });
            }
        });";
					$seopress_google_analytics_click_event['outbound_tracking'] = apply_filters( 'seopress_gtag_outbound_tracking_ev', $seopress_google_analytics_click_event['outbound_tracking'] );
					$seopress_google_analytics_html                            .= $seopress_google_analytics_click_event['outbound_tracking'];
				}
			}

			// Phone tracking.
			if ( ! empty( seopress_get_service( 'GoogleAnalyticsOption' )->getPhoneTracking() ) ) {
				$seopress_google_analytics_click_event['phone_tracking'] =
				"window.addEventListener('load', function () {
        var links = document.querySelectorAll('a');
        for (let i = 0; i < links.length; i++) {
            links[i].addEventListener('click', function(e) {
                var n = this.href.includes('tel:');
                if (n === true) {
                    gtag('event', 'click', {'event_category': 'phone','event_label' : this.href.slice(4)});
                }
            });
        }
    });";
				$seopress_google_analytics_click_event['phone_tracking'] = apply_filters( 'seopress_gtag_phone_tracking_ev', $seopress_google_analytics_click_event['phone_tracking'] );
				$seopress_google_analytics_html                         .= $seopress_google_analytics_click_event['phone_tracking'];
			}

			do_action( 'seopress_ga4_before_sending_data' );

			// Send data.
			$features = '';
			if ( ! empty( $seopress_google_analytics_config['cd']['cd_logged_in'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_cpt'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_tags'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_categories'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_author'] ) ||
					! empty( $seopress_google_analytics_config['cd']['cd_hook'] ) ) {
				$seopress_google_analytics_config['cd']['cd_start'] = "'custom_map': {";
			}
			if ( ! empty( $seopress_google_analytics_config ) ) {
				if ( ! empty( $seopress_google_analytics_config['cd']['cd_start'] ) ) {
					array_unshift( $seopress_google_analytics_config['cd'], $seopress_google_analytics_config['cd']['cd_start'] );
					unset( $seopress_google_analytics_config['cd']['cd_start'] );
				}
				$features = ', {';
				foreach ( $seopress_google_analytics_config as $key => $feature ) {
					if ( 'cd' === $key ) {
						foreach ( $feature as $_key => $cd ) {
							$features .= $cd;
						}
					} else {
						$features .= $feature;
					}
				}
				$features .= '}';
			}
		}

		// Measurement ID.
		if ( '' !== seopress_get_service( 'GoogleAnalyticsOption' )->getGA4() ) {
			$seopress_gtag_ga4               = "\n gtag('config', " . seopress_js_string( seopress_get_service( 'GoogleAnalyticsOption' )->getGA4() ) . " " . $features . ');';
			$seopress_gtag_ga4               = apply_filters( 'seopress_gtag_ga4', $seopress_gtag_ga4 );
			$seopress_google_analytics_html .= $seopress_gtag_ga4;
			$seopress_google_analytics_html .= "\n";
		}

		// Ads.
		if ( 'decline' !== $consent_state ) {
			$ads_options = seopress_get_service( 'GoogleAnalyticsOption' )->getAds();
			if ( ! empty( $ads_options ) ) {
				$seopress_gtag_ads               = "\n gtag('config', " . seopress_js_string( $ads_options ) . ");";
				$seopress_gtag_ads               = apply_filters( 'seopress_gtag_ads', $seopress_gtag_ads );
				$seopress_google_analytics_html .= $seopress_gtag_ads;
				$seopress_google_analytics_html .= "\n";
			}

			$events = '';
			if ( ! empty( $seopress_google_analytics_event ) ) {
				foreach ( $seopress_google_analytics_event as $event ) {
					$seopress_google_analytics_html .= $event;
					$seopress_google_analytics_html .= "\n";
				}
			}
		}

		$seopress_gtag_before_closing_script = '';
		$seopress_gtag_before_closing_script = apply_filters( 'seopress_gtag_before_closing_script', $seopress_gtag_before_closing_script );
		if ( ! empty( $seopress_gtag_before_closing_script ) ) {
			$seopress_google_analytics_html .= $seopress_gtag_before_closing_script;
		}

		$seopress_google_analytics_html .= '</script>';
		$seopress_google_analytics_html .= "\n";

		$seopress_google_analytics_html = apply_filters( 'seopress_gtag_html', $seopress_google_analytics_html );

		if ( true === $echo ) {
			echo $seopress_google_analytics_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Third-party tracking snippet, printed verbatim on purpose.
		} else {
			return $seopress_google_analytics_html;
		}
	}
}
add_action( 'seopress_google_analytics_html', 'seopress_google_analytics_js', 10, 1 );

/**
 * Google analytics js arguments
 *
 * @return void
 */
function seopress_google_analytics_js_arguments() {
	$echo = true;
	do_action( 'seopress_google_analytics_html', $echo );
}

/**
 * Custom tracking hook
 *
 * @return void
 */
function seopress_custom_tracking_hook() {
	$data['custom'] = '';
	$data['custom'] = apply_filters( 'seopress_custom_tracking', $data['custom'] );
	echo $data['custom']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered markup, third parties are expected to return HTML.
}

/**
 * Build custom code after body tag opening
 *
 * @param bool $echo Echo.
 *
 * @return void
 */
function seopress_google_analytics_body_code( $echo ) {
	$seopress_html_body = seopress_get_service( 'GoogleAnalyticsOption' )->getOtherTrackingBody();
	if ( empty( $seopress_html_body ) || ! $seopress_html_body ) {
		return;
	}

	if ( 'none' === $seopress_html_body ) {
		return;
	}

	$seopress_html_body = apply_filters( 'seopress_custom_body_tracking', $seopress_html_body );
	if ( true === $echo ) {
		echo "\n" . $seopress_html_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Third-party tracking snippet, printed verbatim on purpose.
	} else {
		return "\n" . $seopress_html_body;
	}
}
add_action( 'seopress_custom_body_tracking_html', 'seopress_google_analytics_body_code', 10, 1 );

/**
 * Custom tracking body hook
 *
 * @return void
 */
function seopress_custom_tracking_body_hook() {
	$echo = true;
	do_action( 'seopress_custom_body_tracking_html', $echo );
}

/**
 * Build custom code before body tag closing
 *
 * @param bool $echo Echo.
 *
 * @return void
 */
function seopress_google_analytics_footer_code( $echo ) {
	$seopress_html_footer = seopress_get_service( 'GoogleAnalyticsOption' )->getOtherTrackingFooter();
	if ( empty( $seopress_html_footer ) || ! $seopress_html_footer ) {
		return;
	}

	if ( 'none' === $seopress_html_footer ) {
		return;
	}

	$seopress_html_footer = apply_filters( 'seopress_custom_footer_tracking', $seopress_html_footer );
	if ( true === $echo ) {
		echo "\n" . $seopress_html_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Third-party tracking snippet, printed verbatim on purpose.
	} else {
		return "\n" . $seopress_html_footer;
	}
}
add_action( 'seopress_custom_footer_tracking_html', 'seopress_google_analytics_footer_code', 10, 1 );

/**
 * Custom tracking footer hook
 *
 * @return void
 */
function seopress_custom_tracking_footer_hook() {
	$echo = true;
	do_action( 'seopress_custom_footer_tracking_html', $echo );
}

/**
 * Build custom code in head
 *
 * @param bool $echo Echo.
 *
 * @return void
 */
function seopress_google_analytics_head_code( $echo ) {
	$seopress_html_head = seopress_get_service( 'GoogleAnalyticsOption' )->getOtherTracking();
	if ( empty( $seopress_html_head ) || ! $seopress_html_head ) {
		return;
	}

	if ( 'none' === $seopress_html_head ) {
		return;
	}

	$seopress_html_head = apply_filters( 'seopress_gtag_after_additional_tracking_html', $seopress_html_head );

	if ( true === $echo ) {
		echo "\n" . $seopress_html_head; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Third-party tracking snippet, printed verbatim on purpose.
	} else {
		return "\n" . $seopress_html_head;
	}
}
add_action( 'seopress_custom_head_tracking_html', 'seopress_google_analytics_head_code', 10, 1 );

/**
 * Custom tracking head hook
 *
 * @return void
 */
function seopress_custom_tracking_head_hook() {
	$echo = true;
	do_action( 'seopress_custom_head_tracking_html', $echo );
}
