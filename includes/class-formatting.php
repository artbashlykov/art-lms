<?php
/**
 * Number display helpers for admin / UI (grouped digits, no line wrap).
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Formatting
 */
class Art_LMS_Formatting {

	/**
	 * Non-breaking space (keeps digit groups on one line).
	 *
	 * @return string
	 */
	public static function nbsp() {
		return "\xc2\xa0";
	}

	/**
	 * Format an integer with thin thousands groups: 1000 → "1 000".
	 *
	 * Uses NBSP so the value cannot wrap mid-number.
	 *
	 * @param mixed $value Raw number.
	 * @return string
	 */
	public static function format_integer( $value ) {
		return number_format( (int) round( (float) $value ), 0, '.', self::nbsp() );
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

		return number_format( (float) $value, $decimals, ',', self::nbsp() );
	}

	/**
	 * Format whole-ruble money for display (amount + ₽, one line).
	 *
	 * @param mixed  $amount   Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function format_money( $amount, $currency = 'RUB' ) {
		$nbsp      = self::nbsp();
		$formatted = self::format_integer( $amount );
		$currency  = strtoupper( trim( (string) $currency ) );

		if ( 'RUB' === $currency || '' === $currency ) {
			return $formatted . $nbsp . '₽';
		}

		return $formatted . $nbsp . $currency;
	}

	/**
	 * Format a stored price string for display / admin inputs.
	 *
	 * @param mixed $price Raw price (may contain spaces).
	 * @return string Empty string when empty; otherwise grouped digits without ₽.
	 */
	public static function format_integer_input_value( $price ) {
		$price = trim( (string) $price );

		if ( '' === $price ) {
			return '';
		}

		$normalized = str_replace( array( ' ', self::nbsp() ), '', $price );
		$normalized = str_replace( ',', '.', $normalized );

		if ( ! is_numeric( $normalized ) ) {
			return $price;
		}

		return self::format_integer( $normalized );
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
