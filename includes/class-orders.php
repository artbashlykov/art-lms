<?php
/**
 * Orders management.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom orders table queries.

/**
 * Class Art_LMS_Orders
 */
class Art_LMS_Orders {

	const STATUS_PENDING   = 'pending';
	const STATUS_PAID      = 'paid';
	const STATUS_FAILED    = 'failed';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_REFUNDED  = 'refunded';
	const STATUS_EXPIRED   = 'expired';

	/**
	 * Days to keep trashed orders before permanent purge.
	 */
	const TRASH_RETENTION_DAYS = 30;

	/**
	 * Cron hook for emptying expired trash.
	 */
	const CRON_EMPTY_TRASH = 'art_lms_empty_orders_trash';

	/**
	 * Register hooks.
	 */
	public static function init() {
		self::ensure_tables();
		self::maybe_upgrade_schema();
		self::maybe_upgrade_indexes();
		self::schedule_trash_cron();
		add_action( self::CRON_EMPTY_TRASH, array( __CLASS__, 'purge_expired_trash' ) );
	}

	/**
	 * Create plugin tables when missing (e.g. after manual update without re-activation).
	 */
	public static function ensure_tables() {
		require_once ART_LMS_PLUGIN_DIR . 'includes/class-activator.php';
		Art_LMS_Activator::ensure_tables();
	}

	/**
	 * Whether the orders table exists.
	 *
	 * @return bool
	 */
	private static function table_exists() {
		global $wpdb;

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal schema check; table name is plugin-controlled.
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	/**
	 * Whether a column exists on the orders table.
	 *
	 * @param string $name Column name.
	 * @return bool
	 */
	private static function column_exists( $name ) {
		global $wpdb;

		$table = self::table_name();
		$name  = (string) $name;

		if ( '' === $name || ! self::table_exists() ) {
			return false;
		}

		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal schema migration; table name is plugin-controlled.
		$exists = ! empty(
			$wpdb->get_results(
				$wpdb->prepare(
					"SHOW COLUMNS FROM `{$table}` LIKE %s",
					$name
				)
			)
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $exists;
	}

	/**
	 * Whether required orders table columns are present.
	 *
	 * @return bool
	 */
	private static function schema_is_ready() {
		if ( ! self::table_exists() ) {
			return false;
		}

		foreach ( self::get_required_schema_columns() as $column ) {
			if ( ! self::column_exists( $column ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Columns that must exist on the orders table.
	 *
	 * @return string[]
	 */
	private static function get_required_schema_columns() {
		return array(
			'form_data',
			'gateway_transaction_id',
			'gateway_payment_method',
			'payment_gateway',
			'deleted_at',
		);
	}

	/**
	 * Add missing DB columns on plugin update.
	 */
	public static function maybe_upgrade_schema() {
		global $wpdb;

		self::ensure_tables();

		$table          = self::table_name();
		$stored_version = get_option( 'art_lms_orders_schema_version', '' );

		if ( ART_LMS_VERSION === $stored_version && self::schema_is_ready() ) {
			return;
		}

		$additions = array(
			'form_data'              => 'ADD COLUMN form_data longtext NULL AFTER phone',
			'gateway_transaction_id' => 'ADD COLUMN gateway_transaction_id varchar(64) NOT NULL DEFAULT \'\' AFTER payment_label',
			'gateway_payment_method' => 'ADD COLUMN gateway_payment_method varchar(32) NOT NULL DEFAULT \'\' AFTER gateway_transaction_id',
			'payment_gateway'        => 'ADD COLUMN payment_gateway varchar(20) NOT NULL DEFAULT \'\' AFTER gateway_payment_method',
			'deleted_at'             => 'ADD COLUMN deleted_at datetime DEFAULT NULL AFTER raw_notification',
		);

		foreach ( $additions as $column => $sql_part ) {
			if ( ! self::column_exists( $column ) ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Internal schema migration; table name is plugin-controlled.
				$wpdb->query( 'ALTER TABLE `' . $table . '` ' . $sql_part );
			}
		}

		if ( self::column_exists( 'gateway_transaction_id' ) && empty( $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'gateway_transaction_id'" ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Internal schema migration; table name is plugin-controlled.
			$wpdb->query( 'ALTER TABLE `' . $table . '` ADD KEY gateway_transaction_id (gateway_transaction_id)' );
		}

		if ( self::column_exists( 'deleted_at' ) && empty( $wpdb->get_results( "SHOW INDEX FROM `{$table}` WHERE Key_name = 'deleted_at'" ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Internal schema migration; table name is plugin-controlled.
			$wpdb->query( 'ALTER TABLE `' . $table . '` ADD KEY deleted_at (deleted_at)' );
		}

		self::maybe_backfill_payment_labels();

		if ( self::schema_is_ready() ) {
			update_option( 'art_lms_orders_schema_version', ART_LMS_VERSION, false );
		}
	}

	/**
	 * Assign unique payment labels to legacy rows stored as an empty string.
	 */
	private static function maybe_backfill_payment_labels() {
		global $wpdb;

		if ( ! self::table_exists() ) {
			return;
		}

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal data repair; table name is plugin-controlled.
		$order_ids = $wpdb->get_col( "SELECT id FROM `{$table}` WHERE payment_label = '' ORDER BY id ASC LIMIT 500" );

		if ( empty( $order_ids ) ) {
			return;
		}

		foreach ( $order_ids as $order_id ) {
			$order_id = absint( $order_id );

			if ( ! $order_id ) {
				continue;
			}

			$wpdb->update(
				$table,
				array(
					'payment_label' => self::generate_payment_label(),
				),
				array(
					'id' => $order_id,
				),
				array( '%s' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Add performance indexes to plugin tables on existing installs.
	 */
	public static function maybe_upgrade_indexes() {
		if ( get_option( 'art_lms_db_indexes_version' ) === '1' ) {
			return;
		}

		global $wpdb;

		$orders_table = self::table_name();
		$access_table = Art_LMS_Access::table_name();

		$indexes = array(
			array(
				'table' => $orders_table,
				'name'  => 'status_created_at',
				'sql'   => 'ADD KEY status_created_at (status, created_at)',
			),
			array(
				'table' => $orders_table,
				'name'  => 'status_paid_at',
				'sql'   => 'ADD KEY status_paid_at (status, paid_at)',
			),
			array(
				'table' => $access_table,
				'name'  => 'user_product_status',
				'sql'   => 'ADD KEY user_product_status (user_id, product_id, status)',
			),
			array(
				'table' => $access_table,
				'name'  => 'order_product_status',
				'sql'   => 'ADD KEY order_product_status (order_id, product_id, status)',
			),
		);

		foreach ( $indexes as $index ) {
			if ( self::index_exists( $index['table'], $index['name'] ) ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Internal index migration; table names are plugin-controlled.
			$wpdb->query( 'ALTER TABLE `' . $index['table'] . '` ' . $index['sql'] );
		}

		update_option( 'art_lms_db_indexes_version', '1', false );
	}

	/**
	 * Check whether a table index exists.
	 *
	 * @param string $table      Table name.
	 * @param string $index_name Index name.
	 * @return bool
	 */
	private static function index_exists( $table, $index_name ) {
		global $wpdb;

		$table      = (string) $table;
		$index_name = (string) $index_name;

		if ( '' === $table || '' === $index_name ) {
			return false;
		}

		$indexes = $wpdb->get_results(
			$wpdb->prepare(
				"SHOW INDEX FROM `{$table}` WHERE Key_name = %s",
				$index_name
			)
		);

		return ! empty( $indexes );
	}

	/**
	 * Get orders table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'art_lms_orders';
	}

	/**
	 * Generate unique order key.
	 *
	 * @return string
	 */
	public static function generate_order_key() {
		return 'art_lms_' . wp_generate_password( 16, false, false );
	}

	/**
	 * Generate external payment reference label for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function generate_payment_label( $order_id = 0 ) {
		global $wpdb;

		unset( $order_id );

		$table = self::table_name();

		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$label = 'ord_' . strtolower( wp_generate_password( 16, false, false ) );

			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM `{$table}` WHERE payment_label = %s LIMIT 1",
					$label
				)
			);

			if ( ! $exists ) {
				return $label;
			}
		}

		return 'ord_' . strtolower( wp_generate_password( 24, false, false ) );
	}

	/**
	 * Whether a webhook value can be a merchant-side payment label.
	 *
	 * @param string $label Candidate label.
	 * @return bool
	 */
	public static function looks_like_merchant_payment_label( $label ) {
		$label = sanitize_text_field( (string) $label );

		if ( '' === $label ) {
			return false;
		}

		// Provider-internal numeric IDs (e.g. Prodamus order_id) are not merchant labels.
		return 1 !== preg_match( '/^\d+$/', $label );
	}

	/**
	 * Whether a value matches the ART LMS payment_label format (ord_…).
	 *
	 * Used to tell plugin checkout payments from foreign Prodamus links that
	 * share the same notification URL.
	 *
	 * @param string $label Candidate label.
	 * @return bool
	 */
	public static function looks_like_art_lms_payment_label( $label ) {
		$label = sanitize_text_field( (string) $label );

		return 1 === preg_match( '/^ord_[a-z0-9]{16,24}$/i', $label );
	}

	/**
	 * External payment reference sent to gateways.
	 *
	 * @param object $order Order object.
	 * @return string
	 */
	public static function get_payment_reference( $order ) {
		if ( ! is_object( $order ) ) {
			return '';
		}

		return sanitize_text_field( (string) ( $order->payment_label ?? '' ) );
	}

	/**
	 * Find an order by external payment reference from a gateway webhook.
	 *
	 * @param string $reference Payment label from provider notification.
	 * @return object|null
	 */
	public static function find_by_payment_reference( $reference ) {
		$reference = sanitize_text_field( (string) $reference );

		if ( ! self::looks_like_merchant_payment_label( $reference ) ) {
			return null;
		}

		return self::get_by_label( $reference );
	}

	/**
	 * Find a pending or paid order by gateway transaction / payment ID.
	 *
	 * @param string $transaction_id Provider payment ID.
	 * @return object|null
	 */
	public static function find_by_gateway_transaction_id( $transaction_id ) {
		global $wpdb;

		$transaction_id = sanitize_text_field( (string) $transaction_id );

		if ( '' === $transaction_id ) {
			return null;
		}

		$table = self::table_name();

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE gateway_transaction_id = %s LIMIT 1",
				$transaction_id
			)
		);

		return $row ? $row : null;
	}

	/**
	 * Create a pending order.
	 *
	 * @param array $data Order data.
	 * @return int|false Order ID or false on failure.
	 */
	public static function create( $data ) {
		global $wpdb;

		self::ensure_tables();
		self::maybe_upgrade_schema();

		$defaults = array(
			'order_key'     => self::generate_order_key(),
			'user_id'       => 0,
			'product_id'    => 0,
			'email'         => '',
			'name'          => '',
			'phone'         => '',
			'form_data'     => '',
			'amount'        => 0,
			'currency'      => 'RUB',
			'status'        => self::STATUS_PENDING,
			'payment_label'          => '',
			'gateway_payment_method' => '',
			'payment_gateway'        => '',
			'created_at'      => current_time( 'mysql' ),
		);

		$data = wp_parse_args( $data, $defaults );

		if ( '' === (string) ( $data['payment_label'] ?? '' ) ) {
			$data['payment_label'] = self::generate_payment_label();
		}

		$row = array(
			'order_key'              => sanitize_text_field( $data['order_key'] ),
			'user_id'                => absint( $data['user_id'] ),
			'product_id'             => absint( $data['product_id'] ),
			'email'                  => sanitize_email( $data['email'] ),
			'name'                   => sanitize_text_field( $data['name'] ),
			'phone'                  => sanitize_text_field( $data['phone'] ),
			'form_data'              => is_string( $data['form_data'] ?? '' ) ? $data['form_data'] : '',
			'amount'                 => Art_LMS_Formatting::parse_amount( $data['amount'] ),
			'currency'               => sanitize_text_field( $data['currency'] ),
			'status'                 => sanitize_text_field( $data['status'] ),
			'payment_label'          => sanitize_text_field( $data['payment_label'] ),
			'gateway_payment_method' => sanitize_text_field( $data['gateway_payment_method'] ),
			'payment_gateway'        => sanitize_text_field( $data['payment_gateway'] ),
			'created_at'             => $data['created_at'],
		);

		$formats = array( '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%s' );

		$inserted = $wpdb->insert( self::table_name(), $row, $formats );

		if ( ! $inserted ) {
			self::ensure_tables();
			self::maybe_upgrade_schema();
			$row['payment_label'] = self::generate_payment_label();
			$inserted             = $wpdb->insert( self::table_name(), $row, $formats );
		}

		if ( ! $inserted ) {
			self::log_insert_failure();

			return false;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Log order insert failures for troubleshooting.
	 */
	private static function log_insert_failure() {
		global $wpdb;

		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || empty( $wpdb->last_error ) ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( 'ART LMS order insert failed: ' . $wpdb->last_error );
	}

	/**
	 * Create pending order from public checkout submission.
	 *
	 * @param int   $button_id Payment button ID.
	 * @param array $input     Raw submission data.
	 * @return int|WP_Error
	 */
	public static function create_from_checkout( $button_id, array $input ) {
		$button_id = absint( $button_id );

		$button_check = Art_LMS_Payment_Buttons::validate_order_form_button( $button_id );

		if ( is_wp_error( $button_check ) ) {
			return $button_check;
		}

		$snapshot = Art_LMS_Order_Form_Data::parse_submission( $input );
		$values   = array();

		foreach ( $snapshot['fields'] as $row ) {
			if ( 'field' !== ( $row['type'] ?? 'field' ) ) {
				continue;
			}

			$values[ $row['key'] ] = $row['value'];
		}

		$email = sanitize_email( $values['email'] ?? '' );
		$name  = sanitize_text_field( $values['full_name'] ?? '' );
		$phone = sanitize_text_field( $values['phone'] ?? '' );

		if ( is_user_logged_in() ) {
			$profile = Art_LMS_User_Registration::get_buyer_details_for_form( wp_get_current_user()->user_email );

			if ( ! is_email( $email ) && ! empty( $profile['email'] ) ) {
				$email = sanitize_email( $profile['email'] );
			}

			if ( '' === $name && ! empty( $profile['name'] ) ) {
				$name = sanitize_text_field( $profile['name'] );
			}

			if ( '' === $phone && ! empty( $profile['phone'] ) ) {
				$phone = sanitize_text_field( $profile['phone'] );
			}
		}

		if ( ! is_email( $email ) ) {
			return new WP_Error(
				'invalid_email',
				Art_LMS_Settings::format_checkout_form_message( 'invalid_email' )
			);
		}

		foreach ( Art_LMS_Settings::get_checkout_form_fields() as $field ) {
			if ( empty( $field['required'] ) ) {
				continue;
			}

			$value = $values[ $field['key'] ] ?? '';

			if ( '' === trim( (string) $value ) ) {
				return new WP_Error(
					'required_field',
					Art_LMS_Settings::format_checkout_form_message(
						'required_field',
						array(
							'{поле}' => $field['label'],
						)
					)
				);
			}
		}

		foreach ( Art_LMS_Settings::get_checkout_consents()['items'] as $consent ) {
			if ( empty( $consent['required'] ) ) {
				continue;
			}

			$post_key = (string) ( $consent['post_key'] ?? '' );

			if ( empty( $input[ $post_key ] ) ) {
				$label = wp_strip_all_tags( Art_LMS_Settings::format_checkout_consent_label( $consent ) );

				if ( '' === $label ) {
					$label = (string) ( $consent['admin_label'] ?? $consent['key'] );
				}

				return new WP_Error(
					'consent_required',
					Art_LMS_Settings::format_checkout_form_message(
						'consent_required',
						array(
							'{согласие}' => $label,
						)
					)
				);
			}
		}

		$user_result = Art_LMS_User_Registration::resolve_checkout_user(
			array(
				'email'     => $email,
				'name'      => $name,
				'phone'     => $phone,
				'button_id' => $button_id,
				'input'     => $input,
				'snapshot'  => $snapshot,
			)
		);

		if ( is_wp_error( $user_result ) ) {
			return $user_result;
		}

		$payment_gateway = sanitize_key( (string) ( $input['payment_gateway'] ?? '' ) );
		$default_gateway = Art_LMS_Settings::get_default_checkout_gateway();

		if ( '' === $payment_gateway ) {
			$payment_gateway = $default_gateway;
		}

		if ( '' === $payment_gateway || ! Art_LMS_Settings::is_checkout_gateway_available( $payment_gateway ) ) {
			$methods = Art_LMS_Settings::get_checkout_payment_methods();

			if ( 1 === count( $methods ) ) {
				$payment_gateway = sanitize_key( (string) ( $methods[0]['id'] ?? '' ) );
			}
		}

		if ( '' === $payment_gateway || ! Art_LMS_Settings::is_checkout_gateway_available( $payment_gateway ) ) {
			return new WP_Error(
				'payment_method_required',
				Art_LMS_Settings::format_checkout_form_message( 'payment_method_required' )
			);
		}

		return self::create_checkout_order(
			$button_id,
			array(
				'user_id'         => (int) ( $user_result['user_id'] ?? 0 ),
				'email'           => $email,
				'name'            => $name,
				'phone'           => $phone,
				'form_data'       => Art_LMS_Order_Form_Data::encode( $snapshot ),
				'payment_gateway' => $payment_gateway,
			)
		);
	}

	/**
	 * Create a pending checkout order from validated buyer data.
	 *
	 * @param int   $button_id Payment button ID.
	 * @param array $data      Order data.
	 * @return int|WP_Error
	 */
	public static function create_checkout_order( $button_id, array $data ) {
		$button_id = absint( $button_id );
		$button_meta = Art_LMS_Payment_Buttons::get_meta( $button_id );
		$amount      = Art_LMS_Formatting::parse_amount( $button_meta['price'] ?? 0 );

		if ( $amount <= 0 ) {
			return new WP_Error(
				'invalid_amount',
				Art_LMS_Settings::format_checkout_form_message( 'create_order_failed' )
			);
		}

		$order_id = self::create(
			array(
				'user_id'                => absint( $data['user_id'] ?? 0 ),
				'product_id'             => $button_id,
				'email'                  => sanitize_email( $data['email'] ?? '' ),
				'name'                   => sanitize_text_field( $data['name'] ?? '' ),
				'phone'                  => sanitize_text_field( $data['phone'] ?? '' ),
				'form_data'              => is_string( $data['form_data'] ?? '' ) ? $data['form_data'] : '',
				'amount'                 => $amount,
				'status'                 => self::STATUS_PENDING,
				'payment_gateway'        => sanitize_key( (string) ( $data['payment_gateway'] ?? Art_LMS_Settings::get_active_gateway() ) ),
			)
		);

		if ( ! $order_id ) {
			return new WP_Error(
				'create_failed',
				Art_LMS_Settings::format_checkout_form_message( 'create_order_failed' )
			);
		}

		return $order_id;
	}

	/**
	 * Get order by ID.
	 *
	 * @param int $order_id Order ID.
	 * @return object|null
	 */
	public static function get( $order_id ) {
		global $wpdb;

		$table = self::table_name();

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE id = %d",
				$order_id
			)
		);
	}

	/**
	 * Get order by payment label.
	 *
	 * @param string $label Payment label.
	 * @return object|null
	 */
	public static function get_by_label( $label ) {
		global $wpdb;

		$table = self::table_name();

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE payment_label = %s",
				$label
			)
		);
	}

	/**
	 * Get order by order key.
	 *
	 * @param string $order_key Order key.
	 * @return object|null
	 */
	public static function get_by_key( $order_key ) {
		global $wpdb;

		$table = self::table_name();

		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE order_key = %s",
				$order_key
			)
		);
	}

	/**
	 * Update order fields.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $data     Fields to update.
	 * @return bool
	 */
	public static function update( $order_id, $data ) {
		global $wpdb;

		$allowed = array(
			'user_id'               => '%d',
			'product_id'            => '%d',
			'email'                 => '%s',
			'name'                  => '%s',
			'phone'                 => '%s',
			'form_data'             => '%s',
			'amount'                => '%f',
			'currency'              => '%s',
			'status'                => '%s',
			'gateway_transaction_id' => '%s',
			'paid_at'                => '%s',
			'expires_at'             => '%s',
			'raw_notification'       => '%s',
			'gateway_payment_method' => '%s',
			'payment_gateway'        => '%s',
		);

		$update = array();
		$format = array();

		foreach ( $allowed as $field => $field_format ) {
			if ( array_key_exists( $field, $data ) ) {
				$update[ $field ] = $data[ $field ];
				$format[]         = $field_format;
			}
		}

		if ( empty( $update ) ) {
			return false;
		}

		$result = $wpdb->update(
			self::table_name(),
			$update,
			array( 'id' => absint( $order_id ) ),
			$format,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Mark order as paid.
	 *
	 * Idempotent for gateways: already-paid orders and lost races against a sibling
	 * payment / duplicate webhook return true so providers stop retrying with HTTP 500.
	 *
	 * @param int   $order_id     Order ID.
	 * @param array $payment_data Payment notification data.
	 * @return bool
	 */
	public static function mark_paid( $order_id, $payment_data = array() ) {
		global $wpdb;

		$order_id = absint( $order_id );
		$order    = self::get( $order_id );

		if ( ! $order ) {
			return false;
		}

		if ( self::is_trashed( $order ) ) {
			self::untrash( $order_id );
			$order = self::get( $order_id );

			if ( ! $order ) {
				return false;
			}
		}

		// Already paid: success for the gateway, do not re-grant or re-email.
		if ( self::STATUS_PAID === $order->status ) {
			return true;
		}

		// Pending = normal checkout; cancelled = possible late pay on an auto-cancelled duplicate.
		$from_status = (string) $order->status;

		if ( ! in_array( $from_status, array( self::STATUS_PENDING, self::STATUS_CANCELLED ), true ) ) {
			return false;
		}

		/*
		 * Duplicate link paid after we already cancelled it for a successful sibling:
		 * acknowledge success for the gateway without creating a second paid order.
		 */
		if ( self::STATUS_CANCELLED === $from_status && self::buyer_has_other_paid_order_for_product( $order ) ) {
			return true;
		}

		$order = self::ensure_order_user( $order );

		if ( is_wp_error( $order ) ) {
			return false;
		}

		$expires_at = null;

		$transaction_id = isset( $payment_data['transaction_id'] ) ? sanitize_text_field( $payment_data['transaction_id'] ) : '';

		$update_data = array(
			'status'                 => self::STATUS_PAID,
			'gateway_transaction_id' => $transaction_id,
			'paid_at'                => current_time( 'mysql' ),
			'expires_at'             => $expires_at,
			'raw_notification'       => isset( $payment_data['raw'] ) ? wp_json_encode( $payment_data['raw'] ) : '',
		);

		$gateway_payment_method = isset( $payment_data['payment_method'] ) ? sanitize_text_field( $payment_data['payment_method'] ) : '';

		if ( '' !== $gateway_payment_method ) {
			$update_data['gateway_payment_method'] = $gateway_payment_method;
		}

		$field_formats = array(
			'status'                 => '%s',
			'gateway_transaction_id' => '%s',
			'paid_at'                => '%s',
			'expires_at'             => '%s',
			'raw_notification'       => '%s',
			'gateway_payment_method' => '%s',
		);
		$update        = array();
		$formats       = array();

		foreach ( $field_formats as $field => $field_format ) {
			if ( array_key_exists( $field, $update_data ) ) {
				$update[ $field ] = $update_data[ $field ];
				$formats[]        = $field_format;
			}
		}

		$result = $wpdb->update(
			self::table_name(),
			$update,
			array(
				'id'     => $order_id,
				'status' => $from_status,
			),
			$formats,
			array( '%d', '%s' )
		);

		if ( false === $result || 0 === $result ) {
			return self::resolve_mark_paid_race( $order_id, $from_status, $payment_data );
		}

		$order = self::get( $order_id );

		if ( ! $order ) {
			return false;
		}

		Art_LMS_Payment_Buttons::grant_access_for_order( $order, $order_id );

		// Drop sibling unpaid checkouts for the same buyer + payment button.
		self::cancel_duplicate_pending_orders( $order );

		/**
		 * Always after a successful pending/cancelled→paid transition (gateways + manual).
		 * Integrations should use this; art_lms_order_paid may be skipped when emails are suppressed.
		 *
		 * @param int                  $order_id     Order ID.
		 * @param object               $order        Order row.
		 * @param array<string, mixed> $payment_data Gateway/manual payload.
		 */
		do_action( 'art_lms_order_marked_paid', $order_id, $order, $payment_data );

		if ( empty( $payment_data['skip_email'] ) ) {
			do_action( 'art_lms_order_paid', $order_id, $order );
		}

		return true;
	}

	/**
	 * Recover when optimistic status lock misses (parallel webhook or sibling auto-cancel).
	 *
	 * @param int                  $order_id     Order ID.
	 * @param string               $from_status  Status used in the failed UPDATE WHERE clause.
	 * @param array<string, mixed> $payment_data Payment notification data.
	 * @return bool
	 */
	private static function resolve_mark_paid_race( $order_id, $from_status, array $payment_data ) {
		$fresh = self::get( $order_id );

		if ( ! $fresh ) {
			return false;
		}

		if ( self::STATUS_PAID === $fresh->status ) {
			return true;
		}

		if ( self::STATUS_CANCELLED === $fresh->status ) {
			if ( self::buyer_has_other_paid_order_for_product( $fresh ) ) {
				return true;
			}

			/*
			 * Sibling cancel flipped pending→cancelled between our read and UPDATE.
			 * Retry once from cancelled so a sole surviving payment still grants access.
			 */
			if ( self::STATUS_PENDING === $from_status ) {
				return self::mark_paid( $order_id, $payment_data );
			}
		}

		return false;
	}

	/**
	 * Cancel other pending orders for the same buyer and payment button.
	 *
	 * Used after a successful payment so repeated checkout attempts do not clutter
	 * the orders list. Does not delete rows (webhook / audit stay intact).
	 *
	 * @param object $paid_order Freshly paid order row.
	 * @return int Number of orders cancelled.
	 */
	public static function cancel_duplicate_pending_orders( $paid_order ) {
		if ( ! $paid_order || empty( $paid_order->id ) ) {
			return 0;
		}

		$ids = self::find_duplicate_pending_order_ids( $paid_order );

		if ( empty( $ids ) ) {
			return 0;
		}

		$cancelled = 0;

		foreach ( $ids as $duplicate_id ) {
			if ( self::cancel_pending_order( (int) $duplicate_id ) ) {
				++$cancelled;
			}
		}

		return $cancelled;
	}

	/**
	 * Whether the buyer already has another paid order for the same payment button.
	 *
	 * @param object $order Order row to compare against.
	 * @return bool
	 */
	public static function buyer_has_other_paid_order_for_product( $order ) {
		global $wpdb;

		$order_id   = absint( $order->id ?? 0 );
		$product_id = absint( $order->product_id ?? 0 );
		$user_id    = absint( $order->user_id ?? 0 );
		$email      = sanitize_email( (string) ( $order->email ?? '' ) );

		if ( ! $order_id || ! $product_id ) {
			return false;
		}

		if ( ! $user_id && '' === $email ) {
			return false;
		}

		$table  = self::table_name();
		$where  = array(
			'product_id = %d',
			'id <> %d',
			'status = %s',
		);
		$params = array( $product_id, $order_id, self::STATUS_PAID );

		if ( $user_id && '' !== $email ) {
			$where[]  = '( user_id = %d OR email = %s )';
			$params[] = $user_id;
			$params[] = $email;
		} elseif ( $user_id ) {
			$where[]  = 'user_id = %d';
			$params[] = $user_id;
		} else {
			$where[]  = 'email = %s';
			$params[] = $email;
		}

		if ( self::column_exists( 'deleted_at' ) ) {
			$where[] = self::sql_exclude_trashed();
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table/fragments are internal; values prepared.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE " . implode( ' AND ', $where ) . ' LIMIT 1',
				$params
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return ! empty( $found );
	}

	/**
	 * Find pending (non-trashed) sibling orders for the same buyer + product.
	 *
	 * @param object $paid_order Paid order row.
	 * @return int[]
	 */
	public static function find_duplicate_pending_order_ids( $paid_order ) {
		global $wpdb;

		$paid_id    = absint( $paid_order->id ?? 0 );
		$product_id = absint( $paid_order->product_id ?? 0 );
		$user_id    = absint( $paid_order->user_id ?? 0 );
		$email      = sanitize_email( (string) ( $paid_order->email ?? '' ) );

		if ( ! $paid_id || ! $product_id ) {
			return array();
		}

		if ( ! $user_id && '' === $email ) {
			return array();
		}

		$table  = self::table_name();
		$where  = array(
			'product_id = %d',
			'id <> %d',
			'status = %s',
		);
		$params = array( $product_id, $paid_id, self::STATUS_PENDING );

		if ( $user_id && '' !== $email ) {
			$where[]  = '( user_id = %d OR email = %s )';
			$params[] = $user_id;
			$params[] = $email;
		} elseif ( $user_id ) {
			$where[]  = 'user_id = %d';
			$params[] = $user_id;
		} else {
			$where[]  = 'email = %s';
			$params[] = $email;
		}

		if ( self::column_exists( 'deleted_at' ) ) {
			$where[] = self::sql_exclude_trashed();
		}

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table/fragments are internal; values prepared.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM `{$table}` WHERE " . implode( ' AND ', $where ) . ' ORDER BY id ASC',
				$params
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( empty( $ids ) ) {
			return array();
		}

		return array_map( 'absint', $ids );
	}

	/**
	 * Cancel a single pending order (optimistic lock on status).
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function cancel_pending_order( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );

		if ( ! $order_id ) {
			return false;
		}

		$order = self::get( $order_id );

		if ( ! $order || self::STATUS_PENDING !== $order->status || self::is_trashed( $order ) ) {
			return false;
		}

		$result = $wpdb->update(
			self::table_name(),
			array( 'status' => self::STATUS_CANCELLED ),
			array(
				'id'     => $order_id,
				'status' => self::STATUS_PENDING,
			),
			array( '%s' ),
			array( '%d', '%s' )
		);

		if ( false === $result || 0 === $result ) {
			return false;
		}

		$fresh = self::get( $order_id );

		/**
		 * Fires after an order status changes.
		 *
		 * @param int         $order_id   Order ID.
		 * @param string      $new_status New status.
		 * @param string      $old_status Previous status.
		 * @param object|null $order      Order row.
		 */
		do_action( 'art_lms_order_status_changed', $order_id, self::STATUS_CANCELLED, self::STATUS_PENDING, $fresh );

		return true;
	}

	/**
	 * Ensure order has a linked WordPress user before granting access.
	 *
	 * @param object $order Order object.
	 * @return object|WP_Error
	 */
	public static function ensure_order_user( $order ) {
		if ( absint( $order->user_id ?? 0 ) ) {
			return $order;
		}

		$user_result = Art_LMS_User_Registration::get_or_create_user(
			array(
				'email' => $order->email ?? '',
				'name'  => $order->name ?? '',
				'phone' => $order->phone ?? '',
			)
		);

		if ( is_wp_error( $user_result ) ) {
			return $user_result;
		}

		self::update(
			(int) $order->id,
			array(
				'user_id' => (int) $user_result['user_id'],
			)
		);

		$fresh_order = self::get( (int) $order->id );

		return $fresh_order ? $fresh_order : $order;
	}

	/**
	 * Check whether a gateway transaction ID was already used by another paid order.
	 *
	 * @param string $transaction_id Gateway transaction ID.
	 * @param int    $current_id     Current order ID.
	 * @return bool
	 */
	public static function is_transaction_id_used( $transaction_id, $current_id ) {
		global $wpdb;

		$transaction_id = sanitize_text_field( (string) $transaction_id );

		if ( '' === $transaction_id ) {
			return false;
		}

		$table = self::table_name();

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM `{$table}`
				WHERE gateway_transaction_id = %s AND id != %d AND status = %s LIMIT 1",
				$transaction_id,
				absint( $current_id ),
				self::STATUS_PAID
			)
		);

		return ! empty( $existing );
	}

	/**
	 * Get recent orders for admin.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function get_recent( $limit = 50 ) {
		$result = self::query_list(
			array(
				'per_page' => $limit,
				'page'     => 1,
			)
		);

		return $result['items'];
	}

	/**
	 * Format order amount for display (whole rubles, amount and ₽ on one line).
	 *
	 * @param float|int|string $amount   Amount.
	 * @param string           $currency Currency code.
	 * @return string
	 */
	public static function format_amount( $amount, $currency = 'RUB' ) {
		return Art_LMS_Formatting::format_money( $amount, $currency );
	}

	/**
	 * Query orders for admin list with filters and sorting.
	 *
	 * @param array $args Query arguments.
	 * @return array{items: array, total: int, per_page: int, page: int, pages: int}
	 */
	public static function query_list( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'buyer'          => '',
			'status'         => '',
			'date_from'      => '',
			'date_to'        => '',
			'expires_from'   => '',
			'expires_to'     => '',
			'access_expiry'  => '',
			'trash'          => false,
			'orderby'        => 'created_at',
			'order'          => 'DESC',
			'per_page'       => 50,
			'page'           => 1,
		);

		$args = wp_parse_args( $args, $defaults );

		$table        = self::table_name();
		$users_table  = $wpdb->users;
		$access_table = Art_LMS_Access::table_name();

		$joins = array(
			"LEFT JOIN {$users_table} u ON u.ID = o.user_id",
		);

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['trash'] ) ) {
			$where[] = self::sql_only_trashed( 'o' );
		} else {
			$where[] = self::sql_exclude_trashed( 'o' );
		}

		$buyer = trim( (string) $args['buyer'] );

		if ( '' !== $buyer ) {
			$like    = '%' . $wpdb->esc_like( $buyer ) . '%';
			$where[] = '( o.email LIKE %s OR o.name LIKE %s OR o.payment_label LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s )';
			$params  = array_merge( $params, array( $like, $like, $like, $like, $like ) );
		}

		$status = sanitize_text_field( $args['status'] );

		if ( '' !== $status && isset( self::get_status_labels()[ $status ] ) ) {
			$where[] = 'o.status = %s';
			$params[] = $status;
		}

		$date_from = self::sanitize_list_date( $args['date_from'] ?? '' );
		$date_to   = self::sanitize_list_date( $args['date_to'] ?? '' );

		if ( $date_from && $date_to && $date_from > $date_to ) {
			$swap      = $date_from;
			$date_from = $date_to;
			$date_to   = $swap;
		}

		if ( $date_from ) {
			$where[]  = 'o.created_at >= %s';
			$params[] = $date_from . ' 00:00:00';
		}

		if ( $date_to ) {
			$where[]  = 'o.created_at <= %s';
			$params[] = $date_to . ' 23:59:59';
		}

		$expires_from  = self::sanitize_list_date( $args['expires_from'] ?? '' );
		$expires_to    = self::sanitize_list_date( $args['expires_to'] ?? '' );
		$access_expiry = sanitize_key( (string) ( $args['access_expiry'] ?? '' ) );

		if ( ! in_array( $access_expiry, array( 'expired', 'active', 'none' ), true ) ) {
			$access_expiry = '';
		}

		if ( $expires_from && $expires_to && $expires_from > $expires_to ) {
			$swap         = $expires_from;
			$expires_from = $expires_to;
			$expires_to   = $swap;
		}

		$needs_access_join = '' !== $access_expiry || $expires_from || $expires_to;

		if ( $needs_access_join ) {
			$joins[] = "LEFT JOIN (
				SELECT order_id, MAX(expires_at) AS expires_at
				FROM `{$access_table}`
				GROUP BY order_id
			) art_lms_access_exp ON art_lms_access_exp.order_id = o.id";
		}

		if ( 'expired' === $access_expiry ) {
			$where[]  = 'art_lms_access_exp.expires_at IS NOT NULL AND art_lms_access_exp.expires_at < %s';
			$params[] = current_time( 'mysql' );
		} elseif ( 'active' === $access_expiry ) {
			$where[]  = 'art_lms_access_exp.expires_at IS NOT NULL AND art_lms_access_exp.expires_at >= %s';
			$params[] = current_time( 'mysql' );
		} elseif ( 'none' === $access_expiry ) {
			$where[] = '( art_lms_access_exp.expires_at IS NULL OR art_lms_access_exp.expires_at = %s )';
			$params[] = '0000-00-00 00:00:00';
		}

		if ( $expires_from ) {
			$where[]  = 'art_lms_access_exp.expires_at IS NOT NULL AND art_lms_access_exp.expires_at >= %s';
			$params[] = $expires_from . ' 00:00:00';
		}

		if ( $expires_to ) {
			$where[]  = 'art_lms_access_exp.expires_at IS NOT NULL AND art_lms_access_exp.expires_at <= %s';
			$params[] = $expires_to . ' 23:59:59';
		}

		$orderby_map = array(
			'id'            => 'o.id',
			'created_at'    => 'o.created_at',
			'buyer'         => 'o.name',
			'amount'        => 'o.amount',
			'status'        => 'o.status',
			'payment_label' => 'o.payment_label',
		);

		$orderby_key = isset( $orderby_map[ $args['orderby'] ] ) ? $args['orderby'] : 'created_at';
		$orderby_sql = $orderby_map[ $orderby_key ];
		$order       = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$join_sql  = implode( ' ', $joins );
		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Admin order list; WHERE fragments use prepare placeholders only. InterpolatedNotPrepared covered at class level.
		$total = $params
			? (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT( DISTINCT o.id ) FROM `{$table}` o {$join_sql} WHERE {$where_sql}",
					...$params
				)
			)
			: (int) $wpdb->get_var(
				"SELECT COUNT( DISTINCT o.id ) FROM `{$table}` o {$join_sql} WHERE {$where_sql}"
			);

		$per_page = max( 1, min( 200, absint( $args['per_page'] ) ) );
		$page     = max( 1, absint( $args['page'] ) );
		$offset   = ( $page - 1 ) * $per_page;

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT o.* FROM `{$table}` o {$join_sql} WHERE {$where_sql} ORDER BY {$orderby_sql} {$order} LIMIT %d OFFSET %d",
				...array_merge( $params, array( $per_page, $offset ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'items'    => $items ? $items : array(),
			'total'    => $total,
			'per_page' => $per_page,
			'page'     => $page,
			'pages'    => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * Parse a MySQL datetime stored in the site timezone (current_time( 'mysql' )).
	 *
	 * Do not use bare strtotime() + wp_date(): strtotime() uses PHP's timezone,
	 * while wp_date() uses the WordPress timezone — that double-shift breaks display.
	 *
	 * @param string $mysql_datetime MySQL datetime string.
	 * @return int|false Unix timestamp, or false on failure.
	 */
	public static function local_mysql_to_timestamp( $mysql_datetime ) {
		$mysql_datetime = trim( (string) $mysql_datetime );

		if ( '' === $mysql_datetime || '0000-00-00 00:00:00' === $mysql_datetime ) {
			return false;
		}

		$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );

		try {
			$datetime = date_create_immutable( $mysql_datetime, $timezone );
		} catch ( Exception $e ) {
			unset( $e );
			$datetime = false;
		}

		if ( ! $datetime instanceof DateTimeImmutable ) {
			return false;
		}

		return $datetime->getTimestamp();
	}

	/**
	 * Format datetime for admin UI (e.g. 06 июня 2026, 14:30).
	 *
	 * Expects datetimes written with current_time( 'mysql' ) (site timezone).
	 *
	 * @param string $mysql_datetime MySQL datetime string.
	 * @return string
	 */
	public static function format_admin_datetime( $mysql_datetime ) {
		if ( empty( $mysql_datetime ) || '0000-00-00 00:00:00' === $mysql_datetime ) {
			return '—';
		}

		$timestamp = self::local_mysql_to_timestamp( $mysql_datetime );

		if ( ! $timestamp ) {
			return (string) $mysql_datetime;
		}

		$months = array(
			1  => 'января',
			2  => 'февраля',
			3  => 'марта',
			4  => 'апреля',
			5  => 'мая',
			6  => 'июня',
			7  => 'июля',
			8  => 'августа',
			9  => 'сентября',
			10 => 'октября',
			11 => 'ноября',
			12 => 'декабря',
		);

		$month_num = (int) wp_date( 'n', $timestamp );

		return sprintf(
			'%s %s %s, %s',
			wp_date( 'd', $timestamp ),
			isset( $months[ $month_num ] ) ? $months[ $month_num ] : wp_date( 'F', $timestamp ),
			wp_date( 'Y', $timestamp ),
			wp_date( 'H:i', $timestamp )
		);
	}

	/**
	 * Get allowed orderby keys for admin list.
	 *
	 * @return string[]
	 */
	public static function get_list_orderby_keys() {
		return array( 'created_at', 'buyer', 'amount', 'status', 'payment_label' );
	}

	/**
	 * Sanitize Y-m-d date for admin list filters.
	 *
	 * @param string $date Date string.
	 * @return string
	 */
	public static function sanitize_list_date( $date ) {
		$date = sanitize_text_field( (string) $date );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}

		list( $year, $month, $day ) = array_map( 'intval', explode( '-', $date ) );

		if ( ! checkdate( $month, $day, $year ) ) {
			return '';
		}

		return sprintf( '%04d-%02d-%02d', $year, $month, $day );
	}

	/**
	 * Get order status labels.
	 *
	 * @return array
	 */
	public static function get_status_labels() {
		return array(
			self::STATUS_PENDING   => __( 'Ожидает оплаты', 'art-lms' ),
			self::STATUS_PAID      => __( 'Оплачен', 'art-lms' ),
			self::STATUS_FAILED    => __( 'Ошибка', 'art-lms' ),
			self::STATUS_CANCELLED => __( 'Отменен', 'art-lms' ),
			self::STATUS_REFUNDED  => __( 'Возврат', 'art-lms' ),
			self::STATUS_EXPIRED   => __( 'Истек', 'art-lms' ),
		);
	}

	/**
	 * Get payment gateway labels for admin UI (custom display names).
	 *
	 * @return array<string, string>
	 */
	public static function get_payment_gateway_labels() {
		$labels = array(
			'manual' => __( 'Вручную', 'art-lms' ),
		);

		foreach ( Art_LMS_Settings::get_ordered_gateway_ids() as $gateway_id ) {
			$labels[ $gateway_id ] = Art_LMS_Settings::get_gateway_display_name( $gateway_id );
		}

		return $labels;
	}

	/**
	 * Get internal gateway title for admin order views.
	 *
	 * @param string $gateway_id Gateway slug.
	 * @return string
	 */
	public static function get_payment_gateway_internal_label( $gateway_id ) {
		$gateway_id = sanitize_key( (string) $gateway_id );

		if ( '' === $gateway_id ) {
			return '—';
		}

		if ( 'manual' === $gateway_id ) {
			return __( 'Вручную', 'art-lms' );
		}

		$gateway = Art_LMS_Payment_Gateway_Registry::get( $gateway_id );

		if ( $gateway ) {
			$meta = $gateway->get_meta();

			return (string) ( $meta['title'] ?? $gateway_id );
		}

		// Labels for removed built-in gateways (historical orders).
		$legacy = array(
			'plisio' => __( 'Plisio (криптовалюта)', 'art-lms' ),
		);

		return $legacy[ $gateway_id ] ?? $gateway_id;
	}

	/**
	 * Resolve payment gateway slug for an order.
	 *
	 * @param object $order Order object.
	 * @return string
	 */
	public static function get_payment_gateway_slug( $order ) {
		if ( is_array( $order ) ) {
			$order = (object) $order;
		}

		return is_object( $order ) ? (string) ( $order->payment_gateway ?? '' ) : '';
	}

	/**
	 * Get human-readable payment gateway label for an order.
	 *
	 * @param object $order Order object.
	 * @return string
	 */
	public static function get_payment_gateway_label( $order ) {
		return self::get_payment_gateway_internal_label( self::get_payment_gateway_slug( $order ) );
	}

	/**
	 * Get human-readable status label.
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	public static function get_status_label( $status ) {
		$labels = self::get_status_labels();

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Create order manually from admin.
	 *
	 * @param array $data Order data.
	 * @return int|WP_Error
	 */
	public static function create_manual( $data ) {
		$buyer_identity = sanitize_text_field( $data['buyer_identity'] ?? '' );
		$email          = sanitize_email( $data['email'] ?? '' );
		$name           = sanitize_text_field( $data['name'] ?? '' );
		$phone          = sanitize_text_field( $data['phone'] ?? '' );
		$product_id     = absint( $data['product_id'] ?? 0 );
		$mark_paid      = ( $data['mark_as_paid'] ?? 'no' ) === 'yes';
		$send_email     = ( $data['send_email'] ?? 'no' ) === 'yes';
		$amount         = ( isset( $data['amount'] ) && '' !== $data['amount'] ) ? Art_LMS_Formatting::parse_amount( $data['amount'] ) : 0;

		$button_check = Art_LMS_Payment_Buttons::validate_order_form_button( $product_id );

		if ( is_wp_error( $button_check ) ) {
			return $button_check;
		}

		$button_meta = Art_LMS_Payment_Buttons::get_meta( $product_id );

		if ( $amount <= 0 && '' !== trim( (string) $button_meta['price'] ) ) {
			$amount = Art_LMS_Formatting::parse_amount( $button_meta['price'] );
		}

		if ( $amount <= 0 ) {
			return new WP_Error( 'invalid_amount', __( 'Укажите сумму заказа.', 'art-lms' ) );
		}

		$resolved_email = Art_LMS_User_Registration::resolve_buyer_email( $buyer_identity, $email );

		if ( is_wp_error( $resolved_email ) ) {
			return $resolved_email;
		}

		$email = $resolved_email;

		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', __( 'Укажите корректный email.', 'art-lms' ) );
		}

		$existing_user = get_user_by( 'email', $email );

		if ( $existing_user ) {
			$profile = Art_LMS_User_Registration::get_buyer_details_for_form( $buyer_identity ? $buyer_identity : $email );

			if ( '' === $name && ! empty( $profile['name'] ) ) {
				$name = $profile['name'];
			}

			if ( '' === $phone && ! empty( $profile['phone'] ) ) {
				$phone = $profile['phone'];
			}
		}

		$user_result = Art_LMS_User_Registration::get_or_create_user(
			array(
				'email' => $email,
				'name'  => $name,
				'phone' => $phone,
			)
		);

		if ( is_wp_error( $user_result ) ) {
			return $user_result;
		}

		$order_id = self::create(
			array(
				'user_id'      => (int) $user_result['user_id'],
				'product_id'   => $product_id,
				'email'        => $email,
				'name'         => $name,
				'phone'        => $phone,
				'form_data'    => Art_LMS_Order_Form_Data::encode(
					Art_LMS_Order_Form_Data::build_snapshot_from_columns( $name, $email, $phone )
				),
				'amount'       => $amount,
				'status'       => self::STATUS_PENDING,
				'payment_gateway' => 'manual',
			)
		);

		if ( ! $order_id ) {
			return new WP_Error( 'create_failed', __( 'Не удалось создать заказ.', 'art-lms' ) );
		}

		if ( $mark_paid ) {
			$paid = self::mark_paid_manually( $order_id, $send_email );

			if ( is_wp_error( $paid ) ) {
				return $paid;
			}
		}

		return $order_id;
	}

	/**
	 * Update order manually from admin.
	 *
	 * @param int   $order_id Order ID.
	 * @param array $data     Order data.
	 * @return true|WP_Error
	 */
	public static function update_manual( $order_id, $data ) {
		$order = self::get( $order_id );

		if ( ! $order ) {
			return new WP_Error( 'not_found', __( 'Заказ не найден.', 'art-lms' ) );
		}

		$buyer_identity = sanitize_text_field( $data['buyer_identity'] ?? '' );
		$email          = sanitize_email( $data['email'] ?? '' );
		$name           = sanitize_text_field( $data['name'] ?? '' );
		$phone          = sanitize_text_field( $data['phone'] ?? '' );
		$product_id     = absint( $data['product_id'] ?? $order->product_id );
		$send_email     = ( $data['send_email'] ?? 'no' ) === 'yes';

		$status_labels = self::get_status_labels();
		$new_status    = isset( $data['status'] ) ? sanitize_text_field( $data['status'] ) : $order->status;
		$new_status    = isset( $status_labels[ $new_status ] ) ? $new_status : $order->status;
		$needs_access_repair = self::STATUS_PAID === $order->status && ! absint( $order->product_id );
		$product_locked      = self::STATUS_PAID === $order->status && absint( $order->product_id );

		if ( $product_locked && $product_id !== (int) $order->product_id ) {
			$product_id = (int) $order->product_id;
		}

		if ( self::STATUS_PAID !== $order->status || $needs_access_repair ) {
			$button_check = Art_LMS_Payment_Buttons::validate_order_form_button( $product_id );

			if ( is_wp_error( $button_check ) ) {
				return $button_check;
			}
		}

		$resolved_email = Art_LMS_User_Registration::resolve_buyer_email( $buyer_identity, $email );

		if ( is_wp_error( $resolved_email ) ) {
			return $resolved_email;
		}

		$email = $resolved_email;

		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', __( 'Укажите корректный email.', 'art-lms' ) );
		}

		$existing_user = get_user_by( 'email', $email );

		if ( $existing_user ) {
			$profile = Art_LMS_User_Registration::get_buyer_details_for_form( $buyer_identity ? $buyer_identity : $email );

			if ( '' === $name && ! empty( $profile['name'] ) ) {
				$name = $profile['name'];
			}

			if ( '' === $phone && ! empty( $profile['phone'] ) ) {
				$phone = $profile['phone'];
			}
		}

		$old_user_id = (int) $order->user_id;
		$user_id     = $old_user_id;

		if ( $email !== $order->email ) {
			$user_result = Art_LMS_User_Registration::get_or_create_user(
				array(
					'email' => $email,
					'name'  => $name,
					'phone' => $phone,
				)
			);

			if ( is_wp_error( $user_result ) ) {
				return $user_result;
			}

			$user_id = (int) $user_result['user_id'];
		} elseif ( $user_id ) {
			wp_update_user(
				array(
					'ID'           => $user_id,
					'display_name' => $name ? $name : $email,
					'first_name'   => $name,
				)
			);

			if ( $phone ) {
				update_user_meta( $user_id, 'art_lms_phone', $phone );
			}
		}

		$amount = ( isset( $data['amount'] ) && '' !== $data['amount'] ) ? Art_LMS_Formatting::parse_amount( $data['amount'] ) : Art_LMS_Formatting::parse_amount( $order->amount );

		if ( $amount <= 0 ) {
			return new WP_Error( 'invalid_amount', __( 'Укажите сумму заказа.', 'art-lms' ) );
		}

		$old_status = $order->status;
		$transition_to_paid = ( self::STATUS_PAID !== $old_status && self::STATUS_PAID === $new_status );

		$updated = self::update(
			$order_id,
			array(
				'user_id'    => $user_id,
				'product_id' => $product_id,
				'email'      => $email,
				'name'       => $name,
				'phone'      => $phone,
				'amount'     => $amount,
				'form_data'  => Art_LMS_Order_Form_Data::refresh_snapshot_from_columns(
					$order->form_data ?? '',
					$name,
					$email,
					$phone
				),
			)
		);

		if ( false === $updated ) {
			return new WP_Error( 'update_failed', __( 'Не удалось сохранить заказ.', 'art-lms' ) );
		}

		if ( self::STATUS_PAID === $old_status && $user_id && $user_id !== $old_user_id ) {
			Art_LMS_Access::reassign_by_order_id( $order_id, $user_id );
		}

		if ( $needs_access_repair && $product_id ) {
			$fresh_order = self::get( $order_id );

			if ( $fresh_order ) {
				Art_LMS_Payment_Buttons::grant_access_for_order( $fresh_order, $order_id );
			}
		}

		if ( $transition_to_paid ) {
			return self::mark_paid_manually( $order_id, $send_email );
		}

		if ( self::STATUS_PAID === $old_status && self::STATUS_PAID !== $new_status ) {
			Art_LMS_Access::revoke_by_order_id( $order_id );
		}

		if ( $new_status !== $old_status ) {
			self::update(
				$order_id,
				array(
					'status' => $new_status,
				)
			);

			$fresh = self::get( $order_id );
			if ( $fresh ) {
				/**
				 * Fires after an order status changes via admin/manual update
				 * (not used on the gateway mark_paid path — that uses art_lms_order_paid).
				 *
				 * @param int    $order_id   Order ID.
				 * @param string $new_status New status.
				 * @param string $old_status Previous status.
				 * @param object $order      Fresh order row.
				 */
				do_action( 'art_lms_order_status_changed', $order_id, $new_status, $old_status, $fresh );
			}
		}

		return true;
	}

	/**
	 * Update order status from admin view page.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $new_status New status slug.
	 * @param bool   $send_email Send emails when marking as paid.
	 * @return true|WP_Error
	 */
	public static function update_status_from_admin( $order_id, $new_status, $send_email = true ) {
		$order = self::get( $order_id );

		if ( ! $order ) {
			return new WP_Error( 'not_found', __( 'Заказ не найден.', 'art-lms' ) );
		}

		$status_labels = self::get_status_labels();

		if ( ! isset( $status_labels[ $new_status ] ) ) {
			return new WP_Error( 'invalid_status', __( 'Некорректный статус заказа.', 'art-lms' ) );
		}

		if ( $new_status === $order->status ) {
			return true;
		}

		return self::update_manual(
			$order_id,
			array(
				'buyer_identity' => $order->email,
				'email'          => $order->email,
				'name'           => $order->name,
				'phone'          => $order->phone,
				'product_id'     => (int) $order->product_id,
				'amount'         => $order->amount,
				'status'         => $new_status,
				'send_email'     => $send_email ? 'yes' : 'no',
			)
		);
	}

	/**
	 * Get default form values for new order.
	 *
	 * @return array
	 */
	public static function get_default_order_form_data() {
		return array(
			'id'              => 0,
			'product_id'      => 0,
			'buyer_identity'  => '',
			'email'           => '',
			'name'            => '',
			'phone'           => '',
			'amount'          => '',
			'status'          => self::STATUS_PENDING,
			'payment_label'   => '',
			'order_key'       => '',
			'created_at'      => '',
			'paid_at'         => '',
		);
	}

	/**
	 * Get order data for admin form.
	 *
	 * @param int $order_id Order ID.
	 * @return array|null
	 */
	public static function get_order_form_data( $order_id ) {
		$order = self::get( $order_id );

		if ( ! $order ) {
			return null;
		}

		$buyer_identity = $order->email;

		if ( $order->user_id ) {
			$user = get_userdata( (int) $order->user_id );

			if ( $user ) {
				$buyer_identity = $user->user_email;
			}
		}

		$raw_amount = (string) ( $order->amount ?? '' );
		$amount     = '' !== $raw_amount && is_numeric( $raw_amount )
			? (string) (int) round( (float) $raw_amount )
			: $raw_amount;

		return array(
			'id'              => (int) $order->id,
			'product_id'      => (int) $order->product_id,
			'buyer_identity'  => $buyer_identity,
			'email'           => $order->email,
			'name'            => $order->name,
			'phone'           => $order->phone,
			'amount'          => $amount,
			'status'          => $order->status,
			'payment_label'   => $order->payment_label,
			'payment_gateway'        => $order->payment_gateway ?? '',
			'gateway_payment_method' => $order->gateway_payment_method ?? '',
			'gateway_transaction_id' => $order->gateway_transaction_id ?? '',
			'order_key'       => $order->order_key,
			'created_at'      => $order->created_at,
			'paid_at'         => $order->paid_at,
		);
	}

	/**
	 * Mark order as paid from admin (manual confirmation).
	 *
	 * @param int  $order_id   Order ID.
	 * @param bool $send_email Send purchase email.
	 * @return bool|WP_Error
	 */
	public static function mark_paid_manually( $order_id, $send_email = true ) {
		$order = self::get( $order_id );

		if ( ! $order ) {
			return new WP_Error( 'not_found', __( 'Заказ не найден.', 'art-lms' ) );
		}

		if ( self::STATUS_PAID === $order->status ) {
			return new WP_Error( 'already_paid', __( 'Заказ уже оплачен.', 'art-lms' ) );
		}

		if ( ! absint( $order->product_id ) ) {
			return new WP_Error( 'missing_product', __( 'У заказа не указана платежная кнопка. Выберите продукт перед подтверждением оплаты.', 'art-lms' ) );
		}

		$button_check = Art_LMS_Payment_Buttons::validate_order_form_button( (int) $order->product_id );

		if ( is_wp_error( $button_check ) ) {
			return $button_check;
		}

		$paid = self::mark_paid(
			$order_id,
			array(
				'transaction_id' => 'manual_' . $order_id . '_' . time(),
				'skip_email'     => ! $send_email,
				'raw'          => array(
					'source'     => 'admin_manual',
					'admin_user' => get_current_user_id(),
				),
			)
		);

		if ( ! $paid ) {
			return new WP_Error( 'mark_failed', __( 'Не удалось подтвердить оплату.', 'art-lms' ) );
		}

		return true;
	}

	/**
	 * SQL fragment: orders that are not in trash.
	 *
	 * @param string $alias Table alias (e.g. "o") or empty for bare column.
	 * @return string
	 */
	public static function sql_exclude_trashed( $alias = '' ) {
		$col = '' !== $alias ? $alias . '.deleted_at' : 'deleted_at';

		return "( {$col} IS NULL OR {$col} = '0000-00-00 00:00:00' )";
	}

	/**
	 * SQL fragment: orders that are in trash.
	 *
	 * @param string $alias Table alias (e.g. "o") or empty for bare column.
	 * @return string
	 */
	public static function sql_only_trashed( $alias = '' ) {
		$col = '' !== $alias ? $alias . '.deleted_at' : 'deleted_at';

		return "( {$col} IS NOT NULL AND {$col} <> '0000-00-00 00:00:00' )";
	}

	/**
	 * Whether an order row is in the trash.
	 *
	 * @param object|null $order Order row.
	 * @return bool
	 */
	public static function is_trashed( $order ) {
		if ( ! $order || ! isset( $order->deleted_at ) ) {
			return false;
		}

		$deleted_at = (string) $order->deleted_at;

		return '' !== $deleted_at && '0000-00-00 00:00:00' !== $deleted_at;
	}

	/**
	 * Count orders currently in trash.
	 *
	 * @return int
	 */
	public static function count_trashed() {
		global $wpdb;

		if ( ! self::column_exists( 'deleted_at' ) ) {
			return 0;
		}

		$table = self::table_name();

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name and trash SQL are plugin-controlled; the query has no user values.
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM `{$table}` WHERE " . self::sql_only_trashed()
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return $count;
	}

	/**
	 * Move an order to trash and revoke access immediately.
	 *
	 * @param int $order_id Order ID.
	 * @return true|WP_Error
	 */
	public static function trash( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );

		if ( ! $order_id ) {
			return new WP_Error( 'invalid_order', __( 'Заказ не найден.', 'art-lms' ) );
		}

		$order = self::get( $order_id );

		if ( ! $order ) {
			return new WP_Error( 'invalid_order', __( 'Заказ не найден.', 'art-lms' ) );
		}

		if ( self::is_trashed( $order ) ) {
			return true;
		}

		Art_LMS_Access::revoke_by_order_id( $order_id );

		$updated = $wpdb->update(
			self::table_name(),
			array( 'deleted_at' => current_time( 'mysql' ) ),
			array( 'id' => $order_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error( 'trash_failed', __( 'Не удалось переместить заказ в корзину.', 'art-lms' ) );
		}

		return true;
	}

	/**
	 * Move multiple orders to trash.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return array{deleted: int, failed: int}
	 */
	public static function trash_many( array $order_ids ) {
		$deleted = 0;
		$failed  = 0;

		foreach ( $order_ids as $order_id ) {
			$result = self::trash( absint( $order_id ) );

			if ( is_wp_error( $result ) ) {
				++$failed;
				continue;
			}

			++$deleted;
		}

		return array(
			'deleted' => $deleted,
			'failed'  => $failed,
		);
	}

	/**
	 * Clear deleted_at without re-granting access.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function untrash( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );

		if ( ! $order_id ) {
			return false;
		}

		$table = self::table_name();

		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE `{$table}` SET deleted_at = NULL WHERE id = %d",
				$order_id
			)
		);

		return false !== $result;
	}

	/**
	 * Restore an order from trash. Re-grants access when order is paid.
	 *
	 * @param int $order_id Order ID.
	 * @return true|WP_Error
	 */
	public static function restore( $order_id ) {
		$order_id = absint( $order_id );
		$order    = $order_id ? self::get( $order_id ) : null;

		if ( ! $order ) {
			return new WP_Error( 'invalid_order', __( 'Заказ не найден.', 'art-lms' ) );
		}

		if ( ! self::is_trashed( $order ) ) {
			return true;
		}

		if ( ! self::untrash( $order_id ) ) {
			return new WP_Error( 'restore_failed', __( 'Не удалось восстановить заказ.', 'art-lms' ) );
		}

		$order = self::get( $order_id );

		if ( $order && self::STATUS_PAID === $order->status ) {
			$order = self::ensure_order_user( $order );

			if ( ! is_wp_error( $order ) ) {
				Art_LMS_Payment_Buttons::grant_access_for_order( $order, $order_id );
			}
		}

		return true;
	}

	/**
	 * Restore multiple orders from trash.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return array{restored: int, failed: int}
	 */
	public static function restore_many( array $order_ids ) {
		$restored = 0;
		$failed   = 0;

		foreach ( $order_ids as $order_id ) {
			$result = self::restore( absint( $order_id ) );

			if ( is_wp_error( $result ) ) {
				++$failed;
				continue;
			}

			++$restored;
		}

		return array(
			'restored' => $restored,
			'failed'   => $failed,
		);
	}

	/**
	 * If the order is trashed, restore it (re-grant access when already paid).
	 * Used by payment gateways before acknowledging an already-paid order.
	 *
	 * @param object|null $order Order row.
	 * @return object|null Fresh order row.
	 */
	public static function maybe_restore_trashed_for_payment( $order ) {
		if ( ! $order || empty( $order->id ) || ! self::is_trashed( $order ) ) {
			return $order;
		}

		self::restore( (int) $order->id );

		$fresh = self::get( (int) $order->id );

		return $fresh ? $fresh : $order;
	}

	/**
	 * Move order to trash (soft delete). Prefer trash(); kept for older callers.
	 *
	 * @param int $order_id Order ID.
	 * @return true|WP_Error
	 */
	public static function delete( $order_id ) {
		return self::trash( $order_id );
	}

	/**
	 * Move multiple orders to trash.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return array{deleted: int, failed: int}
	 */
	public static function delete_many( array $order_ids ) {
		return self::trash_many( $order_ids );
	}

	/**
	 * Permanently delete an order and related access rows.
	 *
	 * @param int $order_id Order ID.
	 * @return true|WP_Error
	 */
	public static function delete_permanently( $order_id ) {
		global $wpdb;

		$order_id = absint( $order_id );

		if ( ! $order_id ) {
			return new WP_Error( 'invalid_order', __( 'Заказ не найден.', 'art-lms' ) );
		}

		$order = self::get( $order_id );

		if ( ! $order ) {
			return new WP_Error( 'invalid_order', __( 'Заказ не найден.', 'art-lms' ) );
		}

		Art_LMS_Access::revoke_by_order_id( $order_id );
		Art_LMS_Access::delete_by_order_id( $order_id );

		$deleted = $wpdb->delete(
			self::table_name(),
			array( 'id' => $order_id ),
			array( '%d' )
		);

		if ( ! $deleted ) {
			return new WP_Error( 'delete_failed', __( 'Не удалось удалить заказ.', 'art-lms' ) );
		}

		return true;
	}

	/**
	 * Permanently delete multiple orders.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return array{deleted: int, failed: int}
	 */
	public static function delete_permanently_many( array $order_ids ) {
		$deleted = 0;
		$failed  = 0;

		foreach ( $order_ids as $order_id ) {
			$result = self::delete_permanently( absint( $order_id ) );

			if ( is_wp_error( $result ) ) {
				++$failed;
				continue;
			}

			++$deleted;
		}

		return array(
			'deleted' => $deleted,
			'failed'  => $failed,
		);
	}

	/**
	 * Trash retention in days (filterable).
	 *
	 * @return int
	 */
	public static function get_trash_retention_days() {
		$days = (int) apply_filters( 'art_lms_orders_trash_retention_days', self::TRASH_RETENTION_DAYS );

		return max( 1, $days );
	}

	/**
	 * Schedule daily trash purge cron.
	 */
	public static function schedule_trash_cron() {
		if ( wp_next_scheduled( self::CRON_EMPTY_TRASH ) ) {
			return;
		}

		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_EMPTY_TRASH );
	}

	/**
	 * Unschedule trash purge cron.
	 */
	public static function unschedule_trash_cron() {
		$timestamp = wp_next_scheduled( self::CRON_EMPTY_TRASH );

		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::CRON_EMPTY_TRASH );
			$timestamp = wp_next_scheduled( self::CRON_EMPTY_TRASH );
		}
	}

	/**
	 * Permanently delete trashed orders older than retention period.
	 *
	 * @return int Number of purged orders.
	 */
	public static function purge_expired_trash() {
		global $wpdb;

		if ( ! self::column_exists( 'deleted_at' ) ) {
			return 0;
		}

		$table        = self::table_name();
		$days         = self::get_trash_retention_days();
		$before_local = gmdate(
			'Y-m-d H:i:s',
			current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS )
		);

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM `{$table}`
				WHERE deleted_at IS NOT NULL
					AND deleted_at <> '0000-00-00 00:00:00'
					AND deleted_at < %s
				ORDER BY deleted_at ASC
				LIMIT 200",
				$before_local
			)
		);

		if ( empty( $ids ) ) {
			return 0;
		}

		$result = self::delete_permanently_many( array_map( 'absint', $ids ) );

		return (int) $result['deleted'];
	}

	// phpcs:enable
}
