<?php
/**
 * Third-party embeds held back by the cookie banner.
 *
 * @package SEOPress
 */

namespace SEOPress\Actions\Front;

defined( 'ABSPATH' ) || exit;

use SEOPress\Core\Hooks\ExecuteHooksFrontend;

/**
 * Hold back YouTube, Vimeo and Google Maps iframes until the visitor consents.
 *
 * Their players set third-party cookies as soon as the page loads, whatever
 * the visitor answers. With the setting on, each iframe is printed without its
 * URL, inside a placeholder, and assets/js/seopress-cookies-ajax.js puts it
 * back once the visitor grants the category its provider needs, or asks for
 * that one embed.
 *
 * Every visitor gets the same markup, so a page cache cannot freeze one
 * visitor's answer into the page: see inc/functions/user-consent-state.php.
 *
 * @since 10.5.0
 */
class ConsentEmbeds implements ExecuteHooksFrontend {
	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		// Late, so iframes printed by blocks, shortcodes and oEmbed are all there.
		add_filter( 'the_content', array( $this, 'filter_html' ), 99 );
		add_filter( 'widget_text_content', array( $this, 'filter_html' ), 99 );
		add_filter( 'widget_block_content', array( $this, 'filter_html' ), 99 );
		// oEmbed output printed outside the post content, by themes and builders.
		add_filter( 'embed_oembed_html', array( $this, 'filter_html' ), 99 );

		add_action( 'wp_head', array( $this, 'print_styles' ), 3 );
		add_filter( 'rocket_rucss_inline_atts_exclusions', array( $this, 'rucss_exclusions' ) );
	}

	/**
	 * Whether embeds are held back in the current response.
	 *
	 * Not in feeds, the REST API (the block editor previews embeds through it)
	 * or AMP pages, where the banner script does not run. Neither on a Bricks
	 * builder screen, which loads no banner either.
	 *
	 * @return bool
	 */
	public function applies() {
		if ( is_admin() || wp_doing_ajax() || is_feed() ) {
			return false;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}

		if ( isset( $_GET['bricks'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks the parameter is there, as the banner script does.
			return false;
		}

		if ( function_exists( 'amp_is_request' ) && did_action( 'wp' ) && amp_is_request() ) {
			return false;
		}

		return function_exists( 'seopress_user_consent_holds_back_embeds' ) && seopress_user_consent_holds_back_embeds();
	}

	/**
	 * Replace the iframes of known providers with placeholders.
	 *
	 * @param string $html The HTML to filter.
	 *
	 * @return string
	 */
	public function filter_html( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<iframe' ) || ! $this->applies() ) {
			return $html;
		}

		/*
		 * wp_trim_excerpt() runs the_content (and oEmbed, through it) to build
		 * an automatic excerpt, then keeps only the text: the placeholder would
		 * leave its message and button label in the excerpt. The iframe itself
		 * has no text, so it disappears from the excerpt as before.
		 */
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return $html;
		}

		return $this->hold_back( $html );
	}

	/**
	 * Replace the iframes of known providers with placeholders.
	 *
	 * The iframe is kept whole inside a template element, its URL moved to
	 * data-seopress-src: a template is never rendered, and lazy-loading scripts
	 * looking for src or data-src leave it alone.
	 *
	 * @param string $html The HTML to rewrite.
	 *
	 * @return string
	 */
	public function hold_back( $html ) {
		$providers    = seopress_user_consent_embed_providers();
		$requirements = seopress_user_consent_embed_categories();

		if ( empty( $providers ) ) {
			return $html;
		}

		$output = '';
		$offset = 0;
		$start  = $this->find_tag( $html, '<iframe', 0 );

		while ( null !== $start ) {
			$output .= substr( $html, $offset, $start - $offset );
			$end     = $this->start_tag_end( $html, $start );
			$resume  = null === $end ? $start + 7 : $end;

			if ( null === $end ) {
				// A quote or the tag itself is left open: markup printed later may end it.
				$bracket  = strpos( $html, '>', $start );
				$end      = false === $bracket ? strlen( $html ) : $bracket + 1;
				$fragment = rtrim( substr( $html, $start, $end - $start ), '>' );
				$inputs   = array( $fragment . '></iframe>', $fragment . '"></iframe>', $fragment . "'></iframe>" );
			} else {
				$close     = $this->find_tag( $html, '</iframe', $end );
				$next      = $this->find_tag( $html, '<iframe', $end );
				$close_end = null === $close ? false : strpos( $html, '>', $close );

				if ( false === $close_end || ( null !== $next && $next < $close ) ) {
					// Never closed: hold back the start tag alone, so nothing after it ends up in the template.
					$inputs = array( substr( $html, $start, $end - $start ) . '</iframe>' );
				} else {
					$end    = $close_end + 1;
					$inputs = array( substr( $html, $start, $end - $start ) );
				}
			}

			$replacement = null;
			foreach ( $inputs as $input ) {
				$placeholder = $this->placeholder( $input, $providers, $requirements );

				// placeholder() returns what it was given when the iframe stays.
				if ( $placeholder !== $input ) {
					$replacement = $placeholder;
					break;
				}
			}

			if ( null === $replacement ) {
				$output .= substr( $html, $start, $resume - $start );
				$offset  = $resume;
			} else {
				$output .= $replacement;
				$offset  = $end;
			}

			$start = $this->find_tag( $html, '<iframe', $offset );
		}

		return $output . substr( $html, $offset );
	}

	/**
	 * Find a tag by name, "<iframe" without matching "<iframes".
	 *
	 * @param string $html   The HTML.
	 * @param string $tag    The start of the tag, "<iframe" or "</iframe".
	 * @param int    $offset Where to start.
	 *
	 * @return int|null The offset of the tag, or null.
	 */
	private function find_tag( $html, $tag, $offset ) {
		$position = stripos( $html, $tag, $offset );

		while ( false !== $position ) {
			$after = $position + strlen( $tag );

			if ( ! isset( $html[ $after ] ) || false !== strpos( " \t\n\r\f/>", $html[ $after ] ) ) {
				return $position;
			}

			$position = stripos( $html, $tag, $after );
		}

		return null;
	}

	/**
	 * Where the iframe start tag found at an offset ends.
	 *
	 * A string scan rather than a regular expression: on a long page, PCRE can
	 * reach its backtracking limit and fail, which would let the iframes load.
	 *
	 * @param string $html  The HTML.
	 * @param int    $start The offset of "<iframe".
	 *
	 * @return int|null The offset right after the ">" ending the start tag, or null when it never ends.
	 */
	private function start_tag_end( $html, $start ) {
		$length = strlen( $html );
		$index  = $start + 7;

		while ( $index < $length ) {
			$index += strcspn( $html, '>"\'', $index );

			if ( $index >= $length ) {
				return null;
			}

			if ( '>' === $html[ $index ] ) {
				return $index + 1;
			}

			// A quote only opens a value after "=": title=Bob's has none.
			$before = $index - 1;
			while ( ctype_space( $html[ $before ] ) ) {
				--$before;
			}

			if ( '=' !== $html[ $before ] ) {
				++$index;
				continue;
			}

			$quote_end = strpos( $html, $html[ $index ], $index + 1 );

			if ( false === $quote_end ) {
				return null;
			}

			$index = $quote_end + 1;
		}

		return null;
	}

	/**
	 * The placeholder for one iframe, or the iframe itself when no provider matches.
	 *
	 * @param string $iframe       The iframe element.
	 * @param array  $providers    The providers, see seopress_user_consent_embed_providers().
	 * @param array  $requirements The categories each provider needs.
	 *
	 * @return string
	 */
	private function placeholder( $iframe, array $providers, array $requirements ) {
		$tag = new \WP_HTML_Tag_Processor( $iframe );

		if ( ! $tag->next_tag( 'iframe' ) ) {
			return $iframe;
		}

		$src = $tag->get_attribute( 'src' );

		if ( ! is_string( $src ) || '' === trim( $src ) ) {
			return $iframe;
		}

		$slug = $this->provider_for( $src, $providers );

		if ( null === $slug ) {
			return $iframe;
		}

		$width  = $tag->get_attribute( 'width' );
		$height = $tag->get_attribute( 'height' );

		$tag->remove_attribute( 'src' );
		$tag->set_attribute( 'data-seopress-src', $src );

		$style = '';
		if ( is_string( $width ) && is_string( $height ) && ctype_digit( $width ) && ctype_digit( $height ) && (int) $width > 0 && (int) $height > 0 ) {
			$style = ' style="' . esc_attr( 'aspect-ratio:' . (int) $width . '/' . (int) $height . ';max-width:' . (int) $width . 'px' ) . '"';
		}

		$provider = $providers[ $slug ];

		// Spans: an iframe often sits in a paragraph, which a div would break.
		return '<span class="seopress-consent-embed" data-seopress-consent-embed="' . esc_attr( $slug ) . '"' . $style . '>'
			. '<span class="seopress-consent-embed-text">' . esc_html( $this->message( $provider['label'], isset( $requirements[ $slug ] ) ? $requirements[ $slug ] : array() ) ) . '</span>'
			. '<button type="button" class="seopress-consent-embed-load">' . esc_html( $provider['button'] ) . '</button>'
			. '<template>' . $tag->get_updated_html() . '</template>'
			. '</span>';
	}

	/**
	 * The provider an iframe URL belongs to.
	 *
	 * @param string $src       The iframe URL.
	 * @param array  $providers The providers.
	 *
	 * @return string|null The provider slug, or null for any other URL.
	 */
	private function provider_for( $src, array $providers ) {
		$url = wp_parse_url( trim( $src ) );

		if ( empty( $url['host'] ) ) {
			return null;
		}

		$host = strtolower( $url['host'] );
		$path = isset( $url['path'] ) ? $url['path'] : '/';

		foreach ( $providers as $slug => $provider ) {
			foreach ( $provider['hosts'] as $entry ) {
				$parts      = explode( '/', $entry, 2 );
				$entry_host = $parts[0];
				$entry_path = isset( $parts[1] ) ? '/' . $parts[1] : '';
				$host_match = $host === $entry_host || substr( $host, -strlen( '.' . $entry_host ) ) === '.' . $entry_host;
				$path_match = '' === $entry_path || 0 === strpos( $path, $entry_path );

				if ( $host_match && $path_match ) {
					return $slug;
				}
			}
		}

		return null;
	}

	/**
	 * What the placeholder tells the visitor.
	 *
	 * @param string $label        The provider name.
	 * @param array  $alternatives The categories the provider needs.
	 *
	 * @return string
	 */
	private function message( $label, array $alternatives ) {
		if ( 1 === count( $alternatives ) && 1 === count( $alternatives[0] ) ) {
			$categories = seopress_user_consent_categories();
			$category   = $alternatives[0][0];

			if ( isset( $categories[ $category ] ) ) {
				return sprintf(
					/* translators: 1: a service name, such as YouTube, 2: a cookie category, such as Advertising */
					__( 'This %1$s content may set cookies. It loads once you allow %2$s cookies.', 'wp-seopress' ),
					$label,
					$categories[ $category ]['label']
				);
			}
		}

		return sprintf(
			/* translators: %s: a service name, such as YouTube */
			__( 'This %s content may set cookies. It loads once you accept them.', 'wp-seopress' ),
			$label
		);
	}

	/**
	 * Print the placeholder styles, while embeds are held back.
	 *
	 * @return void
	 */
	public function print_styles() {
		if ( ! $this->applies() ) {
			return;
		}

		echo '<style id="seopress-consent-embed-css">'
			. '.seopress-consent-embed{box-sizing:border-box;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;width:100%;min-height:150px;margin:0 auto;padding:24px;background:#f0f0f0;color:#1e1e1e;text-align:center;font-size:15px;line-height:1.5;}'
			. '.wp-has-aspect-ratio .seopress-consent-embed{position:absolute;top:0;left:0;height:100%;max-width:none !important;}'
			. '.seopress-consent-embed-load{cursor:pointer;}'
			. '</style>' . "\n";
	}

	/**
	 * Keep the placeholder styles out of WP Rocket's Remove Unused CSS.
	 *
	 * The placeholders are only in the page until the visitor consents, so the
	 * used CSS may have been built without them.
	 *
	 * @param array $exclusions Patterns matched against inline style attributes.
	 *
	 * @return array
	 */
	public function rucss_exclusions( $exclusions ) {
		$exclusions   = (array) $exclusions;
		$exclusions[] = 'seopress-consent-embed-css';

		return $exclusions;
	}
}
