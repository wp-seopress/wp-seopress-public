<?php // phpcs:ignore

namespace SEOPress\Thirds\ACF;

defined( 'ABSPATH' ) || exit;

/**
 * The text held in ACF fields, for the content analysis.
 *
 * Shipped from 4.6 to 7.6 for the keyword analysis, then removed when the
 * analysis moved to the rendered page. Content depth and internal links read
 * the database again since, so a site whose text lives in ACF fields was
 * reported as thin and without inbound links (#2276, #2278). The filters keep
 * their pre-7.7 names and meaning, so snippets written for those versions
 * work again.
 *
 * Works with Secure Custom Fields, which exposes the same API.
 *
 * @since 4.6.0
 * @since 10.5.0 Reads raw values, and finds the posts linking from a field.
 */
class ContentAnalysisAcfFields {

	/**
	 * Field types whose value is page text.
	 *
	 * @var string[]
	 */
	protected $single_field_types = array( 'text', 'textarea', 'wysiwyg' );

	/**
	 * Field types holding other fields.
	 *
	 * @var string[]
	 */
	protected $complex_field_types = array( 'repeater', 'flexible_content', 'group' );

	/**
	 * Text fields of every field group, memoized for the request.
	 *
	 * @var array|null
	 */
	protected $text_field_targets = null;

	/**
	 * Whether ACF fields are read at all.
	 *
	 * @since 10.5.0
	 *
	 * @return bool
	 */
	public function isEnabled() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( ! function_exists( 'get_field_objects' ) ) {
			return false;
		}

		/**
		 * Filter whether the content analysis reads the text of ACF fields.
		 *
		 * @since 4.6.0
		 * @since 10.5.0 Also turns off the search for links stored in ACF fields.
		 *
		 * @param bool $enabled Default true.
		 */
		return (bool) apply_filters( 'seopress_content_analysis_acf_fields', true );
	}

	/**
	 * Field types whose value is read as text.
	 *
	 * @since 4.6.0
	 *
	 * @return string[]
	 */
	public function getSingleFieldTypes() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		/**
		 * Filter the ACF field types whose value is read as text.
		 *
		 * @since 4.6.0
		 *
		 * @param string[] $types Default text, textarea and wysiwyg.
		 */
		return (array) apply_filters( 'seopress_single_field_types_acf_analysis', $this->single_field_types );
	}

	/**
	 * Field types whose sub fields are read.
	 *
	 * @since 4.6.0
	 *
	 * @return string[]
	 */
	public function getComplexeFieldTypes() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		/**
		 * Filter the ACF field types whose sub fields are read.
		 *
		 * @since 4.6.0
		 *
		 * @param string[] $types Default repeater, flexible_content and group.
		 */
		return (array) apply_filters( 'seopress_complex_field_types_acf_analysis', $this->complex_field_types );
	}

	/**
	 * The text of the ACF fields of a post.
	 *
	 * Raw values: formatting a WYSIWYG field runs `the_content` filters and
	 * shortcodes, which the word count strips anyway.
	 *
	 * @since 4.6.0
	 *
	 * @param int $id The post ID.
	 *
	 * @return string
	 */
	public function addAcfContent( $id ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( ! function_exists( 'get_field_objects' ) ) {
			return '';
		}

		$fields = get_field_objects( $id, false );

		if ( ! is_array( $fields ) ) {
			return '';
		}

		$content = '';
		foreach ( $fields as $field ) {
			$content .= $this->getFieldContent( $field, $id );
		}

		return $content;
	}

	/**
	 * The text of one field, walking the sub fields of a complex one.
	 *
	 * @since 4.6.0
	 * @since 10.5.0 Reads the raw value of the field instead of looping with have_rows().
	 *
	 * @param array $field The field, with its raw value.
	 * @param int   $id    The post ID.
	 *
	 * @return string
	 */
	public function getFieldContent( $field, $id = 0 ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( ! is_array( $field ) || empty( $field['type'] ) || ! isset( $field['value'] ) ) {
			return '';
		}

		$value = $field['value'];

		if ( in_array( $field['type'], $this->getSingleFieldTypes(), true ) ) {
			return is_string( $value ) && '' !== trim( $value ) ? $value . "\n" : '';
		}

		if ( ! in_array( $field['type'], $this->getComplexeFieldTypes(), true ) || ! is_array( $value ) || empty( $value ) ) {
			return '';
		}

		$sub_fields = $this->getSubFields( $field );

		// A group holds one row keyed by field key, a repeater or a flexible
		// content field a list of them.
		$rows = array_values( $value ) === $value ? $value : array( $value );

		$content = '';
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			foreach ( $row as $key => $sub_value ) {
				if ( ! isset( $sub_fields[ $key ] ) ) {
					continue;
				}

				$sub_field          = $sub_fields[ $key ];
				$sub_field['value'] = $sub_value;
				$content           .= $this->getFieldContent( $sub_field, $id );
			}
		}

		return $content;
	}

	/**
	 * IDs of the posts with a link to a URL in one of their ACF text fields.
	 *
	 * Searches only the meta keys of text fields: the names of the top-level
	 * ones, and the prefix of the fields that hold some (`sections_0_text`
	 * for a repeater `sections`), both read through the meta_key index. The
	 * sibling `_name` reference ACF stores next to each value confirms the
	 * field type, so an image or a URL field sharing a prefix is not read.
	 *
	 * @since 10.5.0
	 *
	 * @param int    $post_id The analysed post ID, left out of the result.
	 * @param string $url     The URL to look for.
	 *
	 * @return int[]
	 */
	public function getLinkingPostIds( $post_id, $url ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( ! is_string( $url ) || '' === $url ) {
			return array();
		}

		$targets = $this->getTextFieldTargets();

		if ( empty( $targets['keys'] ) || ( empty( $targets['names'] ) && empty( $targets['prefixes'] ) ) ) {
			return array();
		}

		global $wpdb;

		$where_key = array();
		$params    = array();

		if ( ! empty( $targets['names'] ) ) {
			$where_key[] = 'm.meta_key IN (' . implode( ',', array_fill( 0, count( $targets['names'] ), '%s' ) ) . ')';
			$params      = array_merge( $params, $targets['names'] );
		}

		foreach ( $targets['prefixes'] as $prefix ) {
			$where_key[] = 'm.meta_key LIKE %s';
			$params[]    = $wpdb->esc_like( $prefix ) . '%';
		}

		$params[] = '%' . $wpdb->esc_like( $url ) . '%';
		$params   = array_merge( $params, $targets['keys'] );
		$params[] = (int) $post_id;

		$sql = "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->postmeta} r ON r.post_id = m.post_id AND r.meta_key = CONCAT( '_', m.meta_key )
			WHERE ( " . implode( ' OR ', $where_key ) . ' )
			AND m.meta_value LIKE %s
			AND r.meta_value IN (' . implode( ',', array_fill( 0, count( $targets['keys'] ), '%s' ) ) . ')
			AND m.post_id <> %d';

		$ids = $wpdb->get_col( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- placeholders built above, no cache for a one-off search.

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * The text fields of every field group: their keys, the meta keys of the
	 * top-level ones, and the meta key prefixes of the fields holding some.
	 *
	 * @since 10.5.0
	 *
	 * @return array{keys: string[], names: string[], prefixes: string[]}
	 */
	public function getTextFieldTargets() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( null !== $this->text_field_targets ) {
			return $this->text_field_targets;
		}

		$targets = array(
			'keys'     => array(),
			'names'    => array(),
			'prefixes' => array(),
		);

		if ( function_exists( 'acf_get_field_groups' ) && function_exists( 'acf_get_fields' ) ) {
			$groups = acf_get_field_groups();

			foreach ( is_array( $groups ) ? $groups : array() as $group ) {
				$fields = acf_get_fields( $group );

				foreach ( is_array( $fields ) ? $fields : array() as $field ) {
					$this->collectTopLevelField( $field, $targets );
				}
			}
		}

		$targets = array_map(
			function ( $values ) {
				return array_values( array_unique( array_filter( $values, 'strlen' ) ) );
			},
			$targets
		);

		$this->text_field_targets = $targets;

		return $targets;
	}

	/**
	 * Add a top-level field to the targets.
	 *
	 * @param array $field   The field.
	 * @param array $targets The targets, by reference.
	 *
	 * @return void
	 */
	protected function collectTopLevelField( $field, array &$targets ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		if ( ! is_array( $field ) || empty( $field['name'] ) || empty( $field['type'] ) ) {
			return;
		}

		if ( in_array( $field['type'], $this->getSingleFieldTypes(), true ) ) {
			$targets['keys'][]  = (string) $field['key'];
			$targets['names'][] = (string) $field['name'];
			return;
		}

		// A seamless clone stores its fields under their own names.
		if ( 'clone' === $field['type'] ) {
			foreach ( $this->getSubFields( $field ) as $sub_field ) {
				$this->collectTopLevelField( $sub_field, $targets );
			}
		}

		$keys = $this->collectNestedTextKeys( $field );

		if ( ! empty( $keys ) ) {
			$targets['keys']       = array_merge( $targets['keys'], $keys );
			$targets['prefixes'][] = $field['name'] . '_';
		}
	}

	/**
	 * Keys of the text fields nested in a field.
	 *
	 * @param array $field The field.
	 *
	 * @return string[]
	 */
	protected function collectNestedTextKeys( $field ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$keys = array();

		foreach ( $this->getSubFields( $field ) as $sub_field ) {
			if ( empty( $sub_field['type'] ) ) {
				continue;
			}

			if ( in_array( $sub_field['type'], $this->getSingleFieldTypes(), true ) && ! empty( $sub_field['key'] ) ) {
				$keys[] = (string) $sub_field['key'];
				continue;
			}

			$keys = array_merge( $keys, $this->collectNestedTextKeys( $sub_field ) );
		}

		return $keys;
	}

	/**
	 * The sub fields of a field, flexible content layouts included, keyed by
	 * field key.
	 *
	 * @param array $field The field.
	 *
	 * @return array
	 */
	protected function getSubFields( $field ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid
		$sub_fields = array();

		if ( ! empty( $field['sub_fields'] ) && is_array( $field['sub_fields'] ) ) {
			$sub_fields = $field['sub_fields'];
		}

		if ( ! empty( $field['layouts'] ) && is_array( $field['layouts'] ) ) {
			foreach ( $field['layouts'] as $layout ) {
				if ( ! empty( $layout['sub_fields'] ) && is_array( $layout['sub_fields'] ) ) {
					$sub_fields = array_merge( $sub_fields, $layout['sub_fields'] );
				}
			}
		}

		$keyed = array();
		foreach ( $sub_fields as $sub_field ) {
			if ( is_array( $sub_field ) && ! empty( $sub_field['key'] ) ) {
				$keyed[ $sub_field['key'] ] = $sub_field;
			}
		}

		return $keyed;
	}
}
