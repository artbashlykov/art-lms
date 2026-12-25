<?php
/**
 * Course builder storage: constructor flag, hidden blocks and lessons.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Course_Builder
 */
class Art_LMS_Course_Builder {

	const BLOCK_POST_TYPE  = 'art_lms_block';
	const LESSON_POST_TYPE = 'art_lms_lesson';

	const META_ENABLED     = '_art_lms_course_builder';
	const META_LINEAR      = '_art_lms_course_linear';
	const META_MATERIAL_ID = '_art_lms_material_id';
	const META_BLOCK_ID    = '_art_lms_block_id';

	const NONCE_ACTION = 'art_lms_course_builder_save';
	const NONCE_NAME   = 'art_lms_course_builder_nonce';

	/**
	 * Request cache of block and lesson outlines.
	 *
	 * @var array<string, WP_Post[]>
	 */
	private static $outline_cache = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'save_post_' . self::BLOCK_POST_TYPE, array( __CLASS__, 'keep_block_relation' ), 20, 2 );
		add_action( 'save_post_' . self::LESSON_POST_TYPE, array( __CLASS__, 'keep_lesson_relation' ), 20, 2 );
		add_action( 'edit_form_after_title', array( __CLASS__, 'render_classic_tabs' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_tab_assets' ) );
		add_action( 'admin_footer', array( __CLASS__, 'print_tabs_template' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_field' ) );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'exclude_from_sitemaps' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'exclude_from_search' ) );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_guard' ), 10, 3 );
		add_action( 'current_screen', array( __CLASS__, 'redirect_hidden_list_screens' ) );
		add_action( 'wp', array( __CLASS__, 'prepare_admin_preview' ), 1 );
		add_filter( 'template_include', array( __CLASS__, 'filter_preview_template' ) );
		add_action( 'template_redirect', array( __CLASS__, 'block_public_requests' ), 1 );
		add_action( 'wp_trash_post', array( __CLASS__, 'trash_material_course' ) );
		add_action( 'untrash_post', array( __CLASS__, 'untrash_material_course' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'delete_material_course' ) );
		add_filter( 'post_row_actions', array( __CLASS__, 'filter_material_row_actions' ), 10, 2 );
		add_action( 'admin_action_art_lms_copy_material', array( __CLASS__, 'handle_copy_material' ) );
	}

	/**
	 * Preview post for the current admin request.
	 *
	 * @var WP_Post|null
	 */
	private static $preview_post = null;

	/**
	 * Register hidden block and lesson post types.
	 */
	public static function register_post_types() {
		$capabilities = self::get_admin_capabilities();

		register_post_type(
			self::BLOCK_POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Блоки', 'art-lms' ),
					'singular_name' => __( 'Блок', 'art-lms' ),
					'edit_item'     => __( 'Редактировать блок', 'art-lms' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'query_var'           => false,
				'rewrite'             => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => false,
				'capabilities'        => $capabilities,
				'has_archive'         => false,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'editor' ),
			)
		);

		register_post_type(
			self::LESSON_POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Уроки', 'art-lms' ),
					'singular_name' => __( 'Урок', 'art-lms' ),
					'edit_item'     => __( 'Редактировать урок', 'art-lms' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_admin_bar'   => false,
				'show_in_nav_menus'   => false,
				'show_in_rest'        => true,
				'query_var'           => false,
				'rewrite'             => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => false,
				'capabilities'        => $capabilities,
				'has_archive'         => false,
				'hierarchical'        => false,
				'supports'            => array( 'title', 'editor' ),
			)
		);
	}

	/**
	 * Whether the material uses the course builder.
	 *
	 * @param int $material_id Material ID.
	 * @return bool
	 */
	public static function is_enabled( $material_id ) {
		$material_id = absint( $material_id );

		if ( ! $material_id ) {
			return false;
		}

		return '1' === (string) get_post_meta( $material_id, self::META_ENABLED, true );
	}

	/**
	 * Whether lessons open only in course order.
	 *
	 * @param int $material_id Material ID.
	 * @return bool
	 */
	public static function is_linear( $material_id ) {
		$material_id = absint( $material_id );

		if ( ! $material_id ) {
			return false;
		}

		return '1' === (string) get_post_meta( $material_id, self::META_LINEAR, true );
	}

	/**
	 * Store the linear lesson order.
	 *
	 * @param int  $material_id Material ID.
	 * @param bool $linear      Whether lessons open in order.
	 */
	public static function set_linear( $material_id, $linear ) {
		$material_id = absint( $material_id );

		if ( ! $material_id ) {
			return;
		}

		if ( $linear ) {
			update_post_meta( $material_id, self::META_LINEAR, '1' );
			return;
		}

		delete_post_meta( $material_id, self::META_LINEAR );
	}

	/**
	 * Create a hidden block inside a material.
	 *
	 * @param int    $material_id Material ID.
	 * @param string $title       Block title.
	 * @param string $status      Post status.
	 * @return int Block ID or 0.
	 */
	public static function create_block( $material_id, $title, $status = 'draft' ) {
		self::flush_outline_cache();
		$material_id = absint( $material_id );
		$material    = get_post( $material_id );

		if ( ! $material instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $material->post_type ) {
			return 0;
		}

		$title = sanitize_text_field( $title );

		if ( '' === $title ) {
			$title = __( 'Новый блок', 'art-lms' );
		}

		$block_id = wp_insert_post(
			array(
				'post_type'    => self::BLOCK_POST_TYPE,
				'post_status'  => self::sanitize_status( $status ),
				'post_title'   => $title,
				'post_parent'  => $material_id,
				'post_content' => '',
				'menu_order'   => self::next_menu_order( self::BLOCK_POST_TYPE, $material_id ),
			),
			true
		);

		if ( is_wp_error( $block_id ) || ! $block_id ) {
			return 0;
		}

		update_post_meta( (int) $block_id, self::META_MATERIAL_ID, $material_id );
		self::flush_outline_cache();

		return (int) $block_id;
	}

	/**
	 * Create a hidden lesson inside a block.
	 *
	 * @param int    $block_id Block ID.
	 * @param string $title    Lesson title.
	 * @param string $status   Post status.
	 * @return int Lesson ID or 0.
	 */
	public static function create_lesson( $block_id, $title, $status = 'draft' ) {
		self::flush_outline_cache();
		$block_id = absint( $block_id );
		$block    = get_post( $block_id );

		if ( ! $block instanceof WP_Post || self::BLOCK_POST_TYPE !== $block->post_type ) {
			return 0;
		}

		$material_id = absint( get_post_meta( $block_id, self::META_MATERIAL_ID, true ) );

		if ( ! $material_id ) {
			$material_id = absint( $block->post_parent );
		}

		$title = sanitize_text_field( $title );

		if ( '' === $title ) {
			$title = __( 'Новый урок', 'art-lms' );
		}

		$lesson_id = wp_insert_post(
			array(
				'post_type'    => self::LESSON_POST_TYPE,
				'post_status'  => self::sanitize_status( $status ),
				'post_title'   => $title,
				'post_parent'  => $block_id,
				'post_content' => '',
				'menu_order'   => self::next_menu_order( self::LESSON_POST_TYPE, $block_id ),
			),
			true
		);

		if ( is_wp_error( $lesson_id ) || ! $lesson_id ) {
			return 0;
		}

		update_post_meta( (int) $lesson_id, self::META_MATERIAL_ID, $material_id );
		update_post_meta( (int) $lesson_id, self::META_BLOCK_ID, $block_id );
		self::flush_outline_cache();

		return (int) $lesson_id;
	}

	/**
	 * Register the course mode field for the block editor.
	 */
	public static function register_rest_field() {
		register_rest_field(
			Art_LMS_Materials::POST_TYPE,
			'art_lms_course_builder',
			array(
				'get_callback'    => array( __CLASS__, 'rest_get_enabled' ),
				'update_callback' => array( __CLASS__, 'rest_update_enabled' ),
				'schema'          => array(
					'description' => __( 'Материал открывается как конструктор из блоков и уроков.', 'art-lms' ),
					'type'        => 'boolean',
					'context'     => array( 'view', 'edit' ),
				),
			)
		);
	}

	/**
	 * REST getter for the course mode.
	 *
	 * @param array<string, mixed> $post Prepared post.
	 * @return bool
	 */
	public static function rest_get_enabled( $post ) {
		$material_id = isset( $post['id'] ) ? absint( $post['id'] ) : 0;

		return self::is_enabled( $material_id );
	}

	/**
	 * REST setter for the course mode.
	 *
	 * @param mixed   $value Posted value.
	 * @param WP_Post $post  Material post.
	 * @return true|WP_Error
	 */
	public static function rest_update_enabled( $value, $post ) {
		if ( ! $post instanceof WP_Post || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Недостаточно прав.', 'art-lms' ),
				array( 'status' => 403 )
			);
		}

		self::set_enabled( (int) $post->ID, rest_sanitize_boolean( $value ) );

		return true;
	}

	/**
	 * Store the course mode.
	 *
	 * @param int  $material_id Material ID.
	 * @param bool $enabled     Whether the course mode is on.
	 */
	public static function set_enabled( $material_id, $enabled ) {
		$material_id = absint( $material_id );

		if ( ! $material_id ) {
			return;
		}

		if ( $enabled ) {
			update_post_meta( $material_id, self::META_ENABLED, '1' );
			return;
		}

		delete_post_meta( $material_id, self::META_ENABLED );
		delete_post_meta( $material_id, self::META_LINEAR );
	}

	/**
	 * Enqueue the material editor tabs.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue_tab_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || Art_LMS_Materials::POST_TYPE !== $screen->post_type ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$css_path = ART_LMS_PLUGIN_DIR . 'assets/css/admin-material-tabs.css';
		$js_path  = ART_LMS_PLUGIN_DIR . 'assets/js/admin-material-tabs.js';

		wp_enqueue_style(
			'art-lms-material-tabs',
			ART_LMS_PLUGIN_URL . 'assets/css/admin-material-tabs.css',
			array(),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : ART_LMS_VERSION
		);

		$script_deps = $screen->is_block_editor() ? array( 'wp-data', 'wp-dom-ready', 'wp-edit-post' ) : array();

		wp_enqueue_script(
			'art-lms-material-tabs',
			ART_LMS_PLUGIN_URL . 'assets/js/admin-material-tabs.js',
			$script_deps,
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : ART_LMS_VERSION,
			true
		);
	}

	/**
	 * Print the tabs for the block editor to place above the canvas.
	 */
	public static function print_tabs_template() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || Art_LMS_Materials::POST_TYPE !== $screen->post_type || ! $screen->is_block_editor() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Editor screen post ID.
		?>
		<template id="art-lms-material-tabs-template">
			<?php self::render_tabs( $post_id ); ?>
		</template>
		<?php
	}

	/**
	 * Show the tabs in the classic editor.
	 *
	 * @param WP_Post $post Material post.
	 */
	public static function render_classic_tabs( $post ) {
		if ( ! $post instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::render_tabs( (int) $post->ID );
	}

	/**
	 * Render the material editor tabs.
	 *
	 * @param int $material_id Material ID.
	 */
	private static function render_tabs( $material_id ) {
		?>
		<div class="art-lms-material-tabs" id="art-lms-material-tabs" data-tab="page" data-material-id="<?php echo esc_attr( (string) absint( $material_id ) ); ?>">
			<div class="art-lms-material-tabs__nav" role="tablist" aria-label="<?php esc_attr_e( 'Разделы материала', 'art-lms' ); ?>">
				<button type="button" class="art-lms-material-tabs__tab is-selected" role="tab" id="art-lms-tab-page" data-tab="page" aria-selected="true"><?php esc_html_e( 'Страница', 'art-lms' ); ?></button>
				<button type="button" class="art-lms-material-tabs__tab" role="tab" id="art-lms-tab-builder" data-tab="builder" aria-selected="false" tabindex="-1"><?php esc_html_e( 'Конструктор', 'art-lms' ); ?></button>
			</div>
		</div>
		<?php
	}

	/**
	 * Keep hidden course records out of core sitemaps.
	 *
	 * @param array<string, WP_Post_Type> $post_types Post types included in sitemaps.
	 * @return array<string, WP_Post_Type>
	 */
	public static function exclude_from_sitemaps( $post_types ) {
		unset( $post_types[ self::BLOCK_POST_TYPE ], $post_types[ self::LESSON_POST_TYPE ] );

		return $post_types;
	}

	/**
	 * Keep hidden course records out of site search.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function exclude_from_search( $query ) {
		if ( is_admin() || ! $query instanceof WP_Query || ! $query->is_main_query() || ! $query->is_search() ) {
			return;
		}

		$post_types = $query->get( 'post_type' );

		if ( empty( $post_types ) || 'any' === $post_types ) {
			return;
		}

		$post_types = array_diff( (array) $post_types, array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ) );

		if ( array() === $post_types ) {
			$query->set( 'post_type', 'post' );
			return;
		}

		$query->set( 'post_type', array_values( $post_types ) );
	}

	/**
	 * Block REST access to hidden course records for non-admins.
	 *
	 * @param mixed           $result  Response to replace.
	 * @param WP_REST_Server  $server  REST server instance.
	 * @param WP_REST_Request $request Request object.
	 * @return mixed
	 */
	public static function rest_guard( $result, $server, $request ) {
		if ( null !== $result ) {
			return $result;
		}

		if ( ! $request instanceof WP_REST_Request ) {
			return $result;
		}

		$route = (string) $request->get_route();

		foreach ( array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ) as $post_type ) {
			$base = '/wp/v2/' . $post_type;

			if ( 0 !== strpos( $route, $base ) ) {
				continue;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error(
					'rest_forbidden',
					__( 'Доступ ограничен.', 'art-lms' ),
					array( 'status' => 403 )
				);
			}
		}

		return $result;
	}

	/**
	 * Hide standalone list screens for blocks and lessons.
	 *
	 * @param WP_Screen $screen Current screen.
	 */
	public static function redirect_hidden_list_screens( $screen ) {
		if ( ! $screen instanceof WP_Screen ) {
			return;
		}

		$hidden_lists = array(
			'edit-' . self::BLOCK_POST_TYPE,
			'edit-' . self::LESSON_POST_TYPE,
		);

		if ( ! in_array( $screen->id, $hidden_lists, true ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=' . Art_LMS_Materials::POST_TYPE ) );
		exit;
	}

	/**
	 * Site URL of a block or lesson.
	 *
	 * @param int $post_id Block or lesson ID.
	 * @return string
	 */
	public static function get_item_url( $post_id ) {
		if ( class_exists( 'Art_LMS_Course_Frontend' ) ) {
			return Art_LMS_Course_Frontend::get_item_url( $post_id );
		}

		return '';
	}

	/**
	 * Constructor eye URL. Kept for existing callers.
	 *
	 * @param int $post_id Block or lesson ID.
	 * @return string
	 */
	public static function get_preview_url( $post_id ) {
		return self::get_item_url( $post_id );
	}

	/**
	 * Redirect an old preview URL to the block or lesson page.
	 */
	public static function prepare_admin_preview() {
		$post = self::get_preview_request_post();

		if ( ! $post instanceof WP_Post ) {
			return;
		}

		$url = self::get_item_url( (int) $post->ID );

		if ( '' !== $url ) {
			wp_safe_redirect( $url );
			exit;
		}

		self::activate_frontend_post( $post );
	}

	/**
	 * Show a block or lesson in the theme page template.
	 *
	 * @param WP_Post $post Block or lesson.
	 */
	public static function activate_frontend_post( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		self::$preview_post = $post;
		self::prime_preview_query( $post );
	}

	/**
	 * Use the theme page template for an admin course preview.
	 *
	 * @param string $template Current template path.
	 * @return string
	 */
	public static function filter_preview_template( $template ) {
		if ( ! self::$preview_post instanceof WP_Post ) {
			return $template;
		}

		$page_template = get_page_template();

		if ( $page_template ) {
			return $page_template;
		}

		$single_template = get_single_template();

		return $single_template ? $single_template : $template;
	}

	/**
	 * Read and authorize an admin preview request.
	 *
	 * @return WP_Post|null
	 */
	private static function get_preview_request_post() {
		if ( empty( $_GET['art_lms_course_preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is checked below.
			return null;
		}

		$post_id = absint( $_GET['art_lms_course_preview'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is checked below.
		$nonce   = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Compared with wp_verify_nonce().
		$post    = $post_id ? get_post( $post_id ) : null;

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ), true ) ) {
			return null;
		}

		if ( ! Art_LMS_Security::can_manage() || ! wp_verify_nonce( $nonce, 'art_lms_course_preview_' . $post_id ) ) {
			wp_die( esc_html__( 'Недостаточно прав для просмотра.', 'art-lms' ), '', array( 'response' => 403 ) );
		}

		return $post;
	}

	/**
	 * Make the main query show one block or lesson.
	 *
	 * @param WP_Post $post Block or lesson.
	 */
	private static function prime_preview_query( $post ) {
		global $wp_query;

		$wp_query->posts              = array( $post );
		$wp_query->post               = $post;
		$wp_query->queried_object     = $post;
		$wp_query->queried_object_id  = (int) $post->ID;
		$wp_query->found_posts        = 1;
		$wp_query->post_count         = 1;
		$wp_query->current_post       = -1;
		$wp_query->is_404             = false;
		$wp_query->is_home            = false;
		$wp_query->is_front_page      = false;
		$wp_query->is_archive         = false;
		$wp_query->is_singular        = true;
		$wp_query->is_single          = true;
		$wp_query->is_page            = true;
		$GLOBALS['post']              = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Preview needs the current course item.

		status_header( 200 );
		nocache_headers();
	}

	/**
	 * Hidden course records have no public CPT page.
	 *
	 * Course pages use dedicated block and lesson URLs.
	 */
	public static function block_public_requests() {
		if ( is_admin() ) {
			return;
		}

		if ( self::$preview_post instanceof WP_Post ) {
			return;
		}

		if ( is_singular( array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ) ) || is_post_type_archive( array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ) ) ) {
			global $wp_query;

			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}

	/**
	 * Course structure for the material editor.
	 *
	 * @param int $material_id Material ID.
	 * @return array<string, mixed>
	 */
	public static function get_structure( $material_id ) {
		$material_id = absint( $material_id );
		$blocks      = array();

		foreach ( self::get_outline_blocks( $material_id ) as $block ) {
			$lessons = array();

			foreach ( self::get_outline_lessons( (int) $block->ID ) as $lesson ) {
				$lessons[] = self::prepare_item( $lesson );
			}

			$item            = self::prepare_item( $block );
			$item['lessons'] = $lessons;
			$blocks[]        = $item;
		}

		return array(
			'material_id' => $material_id,
			'enabled'     => self::is_enabled( $material_id ),
			'linear'      => self::is_linear( $material_id ),
			'blocks'      => $blocks,
		);
	}

	/**
	 * Blocks of a material in course order.
	 *
	 * @param int $material_id Material ID.
	 * @return WP_Post[]
	 */
	public static function get_blocks( $material_id ) {
		$material_id = absint( $material_id );

		if ( ! $material_id ) {
			return array();
		}

		return self::get_ordered_posts( self::BLOCK_POST_TYPE, $material_id );
	}

	/**
	 * Lessons of a block in course order.
	 *
	 * @param int $block_id Block ID.
	 * @return WP_Post[]
	 */
	public static function get_lessons( $block_id ) {
		$block_id = absint( $block_id );

		if ( ! $block_id ) {
			return array();
		}

		return self::get_ordered_posts( self::LESSON_POST_TYPE, $block_id );
	}

	/**
	 * Block outline without lesson text.
	 *
	 * @param int $material_id Material ID.
	 * @return WP_Post[]
	 */
	public static function get_outline_blocks( $material_id ) {
		return self::get_outline_posts( self::BLOCK_POST_TYPE, $material_id );
	}

	/**
	 * Lesson outline without lesson text.
	 *
	 * @param int $block_id Block ID.
	 * @return WP_Post[]
	 */
	public static function get_outline_lessons( $block_id ) {
		return self::get_outline_posts( self::LESSON_POST_TYPE, $block_id );
	}

	/**
	 * Drop the request outline cache after a structure change.
	 */
	public static function flush_outline_cache() {
		self::$outline_cache = array();
	}

	/**
	 * Material ID that owns a block or lesson.
	 *
	 * @param int $post_id Block or lesson ID.
	 * @return int
	 */
	public static function get_item_material_id( $post_id ) {
		$post = get_post( absint( $post_id ) );

		if ( ! $post instanceof WP_Post ) {
			return 0;
		}

		if ( self::BLOCK_POST_TYPE === $post->post_type ) {
			$material_id = absint( get_post_meta( $post->ID, self::META_MATERIAL_ID, true ) );

			return $material_id ? $material_id : absint( $post->post_parent );
		}

		if ( self::LESSON_POST_TYPE === $post->post_type ) {
			$material_id = absint( get_post_meta( $post->ID, self::META_MATERIAL_ID, true ) );

			if ( $material_id ) {
				return $material_id;
			}

			$block_id = absint( get_post_meta( $post->ID, self::META_BLOCK_ID, true ) );

			if ( ! $block_id ) {
				$block_id = absint( $post->post_parent );
			}

			return $block_id ? self::get_item_material_id( $block_id ) : 0;
		}

		return 0;
	}

	/**
	 * Move a block or lesson up or down among its siblings.
	 *
	 * @param int    $post_id   Block or lesson ID.
	 * @param string $direction up|down.
	 * @return bool
	 */
	public static function move_item( $post_id, $direction ) {
		self::flush_outline_cache();
		$post = get_post( absint( $post_id ) );

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ), true ) ) {
			return false;
		}

		$siblings = self::LESSON_POST_TYPE === $post->post_type
			? self::get_lessons( (int) $post->post_parent )
			: self::get_blocks( self::get_item_material_id( (int) $post->ID ) );

		$index = null;

		foreach ( $siblings as $position => $sibling ) {
			if ( (int) $sibling->ID === (int) $post->ID ) {
				$index = $position;
				break;
			}
		}

		if ( null === $index ) {
			return false;
		}

		$target = 'up' === $direction ? $index - 1 : $index + 1;

		if ( ! isset( $siblings[ $target ] ) ) {
			return false;
		}

		$swap              = $siblings[ $target ];
		$siblings[ $target ] = $siblings[ $index ];
		$siblings[ $index ]  = $swap;

		foreach ( $siblings as $order => $sibling ) {
			wp_update_post(
				array(
					'ID'         => (int) $sibling->ID,
					'menu_order' => (int) $order,
				)
			);
		}

		return true;
	}

	/**
	 * Move a lesson into another block of the same material.
	 *
	 * @param int      $lesson_id       Lesson ID.
	 * @param int      $target_block_id Target block ID.
	 * @param int|null $index           Position in the target block. Null appends.
	 * @return bool
	 */
	public static function move_lesson_to_block( $lesson_id, $target_block_id, $index = null ) {
		self::flush_outline_cache();
		$lesson_id       = absint( $lesson_id );
		$target_block_id = absint( $target_block_id );
		$lesson          = get_post( $lesson_id );
		$target_block    = get_post( $target_block_id );

		if ( ! $lesson instanceof WP_Post || self::LESSON_POST_TYPE !== $lesson->post_type ) {
			return false;
		}

		if ( ! $target_block instanceof WP_Post || self::BLOCK_POST_TYPE !== $target_block->post_type ) {
			return false;
		}

		$source_block_id = absint( get_post_meta( $lesson_id, self::META_BLOCK_ID, true ) );

		if ( ! $source_block_id ) {
			$source_block_id = absint( $lesson->post_parent );
		}

		$source_block = get_post( $source_block_id );

		if ( ! $source_block instanceof WP_Post || self::BLOCK_POST_TYPE !== $source_block->post_type ) {
			return false;
		}

		$source_material_id = self::get_item_material_id( $source_block_id );
		$target_material_id = self::get_item_material_id( $target_block_id );

		if ( ! $source_material_id || $source_material_id !== $target_material_id ) {
			return false;
		}

		$source_lessons = self::get_lessons( $source_block_id );
		$moved          = null;
		$remaining      = array();

		foreach ( $source_lessons as $source_lesson ) {
			if ( (int) $source_lesson->ID === $lesson_id ) {
				$moved = $source_lesson;
				continue;
			}

			$remaining[] = $source_lesson;
		}

		if ( ! $moved instanceof WP_Post ) {
			return false;
		}

		if ( $source_block_id === $target_block_id ) {
			if ( null === $index ) {
				$index = count( $remaining );
			}

			$index = max( 0, min( (int) $index, count( $remaining ) ) );
			array_splice( $remaining, $index, 0, array( $moved ) );

			$unchanged = true;

			foreach ( $source_lessons as $position => $source_lesson ) {
				if ( ! isset( $remaining[ $position ] ) || (int) $source_lesson->ID !== (int) $remaining[ $position ]->ID ) {
					$unchanged = false;
					break;
				}
			}

			if ( $unchanged ) {
				return true;
			}

			self::renumber_posts( $remaining );

			return true;
		}

		$target_lessons = self::get_lessons( $target_block_id );

		if ( null === $index ) {
			$index = count( $target_lessons );
		}

		$index = max( 0, min( (int) $index, count( $target_lessons ) ) );
		array_splice( $target_lessons, $index, 0, array( $moved ) );

		update_post_meta( $lesson_id, self::META_BLOCK_ID, $target_block_id );
		update_post_meta( $lesson_id, self::META_MATERIAL_ID, $target_material_id );

		$updated = wp_update_post(
			array(
				'ID'          => $lesson_id,
				'post_parent' => $target_block_id,
			),
			true
		);

		if ( is_wp_error( $updated ) || ! $updated ) {
			return false;
		}

		self::renumber_posts( $remaining );
		self::renumber_posts( $target_lessons );

		return true;
	}

	/**
	 * Rename a block or lesson.
	 *
	 * @param int    $post_id Block or lesson ID.
	 * @param string $title   New title.
	 * @return bool
	 */
	public static function update_item_title( $post_id, $title ) {
		self::flush_outline_cache();
		$post  = get_post( absint( $post_id ) );
		$title = sanitize_text_field( $title );

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ), true ) ) {
			return false;
		}

		if ( '' === $title ) {
			return false;
		}

		$result = wp_update_post(
			array(
				'ID'         => (int) $post->ID,
				'post_title' => $title,
			),
			true
		);

		return ! is_wp_error( $result ) && (int) $result > 0;
	}

	/**
	 * Permanently delete a block with its lessons, or a single lesson.
	 *
	 * @param int $post_id Block or lesson ID.
	 * @return bool
	 */
	public static function delete_item( $post_id ) {
		self::flush_outline_cache();
		$post = get_post( absint( $post_id ) );

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ), true ) ) {
			return false;
		}

		if ( self::BLOCK_POST_TYPE === $post->post_type ) {
			foreach ( self::get_lessons( (int) $post->ID ) as $lesson ) {
				wp_delete_post( (int) $lesson->ID, true );
			}
		}

		$deleted = wp_delete_post( (int) $post->ID, true );

		return $deleted instanceof WP_Post;
	}

	/**
	 * Set draft or publish status for a block or lesson.
	 *
	 * @param int    $post_id Block or lesson ID.
	 * @param string $status  draft|publish.
	 * @return bool
	 */
	public static function set_item_status( $post_id, $status ) {
		self::flush_outline_cache();
		$post   = get_post( absint( $post_id ) );
		$status = self::sanitize_status( $status );

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( self::BLOCK_POST_TYPE, self::LESSON_POST_TYPE ), true ) ) {
			return false;
		}

		$result = wp_update_post(
			array(
				'ID'          => (int) $post->ID,
				'post_status' => $status,
			),
			true
		);

		self::flush_outline_cache();

		return ! is_wp_error( $result ) && (int) $result > 0;
	}

	/**
	 * Keep a block attached to its material after editor saves.
	 *
	 * @param int     $post_id Block ID.
	 * @param WP_Post $post    Block post.
	 */
	public static function keep_block_relation( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || self::BLOCK_POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		$material_id = self::get_item_material_id( $post_id );

		if ( ! $material_id ) {
			return;
		}

		update_post_meta( $post_id, self::META_MATERIAL_ID, $material_id );

		if ( (int) $post->post_parent !== $material_id ) {
			remove_action( 'save_post_' . self::BLOCK_POST_TYPE, array( __CLASS__, 'keep_block_relation' ), 20 );
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_parent' => $material_id,
				)
			);
			add_action( 'save_post_' . self::BLOCK_POST_TYPE, array( __CLASS__, 'keep_block_relation' ), 20, 2 );
		}
	}

	/**
	 * Keep a lesson attached to its block after editor saves.
	 *
	 * @param int     $post_id Lesson ID.
	 * @param WP_Post $post    Lesson post.
	 */
	public static function keep_lesson_relation( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || self::LESSON_POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}

		$block_id = absint( get_post_meta( $post_id, self::META_BLOCK_ID, true ) );

		if ( ! $block_id ) {
			$block_id = absint( $post->post_parent );
		}

		$material_id = self::get_item_material_id( $post_id );

		if ( $block_id ) {
			update_post_meta( $post_id, self::META_BLOCK_ID, $block_id );
		}

		if ( $material_id ) {
			update_post_meta( $post_id, self::META_MATERIAL_ID, $material_id );
		}

		if ( $block_id && (int) $post->post_parent !== $block_id ) {
			remove_action( 'save_post_' . self::LESSON_POST_TYPE, array( __CLASS__, 'keep_lesson_relation' ), 20 );
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_parent' => $block_id,
				)
			);
			add_action( 'save_post_' . self::LESSON_POST_TYPE, array( __CLASS__, 'keep_lesson_relation' ), 20, 2 );
		}
	}

	/**
	 * Prepare one builder row.
	 *
	 * @param WP_Post $post Block or lesson.
	 * @return array<string, mixed>
	 */
	private static function prepare_item( $post ) {
		$title = get_the_title( $post );

		if ( '' === $title ) {
			$title = self::LESSON_POST_TYPE === $post->post_type
				? __( 'Без названия', 'art-lms' )
				: __( 'Блок без названия', 'art-lms' );
		}

		$item = array(
			'id'       => (int) $post->ID,
			'title'    => $title,
			'status'   => (string) $post->post_status,
			'edit_url' => (string) get_edit_post_link( $post->ID, 'raw' ),
			'view_url' => self::get_preview_url( (int) $post->ID ),
		);

		return $item;
	}

	/**
	 * Ordered outline rows for one parent.
	 *
	 * @param string $post_type Post type.
	 * @param int    $parent_id Parent ID.
	 * @return WP_Post[]
	 */
	private static function get_outline_posts( $post_type, $parent_id ) {
		global $wpdb;

		$parent_id = absint( $parent_id );
		$cache_key = $post_type . ':' . $parent_id;

		if ( isset( self::$outline_cache[ $cache_key ] ) ) {
			return self::$outline_cache[ $cache_key ];
		}

		if ( ! $parent_id ) {
			return array();
		}

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Outline query loads only ID, title, status and order; request cache is in $outline_cache.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_status, post_type, post_parent, menu_order
				FROM {$wpdb->posts}
				WHERE post_type = %s
					AND post_parent = %d
					AND post_status IN ('draft', 'publish')
				ORDER BY menu_order ASC, ID ASC",
				$post_type,
				$parent_id
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$posts = array();

		foreach ( (array) $rows as $row ) {
			$posts[] = new WP_Post( $row );
		}

		self::$outline_cache[ $cache_key ] = $posts;

		return $posts;
	}

	/**
	 * Ordered child posts of one type.
	 *
	 * @param string $post_type Post type.
	 * @param int    $parent_id Parent ID.
	 * @return WP_Post[]
	 */
	private static function get_ordered_posts( $post_type, $parent_id ) {
		$posts = get_posts(
			array(
				'post_type'              => $post_type,
				'post_parent'            => absint( $parent_id ),
				'post_status'            => array( 'draft', 'publish' ),
				'posts_per_page'         => -1,
				'orderby'                => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		return is_array( $posts ) ? $posts : array();
	}

	/**
	 * Save a new order for a list of posts.
	 *
	 * @param WP_Post[] $posts Posts in the desired order.
	 */
	private static function renumber_posts( $posts ) {
		foreach ( $posts as $order => $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}

			wp_update_post(
				array(
					'ID'         => (int) $post->ID,
					'menu_order' => (int) $order,
				)
			);
		}
	}

	/**
	 * Next menu order among siblings.
	 *
	 * @param string $post_type Post type.
	 * @param int    $parent_id Parent ID.
	 * @return int
	 */
	private static function next_menu_order( $post_type, $parent_id ) {
		$posts = self::get_ordered_posts( $post_type, $parent_id );

		if ( ! $posts ) {
			return 0;
		}

		$last = $posts[ count( $posts ) - 1 ];

		return (int) $last->menu_order + 1;
	}

	/**
	 * Capabilities for hidden course records.
	 *
	 * @return array<string, string>
	 */
	private static function get_admin_capabilities() {
		return array(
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
		);
	}

	/**
	 * Allow only draft or publish for stored course records.
	 *
	 * @param string $status Requested status.
	 * @return string
	 */
	private static function sanitize_status( $status ) {
		$status = sanitize_key( $status );

		return in_array( $status, array( 'draft', 'publish' ), true ) ? $status : 'draft';
	}

	/**
	 * Whether a nested course update is already running.
	 *
	 * @var bool
	 */
	private static $syncing_material_course = false;

	/**
	 * Move material blocks and lessons to trash with the material.
	 *
	 * @param int $post_id Material ID.
	 */
	public static function trash_material_course( $post_id ) {
		if ( self::$syncing_material_course || Art_LMS_Materials::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		self::$syncing_material_course = true;

		foreach ( self::get_material_course_posts( $post_id, array( 'draft', 'publish' ) ) as $course_post ) {
			wp_trash_post( (int) $course_post->ID );
		}

		self::$syncing_material_course = false;
	}

	/**
	 * Restore material blocks and lessons from trash with the material.
	 *
	 * @param int $post_id Material ID.
	 */
	public static function untrash_material_course( $post_id ) {
		if ( self::$syncing_material_course || Art_LMS_Materials::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		self::$syncing_material_course = true;

		foreach ( self::get_material_course_posts( $post_id, array( 'trash' ) ) as $course_post ) {
			wp_untrash_post( (int) $course_post->ID );
		}

		self::$syncing_material_course = false;
	}

	/**
	 * Permanently delete material blocks and lessons.
	 *
	 * @param int $post_id Material ID.
	 */
	public static function delete_material_course( $post_id ) {
		if ( self::$syncing_material_course || Art_LMS_Materials::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		self::$syncing_material_course = true;

		foreach ( self::get_material_course_posts( $post_id, array( 'draft', 'publish', 'trash' ) ) as $course_post ) {
			wp_delete_post( (int) $course_post->ID, true );
		}

		self::$syncing_material_course = false;
	}

	/**
	 * Add a copy action to the materials list.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    Current post.
	 * @return array<string, string>
	 */
	public static function filter_material_row_actions( $actions, $post ) {
		if ( ! $post instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $post->post_type || ! Art_LMS_Security::can_manage() || 'trash' === $post->post_status ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'art_lms_copy_material',
					'post'   => (int) $post->ID,
				),
				admin_url( 'admin.php' )
			),
			'art_lms_copy_material_' . (int) $post->ID
		);

		$actions['art_lms_copy'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Копировать', 'art-lms' ) . '</a>';

		return $actions;
	}

	/**
	 * Copy a material together with its blocks and lessons.
	 */
	public static function handle_copy_material() {
		if ( ! Art_LMS_Security::can_manage() ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'art-lms' ) );
		}

		$material_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is checked below.
		check_admin_referer( 'art_lms_copy_material_' . $material_id );

		$copy_id = self::duplicate_material( $material_id );

		if ( ! $copy_id ) {
			wp_die( esc_html__( 'Не удалось скопировать материал.', 'art-lms' ) );
		}

		wp_safe_redirect( admin_url( 'post.php?post=' . $copy_id . '&action=edit' ) );
		exit;
	}

	/**
	 * Create a separate copy of a material, its blocks and its lessons.
	 *
	 * @param int $material_id Source material ID.
	 * @return int New material ID or 0.
	 */
	public static function duplicate_material( $material_id ) {
		$material_id = absint( $material_id );
		$material    = get_post( $material_id );

		if ( ! $material instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $material->post_type || 'trash' === $material->post_status ) {
			return 0;
		}

		$copy_id = wp_insert_post(
			array(
				'post_type'    => Art_LMS_Materials::POST_TYPE,
				'post_status'  => 'draft',
				'post_title'   => sprintf(
					/* translators: %s: material title */
					__( '%s (копия)', 'art-lms' ),
					$material->post_title
				),
				'post_content' => $material->post_content,
				'post_excerpt' => $material->post_excerpt,
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $copy_id ) || ! $copy_id ) {
			return 0;
		}

		$copy_id = (int) $copy_id;
		self::copy_post_meta( $material_id, $copy_id );

		$thumbnail_id = get_post_thumbnail_id( $material_id );
		if ( $thumbnail_id ) {
			set_post_thumbnail( $copy_id, $thumbnail_id );
		}

		foreach ( self::get_blocks( $material_id ) as $block ) {
			$new_block_id = self::duplicate_course_post( $block, $copy_id, $copy_id );

			if ( ! $new_block_id ) {
				continue;
			}

			foreach ( self::get_lessons( (int) $block->ID ) as $lesson ) {
				self::duplicate_course_post( $lesson, $new_block_id, $copy_id, $new_block_id );
			}
		}

		if ( class_exists( 'Art_LMS_Protected_Media' ) ) {
			Art_LMS_Protected_Media::sync_material_tree( $copy_id );
		}

		return $copy_id;
	}

	/**
	 * Blocks and lessons that belong to a material.
	 *
	 * @param int      $material_id Material ID.
	 * @param string[] $statuses    Post statuses.
	 * @return WP_Post[]
	 */
	private static function get_material_course_posts( $material_id, $statuses ) {
		$material_id = absint( $material_id );
		$posts       = array();

		$blocks = get_posts(
			array(
				'post_type'              => self::BLOCK_POST_TYPE,
				'post_parent'            => $material_id,
				'post_status'            => $statuses,
				'posts_per_page'         => -1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		foreach ( $blocks as $block ) {
			$posts[] = $block;

			$lessons = get_posts(
				array(
					'post_type'              => self::LESSON_POST_TYPE,
					'post_parent'            => (int) $block->ID,
					'post_status'            => $statuses,
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $lessons as $lesson ) {
				$posts[] = $lesson;
			}
		}

		return $posts;
	}

	/**
	 * Copy one block or lesson into a material copy.
	 *
	 * @param WP_Post $post         Source block or lesson.
	 * @param int     $parent_id    New parent ID.
	 * @param int     $material_id  New material ID.
	 * @param int     $block_id     New block ID for a lesson.
	 * @return int New post ID or 0.
	 */
	private static function duplicate_course_post( $post, $parent_id, $material_id, $block_id = 0 ) {
		if ( ! $post instanceof WP_Post ) {
			return 0;
		}

		$new_id = wp_insert_post(
			array(
				'post_type'    => $post->post_type,
				'post_status'  => $post->post_status,
				'post_title'   => $post->post_title,
				'post_content' => $post->post_content,
				'post_excerpt' => $post->post_excerpt,
				'post_parent'  => absint( $parent_id ),
				'menu_order'   => (int) $post->menu_order,
				'post_author'  => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $new_id ) || ! $new_id ) {
			return 0;
		}

		$new_id = (int) $new_id;
		self::copy_post_meta( (int) $post->ID, $new_id );
		update_post_meta( $new_id, self::META_MATERIAL_ID, absint( $material_id ) );

		if ( self::LESSON_POST_TYPE === $post->post_type ) {
			update_post_meta( $new_id, self::META_BLOCK_ID, absint( $block_id ) );
		}

		return $new_id;
	}

	/**
	 * Copy post meta except editor locks and derived attachment lists.
	 *
	 * @param int $from_id Source post ID.
	 * @param int $to_id   Target post ID.
	 */
	private static function copy_post_meta( $from_id, $to_id ) {
		$skip = array( '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_status', '_wp_trash_meta_time' );

		if ( class_exists( 'Art_LMS_Protected_Media' ) ) {
			$skip[] = Art_LMS_Protected_Media::MATERIAL_ATTACHMENT_META;
		}

		$meta = get_post_meta( $from_id );

		foreach ( $meta as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}

			delete_post_meta( $to_id, $key );

			foreach ( (array) $values as $value ) {
				add_post_meta( $to_id, $key, maybe_unserialize( $value ) );
			}
		}
	}
}
