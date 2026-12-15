<?php // phpcs:ignore

namespace SEOPress\Helpers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates values that settings write into an inline stylesheet.
 *
 * The cookie bar colours and width are concatenated into a <style> block on
 * every front-end page. A text sanitizer strips tags but keeps ";", "{" and
 * "}", so whoever can save those settings could otherwise close the rule and
 * add their own CSS for the whole page. Only well-formed values pass; anything
 * else becomes an empty string and the caller falls back to its default.
 *
 * @since 10.5.0
 */
class CssValue {

	/**
	 * How deep var() fallbacks may nest, as in var(--a, var(--b, #333)).
	 */
	const MAX_FALLBACK_DEPTH = 3;

	/**
	 * A CSS colour: hex, a colour function, a custom property or a keyword.
	 *
	 * A custom property may carry a colour as its fallback, var(--x, #333), and
	 * a colour function may take custom properties as arguments, as in
	 * rgba(var(--bs-primary-rgb), 1). The only functions accepted are the
	 * colour functions and var(), so nothing like url() gets through.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string The value, or '' when it is not a colour.
	 */
	public static function color( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		return self::is_color( $value, 0 ) ? $value : '';
	}

	/**
	 * Whether a trimmed value is a colour.
	 *
	 * @param string $value Trimmed value.
	 * @param int    $depth How many var() fallbacks enclose it.
	 *
	 * @return bool
	 */
	private static function is_color( $value, $depth ) {
		if ( 1 === preg_match( '/^#[0-9a-f]{3,8}$/i', $value ) || 1 === preg_match( '/^[a-z]{3,30}$/i', $value ) ) {
			return true;
		}

		// A custom property, with or without a colour as its fallback.
		if ( 1 === preg_match( '/^var\(\s*--[a-z0-9_-]+\s*(?:,(.*))?\)$/is', $value, $match ) ) {
			if ( ! isset( $match[1] ) ) {
				return true;
			}

			return $depth < self::MAX_FALLBACK_DEPTH && self::is_color( trim( $match[1] ), $depth + 1 );
		}

		// A colour function. Its arguments are numbers, units, "none", commas and
		// the "/" alpha separator, or custom properties standing for them: each
		// var(--name) is set aside before the check, so no other function is let in.
		if ( 1 === preg_match( '/^(rgba?|hsla?|hwb|lab|lch|oklab|oklch)\((.*)\)$/is', $value, $match ) ) {
			$arguments = preg_replace( '/var\(\s*--[a-z0-9_-]+\s*\)/i', '0', $match[2] );

			return 1 === preg_match( '/^[0-9a-z.,%\/\s+-]*$/i', $arguments );
		}

		return false;
	}

	/**
	 * A cookie bar width: a number, optionally a percentage.
	 *
	 * The stylesheet appends "px" itself when there is no "%", so a width typed
	 * with "px" is kept without it rather than refused.
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return string The value, or '' when it is not a width.
	 */
	public static function width( $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return '';
		}

		$value = trim( (string) $value );

		if ( 1 !== preg_match( '/^(\d{1,4}(?:\.\d{1,2})?)\s*(%|px)?$/i', $value, $match ) ) {
			return '';
		}

		return '%' === ( isset( $match[2] ) ? $match[2] : '' ) ? $match[1] . '%' : $match[1];
	}
}
