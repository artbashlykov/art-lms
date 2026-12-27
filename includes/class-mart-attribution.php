<?php
/**
 * Optional MAX messenger attribution on checkout — additive only.
 *
 * Accepts the MAX client number from the URL / form as mart_id or user_id.
 * mart_id wins when both are present. Stores digits-only id in order form_data
 * under the mart_id key. Does not change payment gateways or grant-access logic.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Mart_Attribution
 */
class Art_LMS_Mart_Attribution {

	const PARAM        = 'mart_id';
	const PARAM_ALIAS  = 'user_id';
	const SWITCH_PARAM = 'art_lms_user_switch';
	const COOKIE       = 'art_lms_mart_id';
	const COOKIE_DAYS  = 14;
	const FIELD_KEY    = 'mart_id';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'art_lms_checkout_url', array( __CLASS__, 'filter_checkout_url' ), 20, 2 );
		add_filter( 'art_lms_order_form_snapshot', array( __CLASS__, 'filter_order_form_snapshot' ), 10, 2 );
		add_action( 'art_lms_checkout_form_after_fields', array( __CLASS__, 'render_hidden_field' ) );
		/* Checkout renders and exits on template_redirect priority 0. */
		add_action( 'template_redirect', array( __CLASS__, 'maybe_persist_cookie' ), -1 );
	}

	/**
	 * Digits-only MAX user id (empty if invalid).
	 *
	 * @param mixed $raw Raw value.
	 * @return string
	 */
	public static function sanitize( $raw ) {
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		$raw = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $raw ) || strlen( $raw ) < 3 || strlen( $raw ) > 32 ) {
			return '';
		}

		return $raw;
	}

	/**
	 * Resolve from GET, POST, cookie (priority order).
	 *
	 * GET/POST: mart_id first, then user_id. user_id is ignored on the
	 * WordPress user-switch URL, where user_id is a site account id.
	 *
	 * @return string
	 */
	public static function resolve_from_request() {
		$from_get = self::id_from_get();
		if ( '' !== $from_get ) {
			return $from_get;
		}

		$from_post = self::id_from_post();
		if ( '' !== $from_post ) {
			return $from_post;
		}

		if ( isset( $_COOKIE[ self::COOKIE ] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via self::sanitize().
			return self::sanitize( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		}

		return '';
	}

	/**
	 * Persist cookie when URL carries mart_id or user_id (best-effort; URL remains primary).
	 */
	public static function maybe_persist_cookie() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$id = self::id_from_get();
		if ( '' === $id ) {
			return;
		}

		self::set_cookie( $id );
	}

	/**
	 * @param string $mart_id Sanitized id.
	 */
	public static function set_cookie( $mart_id ) {
		$mart_id = self::sanitize( $mart_id );
		if ( '' === $mart_id || headers_sent() ) {
			return;
		}

		$expire = time() + ( self::COOKIE_DAYS * DAY_IN_SECONDS );
		$secure = is_ssl();

		if ( PHP_VERSION_ID >= 70300 ) {
			setcookie(
				self::COOKIE,
				$mart_id,
				array(
					'expires'  => $expire,
					'path'     => '/',
					'secure'   => $secure,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		} else {
			setcookie( self::COOKIE, $mart_id, $expire, '/; samesite=Lax', '', $secure, true );
		}

		$_COOKIE[ self::COOKIE ] = $mart_id;
	}

	/**
	 * Append mart_id to checkout URLs when known.
	 *
	 * Skipped in wp-admin so «Вставка» / copy links stay clean (no admin's own
	 * mart_id from cookie after testing). Front-end buttons and MAX funnel
	 * links still get mart_id from the visitor URL / cookie / {user_id}.
	 *
	 * @param string $url       Checkout URL.
	 * @param int    $button_id Button ID.
	 * @return string
	 */
	public static function filter_checkout_url( $url, $button_id = 0 ) {
		unset( $button_id );
		$url = (string) $url;
		if ( '' === $url ) {
			return $url;
		}

		/* Admin screens (incl. payment-button «Вставка») — never inject mart_id. */
		if ( is_admin() ) {
			return $url;
		}

		$id = self::resolve_from_request();
		if ( '' === $id ) {
			return $url;
		}

		return add_query_arg( self::PARAM, $id, $url );
	}

	/**
	 * Hidden field on checkout form.
	 */
	public static function render_hidden_field() {
		$id = self::resolve_from_request();
		if ( '' !== $id ) {
			self::set_cookie( $id );
		}
		?>
		<input
			type="hidden"
			name="<?php echo esc_attr( self::PARAM ); ?>"
			id="art-lms-field-mart-id"
			value="<?php echo esc_attr( $id ); ?>"
			autocomplete="off"
		/>
		<?php
	}

	/**
	 * Inject mart_id into form_data snapshot (non-required, never blocks checkout).
	 *
	 * @param array<string, mixed> $snapshot Snapshot with fields.
	 * @param array<string, mixed> $input    Raw input.
	 * @return array<string, mixed>
	 */
	public static function filter_order_form_snapshot( $snapshot, $input ) {
		$snapshot = is_array( $snapshot ) ? $snapshot : array( 'fields' => array() );
		$input    = is_array( $input ) ? $input : array();

		$id = self::id_from_input( $input );
		if ( '' === $id ) {
			$id = self::resolve_from_request();
		}
		if ( '' === $id ) {
			return $snapshot;
		}

		$fields = isset( $snapshot['fields'] ) && is_array( $snapshot['fields'] ) ? $snapshot['fields'] : array();
		$found  = false;

		foreach ( $fields as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( self::FIELD_KEY === (string) ( $row['key'] ?? '' ) ) {
				$fields[ $i ]['value'] = $id;
				$fields[ $i ]['label'] = 'MAX ID';
				$fields[ $i ]['type']  = 'field';
				$found                 = true;
				break;
			}
		}

		if ( ! $found ) {
			$fields[] = array(
				'key'   => self::FIELD_KEY,
				'label' => 'MAX ID',
				'value' => $id,
				'type'  => 'field',
			);
		}

		$snapshot['fields'] = $fields;

		return $snapshot;
	}

	/**
	 * Read mart_id from stored order form_data.
	 *
	 * @param object|array<string, mixed>|null $order Order row.
	 * @return string
	 */
	public static function get_from_order( $order ) {
		if ( is_object( $order ) ) {
			$raw = $order->form_data ?? '';
		} elseif ( is_array( $order ) ) {
			$raw = $order['form_data'] ?? '';
		} else {
			return '';
		}

		$snapshot = Art_LMS_Order_Form_Data::decode( is_string( $raw ) ? $raw : '' );
		foreach ( $snapshot['fields'] as $row ) {
			if ( self::FIELD_KEY === (string) ( $row['key'] ?? '' ) ) {
				return self::sanitize( $row['value'] ?? '' );
			}
		}

		return '';
	}

	/**
	 * MAX id from GET: mart_id, then user_id.
	 *
	 * @return string
	 */
	private static function id_from_get() {
		// Public marketing attribution (like UTM) — no nonce; always passed through self::sanitize().
		if ( isset( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Recommended -- Sanitized via self::sanitize().
			$from_mart = self::sanitize( wp_unslash( $_GET[ self::PARAM ] ) );
			if ( '' !== $from_mart ) {
				return $from_mart;
			}
		}

		if ( self::is_user_switch_request() ) {
			return '';
		}

		if ( isset( $_GET[ self::PARAM_ALIAS ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Recommended -- Sanitized via self::sanitize().
			return self::sanitize( wp_unslash( $_GET[ self::PARAM_ALIAS ] ) );
		}

		return '';
	}

	/**
	 * MAX id from POST: mart_id, then user_id.
	 *
	 * @return string
	 */
	private static function id_from_post() {
		if ( isset( $_POST[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Sanitized via self::sanitize(); checkout verifies CSRF elsewhere.
			$from_mart = self::sanitize( wp_unslash( $_POST[ self::PARAM ] ) );
			if ( '' !== $from_mart ) {
				return $from_mart;
			}
		}

		if ( self::is_user_switch_request() ) {
			return '';
		}

		if ( isset( $_POST[ self::PARAM_ALIAS ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- Sanitized via self::sanitize(); checkout verifies CSRF elsewhere.
			return self::sanitize( wp_unslash( $_POST[ self::PARAM_ALIAS ] ) );
		}

		return '';
	}

	/**
	 * MAX id from checkout JSON / form input: mart_id, then user_id.
	 *
	 * @param array<string, mixed> $input Raw input.
	 * @return string
	 */
	private static function id_from_input( $input ) {
		if ( isset( $input[ self::PARAM ] ) ) {
			$from_mart = self::sanitize( $input[ self::PARAM ] );
			if ( '' !== $from_mart ) {
				return $from_mart;
			}
		}

		if ( isset( $input[ self::PARAM_ALIAS ] ) ) {
			return self::sanitize( $input[ self::PARAM_ALIAS ] );
		}

		return '';
	}

	/**
	 * User-switch URLs use user_id as a WordPress account id, not a MAX client.
	 *
	 * @return bool
	 */
	private static function is_user_switch_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Flag check only; switch handler verifies nonce.
		return ! empty( $_REQUEST[ self::SWITCH_PARAM ] );
	}
}
