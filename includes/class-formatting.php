<?php
/**
 * Number display helpers for admin / UI (grouped digits, no line wrap).
 *
 * Input fields keep raw digits. Grouping is for on-screen display only.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Formatting
 */
class Art_LMS_Formatting {

	/**
	 * Non-breaking space kept for parsing values saved by older plugin versions.
	 *
	 * @return string
	 */
	public static function nbsp() {
		return "\xc2\xa0";
	}

	/**
	 * Thousands separator for display strings.
	 *
	 * @return string
	 */
	public static function thousands_sep() {
		return ' ';
	}

	/**
	 * Strip grouping spaces (regular and non-breaking) from a numeric string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_numeric_string( $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		$value = str_replace( array( ' ', self::nbsp(), "\xC2\xA0" ), '', $value );

		return str_replace( ',', '.', $value );
	}

	/**
	 * Parse a money / price value, ignoring grouping spaces.
	 *
	 * @param mixed $value Raw amount.
	 * @return float
	 */
	public static function parse_amount( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (float) $value;
		}

		$normalized = self::normalize_numeric_string( $value );

		if ( '' === $normalized || ! is_numeric( $normalized ) ) {
			return 0.0;
		}

		return (float) $normalized;
	}

	/**
	 * Format an integer with thousands groups for display: 1000 → "1 000".
	 *
	 * Uses a regular space. Line wrapping is prevented with CSS nowrap.
	 *
	 * @param mixed $value Raw number.
	 * @return string
	 */
	public static function format_integer( $value ) {
		return number_format( (int) round( self::parse_amount( $value ) ), 0, '.', self::thousands_sep() );
	}

	/**
	 * Format a decimal with grouped integer part (e.g. percentages).
	 *
	 * @param mixed $value    Raw number.
	 * @param int   $decimals Digits after decimal separator.
	 * @return string
	 */
	public static function format_decimal( $value, $decimals = 1 ) {
		$decimals = max( 0, (int) $decimals );

		return number_format( self::parse_amount( $value ), $decimals, ',', self::thousands_sep() );
	}

	/**
	 * Format whole-ruble money for display (amount + ₽, one line).
	 *
	 * @param mixed  $amount   Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function format_money( $amount, $currency = 'RUB' ) {
		$formatted = self::format_integer( $amount );
		$currency  = strtoupper( trim( (string) $currency ) );

		if ( 'RUB' === $currency || '' === $currency ) {
			return $formatted . ' ₽';
		}

		return $formatted . ' ' . $currency;
	}

	/**
	 * Normalize a stored price for admin inputs: digits only, no grouping.
	 *
	 * @param mixed $price Raw price (may contain spaces).
	 * @return string Empty string when empty; otherwise whole-ruble digits.
	 */
	public static function format_integer_input_value( $price ) {
		$price = trim( (string) $price );

		if ( '' === $price ) {
			return '';
		}

		$normalized = self::normalize_numeric_string( $price );

		if ( ! is_numeric( $normalized ) ) {
			return $price;
		}

		return (string) (int) round( (float) $normalized );
	}

	/**
	 * Normalize a price string for storage (digits only).
	 *
	 * @param mixed $price Raw price.
	 * @return string
	 */
	public static function normalize_price_for_storage( $price ) {
		$price = trim( (string) $price );

		if ( '' === $price ) {
			return '';
		}

		$normalized = self::normalize_numeric_string( $price );

		if ( ! is_numeric( $normalized ) ) {
			return $price;
		}

		return (string) (int) round( (float) $normalized );
	}

	/**
	 * Wrap a formatted number for admin HTML (nowrap).
	 *
	 * @param string $formatted Already formatted number string.
	 * @return string Safe HTML span.
	 */
	public static function wrap_admin_number( $formatted ) {
		$formatted = (string) $formatted;

		if ( '' === $formatted ) {
			return '';
		}

		return '<span class="art-lms-num">' . esc_html( $formatted ) . '</span>';
	}
}
