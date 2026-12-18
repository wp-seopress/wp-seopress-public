<?php // phpcs:ignore

namespace SEOPress\Helpers\Metas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI training and AI grounding preferences, as Bing reads them from
 * 1 February 2027.
 *
 * Both default to Allow, so nothing is printed unless a preference is set:
 * on the post or term itself, or for every post of a post type and every term
 * of a taxonomy in Titles & Metas. A post or term choice wins over the one of
 * its post type or taxonomy.
 *
 * Syntax, from Bing's FAQ (https://www.bing.com/webmasters/help/new-ai-preferences-2t1cc16d):
 *     <meta name="Bingbot" content="ai-training:disallow">
 *     <meta name="Bingbot" content="ai-grounding:disallow">
 *     <meta name="Bingbot" content="ai-grounding:disallowextended">
 *
 * @since 10.5.2
 */
abstract class AiPreferences {

	/**
	 * Whether a page may be used to train generative AI models.
	 */
	const TRAINING = 'training';

	/**
	 * Whether a page may be used to ground AI answers (Copilot...).
	 */
	const GROUNDING = 'grounding';

	/**
	 * Post and term meta keys.
	 */
	const TRAINING_META_KEY  = '_seopress_robots_ai_training';
	const GROUNDING_META_KEY = '_seopress_robots_ai_grounding';

	/**
	 * Keys in `seopress_titles_single_titles[ $post_type ]` and
	 * `seopress_titles_tax_titles[ $taxonomy ]`.
	 */
	const TRAINING_OPTION_KEY  = 'ai_training';
	const GROUNDING_OPTION_KEY = 'ai_grounding';

	/**
	 * Values.
	 */
	const ALLOW             = 'allow';
	const DISALLOW_EXTENDED = 'disallowextended';
	const DISALLOW          = 'disallow';

	/**
	 * The meta tag name Bing documents.
	 */
	const META_NAME = 'Bingbot';

	/**
	 * Both preferences.
	 *
	 * @return string[]
	 */
	public static function get_preferences() {
		return array( self::TRAINING, self::GROUNDING );
	}

	/**
	 * The post and term meta key of a preference.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_meta_key( $preference ) {
		return self::GROUNDING === $preference ? self::GROUNDING_META_KEY : self::TRAINING_META_KEY;
	}

	/**
	 * The key of a preference in the post type and taxonomy settings.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_option_key( $preference ) {
		return self::GROUNDING === $preference ? self::GROUNDING_OPTION_KEY : self::TRAINING_OPTION_KEY;
	}

	/**
	 * The values a preference accepts besides the default.
	 *
	 * Allow can only be chosen on a post or a term, to override the setting of
	 * its post type or taxonomy (or, for training, a robots.txt rule): a post
	 * type or taxonomy set to Allow is the same as one with no setting.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 * @param bool   $with_allow Whether Allow is offered.
	 *
	 * @return string[]
	 */
	public static function get_values( $preference, $with_allow = true ) {
		$values = self::GROUNDING === $preference ? array( self::DISALLOW_EXTENDED, self::DISALLOW ) : array( self::DISALLOW );

		if ( $with_allow ) {
			array_unshift( $values, self::ALLOW );
		}

		return $values;
	}

	/**
	 * A stored or submitted value, or '' when it is not one of the values of
	 * the preference.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 * @param mixed  $value      The value.
	 * @param bool   $with_allow Whether Allow is accepted.
	 *
	 * @return string
	 */
	public static function sanitize( $preference, $value, $with_allow = true ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = strtolower( trim( $value ) );

		return in_array( $value, self::get_values( $preference, $with_allow ), true ) ? $value : '';
	}

	/**
	 * Sanitizes the preferences stored in the post type or taxonomy settings
	 * (`seopress_titles_single_titles` or `seopress_titles_tax_titles`).
	 *
	 * An invalid or empty value is removed, so the stored option only carries
	 * the preferences that were set.
	 *
	 * @param mixed $settings The settings, keyed by post type or taxonomy.
	 *
	 * @return mixed
	 */
	public static function sanitize_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			return $settings;
		}

		foreach ( $settings as $name => $values ) {
			if ( ! is_array( $values ) ) {
				continue;
			}

			foreach ( self::get_preferences() as $preference ) {
				$key = self::get_option_key( $preference );

				if ( ! array_key_exists( $key, $values ) ) {
					continue;
				}

				$value = self::sanitize( $preference, $values[ $key ], false );

				if ( '' === $value ) {
					unset( $settings[ $name ][ $key ] );
				} else {
					$settings[ $name ][ $key ] = $value;
				}
			}
		}

		return $settings;
	}

	/**
	 * The preference set for every post of a post type, '' when none.
	 *
	 * @param string $post_type  The post type.
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_post_type_default( $post_type, $preference ) {
		return self::get_setting( 'seopress_titles_single_titles', $post_type, $preference );
	}

	/**
	 * The preference set for every term of a taxonomy, '' when none.
	 *
	 * @param string $taxonomy   The taxonomy.
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_taxonomy_default( $taxonomy, $preference ) {
		return self::get_setting( 'seopress_titles_tax_titles', $taxonomy, $preference );
	}

	/**
	 * A preference from the post type or taxonomy settings.
	 *
	 * @param string $option     The titles option key.
	 * @param string $name       The post type or taxonomy.
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	protected static function get_setting( $option, $name, $preference ) {
		if ( ! is_string( $name ) || '' === $name ) {
			return '';
		}

		$settings = seopress_get_service( 'TitleOption' )->searchOptionByKey( $option );
		$key      = self::get_option_key( $preference );

		if ( ! is_array( $settings ) || ! isset( $settings[ $name ][ $key ] ) ) {
			return '';
		}

		return self::sanitize( $preference, $settings[ $name ][ $key ], false );
	}

	/**
	 * The preference chosen on a post, '' when it follows its post type.
	 *
	 * @param int    $post_id    The post ID.
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_post_choice( $post_id, $preference ) {
		return self::sanitize( $preference, get_post_meta( (int) $post_id, self::get_meta_key( $preference ), true ) );
	}

	/**
	 * The preference chosen on a term, '' when it follows its taxonomy.
	 *
	 * @param int    $term_id    The term ID.
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_term_choice( $term_id, $preference ) {
		return self::sanitize( $preference, get_term_meta( (int) $term_id, self::get_meta_key( $preference ), true ) );
	}

	/**
	 * Saves the preferences submitted by the SEO metabox form of a post or a
	 * term (fields `seopress_robots_ai_training` and `seopress_robots_ai_grounding`).
	 *
	 * A preference whose field is missing is left as it is. An empty or
	 * invalid value removes the meta, so the post or term follows its post
	 * type or taxonomy.
	 *
	 * @param string $meta_type 'post' or 'term'.
	 * @param int    $object_id The post or term ID.
	 * @param array  $submitted The submitted fields, unslashed.
	 *
	 * @return void
	 */
	public static function save_submitted( $meta_type, $object_id, $submitted ) {
		foreach ( self::get_preferences() as $preference ) {
			$meta_key = self::get_meta_key( $preference );
			$field    = ltrim( $meta_key, '_' );

			if ( ! isset( $submitted[ $field ] ) ) {
				continue;
			}

			$value = self::sanitize( $preference, $submitted[ $field ] );

			if ( '' === $value ) {
				delete_metadata( $meta_type, (int) $object_id, $meta_key );
			} else {
				update_metadata( $meta_type, (int) $object_id, $meta_key, $value );
			}
		}
	}

	/**
	 * The state of each preference for the SEO metabox form: the value chosen
	 * on the post or term, and the one of its post type or taxonomy.
	 *
	 * @param string $meta_type 'post' or 'term'.
	 * @param int    $object_id The post or term ID.
	 * @param string $parent_name The post type or taxonomy.
	 *
	 * @return array[] { value, inherited }, keyed by preference.
	 */
	public static function get_form_state( $meta_type, $object_id, $parent_name ) {
		$state = array();

		foreach ( self::get_preferences() as $preference ) {
			$state[ $preference ] = array(
				'value'     => 'term' === $meta_type ? self::get_term_choice( $object_id, $preference ) : self::get_post_choice( $object_id, $preference ),
				'inherited' => 'term' === $meta_type ? self::get_taxonomy_default( $parent_name, $preference ) : self::get_post_type_default( $parent_name, $preference ),
			);
		}

		return $state;
	}

	/**
	 * The preference that applies to a post.
	 *
	 * @param int    $post_id    The post ID.
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string '' when nothing is set.
	 */
	public static function resolve_for_post( $post_id, $preference ) {
		$choice = self::get_post_choice( $post_id, $preference );

		if ( '' !== $choice ) {
			return $choice;
		}

		$post_type = get_post_type( (int) $post_id );

		return $post_type ? self::get_post_type_default( $post_type, $preference ) : '';
	}

	/**
	 * The preference that applies to a term.
	 *
	 * @param \WP_Term $term       The term.
	 * @param string   $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string '' when nothing is set.
	 */
	public static function resolve_for_term( $term, $preference ) {
		if ( ! $term instanceof \WP_Term ) {
			return '';
		}

		$choice = self::get_term_choice( $term->term_id, $preference );

		if ( '' !== $choice ) {
			return $choice;
		}

		return self::get_taxonomy_default( $term->taxonomy, $preference );
	}

	/**
	 * The directives of a set of resolved preferences.
	 *
	 * @param array $resolved Value of each preference, keyed by preference.
	 *
	 * @return string[] For example array( 'ai-training:disallow' ).
	 */
	protected static function to_directives( $resolved ) {
		$directives = array();

		foreach ( self::get_preferences() as $preference ) {
			if ( ! empty( $resolved[ $preference ] ) ) {
				$directives[] = 'ai-' . $preference . ':' . $resolved[ $preference ];
			}
		}

		return $directives;
	}

	/**
	 * The directives of a post.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return string[]
	 */
	public static function get_post_directives( $post_id ) {
		$resolved = array();

		foreach ( self::get_preferences() as $preference ) {
			$resolved[ $preference ] = self::resolve_for_post( $post_id, $preference );
		}

		return self::to_directives( $resolved );
	}

	/**
	 * The directives of a term.
	 *
	 * @param \WP_Term $term The term.
	 *
	 * @return string[]
	 */
	public static function get_term_directives( $term ) {
		$resolved = array();

		foreach ( self::get_preferences() as $preference ) {
			$resolved[ $preference ] = self::resolve_for_term( $term, $preference );
		}

		return self::to_directives( $resolved );
	}

	/**
	 * The directives of the page being displayed.
	 *
	 * A single post, the posts page, the WooCommerce Shop page, and a
	 * category, tag or taxonomy archive. Other archives have no setting.
	 *
	 * @return string[]
	 */
	public static function get_current_directives() {
		$directives = array();

		// WooCommerce shows the Shop page as the products archive: read the page,
		// not the first product of the loop.
		$shop_page_id = ShopPage::archive_id();

		if ( $shop_page_id ) {
			$directives = self::get_post_directives( $shop_page_id );
		} elseif ( is_singular() ) {
			$post_id    = seopress_get_the_id();
			$directives = $post_id ? self::get_post_directives( $post_id ) : array();
		} elseif ( is_home() && ! is_front_page() && get_option( 'page_for_posts' ) ) {
			$directives = self::get_post_directives( (int) get_option( 'page_for_posts' ) );
		} elseif ( ( is_tax() || is_category() || is_tag() ) && ! is_search() ) {
			$directives = self::get_term_directives( get_queried_object() );
		}

		/**
		 * Filter the AI preference directives printed for the current page.
		 *
		 * Each directive is printed in its own `<meta name="Bingbot">` tag.
		 * Return an empty array to print none.
		 *
		 * @since 10.5.2
		 *
		 * @param string[] $directives For example array( 'ai-training:disallow', 'ai-grounding:disallowextended' ).
		 */
		$directives = apply_filters( 'seopress_titles_ai_preferences', $directives );

		return is_array( $directives ) ? array_values( array_filter( $directives, 'is_string' ) ) : array();
	}

	/**
	 * The meta tags of a list of directives.
	 *
	 * @param string[] $directives The directives.
	 *
	 * @return string
	 */
	public static function get_tags( $directives ) {
		$html = '';

		foreach ( $directives as $directive ) {
			$html .= '<meta name="' . esc_attr( self::META_NAME ) . '" content="' . esc_attr( $directive ) . '">' . "\n";
		}

		return $html;
	}

	/**
	 * The options of a post or term select.
	 *
	 * The first one follows the post type or taxonomy, and says what that
	 * currently is.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 * @param string $inherited  The post type or taxonomy value, '' for none.
	 *
	 * @return array[] { value, label }
	 */
	public static function get_options( $preference, $inherited = '' ) {
		$labels = self::get_value_labels( $preference );

		$options = array(
			array(
				'value' => '',
				/* translators: %s: the value set for the post type or taxonomy, e.g. "Allow" */
				'label' => sprintf( __( 'Default (%s)', 'wp-seopress' ), $labels[ '' !== $inherited ? $inherited : self::ALLOW ] ),
			),
		);

		foreach ( self::get_values( $preference ) as $value ) {
			$options[] = array(
				'value' => $value,
				'label' => $labels[ $value ],
			);
		}

		return $options;
	}

	/**
	 * The label of each value.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string[]
	 */
	public static function get_value_labels( $preference ) {
		$labels = array(
			self::ALLOW    => __( 'Allow', 'wp-seopress' ),
			self::DISALLOW => __( 'Do not allow', 'wp-seopress' ),
		);

		if ( self::GROUNDING === $preference ) {
			$labels[ self::DISALLOW_EXTENDED ] = __( 'Only in Microsoft services', 'wp-seopress' );
		}

		return $labels;
	}

	/**
	 * The field label of a preference.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_label( $preference ) {
		return self::GROUNDING === $preference
			? __( 'Use this page to ground AI answers (Bing)', 'wp-seopress' )
			: __( 'Use this page to train AI models (Bing)', 'wp-seopress' );
	}

	/**
	 * The help text of a preference: what it does and what it does not.
	 *
	 * @param string $preference self::TRAINING or self::GROUNDING.
	 *
	 * @return string
	 */
	public static function get_description( $preference ) {
		if ( self::GROUNDING === $preference ) {
			return __( 'Whether Microsoft may use this page as a source for AI-generated answers (Copilot, AI answers in Bing, Microsoft 365). "Only in Microsoft services" keeps it out of the grounding services Microsoft sells to other companies. Adds a "Bingbot" meta tag with ai-grounding:disallow or ai-grounding:disallowextended. It does not remove the page from Bing search results.', 'wp-seopress' );
		}

		return __( 'Whether Microsoft may use this page to train generative AI models. Adds a "Bingbot" meta tag with ai-training:disallow. "Allow" overrides a robots.txt rule for this page. It does not remove the page from Bing search results.', 'wp-seopress' );
	}
}
