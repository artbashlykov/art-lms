<?php
/**
 * Payment buttons custom post type.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public LMS URLs use shareable GET parameters (checkout, account, payment status).

/**
 * Class Art_LMS_Payment_Buttons
 */
class Art_LMS_Payment_Buttons {

	const POST_TYPE = 'art_lms_pay_button';

	const POST_STATUS_ARCHIVED = 'archived';

	const CHECKOUT_QUERY_ARG = 'art_lms_button';

	const META_PRICE                = '_art_lms_price';
	const META_COMPARE_PRICE        = '_art_lms_compare_price';
	const META_PRODUCT_NAME         = '_art_lms_product_name';
	const META_ACCESS_DAYS          = '_art_lms_access_days';
	const META_ACCESS_SCOPE         = '_art_lms_access_scope';
	const META_MATERIAL_ACCESS_DAYS = '_art_lms_material_access_days';
	const META_MATERIAL_IDS         = '_art_lms_material_ids';
	const META_ENABLED              = '_art_lms_button_enabled';

	const ACCESS_SCOPE_SHARED       = 'shared';
	const ACCESS_SCOPE_PER_MATERIAL = 'per_material';

	const ADMIN_VISIBILITY_QUERY_ARG = 'art_lms_button_visibility';

	/**
	 * Skip preserving archived status (used by unarchive()).
	 *
	 * @var bool
	 */
	private static $skip_archive_preserve = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'filter_list_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'render_list_column' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'filter_admin_row_actions' ), 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'filter_display_post_states' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . self::POST_TYPE, array( __CLASS__, 'filter_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-' . self::POST_TYPE, array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'render_bulk_archive_notices' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_admin_list_query' ) );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'render_admin_list_filters' ) );
		add_filter( 'posts_join', array( __CLASS__, 'filter_admin_list_search_join' ), 10, 2 );
		add_filter( 'posts_search', array( __CLASS__, 'filter_admin_list_search_where' ), 10, 2 );
		add_filter( 'posts_groupby', array( __CLASS__, 'filter_admin_list_search_groupby' ), 10, 2 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( __CLASS__, 'validate_payment_button_rest_save' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'preserve_archived_status_on_save' ), 10, 2 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_guard_payment_button' ), 10, 3 );
	}

	/**
	 * Block public REST access to payment buttons.
	 *
	 * Checkout and payment webhooks use art-lms/v1 routes and are not affected.
	 *
	 * @param mixed           $result  Response to replace.
	 * @param WP_REST_Server  $server  REST server instance.
	 * @param WP_REST_Request $request Request object.
	 * @return mixed
	 */
	public static function rest_guard_payment_button( $result, $server, $request ) {
		unset( $server );

		if ( null !== $result || ! ( $request instanceof WP_REST_Request ) ) {
			return $result;
		}

		$route = (string) $request->get_route();
		$base  = '/wp/v2/' . self::POST_TYPE;

		if ( 0 !== strpos( $route, $base ) ) {
			return $result;
		}

		if ( current_user_can( 'manage_options' ) ) {
			return $result;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Доступ к платежным кнопкам ограничен.', 'art-lms' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Register payment button post type.
	 */
	public static function register_post_type() {
		$labels = array(
			'name'               => __( 'Платежные кнопки', 'art-lms' ),
			'singular_name'      => __( 'Платежная кнопка', 'art-lms' ),
			'add_new'            => __( 'Добавить', 'art-lms' ),
			'add_new_item'       => __( 'Добавить платежную кнопку', 'art-lms' ),
			'edit_item'          => __( 'Редактировать кнопку', 'art-lms' ),
			'new_item'           => __( 'Новая кнопка', 'art-lms' ),
			'search_items'       => __( 'Искать кнопки', 'art-lms' ),
			'not_found'          => __( 'Кнопки не найдены', 'art-lms' ),
			'not_found_in_trash' => __( 'В корзине кнопок нет', 'art-lms' ),
			'menu_name'          => __( 'Платежные кнопки', 'art-lms' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'query_var'           => false,
				'rewrite'             => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => false,
				'capabilities'        => array(
					'edit_post'              => 'manage_options',
					'read_post'              => 'manage_options',
					'delete_post'            => 'manage_options',
					'edit_posts'             => 'manage_options',
					'edit_others_posts'      => 'manage_options',
					'publish_posts'          => 'manage_options',
					'read_private_posts'     => 'manage_options',
					'delete_posts'           => 'manage_options',
					'delete_private_posts'   => 'manage_options',
					'delete_published_posts' => 'manage_options',
					'delete_others_posts'    => 'manage_options',
					'edit_private_posts'     => 'manage_options',
					'edit_published_posts'   => 'manage_options',
					'create_posts'           => 'manage_options',
				),
				'has_archive'         => false,
				'hierarchical'        => false,
				'supports'            => array( 'title' ),
				'show_in_rest'        => true,
			)
		);

		self::register_post_status();
	}

	/**
	 * Register archived post status for payment buttons.
	 */
	public static function register_post_status() {
		register_post_status(
			self::POST_STATUS_ARCHIVED,
			array(
				'label'                     => _x( 'Архив', 'payment button post status', 'art-lms' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of archived payment buttons */
				'label_count'               => _n_noop(
					'Архив <span class="count">(%s)</span>',
					'Архив <span class="count">(%s)</span>',
					'art-lms'
				),
				'post_type'                 => array( self::POST_TYPE ),
			)
		);
	}

	/**
	 * Register meta for REST API.
	 */
	public static function register_meta() {
		$string_meta = array(
			self::META_PRICE,
			self::META_COMPARE_PRICE,
			self::META_PRODUCT_NAME,
		);

		foreach ( $string_meta as $meta_key ) {
			$args = array(
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'string',
				'default'       => '',
				'auth_callback' => array( __CLASS__, 'meta_auth_callback' ),
			);

			if ( in_array( $meta_key, array( self::META_PRICE, self::META_COMPARE_PRICE ), true ) ) {
				$args['sanitize_callback'] = array( 'Art_LMS_Formatting', 'normalize_price_for_storage' );
			}

			register_post_meta(
				self::POST_TYPE,
				$meta_key,
				$args
			);
		}

		register_post_meta(
			self::POST_TYPE,
			self::META_ACCESS_DAYS,
			array(
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'integer',
				'default'       => 0,
				'auth_callback' => array( __CLASS__, 'meta_auth_callback' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_ACCESS_SCOPE,
			array(
				'show_in_rest'      => true,
				'single'            => true,
				'type'              => 'string',
				'default'           => self::ACCESS_SCOPE_SHARED,
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				'sanitize_callback' => array( __CLASS__, 'normalize_access_scope' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_MATERIAL_ACCESS_DAYS,
			array(
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'additionalProperties' => array(
							'type' => 'integer',
						),
					),
				),
				'single'            => true,
				'type'              => 'object',
				'default'           => array(),
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				'sanitize_callback' => array( __CLASS__, 'normalize_material_access_days' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_MATERIAL_IDS,
			array(
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array(
							'type' => 'integer',
						),
					),
				),
				'single'            => true,
				'type'              => 'array',
				'default'           => array(),
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				'validate_callback' => array( __CLASS__, 'validate_material_ids_meta' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_ENABLED,
			array(
				'show_in_rest'  => true,
				'single'        => true,
				'type'          => 'boolean',
				'default'       => true,
				'auth_callback' => array( __CLASS__, 'meta_auth_callback' ),
			)
		);
	}

	/**
	 * Meta auth callback.
	 *
	 * @return bool
	 */
	public static function meta_auth_callback() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether at least one material exists and can be attached to a payment button.
	 *
	 * @return bool
	 */
	public static function has_available_materials() {
		$material_ids = get_posts(
			array(
				'post_type'              => Art_LMS_Materials::POST_TYPE,
				'post_status'            => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return ! empty( $material_ids );
	}

	/**
	 * REST validate callback for payment button material IDs.
	 *
	 * @param mixed           $value   Meta value.
	 * @param WP_REST_Request $request Request object.
	 * @return true|WP_Error
	 */
	public static function validate_material_ids_meta( $value, $request ) {
		unset( $request );

		return self::validate_material_ids_value( $value );
	}

	/**
	 * Validate payment button save via REST before post is inserted/updated.
	 *
	 * @param stdClass|WP_Post $prepared_post Prepared post object.
	 * @param WP_REST_Request  $request       Request object.
	 * @return stdClass|WP_Post|WP_Error
	 */
	public static function validate_payment_button_rest_save( $prepared_post, $request ) {
		$error = self::get_required_fields_validation_error( $prepared_post, $request );

		if ( is_wp_error( $error ) ) {
			return $error;
		}

		return $prepared_post;
	}

	/**
	 * Validate required payment button fields for REST save.
	 *
	 * @param stdClass|WP_Post|null $prepared_post Prepared post object.
	 * @param WP_REST_Request|null  $request       Request object.
	 * @return true|WP_Error
	 */
	public static function get_required_fields_validation_error( $prepared_post, $request ) {
		$title        = self::get_title_from_rest_request( $prepared_post, $request );
		$product_name = self::get_meta_string_from_rest_request( $request, self::META_PRODUCT_NAME );
		$price        = self::get_meta_string_from_rest_request( $request, self::META_PRICE );
		$material_ids = self::get_material_ids_from_rest_request( $request );

		return self::validate_required_field_values( $title, $product_name, $price, $material_ids );
	}

	/**
	 * Validate required payment button field values.
	 *
	 * @param string $title        Post title.
	 * @param string $product_name Product name meta.
	 * @param string $price        Price meta.
	 * @param int[]  $material_ids Material IDs.
	 * @return true|WP_Error
	 */
	public static function validate_required_field_values( $title, $product_name, $price, $material_ids ) {
		if ( '' === trim( (string) $title ) ) {
			return new WP_Error(
				'art_lms_title_required',
				__( 'Укажите заголовок платежной кнопки.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( '' === trim( (string) $product_name ) ) {
			return new WP_Error(
				'art_lms_product_name_required',
				__( 'Укажите название продукта.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( '' === trim( (string) $price ) ) {
			return new WP_Error(
				'art_lms_price_required',
				__( 'Укажите цену.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( self::has_available_materials() && empty( self::normalize_material_ids( $material_ids ) ) ) {
			return new WP_Error(
				'art_lms_materials_required',
				__( 'Добавьте хотя бы один материал к платежной кнопке.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Resolve post title from REST request.
	 *
	 * @param stdClass|WP_Post|null $prepared_post Prepared post object.
	 * @param WP_REST_Request|null  $request       Request object.
	 * @return string
	 */
	public static function get_title_from_rest_request( $prepared_post, $request ) {
		if ( is_object( $prepared_post ) && isset( $prepared_post->post_title ) ) {
			return trim( (string) $prepared_post->post_title );
		}

		if ( $request instanceof WP_REST_Request ) {
			$title = $request->get_param( 'title' );

			if ( null !== $title ) {
				return trim( (string) $title );
			}

			$post_id = absint( $request->get_param( 'id' ) );

			if ( $post_id > 0 ) {
				return trim( (string) get_the_title( $post_id ) );
			}
		}

		return '';
	}

	/**
	 * Resolve string meta from REST request or stored post meta.
	 *
	 * @param WP_REST_Request|null $request  Request object.
	 * @param string               $meta_key Meta key.
	 * @return string
	 */
	public static function get_meta_string_from_rest_request( $request, $meta_key ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return '';
		}

		$meta = $request->get_param( 'meta' );

		if ( is_array( $meta ) && array_key_exists( $meta_key, $meta ) ) {
			return (string) $meta[ $meta_key ];
		}

		$post_id = absint( $request->get_param( 'id' ) );

		if ( $post_id > 0 ) {
			return (string) get_post_meta( $post_id, $meta_key, true );
		}

		return '';
	}

	/**
	 * Resolve material IDs from a REST request (meta payload or stored post meta).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return int[]
	 */
	public static function get_material_ids_from_rest_request( $request ) {
		$meta = $request->get_param( 'meta' );

		if ( is_array( $meta ) && array_key_exists( self::META_MATERIAL_IDS, $meta ) ) {
			return self::normalize_material_ids( $meta[ self::META_MATERIAL_IDS ] );
		}

		$post_id = absint( $request->get_param( 'id' ) );

		if ( $post_id > 0 ) {
			$stored = get_post_meta( $post_id, self::META_MATERIAL_IDS, true );

			return self::normalize_material_ids( $stored );
		}

		return array();
	}

	/**
	 * Normalize material IDs list.
	 *
	 * @param mixed $value Raw material IDs.
	 * @return int[]
	 */
	public static function normalize_material_ids( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		return array_values(
			array_filter(
				array_map( 'absint', $value )
			)
		);
	}

	/**
	 * Validate material IDs value.
	 *
	 * @param mixed $value Raw material IDs.
	 * @return true|WP_Error
	 */
	public static function validate_material_ids_value( $value ) {
		if ( ! self::has_available_materials() ) {
			return true;
		}

		if ( empty( self::normalize_material_ids( $value ) ) ) {
			return new WP_Error(
				'rest_invalid_param',
				__( 'Добавьте хотя бы один материал к платежной кнопке.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Shared config for payment button editor UI (meta box + admin script).
	 *
	 * @return array
	 */
	public static function get_payment_button_editor_config() {
		return array(
			'metaKeys' => array(
				'productName'         => self::META_PRODUCT_NAME,
				'price'               => self::META_PRICE,
				'comparePrice'        => self::META_COMPARE_PRICE,
				'accessDays'          => self::META_ACCESS_DAYS,
				'accessScope'         => self::META_ACCESS_SCOPE,
				'materialAccessDays'  => self::META_MATERIAL_ACCESS_DAYS,
				'materialIds'         => self::META_MATERIAL_IDS,
				'enabled'             => self::META_ENABLED,
			),
			'accessPresets'       => self::get_access_day_presets(),
			'buttonAccessPresets' => self::get_button_access_mode_presets(),
		);
	}

	/**
	 * Access duration presets for per-material selects.
	 *
	 * @return array<int, array{value:string,label:string}>
	 */
	public static function get_access_day_presets() {
		return array(
			array(
				'value' => '0',
				'label' => __( 'Без ограничения', 'art-lms' ),
			),
			array(
				'value' => '30',
				'label' => __( '30 дней', 'art-lms' ),
			),
			array(
				'value' => '90',
				'label' => __( '90 дней', 'art-lms' ),
			),
			array(
				'value' => '180',
				'label' => __( '180 дней', 'art-lms' ),
			),
			array(
				'value' => '365',
				'label' => __( '1 год', 'art-lms' ),
			),
			array(
				'value' => 'custom',
				'label' => __( 'Свой срок…', 'art-lms' ),
			),
		);
	}

	/**
	 * Access duration presets for the payment button «Срок доступа» select.
	 *
	 * @return array<int, array{value:string,label:string}>
	 */
	public static function get_button_access_mode_presets() {
		$presets   = self::get_access_day_presets();
		$presets[] = array(
			'value' => self::ACCESS_SCOPE_PER_MATERIAL,
			'label' => __( 'Свой срок у каждого материала', 'art-lms' ),
		);

		return $presets;
	}

	/**
	 * Normalize access scope meta value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_access_scope( $value ) {
		$value = sanitize_key( (string) $value );

		if ( self::ACCESS_SCOPE_PER_MATERIAL === $value ) {
			return self::ACCESS_SCOPE_PER_MATERIAL;
		}

		return self::ACCESS_SCOPE_SHARED;
	}

	/**
	 * Normalize material_id => access_days map.
	 *
	 * @param mixed $value Raw map.
	 * @return array<int, int>
	 */
	public static function normalize_material_access_days( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$out = array();

		foreach ( $value as $material_id => $days ) {
			$material_id = absint( $material_id );

			if ( ! $material_id ) {
				continue;
			}

			$out[ $material_id ] = absint( $days );
		}

		return $out;
	}

	/**
	 * Resolve access days for one material on a payment button.
	 *
	 * @param array $meta        Button meta from get_meta().
	 * @param int   $material_id Material post ID.
	 * @return int
	 */
	public static function get_access_days_for_material_from_meta( $meta, $material_id ) {
		$meta        = is_array( $meta ) ? $meta : array();
		$material_id = absint( $material_id );
		$shared      = absint( $meta['access_days'] ?? 0 );

		if ( self::ACCESS_SCOPE_PER_MATERIAL !== ( $meta['access_scope'] ?? self::ACCESS_SCOPE_SHARED ) ) {
			return $shared;
		}

		$map = isset( $meta['material_access_days'] ) && is_array( $meta['material_access_days'] )
			? $meta['material_access_days']
			: array();

		if ( $material_id && array_key_exists( $material_id, $map ) ) {
			return absint( $map[ $material_id ] );
		}

		return $shared;
	}

	/**
	 * Whether all materials share the same access days value.
	 *
	 * @param array $meta Button meta.
	 * @return bool
	 */
	public static function material_access_days_are_uniform( $meta ) {
		$meta = is_array( $meta ) ? $meta : array();
		$ids  = isset( $meta['material_ids'] ) && is_array( $meta['material_ids'] ) ? $meta['material_ids'] : array();

		if ( count( $ids ) <= 1 ) {
			return true;
		}

		$first = null;

		foreach ( $ids as $material_id ) {
			$days = self::get_access_days_for_material_from_meta( $meta, (int) $material_id );

			if ( null === $first ) {
				$first = $days;
				continue;
			}

			if ( $days !== $first ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Admin list / summary label for button access settings.
	 *
	 * @param array $meta Button meta.
	 * @return string
	 */
	public static function format_button_access_summary( $meta ) {
		$meta  = is_array( $meta ) ? $meta : array();
		$scope = self::normalize_access_scope( $meta['access_scope'] ?? self::ACCESS_SCOPE_SHARED );

		if ( self::ACCESS_SCOPE_PER_MATERIAL === $scope ) {
			if ( ! self::material_access_days_are_uniform( $meta ) ) {
				return __( 'Разный по материалам', 'art-lms' );
			}

			$ids = isset( $meta['material_ids'] ) && is_array( $meta['material_ids'] ) ? $meta['material_ids'] : array();

			if ( ! empty( $ids ) ) {
				return self::format_access_days_label(
					self::get_access_days_for_material_from_meta( $meta, (int) $ids[0] )
				);
			}
		}

		return self::format_access_days_label( (int) ( $meta['access_days'] ?? 0 ) );
	}

	/**
	 * Read button meta.
	 *
	 * @param int $button_id Button post ID.
	 * @return array
	 */
	public static function get_meta( $button_id ) {
		$material_ids = get_post_meta( $button_id, self::META_MATERIAL_IDS, true );

		if ( ! is_array( $material_ids ) ) {
			$material_ids = array();
		}

		$material_ids = array_values(
			array_filter(
				array_map( 'absint', $material_ids )
			)
		);

		$material_access_days = self::normalize_material_access_days(
			get_post_meta( $button_id, self::META_MATERIAL_ACCESS_DAYS, true )
		);

		// Keep map aligned with selected materials (drop orphans, fill missing with shared days).
		$shared_days = (int) get_post_meta( $button_id, self::META_ACCESS_DAYS, true );
		$aligned     = array();

		foreach ( $material_ids as $material_id ) {
			$aligned[ $material_id ] = array_key_exists( $material_id, $material_access_days )
				? absint( $material_access_days[ $material_id ] )
				: $shared_days;
		}

		return array(
			'product_name'          => get_post_meta( $button_id, self::META_PRODUCT_NAME, true ),
			'price'                 => get_post_meta( $button_id, self::META_PRICE, true ),
			'compare_price'         => get_post_meta( $button_id, self::META_COMPARE_PRICE, true ),
			'access_days'           => $shared_days,
			'access_scope'          => self::normalize_access_scope( get_post_meta( $button_id, self::META_ACCESS_SCOPE, true ) ),
			'material_access_days'  => $aligned,
			'material_ids'          => $material_ids,
			'enabled'               => self::is_enabled( $button_id ),
		);
	}

	/**
	 * Check whether payment button is enabled in admin settings.
	 *
	 * @param int $button_id Button post ID.
	 * @return bool
	 */
	public static function is_enabled( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id ) {
			return false;
		}

		$value = get_post_meta( $button_id, self::META_ENABLED, true );

		if ( '' === $value ) {
			return true;
		}

		return rest_sanitize_boolean( $value );
	}

	/**
	 * Payment button options for admin manual order form.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_order_form_options() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$options = array();

		foreach ( $posts as $post ) {
			$button_id = (int) $post->ID;
			$meta      = self::get_meta( $button_id );
			$materials = array();

			foreach ( $meta['material_ids'] as $material_id ) {
				$title = get_the_title( $material_id );

				if ( $title ) {
					$materials[] = $title;
				}
			}

			$options[] = array(
				'id'          => $button_id,
				'title'       => self::get_admin_title( $button_id ),
				'admin_title' => self::get_admin_title( $button_id ),
				'price'       => Art_LMS_Formatting::format_integer_input_value( $meta['price'] ),
				'materials'   => $materials,
			);
		}

		return $options;
	}

	/**
	 * Validate payment button for manual admin order.
	 *
	 * @param int $button_id Button ID.
	 * @return true|WP_Error
	 */
	public static function validate_order_form_button( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id ) {
			return new WP_Error( 'missing_product', __( 'Выберите платежную кнопку.', 'art-lms' ) );
		}

		$button = get_post( $button_id );

		if ( ! $button || self::POST_TYPE !== $button->post_type ) {
			return new WP_Error( 'invalid_product', __( 'Платежная кнопка не найдена.', 'art-lms' ) );
		}

		if ( self::is_archived( $button_id ) ) {
			return new WP_Error( 'archived_product', __( 'Платежная кнопка находится в архиве.', 'art-lms' ) );
		}

		if ( 'publish' !== $button->post_status ) {
			return new WP_Error( 'invalid_product', __( 'Платежная кнопка не опубликована.', 'art-lms' ) );
		}

		if ( ! self::is_enabled( $button_id ) ) {
			return new WP_Error(
				'disabled_product',
				Art_LMS_Settings::format_checkout_form_message( 'button_disabled' )
			);
		}

		$meta = self::get_meta( $button_id );

		if ( empty( $meta['material_ids'] ) ) {
			return new WP_Error( 'no_materials', __( 'У выбранной кнопки нет материалов. Добавьте материалы в настройках кнопки.', 'art-lms' ) );
		}

		return true;
	}

	/**
	 * Product name for checkout and frontend output.
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_product_name( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id ) {
			return '';
		}

		$name = trim( (string) get_post_meta( $button_id, self::META_PRODUCT_NAME, true ) );

		if ( '' !== $name ) {
			return $name;
		}

		return get_the_title( $button_id );
	}

	/**
	 * Admin-only payment button title (post title).
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_admin_title( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id ) {
			return '';
		}

		return get_the_title( $button_id );
	}

	/**
	 * Admin edit URL for a payment button post.
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_admin_edit_url( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id || ! current_user_can( 'edit_post', $button_id ) ) {
			return '';
		}

		$url = get_edit_post_link( $button_id, 'raw' );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Format price for display (whole rubles, amount and ₽ on one line).
	 *
	 * @param string|float $price Raw price.
	 * @return string
	 */
	public static function format_price( $price ) {
		$price = trim( (string) $price );

		if ( '' === $price ) {
			return '';
		}

		$normalized = Art_LMS_Formatting::normalize_numeric_string( $price );

		if ( ! is_numeric( $normalized ) ) {
			return $price . ' ₽';
		}

		return Art_LMS_Formatting::format_money( $normalized, 'RUB' );
	}

	/**
	 * Get shortcode for payment button.
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_shortcode( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id ) {
			return '';
		}

		return '[art_lms_payment_button id="' . $button_id . '"]';
	}

	/**
	 * Whether payment button is published and can expose checkout links.
	 *
	 * @param int $button_id Button post ID.
	 * @return bool
	 */
	public static function is_published( $button_id ) {
		$post = get_post( absint( $button_id ) );

		return $post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status;
	}

	/**
	 * Get direct checkout URL for payment button.
	 *
	 * Empty for unpublished buttons — payment links are only for published ones.
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_checkout_link( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id || ! self::is_published( $button_id ) ) {
			return '';
		}

		return Art_LMS_Settings::get_checkout_url( $button_id );
	}

	/**
	 * Whether ART MAX BOT is available on this site.
	 *
	 * @return bool
	 */
	public static function is_max_bot_available() {
		return defined( 'ART_MAX_BOT_VERSION' ) || class_exists( 'Art_Max_Bot_Plugin', false );
	}

	/**
	 * Checkout URL with user_id={user_id} placeholder for MAX bot funnels.
	 *
	 * Placeholder must stay literal (not URL-encoded) for MAX bot substitution.
	 * Old funnel links with mart_id={user_id} are still accepted on checkout.
	 *
	 * @param int $button_id Button post ID.
	 * @return string Empty when Max Bot is missing or checkout URL is unavailable.
	 */
	public static function get_max_bot_checkout_link( $button_id ) {
		if ( ! self::is_max_bot_available() ) {
			return '';
		}

		$url = self::get_checkout_link( $button_id );

		if ( '' === $url ) {
			return '';
		}

		$separator = false !== strpos( $url, '?' ) ? '&' : '?';

		return $url . $separator . 'user_id={user_id}';
	}

	/**
	 * Default payment button label for block/shortcode output.
	 *
	 * @return string
	 */
	public static function get_default_button_text() {
		return __( 'Оформить', 'art-lms' );
	}

	/**
	 * Normalize display options for payment button markup.
	 *
	 * @param array $args Render args.
	 * @return array
	 */
	public static function normalize_display_args( $args = array() ) {
		$defaults = array(
			'button_text'        => self::get_default_button_text(),
			'hide_product_name'  => false,
			'hide_compare_price' => false,
			'hide_price'         => false,
		);

		$args = wp_parse_args( $args, $defaults );

		$args['button_text'] = sanitize_text_field( (string) $args['button_text'] );

		if ( '' === $args['button_text'] ) {
			$args['button_text'] = $defaults['button_text'];
		}

		$args['hide_product_name']  = (bool) $args['hide_product_name'];
		$args['hide_compare_price'] = (bool) $args['hide_compare_price'];
		$args['hide_price']         = (bool) $args['hide_price'];

		if ( $args['hide_price'] ) {
			$args['hide_compare_price'] = true;
		}

		return $args;
	}

	/**
	 * Default design options for payment button block output.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_design_defaults() {
		return array(
			'button_align'            => 'center',
			'button_font_size'        => 0,
			'button_text_color'       => '',
			'button_background_color' => '',
			'button_border_radius'    => 0,
		);
	}

	/**
	 * Normalize design options for payment button markup.
	 *
	 * @param array $args Render args.
	 * @return array<string, mixed>
	 */
	public static function normalize_design_args( $args = array() ) {
		$defaults = self::get_design_defaults();
		$args     = wp_parse_args( $args, $defaults );

		$aligns = array( 'left', 'center', 'right' );
		$align  = sanitize_key( (string) $args['button_align'] );

		if ( ! in_array( $align, $aligns, true ) ) {
			$align = $defaults['button_align'];
		}

		$args['button_align']            = $align;
		$args['button_font_size']        = max( 0, min( 48, absint( $args['button_font_size'] ) ) );
		$args['button_text_color']       = sanitize_hex_color( (string) $args['button_text_color'] ) ?: '';
		$args['button_background_color'] = sanitize_hex_color( (string) $args['button_background_color'] ) ?: '';
		$args['button_border_radius']    = max( 0, min( 32, absint( $args['button_border_radius'] ) ) );

		return $args;
	}

	/**
	 * Build inline CSS for a payment button CTA.
	 *
	 * @param array $design Normalized design args.
	 * @return string
	 */
	public static function build_button_inline_style( $design ) {
		$rules = array();

		if ( ! empty( $design['button_font_size'] ) ) {
			$rules[] = 'font-size:' . (int) $design['button_font_size'] . 'px';
		}

		if ( ! empty( $design['button_text_color'] ) ) {
			$rules[] = 'color:' . $design['button_text_color'];
		}

		if ( ! empty( $design['button_background_color'] ) ) {
			$rules[] = 'background-color:' . $design['button_background_color'];
		}

		if ( ! empty( $design['button_border_radius'] ) ) {
			$rules[] = 'border-radius:' . (int) $design['button_border_radius'] . 'px';
		}

		return implode( ';', $rules );
	}

	/**
	 * Render payment button markup for block/shortcode.
	 *
	 * @param int   $button_id Button post ID.
	 * @param array $args      Optional render args.
	 * @return string
	 */
	public static function render( $button_id, $args = array() ) {
		$button_id = absint( $button_id );

		if ( ! $button_id || ! self::is_active( $button_id ) ) {
			return self::render_notice( __( 'Платежная кнопка недоступна.', 'art-lms' ), 'error' );
		}

		$meta = self::get_meta( $button_id );

		if ( '' === trim( (string) $meta['price'] ) ) {
			return self::render_notice( __( 'У платежной кнопки не указана цена.', 'art-lms' ), 'error' );
		}

		$checkout_url = Art_LMS_Settings::get_checkout_url( $button_id );

		if ( ! $checkout_url ) {
			return self::render_notice( __( 'Checkout не настроен.', 'art-lms' ), 'error' );
		}

		wp_enqueue_style( 'art-lms-public' );

		$product_name = self::get_product_name( $button_id );
		$display      = self::normalize_display_args( $args );
		$design       = self::normalize_design_args( $args );

		ob_start();
		include ART_LMS_PLUGIN_DIR . 'public/views/payment-button.php';

		return (string) ob_get_clean();
	}

	/**
	 * Render frontend notice markup.
	 *
	 * @param string $message Notice text.
	 * @param string $type    Notice type.
	 * @return string
	 */
	public static function render_notice( $message, $type = 'warning' ) {
		wp_enqueue_style( 'art-lms-public' );

		$class = 'art-lms-notice';

		if ( 'error' === $type ) {
			$class .= ' art-lms-notice--warning';
		}

		return '<p class="' . esc_attr( $class ) . '">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Calculate access expiration from access days setting.
	 *
	 * When $user_id and $product_id (material) are provided, timed access stacks
	 * onto the furthest still-active expiry for that material (renewal in place).
	 * First purchase / expired-only → same as before: now + N days.
	 * Active unlimited grant → null (do not shorten to a timed end).
	 *
	 * Without user/material (legacy callers) → now + N days.
	 *
	 * @param int $access_days Access days (0 = unlimited).
	 * @param int $user_id     Optional buyer user ID for stacking.
	 * @param int $product_id  Optional material post ID for stacking.
	 * @return string|null MySQL datetime or null for unlimited.
	 */
	public static function calculate_expires_at( $access_days, $user_id = 0, $product_id = 0 ) {
		$access_days = absint( $access_days );
		$user_id     = absint( $user_id );
		$product_id  = absint( $product_id );

		if ( $access_days <= 0 ) {
			return null;
		}

		$base_ts = current_time( 'timestamp' );

		if ( $user_id && $product_id ) {
			$existing = Art_LMS_Access::get_active_expiry_for_stacking( $user_id, $product_id );

			if ( 'unlimited' === $existing ) {
				/**
				 * Filter calculated access expiration (null = unlimited).
				 *
				 * @param string|null $expires_at Calculated expiration.
				 * @param int         $access_days Access days from the payment button.
				 * @param int         $user_id     Buyer user ID.
				 * @param int         $product_id  Material post ID.
				 */
				return apply_filters( 'art_lms_access_expires_at', null, $access_days, $user_id, $product_id );
			}

			if ( is_string( $existing ) && '' !== $existing ) {
				$existing_ts = strtotime( $existing );

				if ( $existing_ts && $existing_ts > $base_ts ) {
					$base_ts = $existing_ts;
				}
			}
		}

		$expires_at = gmdate( 'Y-m-d H:i:s', strtotime( '+' . $access_days . ' days', $base_ts ) );

		/**
		 * Filter calculated access expiration (null = unlimited).
		 *
		 * @param string|null $expires_at Calculated expiration.
		 * @param int         $access_days Access days from the payment button.
		 * @param int         $user_id     Buyer user ID (0 when not stacking).
		 * @param int         $product_id  Material post ID (0 when not stacking).
		 */
		return apply_filters( 'art_lms_access_expires_at', $expires_at, $access_days, $user_id, $product_id );
	}

	/**
	 * Grant material access after order is paid.
	 *
	 * Inserts a new access row per material (never updates existing rows).
	 * Timed renewals stack onto the material's current active end date.
	 *
	 * @param object $order    Order row.
	 * @param int    $order_id Order ID.
	 */
	public static function grant_access_for_order( $order, $order_id ) {
		$button_id = (int) $order->product_id;

		if ( ! $button_id ) {
			return;
		}

		$button = get_post( $button_id );

		if ( ! $button || self::POST_TYPE !== $button->post_type ) {
			return;
		}

		$meta    = self::get_meta( $button_id );
		$user_id = (int) $order->user_id;

		foreach ( $meta['material_ids'] as $material_id ) {
			$material_id = (int) $material_id;
			$material    = get_post( $material_id );

			if ( ! $material || Art_LMS_Materials::POST_TYPE !== $material->post_type ) {
				continue;
			}

			if ( Art_LMS_Access::has_active_for_order_product( (int) $order_id, $material_id ) ) {
				continue;
			}

			$access_days = self::get_access_days_for_material_from_meta( $meta, $material_id );
			$expires_at  = self::calculate_expires_at( $access_days, $user_id, $material_id );

			Art_LMS_Access::grant(
				array(
					'user_id'    => $user_id,
					'product_id' => $material_id,
					'order_id'   => (int) $order_id,
					'expires_at' => $expires_at,
				)
			);
		}
	}

	/**
	 * Check if payment button is available for checkout.
	 *
	 * @param int $button_id Button ID.
	 * @return bool
	 */
	public static function is_active( $button_id ) {
		return '' === self::get_checkout_unavailable_reason( $button_id );
	}

	/**
	 * Explain why payment button cannot be used on checkout.
	 *
	 * @param int $button_id Button ID.
	 * @return string Empty string when button is available.
	 */
	public static function get_checkout_unavailable_reason( $button_id ) {
		$button_id = absint( $button_id );

		if ( ! $button_id ) {
			return 'missing';
		}

		$post = get_post( $button_id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return 'not_found';
		}

		// Archive stops new sales; existing buyer access in the account is unchanged.
		if ( self::is_archived( $button_id ) ) {
			return 'archived';
		}

		if ( ! self::is_enabled( $button_id ) ) {
			return 'disabled';
		}

		if ( 'publish' !== $post->post_status ) {
			return 'not_published';
		}

		return '';
	}

	/**
	 * Whether payment button is archived.
	 *
	 * @param int $button_id Button post ID.
	 * @return bool
	 */
	public static function is_archived( $button_id ) {
		$post = get_post( absint( $button_id ) );

		return $post && self::POST_TYPE === $post->post_type && self::POST_STATUS_ARCHIVED === $post->post_status;
	}

	/**
	 * Move payment button to archive and disable new checkout sales.
	 *
	 * Buyer access already granted in the account is not revoked.
	 *
	 * @param int $button_id Button post ID.
	 * @return int|WP_Error
	 */
	public static function archive( $button_id ) {
		$button_id = absint( $button_id );
		$post      = get_post( $button_id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'invalid_button', __( 'Платежная кнопка не найдена.', 'art-lms' ) );
		}

		update_post_meta( $button_id, self::META_ENABLED, false );

		if ( self::POST_STATUS_ARCHIVED === $post->post_status ) {
			return $button_id;
		}

		return wp_update_post(
			array(
				'ID'          => $button_id,
				'post_status' => self::POST_STATUS_ARCHIVED,
			),
			true
		);
	}

	/**
	 * Restore payment button from archive (stays disabled until enabled manually).
	 *
	 * @param int $button_id Button post ID.
	 * @return int|WP_Error
	 */
	public static function unarchive( $button_id ) {
		$button_id = absint( $button_id );
		$post      = get_post( $button_id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'invalid_button', __( 'Платежная кнопка не найдена.', 'art-lms' ) );
		}

		if ( self::POST_STATUS_ARCHIVED !== $post->post_status ) {
			return $button_id;
		}

		self::$skip_archive_preserve = true;

		$result = wp_update_post(
			array(
				'ID'          => $button_id,
				'post_status' => 'publish',
			),
			true
		);

		self::$skip_archive_preserve = false;

		// Keep sales off until the admin explicitly enables the button again.
		update_post_meta( $button_id, self::META_ENABLED, false );

		return $result;
	}

	/**
	 * Keep archived status when the block editor saves the post as publish.
	 *
	 * @param array $data    Sanitized post data.
	 * @param array $postarr Raw post data.
	 * @return array
	 */
	public static function preserve_archived_status_on_save( $data, $postarr ) {
		if ( self::$skip_archive_preserve ) {
			return $data;
		}

		if ( self::POST_TYPE !== ( $data['post_type'] ?? '' ) ) {
			return $data;
		}

		$post_id = absint( $postarr['ID'] ?? 0 );

		if ( ! $post_id ) {
			return $data;
		}

		$existing = get_post( $post_id );

		if ( ! $existing || self::POST_STATUS_ARCHIVED !== $existing->post_status ) {
			return $data;
		}

		$incoming = (string) ( $data['post_status'] ?? '' );

		// Allow trash / delete flows; otherwise keep the button archived.
		if ( in_array( $incoming, array( 'trash', 'delete' ), true ) ) {
			return $data;
		}

		if ( self::POST_STATUS_ARCHIVED !== $incoming ) {
			$data['post_status'] = self::POST_STATUS_ARCHIVED;
		}

		return $data;
	}

	/**
	 * Show “Архив” state next to the title in the admin list.
	 *
	 * @param array   $states Post states.
	 * @param WP_Post $post   Post object.
	 * @return array
	 */
	public static function filter_display_post_states( $states, $post ) {
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return $states;
		}

		if ( self::POST_STATUS_ARCHIVED === $post->post_status ) {
			$states['art_lms_archived'] = __( 'Архив', 'art-lms' );
		}

		return $states;
	}

	/**
	 * Build admin URL to archive a payment button.
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_archive_action_url( $button_id ) {
		$button_id = absint( $button_id );

		return wp_nonce_url(
			admin_url( 'admin-post.php?action=art_lms_archive_payment_button&post_id=' . $button_id ),
			'art_lms_archive_payment_button_' . $button_id
		);
	}

	/**
	 * Build admin URL to restore a payment button from archive.
	 *
	 * @param int $button_id Button post ID.
	 * @return string
	 */
	public static function get_unarchive_action_url( $button_id ) {
		$button_id = absint( $button_id );

		return wp_nonce_url(
			admin_url( 'admin-post.php?action=art_lms_unarchive_payment_button&post_id=' . $button_id ),
			'art_lms_unarchive_payment_button_' . $button_id
		);
	}

	/**
	 * Add archive action to payment buttons list table (under the title).
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Current post.
	 * @return array
	 */
	public static function filter_admin_row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || self::POST_TYPE !== $post->post_type ) {
			return $actions;
		}

		if ( ! Art_LMS_Security::can_manage() ) {
			return $actions;
		}

		$archive_actions = array();

		if ( 'publish' === $post->post_status ) {
			$archive_actions['art_lms_archive'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( self::get_archive_action_url( (int) $post->ID ) ),
				esc_attr(
					sprintf(
						/* translators: %s: payment button title */
						__( 'Архивировать «%s»', 'art-lms' ),
						get_the_title( $post )
					)
				),
				esc_html__( 'Архивировать', 'art-lms' )
			);
		}

		if ( self::POST_STATUS_ARCHIVED === $post->post_status ) {
			$archive_actions['art_lms_unarchive'] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url( self::get_unarchive_action_url( (int) $post->ID ) ),
				esc_attr(
					sprintf(
						/* translators: %s: payment button title */
						__( 'Вернуть из архива «%s»', 'art-lms' ),
						get_the_title( $post )
					)
				),
				esc_html__( 'Вернуть из архива', 'art-lms' )
			);
		}

		if ( array() === $archive_actions ) {
			return $actions;
		}

		// Place archive actions right after Edit / Quick Edit for discoverability.
		$ordered = array();

		foreach ( $actions as $key => $html ) {
			$ordered[ $key ] = $html;

			if ( in_array( $key, array( 'edit', 'inline hide-if-no-js' ), true ) ) {
				foreach ( $archive_actions as $archive_key => $archive_html ) {
					$ordered[ $archive_key ] = $archive_html;
				}
				$archive_actions = array();
			}
		}

		foreach ( $archive_actions as $archive_key => $archive_html ) {
			$ordered[ $archive_key ] = $archive_html;
		}

		return $ordered;
	}

	/**
	 * Bulk actions for the payment buttons list.
	 *
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function filter_bulk_actions( $actions ) {
		$actions['art_lms_archive']   = __( 'Архивировать', 'art-lms' );
		$actions['art_lms_unarchive'] = __( 'Вернуть из архива', 'art-lms' );

		return $actions;
	}

	/**
	 * Handle archive/unarchive bulk actions on the list screen.
	 *
	 * @param string $redirect_url Redirect URL.
	 * @param string $action       Bulk action key.
	 * @param int[]  $post_ids     Selected post IDs.
	 * @return string
	 */
	public static function handle_bulk_actions( $redirect_url, $action, $post_ids ) {
		if ( ! Art_LMS_Security::can_manage() ) {
			return $redirect_url;
		}

		if ( ! in_array( $action, array( 'art_lms_archive', 'art_lms_unarchive' ), true ) ) {
			return $redirect_url;
		}

		$done = 0;

		foreach ( (array) $post_ids as $post_id ) {
			$post_id = absint( $post_id );

			if ( ! $post_id ) {
				continue;
			}

			$result = ( 'art_lms_archive' === $action )
				? self::archive( $post_id )
				: self::unarchive( $post_id );

			if ( ! is_wp_error( $result ) ) {
				++$done;
			}
		}

		return add_query_arg(
			array(
				'art_lms_bulk_archive' => ( 'art_lms_archive' === $action ) ? '1' : '0',
				'art_lms_bulk_done'    => $done,
			),
			$redirect_url
		);
	}

	/**
	 * Notices after bulk archive / unarchive.
	 */
	public static function render_bulk_archive_notices() {
		if ( ! Art_LMS_Security::can_manage() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || self::POST_TYPE !== $screen->post_type || 'edit' !== $screen->base ) {
			return;
		}

		if ( ! isset( $_GET['art_lms_bulk_archive'], $_GET['art_lms_bulk_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin notice after bulk redirect.
			return;
		}

		$is_archive = '1' === sanitize_key( wp_unslash( $_GET['art_lms_bulk_archive'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$done       = absint( wp_unslash( $_GET['art_lms_bulk_done'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $is_archive ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo esc_html(
				sprintf(
					/* translators: %d: number of payment buttons */
					_n(
						'%d платежная кнопка перенесена в архив и выключена для новых оплат.',
						'%d платежных кнопок перенесено в архив и выключено для новых оплат.',
						$done,
						'art-lms'
					),
					$done
				)
			);
			echo '</p></div>';
			return;
		}

		echo '<div class="notice notice-success is-dismissible"><p>';
		echo esc_html(
			sprintf(
				/* translators: %d: number of payment buttons */
				_n(
					'%d платежная кнопка возвращена из архива (остается выключенной — включите вручную при необходимости).',
					'%d платежных кнопок возвращено из архива (остаются выключенными — включите вручную при необходимости).',
					$done,
					'art-lms'
				),
				$done
			)
		);
		echo '</p></div>';
	}

	/**
	 * Admin list table columns.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function filter_list_columns( $columns ) {
		$new = array();

		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;

			if ( 'title' === $key ) {
				$new['art_lms_product_name'] = __( 'Продукт', 'art-lms' );
				$new['art_lms_price']       = __( 'Цена', 'art-lms' );
				$new['art_lms_access_days'] = __( 'Срок доступа', 'art-lms' );
				$new['art_lms_materials']   = __( 'Материалы', 'art-lms' );
				$new['art_lms_button_status'] = __( 'Статус кнопки', 'art-lms' );
				$new['art_lms_embed']       = __( 'Вставка', 'art-lms' );
			}
		}

		return $new;
	}

	/**
	 * Render admin list column value.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function render_list_column( $column, $post_id ) {
		$meta = self::get_meta( $post_id );

		if ( 'art_lms_product_name' === $column ) {
			echo esc_html( self::get_product_name( $post_id ) ?: '—' );
			return;
		}

		if ( 'art_lms_price' === $column ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrap_admin_number escapes.
			echo $meta['price'] ? Art_LMS_Formatting::wrap_admin_number( self::format_price( $meta['price'] ) ) : esc_html( '—' );
			return;
		}

		if ( 'art_lms_access_days' === $column ) {
			echo esc_html( self::format_button_access_summary( $meta ) );
			return;
		}

		if ( 'art_lms_materials' === $column ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrap_admin_number escapes.
			echo Art_LMS_Formatting::wrap_admin_number( Art_LMS_Formatting::format_integer( count( $meta['material_ids'] ) ) );
			return;
		}

		if ( 'art_lms_button_status' === $column ) {
			self::render_list_status_label( $post_id );
			return;
		}

		if ( 'art_lms_embed' === $column ) {
			self::render_list_embed_actions( $post_id );
		}
	}

	/**
	 * Render enabled/disabled label in list table.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function render_list_status_label( $post_id ) {
		if ( self::is_archived( $post_id ) ) {
			echo '<span class="art-lms-button-status art-lms-button-status--archived">' . esc_html__( 'В архиве', 'art-lms' ) . '</span>';
			return;
		}

		if ( self::is_enabled( $post_id ) ) {
			echo '<span class="art-lms-button-status art-lms-button-status--active">' . esc_html__( 'Активна', 'art-lms' ) . '</span>';
			return;
		}

		echo '<span class="art-lms-button-status art-lms-button-status--inactive">' . esc_html__( 'Выключена', 'art-lms' ) . '</span>';
	}

	/**
	 * Render shortcode and checkout copy controls in list table.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function render_list_embed_actions( $post_id ) {
		$post_id = absint( $post_id );

		if ( ! $post_id ) {
			echo esc_html( '—' );
			return;
		}

		$shortcode    = self::get_shortcode( $post_id );
		$is_published = self::is_published( $post_id );
		$checkout_url = $is_published ? self::get_checkout_link( $post_id ) : '';
		$max_bot_url  = $is_published ? self::get_max_bot_checkout_link( $post_id ) : '';
		$shortcode_id = 'art-lms-list-shortcode-' . $post_id;
		$checkout_id  = 'art-lms-list-checkout-' . $post_id;
		$max_bot_id   = 'art-lms-list-max-bot-' . $post_id;
		?>
		<div class="art-lms-list-copy-actions">
			<div class="art-lms-list-copy-actions__item">
				<span class="art-lms-list-copy-actions__label"><?php esc_html_e( 'Шорткод', 'art-lms' ); ?></span>
				<code
					class="art-lms-list-copy-actions__value art-lms-shortcode-select"
					id="<?php echo esc_attr( $shortcode_id ); ?>"
					title="<?php echo esc_attr( $shortcode ); ?>"
					tabindex="0"
					role="textbox"
				><?php echo esc_html( $shortcode ); ?></code>
				<button
					type="button"
					class="button art-lms-copy-button art-lms-list-copy-button"
					data-copy-target="#<?php echo esc_attr( $shortcode_id ); ?>"
					data-copy-value="<?php echo esc_attr( $shortcode ); ?>"
					aria-label="<?php esc_attr_e( 'Скопировать шорткод', 'art-lms' ); ?>"
					title="<?php esc_attr_e( 'Скопировать', 'art-lms' ); ?>"
				>
					<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
				</button>
			</div>
			<?php if ( $is_published ) : ?>
				<div class="art-lms-list-copy-actions__item">
					<span class="art-lms-list-copy-actions__label"><?php esc_html_e( 'Ссылка', 'art-lms' ); ?></span>
					<?php if ( $checkout_url ) : ?>
						<a
							class="art-lms-list-copy-actions__value art-lms-list-copy-actions__link"
							id="<?php echo esc_attr( $checkout_id ); ?>"
							href="<?php echo esc_url( $checkout_url ); ?>"
							target="_blank"
							rel="noopener noreferrer"
							title="<?php echo esc_attr( $checkout_url ); ?>"
						><?php echo esc_html( $checkout_url ); ?></a>
						<button
							type="button"
							class="button art-lms-copy-button art-lms-list-copy-button"
							data-copy-target="#<?php echo esc_attr( $checkout_id ); ?>"
							data-copy-value="<?php echo esc_attr( $checkout_url ); ?>"
							data-copy-mode="text"
							aria-label="<?php esc_attr_e( 'Скопировать ссылку', 'art-lms' ); ?>"
							title="<?php esc_attr_e( 'Скопировать', 'art-lms' ); ?>"
						>
							<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
						</button>
					<?php else : ?>
						<span class="art-lms-list-copy-actions__empty"><?php esc_html_e( 'Checkout не настроен', 'art-lms' ); ?></span>
					<?php endif; ?>
				</div>
				<?php if ( $max_bot_url ) : ?>
					<div class="art-lms-list-copy-actions__item">
						<span class="art-lms-list-copy-actions__label"><?php esc_html_e( 'Max Bot', 'art-lms' ); ?></span>
						<code
							class="art-lms-list-copy-actions__value art-lms-shortcode-select"
							id="<?php echo esc_attr( $max_bot_id ); ?>"
							title="<?php echo esc_attr( $max_bot_url ); ?>"
							tabindex="0"
							role="textbox"
						><?php echo esc_html( $max_bot_url ); ?></code>
						<button
							type="button"
							class="button art-lms-copy-button art-lms-list-copy-button"
							data-copy-target="#<?php echo esc_attr( $max_bot_id ); ?>"
							data-copy-value="<?php echo esc_attr( $max_bot_url ); ?>"
							aria-label="<?php esc_attr_e( 'Скопировать ссылку Max Bot', 'art-lms' ); ?>"
							title="<?php esc_attr_e( 'Скопировать', 'art-lms' ); ?>"
						>
							<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
						</button>
					</div>
				<?php endif; ?>
			<?php else : ?>
				<div class="art-lms-list-copy-actions__item">
					<span class="art-lms-list-copy-actions__empty"><?php esc_html_e( 'Ссылки появятся после публикации', 'art-lms' ); ?></span>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Human-readable access period label.
	 *
	 * @param int $access_days Access days.
	 * @return string
	 */
	public static function format_access_days_label( $access_days ) {
		$access_days = absint( $access_days );

		if ( $access_days <= 0 ) {
			return __( 'Без ограничения', 'art-lms' );
		}

		return sprintf(
			/* translators: %d: number of days */
			_n( '%d день', '%d дней', $access_days, 'art-lms' ),
			$access_days
		);
	}

	/**
	 * Checkout label for limited access period.
	 *
	 * @param int $access_days Access days.
	 * @return string Empty string when access is unlimited.
	 */
	public static function get_checkout_access_label( $access_days ) {
		$access_days = absint( $access_days );

		if ( $access_days <= 0 ) {
			return '';
		}

		return sprintf(
			/* translators: %s: access period label, e.g. "30 дней" */
			__( 'Срок доступа: %s', 'art-lms' ),
			self::format_access_days_label( $access_days )
		);
	}

	/**
	 * Checkout access label for a payment button.
	 *
	 * Per-material access has no single checkout line — hide the label entirely.
	 *
	 * @param array $meta Button meta from get_meta().
	 * @return string Empty when unlimited or per-material scope.
	 */
	public static function get_checkout_access_label_for_meta( $meta ) {
		$meta  = is_array( $meta ) ? $meta : array();
		$scope = self::normalize_access_scope( $meta['access_scope'] ?? self::ACCESS_SCOPE_SHARED );

		if ( self::ACCESS_SCOPE_PER_MATERIAL === $scope ) {
			return '';
		}

		return self::get_checkout_access_label( (int) ( $meta['access_days'] ?? 0 ) );
	}

	/**
	 * Whether query is the admin payment buttons list table.
	 *
	 * @param WP_Query $query Query object.
	 * @return bool
	 */
	public static function is_admin_list_query( $query ) {
		global $pagenow;

		if ( ! is_admin() || ! $query instanceof WP_Query || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return false;
		}

		$post_type = $query->get( 'post_type' );

		if ( is_array( $post_type ) ) {
			return 1 === count( $post_type ) && self::POST_TYPE === reset( $post_type );
		}

		if ( '' === $post_type || false === $post_type ) {
			$post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin list screen detection only.
		}

		return self::POST_TYPE === $post_type;
	}

	/**
	 * Apply visibility filter on admin list query.
	 *
	 * @param WP_Query $query Query object.
	 */
	public static function filter_admin_list_query( $query ) {
		if ( ! self::is_admin_list_query( $query ) ) {
			return;
		}

		$visibility = self::get_admin_visibility_filter();

		if ( 'hide_disabled' === $visibility ) {
			$query->set(
				'meta_query',
				array(
					'relation' => 'OR',
					array(
						'key'     => self::META_ENABLED,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => self::META_ENABLED,
						'value'   => '0',
						'compare' => '!=',
					),
				)
			);
			return;
		}

		if ( 'only_disabled' === $visibility ) {
			$query->set(
				'meta_query',
				array(
					array(
						'key'     => self::META_ENABLED,
						'value'   => '0',
						'compare' => '=',
					),
				)
			);
		}
	}

	/**
	 * Render visibility filter on admin list screen.
	 *
	 * @param string $post_type Current post type.
	 */
	public static function render_admin_list_filters( $post_type ) {
		if ( self::POST_TYPE !== $post_type ) {
			return;
		}

		$current = self::get_admin_visibility_filter();
		?>
		<label for="art-lms-button-visibility" class="screen-reader-text">
			<?php esc_html_e( 'Видимость кнопок', 'art-lms' ); ?>
		</label>
		<select name="<?php echo esc_attr( self::ADMIN_VISIBILITY_QUERY_ARG ); ?>" id="art-lms-button-visibility">
			<option value="all" <?php selected( $current, 'all' ); ?>>
				<?php esc_html_e( 'Все кнопки', 'art-lms' ); ?>
			</option>
			<option value="hide_disabled" <?php selected( $current, 'hide_disabled' ); ?>>
				<?php esc_html_e( 'Скрыть выключенные', 'art-lms' ); ?>
			</option>
			<option value="only_disabled" <?php selected( $current, 'only_disabled' ); ?>>
				<?php esc_html_e( 'Только выключенные', 'art-lms' ); ?>
			</option>
		</select>
		<?php
	}

	/**
	 * Get selected visibility filter from request.
	 *
	 * @return string
	 */
	public static function get_admin_visibility_filter() {
		$visibility = isset( $_GET[ self::ADMIN_VISIBILITY_QUERY_ARG ] )
			? sanitize_key( wp_unslash( $_GET[ self::ADMIN_VISIBILITY_QUERY_ARG ] ) )
			: 'all';

		if ( ! in_array( $visibility, array( 'all', 'hide_disabled', 'only_disabled' ), true ) ) {
			return 'all';
		}

		return $visibility;
	}

	/**
	 * Join product meta when searching admin list by title and product.
	 *
	 * @param string   $join  SQL join clause.
	 * @param WP_Query $query Query object.
	 * @return string
	 */
	public static function filter_admin_list_search_join( $join, $query ) {
		if ( ! self::is_admin_list_query( $query ) || ! $query->get( 's' ) ) {
			return $join;
		}

		global $wpdb;

		$join .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->postmeta} AS art_lms_btn_product_search ON ({$wpdb->posts}.ID = art_lms_btn_product_search.post_id AND art_lms_btn_product_search.meta_key = %s)",
			self::META_PRODUCT_NAME
		);

		return $join;
	}

	/**
	 * Extend admin search to product name meta.
	 *
	 * Replaces the default posts_search clause so OR-meta is grouped correctly
	 * under post_type (avoids matching unrelated posts across the site).
	 *
	 * @param string   $search Search SQL clause.
	 * @param WP_Query $query  Query object.
	 * @return string
	 */
	public static function filter_admin_list_search_where( $search, $query ) {
		if ( ! self::is_admin_list_query( $query ) || ! $query->get( 's' ) ) {
			return $search;
		}

		global $wpdb;

		$like = '%' . $wpdb->esc_like( (string) $query->get( 's' ) ) . '%';

		return $wpdb->prepare(
			" AND (
				({$wpdb->posts}.post_title LIKE %s)
				OR (art_lms_btn_product_search.meta_value LIKE %s)
			) ",
			$like,
			$like
		);
	}

	/**
	 * Prevent duplicate rows when search joins post meta.
	 *
	 * @param string   $groupby Group by clause.
	 * @param WP_Query $query   Query object.
	 * @return string
	 */
	public static function filter_admin_list_search_groupby( $groupby, $query ) {
		if ( ! self::is_admin_list_query( $query ) || ! $query->get( 's' ) ) {
			return $groupby;
		}

		global $wpdb;

		return "{$wpdb->posts}.ID";
	}
}
