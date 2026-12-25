<?php
/**
 * Admin course builder: structure screen, REST and item editor links.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Admin_Course_Builder
 */
class Art_LMS_Admin_Course_Builder {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_footer', array( __CLASS__, 'print_builder_template' ) );
		add_action( 'admin_footer', array( __CLASS__, 'print_item_context_template' ) );
		add_action( 'edit_form_after_editor', array( __CLASS__, 'render_classic_builder' ) );
		add_action( 'edit_form_after_title', array( __CLASS__, 'render_item_context' ) );
		add_filter( 'allowed_block_types_all', array( __CLASS__, 'filter_item_allowed_blocks' ), 20, 2 );
	}

	/**
	 * Register admin REST routes for the course structure.
	 */
	public static function register_rest_routes() {
		register_rest_route(
			'art-lms/v1',
			'/admin/materials/(?P<id>\d+)/course',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_get_structure' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_material' ),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/materials/(?P<id>\d+)/course/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save_settings' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_material' ),
				'args'                => array(
					'linear' => array(
						'required'          => true,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/materials/(?P<id>\d+)/course/blocks',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_create_block' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_material' ),
				'args'                => array(
					'title' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/course/blocks/(?P<id>\d+)/lessons',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_create_lesson' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_item' ),
				'args'                => array(
					'title' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/course/lessons/(?P<id>\d+)/block',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_move_lesson_to_block' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_item' ),
				'args'                => array(
					'block_id' => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'index'    => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/course/items/(?P<id>\d+)/move',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_move_item' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_item' ),
				'args'                => array(
					'direction' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/course/items/(?P<id>\d+)/status',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_set_item_status' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_item' ),
				'args'                => array(
					'status' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/course/items/(?P<id>\d+)/title',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_update_item_title' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_item' ),
				'args'                => array(
					'title' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			'art-lms/v1',
			'/admin/course/items/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'rest_delete_item' ),
				'permission_callback' => array( __CLASS__, 'rest_can_manage_item' ),
			)
		);
	}

	/**
	 * Permission: manage the material named in the route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function rest_can_manage_material( $request ) {
		if ( ! Art_LMS_Security::can_manage() ) {
			return false;
		}

		$material_id = absint( $request['id'] );
		$material    = get_post( $material_id );

		return $material instanceof WP_Post && Art_LMS_Materials::POST_TYPE === $material->post_type;
	}

	/**
	 * Permission: manage a block or lesson.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function rest_can_manage_item( $request ) {
		if ( ! Art_LMS_Security::can_manage() ) {
			return false;
		}

		$post = get_post( absint( $request['id'] ) );

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		return in_array( $post->post_type, array( Art_LMS_Course_Builder::BLOCK_POST_TYPE, Art_LMS_Course_Builder::LESSON_POST_TYPE ), true );
	}

	/**
	 * Return the course structure.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_get_structure( $request ) {
		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( absint( $request['id'] ) ) );
	}

	/**
	 * Save course settings for a material.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_save_settings( $request ) {
		$material_id = absint( $request['id'] );
		$linear      = rest_sanitize_boolean( $request->get_param( 'linear' ) );

		Art_LMS_Course_Builder::set_linear( $material_id, $linear );

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( $material_id ) );
	}

	/**
	 * Create a block and return the updated structure.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create_block( $request ) {
		$material_id = absint( $request['id'] );
		$title       = (string) $request->get_param( 'title' );
		$block_id    = Art_LMS_Course_Builder::create_block( $material_id, $title, 'draft' );

		if ( ! $block_id ) {
			return new WP_Error(
				'art_lms_course_block_failed',
				__( 'Не удалось добавить блок.', 'art-lms' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( $material_id ) );
	}

	/**
	 * Create a lesson and return the updated structure.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create_lesson( $request ) {
		$block_id = absint( $request['id'] );
		$block    = get_post( $block_id );

		if ( ! $block instanceof WP_Post || Art_LMS_Course_Builder::BLOCK_POST_TYPE !== $block->post_type ) {
			return new WP_Error(
				'art_lms_course_block_missing',
				__( 'Блок не найден.', 'art-lms' ),
				array( 'status' => 404 )
			);
		}

		$title     = (string) $request->get_param( 'title' );
		$lesson_id = Art_LMS_Course_Builder::create_lesson( $block_id, $title, 'draft' );

		if ( ! $lesson_id ) {
			return new WP_Error(
				'art_lms_course_lesson_failed',
				__( 'Не удалось добавить урок.', 'art-lms' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( Art_LMS_Course_Builder::get_item_material_id( $block_id ) ) );
	}

	/**
	 * Move a block or lesson.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_move_item( $request ) {
		$post_id   = absint( $request['id'] );
		$direction = (string) $request->get_param( 'direction' );

		if ( ! in_array( $direction, array( 'up', 'down' ), true ) ) {
			return new WP_Error(
				'art_lms_course_move_invalid',
				__( 'Нельзя сдвинуть эту запись.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( ! Art_LMS_Course_Builder::move_item( $post_id, $direction ) ) {
			return new WP_Error(
				'art_lms_course_move_failed',
				__( 'Не удалось изменить порядок.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( Art_LMS_Course_Builder::get_item_material_id( $post_id ) ) );
	}

	/**
	 * Move a lesson into another block.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_move_lesson_to_block( $request ) {
		$lesson_id = absint( $request['id'] );
		$block_id  = absint( $request->get_param( 'block_id' ) );
		$index     = $request->has_param( 'index' ) ? absint( $request->get_param( 'index' ) ) : null;
		$lesson    = get_post( $lesson_id );

		if ( ! $lesson instanceof WP_Post || Art_LMS_Course_Builder::LESSON_POST_TYPE !== $lesson->post_type ) {
			return new WP_Error(
				'art_lms_course_move_lesson_invalid',
				__( 'Перенести можно только урок.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( ! Art_LMS_Course_Builder::move_lesson_to_block( $lesson_id, $block_id, $index ) ) {
			return new WP_Error(
				'art_lms_course_move_lesson_failed',
				__( 'Не удалось перенести урок в другой блок.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( Art_LMS_Course_Builder::get_item_material_id( $lesson_id ) ) );
	}

	/**
	 * Publish a block or lesson or return it to draft.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_set_item_status( $request ) {
		$post_id = absint( $request['id'] );
		$status  = (string) $request->get_param( 'status' );

		if ( ! in_array( $status, array( 'draft', 'publish' ), true ) ) {
			return new WP_Error(
				'art_lms_course_status_invalid',
				__( 'Можно сохранить черновик или опубликовать.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( ! Art_LMS_Course_Builder::set_item_status( $post_id, $status ) ) {
			return new WP_Error(
				'art_lms_course_status_failed',
				__( 'Не удалось изменить статус.', 'art-lms' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( Art_LMS_Course_Builder::get_item_material_id( $post_id ) ) );
	}

	/**
	 * Rename a block or lesson.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_update_item_title( $request ) {
		$post_id = absint( $request['id'] );
		$title   = (string) $request->get_param( 'title' );

		if ( '' === $title ) {
			return new WP_Error(
				'art_lms_course_title_empty',
				__( 'Название не может быть пустым.', 'art-lms' ),
				array( 'status' => 400 )
			);
		}

		if ( ! Art_LMS_Course_Builder::update_item_title( $post_id, $title ) ) {
			return new WP_Error(
				'art_lms_course_title_failed',
				__( 'Не удалось сохранить название.', 'art-lms' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( Art_LMS_Course_Builder::get_item_material_id( $post_id ) ) );
	}

	/**
	 * Delete a block with its lessons, or a lesson.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_delete_item( $request ) {
		$post_id     = absint( $request['id'] );
		$material_id = Art_LMS_Course_Builder::get_item_material_id( $post_id );

		if ( ! Art_LMS_Course_Builder::delete_item( $post_id ) ) {
			return new WP_Error(
				'art_lms_course_delete_failed',
				__( 'Не удалось удалить запись.', 'art-lms' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( Art_LMS_Course_Builder::get_structure( $material_id ) );
	}

	/**
	 * Enqueue builder assets on material, block and lesson editors.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function enqueue_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! Art_LMS_Security::can_manage() ) {
			return;
		}

		$is_material = Art_LMS_Materials::POST_TYPE === $screen->post_type;
		$is_item     = in_array( $screen->post_type, array( Art_LMS_Course_Builder::BLOCK_POST_TYPE, Art_LMS_Course_Builder::LESSON_POST_TYPE ), true );

		if ( ! $is_material && ! $is_item ) {
			return;
		}

		$css_path = ART_LMS_PLUGIN_DIR . 'assets/css/admin-course-builder.css';
		$js_path  = ART_LMS_PLUGIN_DIR . 'assets/js/admin-course-builder.js';

		wp_enqueue_style( 'dashicons' );

		wp_enqueue_style(
			'art-lms-course-builder',
			ART_LMS_PLUGIN_URL . 'assets/css/admin-course-builder.css',
			array( 'dashicons' ),
			file_exists( $css_path ) ? (string) filemtime( $css_path ) : ART_LMS_VERSION
		);

		$script_deps = $screen->is_block_editor() ? array( 'wp-dom-ready', 'wp-data' ) : array();

		wp_enqueue_script(
			'art-lms-course-builder',
			ART_LMS_PLUGIN_URL . 'assets/js/admin-course-builder.js',
			$script_deps,
			file_exists( $js_path ) ? (string) filemtime( $js_path ) : ART_LMS_VERSION,
			true
		);

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Editor screen post ID.

		wp_localize_script(
			'art-lms-course-builder',
			'artLmsCourseBuilder',
			array(
				'screen'     => $is_item ? 'item' : 'material',
				'materialId' => $is_material ? $post_id : 0,
				'linear'     => $is_material && $post_id ? Art_LMS_Course_Builder::is_linear( $post_id ) : false,
				'restUrl'    => esc_url_raw( rest_url( 'art-lms/v1/' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'i18n'       => array(
					'settingsSaved'  => __( 'Сохранено', 'art-lms' ),
					'settingsSaveFailed' => __( 'Не удалось сохранить настройку', 'art-lms' ),
					'modeFree'       => __( 'Свободное прохождение', 'art-lms' ),
					'modeLinear'     => __( 'Линейное прохождение', 'art-lms' ),
					'modeHintFree'   => __( 'Ученик открывает любой опубликованный урок.', 'art-lms' ),
					'modeHintLinear' => __( 'Следующий урок открывается после просмотра предыдущего. Уже открытый урок остается доступным.', 'art-lms' ),
					'modeHint'       => __( 'Подсказка', 'art-lms' ),
					'needSave'       => __( 'Сначала сохраните материал, затем добавьте блоки.', 'art-lms' ),
					'empty'          => __( 'Пока нет блоков. Добавьте первый блок, затем уроки внутри него.', 'art-lms' ),
					'addBlock'       => __( 'Добавить блок', 'art-lms' ),
					'addLesson'      => __( 'Добавить урок', 'art-lms' ),
					'blockTitle'     => __( 'Название блока', 'art-lms' ),
					'lessonTitle'    => __( 'Название урока', 'art-lms' ),
					'cancel'         => __( 'Отмена', 'art-lms' ),
					'up'             => __( 'Выше', 'art-lms' ),
					'down'           => __( 'Ниже', 'art-lms' ),
					'publish'        => __( 'Опубликовать', 'art-lms' ),
					'draft'          => __( 'В черновик', 'art-lms' ),
					'draftStatus'    => __( 'Черновик', 'art-lms' ),
					'noLessons'      => __( 'Пока нет уроков', 'art-lms' ),
					'lessonOne'      => __( 'урок', 'art-lms' ),
					'lessonFew'      => __( 'урока', 'art-lms' ),
					'lessonMany'     => __( 'уроков', 'art-lms' ),
					'loadError'      => __( 'Не удалось загрузить конструктор.', 'art-lms' ),
					'saveError'      => __( 'Не удалось сохранить изменение.', 'art-lms' ),
					'toggleBlock'    => __( 'Свернуть или раскрыть блок', 'art-lms' ),
					'openItem'       => __( 'Открыть редактор в новой вкладке', 'art-lms' ),
					'viewItem'       => __( 'Просмотреть в новой вкладке', 'art-lms' ),
					'renameItem'     => __( 'Изменить название', 'art-lms' ),
					'expandAll'      => __( 'Раскрыть все', 'art-lms' ),
					'collapseAll'    => __( 'Свернуть все', 'art-lms' ),
					'blockOne'       => __( 'блок', 'art-lms' ),
					'blockFew'       => __( 'блока', 'art-lms' ),
					'blockMany'      => __( 'блоков', 'art-lms' ),
					'draftOne'       => __( 'черновик', 'art-lms' ),
					'draftFew'       => __( 'черновика', 'art-lms' ),
					'draftMany'      => __( 'черновиков', 'art-lms' ),
					'dragLesson'     => __( 'Перетащить урок', 'art-lms' ),
					/* translators: %s: lesson title */
					'deleteLesson'   => __( 'Удалить урок «%s»?', 'art-lms' ),
					/* translators: %s: block title */
					'deleteBlock'    => __( 'Удалить блок «%s» и все уроки внутри него?', 'art-lms' ),
					'deleteItem'     => __( 'Удалить', 'art-lms' ),
					'editItem'       => __( 'Редактировать', 'art-lms' ),
				),
			)
		);
	}

	/**
	 * Print the item context bar for the block editor.
	 */
	public static function print_item_context_template() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! $screen->is_block_editor() ) {
			return;
		}

		if ( ! in_array( $screen->post_type, array( Art_LMS_Course_Builder::BLOCK_POST_TYPE, Art_LMS_Course_Builder::LESSON_POST_TYPE ), true ) ) {
			return;
		}

		if ( ! Art_LMS_Security::can_manage() ) {
			return;
		}

		$post = get_post( isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Editor screen post ID.

		if ( ! $post instanceof WP_Post ) {
			return;
		}
		?>
		<template id="art-lms-course-item-context-template">
			<?php self::render_item_context_markup( $post ); ?>
		</template>
		<?php
	}

	/**
	 * Print the builder shell for the block editor.
	 */
	public static function print_builder_template() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || Art_LMS_Materials::POST_TYPE !== $screen->post_type || ! $screen->is_block_editor() ) {
			return;
		}

		if ( ! Art_LMS_Security::can_manage() ) {
			return;
		}

		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Editor screen post ID.
		?>
		<template id="art-lms-course-builder-template">
			<?php self::render_builder_shell( $post_id ); ?>
		</template>
		<?php
	}

	/**
	 * Show the builder under the classic editor.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_classic_builder( $post ) {
		if ( ! $post instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( ! Art_LMS_Security::can_manage() ) {
			return;
		}

		self::render_builder_shell( (int) $post->ID );
	}

	/**
	 * Empty builder shell filled by script.
	 *
	 * @param int $material_id Material ID.
	 */
	private static function render_builder_shell( $material_id = 0 ) {
		$material_id = absint( $material_id );
		$linear      = $material_id ? Art_LMS_Course_Builder::is_linear( $material_id ) : false;
		?>
		<div class="art-lms-course-builder" id="art-lms-course-builder" hidden>
			<div class="art-lms-course-builder__mode" id="art-lms-course-mode">
				<div class="art-lms-course-builder__mode-row">
					<div class="art-lms-course-builder__mode-switch" role="radiogroup" aria-label="<?php esc_attr_e( 'Прохождение курса', 'art-lms' ); ?>">
						<button
							type="button"
							class="art-lms-course-builder__mode-option<?php echo $linear ? '' : ' is-selected'; ?>"
							role="radio"
							data-linear="0"
							aria-checked="<?php echo $linear ? 'false' : 'true'; ?>"
							<?php disabled( ! $material_id ); ?>
						><?php esc_html_e( 'Свободное прохождение', 'art-lms' ); ?></button>
						<button
							type="button"
							class="art-lms-course-builder__mode-option<?php echo $linear ? ' is-selected' : ''; ?>"
							role="radio"
							data-linear="1"
							aria-checked="<?php echo $linear ? 'true' : 'false'; ?>"
							<?php disabled( ! $material_id ); ?>
						><?php esc_html_e( 'Линейное прохождение', 'art-lms' ); ?></button>
						<button
							type="button"
							class="art-lms-course-builder__mode-hint-btn"
							id="art-lms-course-mode-hint-btn"
							aria-expanded="false"
							aria-controls="art-lms-course-mode-hint"
							aria-label="<?php esc_attr_e( 'Подсказка', 'art-lms' ); ?>"
						>?</button>
						<div class="art-lms-course-builder__mode-hint" id="art-lms-course-mode-hint" role="tooltip" hidden>
							<p class="art-lms-course-builder__mode-hint-item<?php echo $linear ? '' : ' is-current'; ?>" data-linear="0">
								<strong><?php esc_html_e( 'Свободное прохождение', 'art-lms' ); ?></strong>
								<?php esc_html_e( 'Ученик открывает любой опубликованный урок.', 'art-lms' ); ?>
							</p>
							<p class="art-lms-course-builder__mode-hint-item<?php echo $linear ? ' is-current' : ''; ?>" data-linear="1">
								<strong><?php esc_html_e( 'Линейное прохождение', 'art-lms' ); ?></strong>
								<?php esc_html_e( 'Следующий урок открывается после просмотра предыдущего. Уже открытый урок остается доступным.', 'art-lms' ); ?>
							</p>
						</div>
					</div>
					<p class="art-lms-course-builder__mode-status" id="art-lms-course-mode-status" hidden></p>
				</div>
			</div>
			<div class="art-lms-course-builder__body" id="art-lms-course-builder-body"></div>
		</div>
		<?php
	}

	/**
	 * Context bar on the block or lesson editor.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function render_item_context( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if ( ! in_array( $post->post_type, array( Art_LMS_Course_Builder::BLOCK_POST_TYPE, Art_LMS_Course_Builder::LESSON_POST_TYPE ), true ) ) {
			return;
		}

		if ( ! Art_LMS_Security::can_manage() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( $screen && $screen->is_block_editor() ) {
			return;
		}

		self::render_item_context_markup( $post );
	}

	/**
	 * Markup for the block or lesson context bar.
	 *
	 * @param WP_Post $post Current post.
	 */
	private static function render_item_context_markup( $post ) {
		$material_id = Art_LMS_Course_Builder::get_item_material_id( (int) $post->ID );
		$material    = $material_id ? get_post( $material_id ) : null;
		$back_url    = $material_id ? get_edit_post_link( $material_id, 'raw' ) : '';
		if ( $back_url ) {
			$back_url = add_query_arg( 'art_lms_tab', 'builder', $back_url );
			$back_url .= '#art-lms-constructor';
		}
		$is_lesson   = Art_LMS_Course_Builder::LESSON_POST_TYPE === $post->post_type;
		$kind        = $is_lesson ? __( 'Урок', 'art-lms' ) : __( 'Блок', 'art-lms' );
		$material_title = ( $material instanceof WP_Post ) ? get_the_title( $material ) : '';

		if ( '' === $material_title ) {
			$material_title = __( 'материал', 'art-lms' );
		}
		?>
		<div class="art-lms-course-item-context">
			<p class="art-lms-course-item-context__text">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: block or lesson label, 2: material title */
						__( '%1$s материала «%2$s».', 'art-lms' ),
						$kind,
						$material_title
					)
				);
				?>
			</p>
			<?php if ( $back_url ) : ?>
				<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Вернуться к конструктору', 'art-lms' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Keep the mini-course lesson marker out of block and lesson editors.
	 *
	 * @param bool|string[]           $allowed_block_types Allowed blocks.
	 * @param WP_Block_Editor_Context $context             Editor context.
	 * @return bool|string[]
	 */
	public static function filter_item_allowed_blocks( $allowed_block_types, $context ) {
		if ( empty( $context->post ) || ! $context->post instanceof WP_Post ) {
			return $allowed_block_types;
		}

		if ( ! in_array( $context->post->post_type, array( Art_LMS_Course_Builder::BLOCK_POST_TYPE, Art_LMS_Course_Builder::LESSON_POST_TYPE ), true ) ) {
			return $allowed_block_types;
		}

		if ( true === $allowed_block_types || ! is_array( $allowed_block_types ) ) {
			$registered = WP_Block_Type_Registry::get_instance()->get_all_registered();
			$allowed_block_types = array_keys( $registered );
		}

		return array_values( array_diff( $allowed_block_types, array( 'art-lms/lesson' ) ) );
	}
}
