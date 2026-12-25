<?php
/**
 * Course builder pages on the site.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Course item URLs are shareable addresses.

/**
 * Class Art_LMS_Course_Frontend
 */
class Art_LMS_Course_Frontend {

	const QUERY_BLOCK     = 'art_lms_course_block';
	const QUERY_LESSON    = 'art_lms_course_lesson';
	const QUERY_MATERIAL  = 'art_lms_course_material';
	const REWRITE_OPTION  = 'art_lms_course_rewrite_version';
	const REWRITE_KEY     = 'admin-pages-2';
	const CONTENTS_ID     = 'art-lms-course-contents';
	const PROGRESS_META   = 'art_lms_course_progress';
	const STUDENT_VIEW_COOKIE = 'art_lms_course_student_view';
	const STUDENT_VIEW_QUERY   = 'art_lms_course_view';

	/**
	 * Current block or lesson shown on the site.
	 *
	 * @var WP_Post|null
	 */
	private static $item = null;

	/**
	 * Material ID of the current course page.
	 *
	 * @var int
	 */
	private static $material_id = 0;

	/**
	 * Whether the current request already failed access checks.
	 *
	 * @var bool
	 */
	private static $not_found = false;

	/**
	 * Request cache of course trees.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static $course_trees = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_rewrites' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'parse_request' ) );
		add_action( 'wp', array( __CLASS__, 'resolve_request' ), 2 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_toggle_student_view' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_block_course_feeds' ), 0 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'disable_canonical_redirect' ), 10, 2 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'filter_canonical_url' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'filter_robots' ) );
		add_filter( 'body_class', array( __CLASS__, 'filter_body_class' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'the_content', array( __CLASS__, 'filter_the_content' ), 21 );
		add_filter( 'previous_post_link', array( __CLASS__, 'hide_adjacent_post_link' ) );
		add_filter( 'next_post_link', array( __CLASS__, 'hide_adjacent_post_link' ) );
		add_filter( 'hello_elementor_page_title', array( __CLASS__, 'filter_hello_elementor_page_title' ), 20 );
	}

	/**
	 * Public URL of a block or lesson.
	 *
	 * @param int $post_id Block or lesson ID.
	 * @return string
	 */
	public static function get_item_url( $post_id ) {
		$post = get_post( absint( $post_id ) );

		if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( Art_LMS_Course_Builder::BLOCK_POST_TYPE, Art_LMS_Course_Builder::LESSON_POST_TYPE ), true ) ) {
			return '';
		}

		$material_id = Art_LMS_Course_Builder::get_item_material_id( (int) $post->ID );
		$base        = $material_id ? Art_LMS_Materials::get_url( $material_id ) : '';

		if ( '' === $base ) {
			return '';
		}

		$segment = Art_LMS_Course_Builder::BLOCK_POST_TYPE === $post->post_type ? 'block' : 'les';

		if ( get_option( 'permalink_structure' ) ) {
			return user_trailingslashit( trailingslashit( $base ) . $segment . '/' . (int) $post->ID );
		}

		$query_var = Art_LMS_Course_Builder::BLOCK_POST_TYPE === $post->post_type ? self::QUERY_BLOCK : self::QUERY_LESSON;

		return add_query_arg( $query_var, (int) $post->ID, home_url( '/' ) );
	}

	/**
	 * Whether the current viewer should see constructor contents on a material.
	 *
	 * @param int $material_id Material ID.
	 * @return bool
	 */
	public static function should_show_course( $material_id ) {
		$material_id = absint( $material_id );

		if ( ! $material_id || ! Art_LMS_Materials::user_can_view_material( $material_id ) ) {
			return false;
		}

		if ( self::viewer_sees_as_manager() ) {
			return array() !== Art_LMS_Course_Builder::get_outline_blocks( $material_id );
		}

		return self::has_published_lesson( $material_id );
	}

	/**
	 * Whether the administrator should see constructor contents on a material.
	 *
	 * @param int $material_id Material ID.
	 * @return bool
	 */
	public static function should_show_admin_course( $material_id ) {
		return self::should_show_course( $material_id );
	}

	/**
	 * Register pretty URLs for blocks and lessons.
	 */
	public static function register_rewrites() {
		$slug = preg_quote( self::get_material_rewrite_slug(), '#' );

		add_rewrite_rule(
			'^' . $slug . '/([^/]+)/block/([0-9]+)/?$',
			'index.php?' . self::QUERY_MATERIAL . '=$matches[1]&' . self::QUERY_BLOCK . '=$matches[2]',
			'top'
		);

		add_rewrite_rule(
			'^' . $slug . '/([^/]+)/les/([0-9]+)/?$',
			'index.php?' . self::QUERY_MATERIAL . '=$matches[1]&' . self::QUERY_LESSON . '=$matches[2]',
			'top'
		);

		add_rewrite_rule(
			'^' . $slug . '/([^/]+)/lesson/([0-9]+)/?$',
			'index.php?' . self::QUERY_MATERIAL . '=$matches[1]&' . self::QUERY_LESSON . '=$matches[2]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules once after course URLs are added.
	 */
	public static function maybe_flush_rewrites() {
		if ( get_option( self::REWRITE_OPTION ) === self::REWRITE_KEY ) {
			return;
		}

		self::register_rewrites();
		flush_rewrite_rules( false );
		update_option( self::REWRITE_OPTION, self::REWRITE_KEY );
	}

	/**
	 * Register public query vars.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function register_query_vars( $vars ) {
		$vars[] = self::QUERY_BLOCK;
		$vars[] = self::QUERY_LESSON;
		$vars[] = self::QUERY_MATERIAL;

		return $vars;
	}

	/**
	 * Read course URLs even when rewrite rules are stale.
	 *
	 * @param WP $wp Current WordPress environment.
	 */
	public static function parse_request( $wp ) {
		if ( ! $wp instanceof WP ) {
			return;
		}

		$parsed = self::parse_course_path( self::get_request_path( $wp ) );

		if ( null === $parsed ) {
			return;
		}

		$wp->query_vars[ self::QUERY_MATERIAL ] = $parsed['material'];
		$wp->query_vars[ $parsed['query_var'] ] = $parsed['id'];
		unset( $wp->query_vars['pagename'], $wp->query_vars['page'], $wp->query_vars['name'], $wp->query_vars['error'], $wp->query_vars[ Art_LMS_Materials::POST_TYPE ] );
	}

	/**
	 * Current material ID of a course item page.
	 *
	 * @return int
	 */
	public static function get_current_material_id() {
		return (int) self::$material_id;
	}

	/**
	 * Current block or lesson on the site.
	 *
	 * @return WP_Post|null
	 */
	public static function get_current_item() {
		return self::$item instanceof WP_Post ? self::$item : null;
	}

	/**
	 * Resolve a course item URL to its material and item IDs.
	 *
	 * @param string $url Absolute or relative URL.
	 * @return array{material_id:int,item_id:int}|null
	 */
	public static function get_request_from_url( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$path = trim( $path, '/' );
		$home = trim( $home, '/' );

		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}

		$parsed = self::parse_course_path( $path );

		if ( null === $parsed ) {
			return null;
		}

		$post = get_post( (int) $parsed['id'] );

		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		$expected = self::QUERY_BLOCK === $parsed['query_var'] ? Art_LMS_Course_Builder::BLOCK_POST_TYPE : Art_LMS_Course_Builder::LESSON_POST_TYPE;

		if ( $expected !== $post->post_type ) {
			return null;
		}

		$material_id = Art_LMS_Course_Builder::get_item_material_id( (int) $post->ID );
		$material    = $material_id ? get_post( $material_id ) : null;

		if ( ! $material instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $material->post_type ) {
			return null;
		}

		if ( '' !== $parsed['material'] && $material->post_name !== $parsed['material'] ) {
			return null;
		}

		return array(
			'material_id' => $material_id,
			'item_id'     => (int) $post->ID,
		);
	}

	/**
	 * Resolve a block or lesson request.
	 */
	public static function resolve_request() {
		$block_id  = absint( get_query_var( self::QUERY_BLOCK ) );
		$lesson_id = absint( get_query_var( self::QUERY_LESSON ) );

		if ( ! $block_id && ! $lesson_id ) {
			$block_id  = isset( $_GET[ self::QUERY_BLOCK ] ) ? absint( wp_unslash( $_GET[ self::QUERY_BLOCK ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public course URL.
			$lesson_id = isset( $_GET[ self::QUERY_LESSON ] ) ? absint( wp_unslash( $_GET[ self::QUERY_LESSON ] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public course URL.
		}

		if ( ! $block_id && ! $lesson_id ) {
			return;
		}

		$post_id       = $block_id ? $block_id : $lesson_id;
		$expected_type = $block_id ? Art_LMS_Course_Builder::BLOCK_POST_TYPE : Art_LMS_Course_Builder::LESSON_POST_TYPE;
		$post          = get_post( $post_id );
		$slug          = sanitize_title( (string) get_query_var( self::QUERY_MATERIAL ) );

		if ( ! $post instanceof WP_Post || $expected_type !== $post->post_type || ! in_array( $post->post_status, array( 'draft', 'publish' ), true ) ) {
			self::mark_not_found();
			return;
		}

		$material_id = Art_LMS_Course_Builder::get_item_material_id( (int) $post->ID );
		$material    = $material_id ? get_post( $material_id ) : null;

		if ( ! $material instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $material->post_type ) {
			self::mark_not_found();
			return;
		}

		if ( '' !== $slug && $material->post_name !== $slug ) {
			self::mark_not_found();
			return;
		}

		if ( ! self::current_user_can_open_item( $post, $material_id ) ) {
			if ( ! Art_LMS_Materials::user_can_view_material( $material_id ) ) {
				if ( Art_LMS_Frontend_Seo::maybe_serve_course_item_preview_for_crawler( $post, $material_id ) ) {
					return;
				}

				$item_url = self::get_item_url( (int) $post->ID );
				wp_safe_redirect( Art_LMS_Materials::get_account_gate_url( $item_url, is_user_logged_in() ) );
				exit;
			}

			if (
				Art_LMS_Course_Builder::LESSON_POST_TYPE === $post->post_type
				&& Art_LMS_Course_Builder::is_linear( $material_id )
				&& 'publish' === $post->post_status
			) {
				$contents_url = get_permalink( $material_id );

				if ( is_string( $contents_url ) && '' !== $contents_url ) {
					wp_safe_redirect( $contents_url . '#' . self::CONTENTS_ID );
					exit;
				}
			}

			self::mark_not_found();
			return;
		}

		if ( $lesson_id && self::request_uses_legacy_lesson_segment() ) {
			$target = self::get_item_url( (int) $post->ID );

			if ( '' !== $target ) {
				wp_safe_redirect( $target, 301 );
				exit;
			}
		}

		self::$item        = $post;
		self::$material_id = $material_id;

		if ( Art_LMS_Course_Builder::LESSON_POST_TYPE === $post->post_type ) {
			self::mark_lesson_opened( $material_id, (int) $post->ID );
		}

		Art_LMS_Course_Builder::activate_frontend_post( $post );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
	}

	/**
	 * Use the course page URL as canonical.
	 *
	 * @param string  $canonical Canonical URL.
	 * @param WP_Post $post      Current post.
	 * @return string
	 */
	public static function filter_canonical_url( $canonical, $post ) {
		if ( ! self::is_course_item_request() || ! $post instanceof WP_Post ) {
			return $canonical;
		}

		$url = self::get_item_url( (int) $post->ID );

		return '' !== $url ? $url : $canonical;
	}

	/**
	 * Keep WordPress from rewriting a course URL.
	 *
	 * @param string|false $redirect_url  Canonical redirect URL.
	 * @param string       $requested_url Requested URL.
	 * @return string|false
	 */
	public static function disable_canonical_redirect( $redirect_url, $requested_url ) {
		unset( $requested_url );

		if ( self::is_course_item_request() || self::$not_found ) {
			return false;
		}

		return $redirect_url;
	}

	/**
	 * Keep course item pages out of search indexes.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function filter_robots( $robots ) {
		if ( ! is_array( $robots ) ) {
			$robots = array();
		}

		if ( self::is_course_item_request() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	/**
	 * Add body classes for course pages.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public static function filter_body_class( $classes ) {
		if ( is_singular( Art_LMS_Materials::POST_TYPE ) && self::should_show_course( get_queried_object_id() ) ) {
			$classes[] = 'art-lms-material-course';
			$classes[] = 'art-lms-course-builder-page';
		}

		if ( self::is_course_item_request() ) {
			$classes[] = 'art-lms-course-item';
			$classes[] = 'art-lms-course-builder-page';
			$classes[] = 'art-lms-material-single';
		}

		return $classes;
	}

	/**
	 * Enqueue course page styles.
	 */
	public static function enqueue_assets() {
		$material_id = 0;

		if ( is_singular( Art_LMS_Materials::POST_TYPE ) ) {
			$material_id = get_queried_object_id();
		} elseif ( self::is_course_item_request() ) {
			$material_id = self::$material_id;
		}

		if ( ! $material_id ) {
			return;
		}

		if ( is_singular( Art_LMS_Materials::POST_TYPE ) && ! self::should_show_course( $material_id ) ) {
			return;
		}

		wp_enqueue_style( 'art-lms-public' );
		wp_enqueue_style( 'wp-block-library' );

		$css_path = ART_LMS_PLUGIN_DIR . 'assets/css/public-course-builder.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : ART_LMS_VERSION;

		wp_enqueue_style(
			'art-lms-public-course-builder',
			ART_LMS_PLUGIN_URL . 'assets/css/public-course-builder.css',
			array( 'art-lms-public' ),
			$css_ver
		);

		$js_path = ART_LMS_PLUGIN_DIR . 'assets/js/public-course-builder.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : ART_LMS_VERSION;

		wp_enqueue_script(
			'art-lms-public-course-builder',
			ART_LMS_PLUGIN_URL . 'assets/js/public-course-builder.js',
			array(),
			$js_ver,
			true
		);
	}

	/**
	 * Replace material, block, or lesson content with the course view.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_the_content( $content ) {
		if ( ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		if ( self::is_course_item_request() ) {
			return self::render_item_page( $content );
		}

		if ( ! is_singular( Art_LMS_Materials::POST_TYPE ) || ! self::should_show_course( get_the_ID() ) ) {
			return $content;
		}

		self::$material_id = get_the_ID();

		return Art_LMS_Materials::build_material_page_header_html() . self::render_material_course( get_the_ID(), $content );
	}

	/**
	 * Hide previous/next post links on course item pages.
	 *
	 * @param string $output Link HTML.
	 * @return string
	 */
	public static function hide_adjacent_post_link( $output ) {
		if ( self::is_course_item_request() ) {
			return '';
		}

		return $output;
	}

	/**
	 * Hide the theme page title on course item pages.
	 *
	 * @param bool $show Whether to show the title.
	 * @return bool
	 */
	public static function filter_hello_elementor_page_title( $show ) {
		if ( self::is_course_item_request() ) {
			return false;
		}

		return $show;
	}

	/**
	 * Whether the current request is a course item page.
	 *
	 * @return bool
	 */
	public static function is_course_item_request() {
		return self::$item instanceof WP_Post;
	}

	/**
	 * Block RSS/Atom feeds for course item URLs.
	 */
	public static function maybe_block_course_feeds() {
		if ( ! is_feed() ) {
			return;
		}

		$block_id  = absint( get_query_var( self::QUERY_BLOCK ) );
		$lesson_id = absint( get_query_var( self::QUERY_LESSON ) );

		if ( ! $block_id && ! $lesson_id && ! self::is_course_item_request() && ! self::$not_found ) {
			return;
		}

		wp_die(
			esc_html__( 'Доступ к материалам ограничен.', 'art-lms' ),
			esc_html__( 'Доступ запрещен', 'art-lms' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Whether the current user may open this block or lesson.
	 *
	 * @param WP_Post $post        Block or lesson.
	 * @param int     $material_id Material ID.
	 * @return bool
	 */
	private static function current_user_can_open_item( $post, $material_id ) {
		if ( ! $post instanceof WP_Post || ! Art_LMS_Materials::user_can_view_material( $material_id ) ) {
			return false;
		}

		if ( self::viewer_sees_as_manager() ) {
			return true;
		}

		if ( 'publish' !== $post->post_status ) {
			return false;
		}

		if ( Art_LMS_Course_Builder::LESSON_POST_TYPE === $post->post_type ) {
			$block_id = absint( get_post_meta( $post->ID, Art_LMS_Course_Builder::META_BLOCK_ID, true ) );
			$block    = $block_id ? get_post( $block_id ) : null;

			if ( ! $block instanceof WP_Post || Art_LMS_Course_Builder::BLOCK_POST_TYPE !== $block->post_type || 'publish' !== $block->post_status ) {
				return false;
			}

			if ( ! self::is_lesson_available( $material_id, (int) $post->ID ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the current student may open this lesson now.
	 *
	 * @param int $material_id Material ID.
	 * @param int $lesson_id   Lesson ID.
	 * @return bool
	 */
	private static function is_lesson_available( $material_id, $lesson_id ) {
		$material_id = absint( $material_id );
		$lesson_id   = absint( $lesson_id );

		if ( ! $material_id || ! $lesson_id ) {
			return false;
		}

		if ( ! Art_LMS_Course_Builder::is_linear( $material_id ) || self::viewer_sees_as_manager() ) {
			return true;
		}

		$tree = self::get_course_tree( $material_id );

		return ! empty( $tree['available'][ $lesson_id ] );
	}

	/**
	 * Whether the current viewer may see drafts.
	 *
	 * @return bool
	 */
	private static function viewer_sees_drafts() {
		return self::viewer_sees_as_manager();
	}

	/**
	 * Whether the current viewer should see the course as an administrator.
	 *
	 * @return bool
	 */
	private static function viewer_sees_as_manager() {
		return Art_LMS_Security::can_manage() && ! self::is_student_view();
	}

	/**
	 * Whether the administrator is previewing the course as a student.
	 *
	 * @return bool
	 */
	public static function is_student_view() {
		if ( ! Art_LMS_Security::can_manage() ) {
			return false;
		}

		$cookie = isset( $_COOKIE[ self::STUDENT_VIEW_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::STUDENT_VIEW_COOKIE ] ) ) : '';

		return '' !== $cookie && hash_equals( self::get_student_view_token(), $cookie );
	}

	/**
	 * Start or stop the student preview and return to the same course page.
	 */
	public static function maybe_toggle_student_view() {
		if ( empty( $_GET[ self::STUDENT_VIEW_QUERY ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is checked below.
			return;
		}

		if ( ! Art_LMS_Security::can_manage() ) {
			return;
		}

		$mode  = sanitize_key( wp_unslash( $_GET[ self::STUDENT_VIEW_QUERY ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is checked below.
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is checked below.

		if ( ! in_array( $mode, array( 'student', 'admin' ), true ) || ! wp_verify_nonce( $nonce, 'art_lms_course_view' ) ) {
			return;
		}

		if ( 'student' === $mode ) {
			self::set_student_view_cookie( self::get_student_view_token() );
		} else {
			self::set_student_view_cookie( '' );
		}

		$redirect = remove_query_arg( array( self::STUDENT_VIEW_QUERY, '_wpnonce' ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Keep only items the current viewer may see.
	 *
	 * @param WP_Post[] $posts Blocks or lessons.
	 * @return WP_Post[]
	 */
	private static function filter_visible_items( $posts ) {
		if ( self::viewer_sees_drafts() ) {
			return $posts;
		}

		$visible = array();

		foreach ( $posts as $post ) {
			if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
				$visible[] = $post;
			}
		}

		return $visible;
	}

	/**
	 * Visible lessons of a block from the request tree.
	 *
	 * @param int $block_id Block ID.
	 * @return WP_Post[]
	 */
	private static function get_visible_lessons( $block_id ) {
		$block_id    = absint( $block_id );
		$material_id = self::$material_id ? self::$material_id : Art_LMS_Course_Builder::get_item_material_id( $block_id );
		$tree        = self::get_course_tree( $material_id );

		return isset( $tree['lessons'][ $block_id ] ) ? $tree['lessons'][ $block_id ] : array();
	}

	/**
	 * Build the course outline, progress and availability once per request.
	 *
	 * @param int $material_id Material ID.
	 * @return array{blocks:WP_Post[],lessons:array<int,WP_Post[]>,sequence:WP_Post[],published_lessons:WP_Post[],opened:array<int,int>,available:array<int,bool>,has_published_lesson:bool}
	 */
	private static function get_course_tree( $material_id ) {
		$material_id = absint( $material_id );
		$cache_key   = $material_id . ':' . ( self::viewer_sees_drafts() ? '1' : '0' ) . ':' . ( self::viewer_sees_as_manager() ? '1' : '0' ) . ':' . get_current_user_id();

		if ( isset( self::$course_trees[ $cache_key ] ) ) {
			return self::$course_trees[ $cache_key ];
		}

		$opened             = self::read_opened_lesson_ids( $material_id );
		$linear             = Art_LMS_Course_Builder::is_linear( $material_id );
		$manager            = self::viewer_sees_as_manager();
		$blocks             = array();
		$lessons_by_block   = array();
		$sequence           = array();
		$published_lessons  = array();
		$has_published      = false;

		foreach ( self::filter_visible_items( Art_LMS_Course_Builder::get_outline_blocks( $material_id ) ) as $block ) {
			$lessons = self::filter_visible_items( Art_LMS_Course_Builder::get_outline_lessons( (int) $block->ID ) );

			if ( ! self::viewer_sees_drafts() && array() === $lessons ) {
				continue;
			}

			$blocks[]                           = $block;
			$lessons_by_block[ (int) $block->ID ] = $lessons;
			$sequence[]                         = $block;

			foreach ( $lessons as $lesson ) {
				$sequence[] = $lesson;

				if ( $lesson instanceof WP_Post && 'publish' === $lesson->post_status ) {
					$published_lessons[] = $lesson;

					if ( 'publish' === $block->post_status ) {
						$has_published = true;
					}
				}
			}
		}

		$available   = array();
		$previous_id = 0;

		foreach ( $published_lessons as $lesson ) {
			$lesson_id = (int) $lesson->ID;

			if ( ! $linear || $manager ) {
				$available[ $lesson_id ] = true;
			} else {
				$available[ $lesson_id ] = in_array( $lesson_id, $opened, true ) || 0 === $previous_id || in_array( $previous_id, $opened, true );
			}

			$previous_id = $lesson_id;
		}

		self::$course_trees[ $cache_key ] = array(
			'blocks'                => $blocks,
			'lessons'               => $lessons_by_block,
			'sequence'              => $sequence,
			'published_lessons'     => $published_lessons,
			'opened'                => $opened,
			'available'             => $available,
			'has_published_lesson'  => $has_published,
		);

		return self::$course_trees[ $cache_key ];
	}

	/**
	 * Read opened lesson IDs from user meta.
	 *
	 * @param int $material_id Material ID.
	 * @return array<int, int>
	 */
	private static function read_opened_lesson_ids( $material_id ) {
		$user_id     = get_current_user_id();
		$material_id = absint( $material_id );

		if ( ! $user_id || ! $material_id ) {
			return array();
		}

		$progress = get_user_meta( $user_id, self::PROGRESS_META, true );

		if ( ! is_array( $progress ) ) {
			return array();
		}

		$key = (string) $material_id;

		if ( empty( $progress[ $key ]['opened'] ) || ! is_array( $progress[ $key ]['opened'] ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'absint', $progress[ $key ]['opened'] ) ) );
	}

	/**
	 * Whether a material has at least one published lesson in a published block.
	 *
	 * @param int $material_id Material ID.
	 * @return bool
	 */
	private static function has_published_lesson( $material_id ) {
		$tree = self::get_course_tree( $material_id );

		return ! empty( $tree['has_published_lesson'] );
	}

	/**
	 * Blocks the current viewer may see in contents and navigation.
	 *
	 * @param int $material_id Material ID.
	 * @return WP_Post[]
	 */
	private static function get_visible_blocks( $material_id ) {
		$tree = self::get_course_tree( $material_id );

		return $tree['blocks'];
	}

	/**
	 * Remember that the current user opened a lesson.
	 *
	 * @param int $material_id Material ID.
	 * @param int $lesson_id   Lesson ID.
	 */
	private static function mark_lesson_opened( $material_id, $lesson_id ) {
		$user_id     = get_current_user_id();
		$material_id = absint( $material_id );
		$lesson_id   = absint( $lesson_id );

		if ( ! $user_id || ! $material_id || ! $lesson_id ) {
			return;
		}

		$progress = get_user_meta( $user_id, self::PROGRESS_META, true );

		if ( ! is_array( $progress ) ) {
			$progress = array();
		}

		$key          = (string) $material_id;
		$current      = isset( $progress[ $key ] ) && is_array( $progress[ $key ] ) ? $progress[ $key ] : array();
		$opened       = isset( $current['opened'] ) && is_array( $current['opened'] ) ? array_map( 'absint', $current['opened'] ) : array();
		$already_open = in_array( $lesson_id, $opened, true );
		$already_last = isset( $current['last'] ) && absint( $current['last'] ) === $lesson_id;

		if ( $already_open && $already_last ) {
			return;
		}

		if ( ! $already_open ) {
			$opened[] = $lesson_id;
		}

		$progress[ $key ] = array(
			'opened' => array_values( array_filter( $opened ) ),
			'last'   => $lesson_id,
		);

		update_user_meta( $user_id, self::PROGRESS_META, $progress );
		self::$course_trees = array();
	}

	/**
	 * Opened lesson IDs for the current user.
	 *
	 * @param int $material_id Material ID.
	 * @return array<int, int>
	 */
	private static function get_opened_lesson_ids( $material_id ) {
		$user_id     = get_current_user_id();
		$material_id = absint( $material_id );

		if ( ! $user_id || ! $material_id ) {
			return array();
		}

		$tree = self::get_course_tree( $material_id );

		return $tree['opened'];
	}

	/**
	 * Published lessons the current viewer may open, in course order.
	 *
	 * @param int $material_id Material ID.
	 * @return WP_Post[]
	 */
	private static function get_ordered_published_lessons( $material_id ) {
		$tree = self::get_course_tree( $material_id );

		return $tree['published_lessons'];
	}

	/**
	 * Render material intro and contents.
	 *
	 * @param int    $material_id Material ID.
	 * @param string $intro       Processed material content.
	 * @return string
	 */
	private static function render_material_course( $material_id, $intro ) {
		$intro  = self::normalize_intro( $intro );
		$blocks = self::get_visible_blocks( $material_id );

		ob_start();
		?>
		<div class="art-lms-course" data-art-lms-course-builder="1">
			<?php echo self::render_view_bar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			<?php if ( '' !== $intro ) : ?>
				<div class="art-lms-course__intro">
					<?php echo $intro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Processed post content. ?>
				</div>
			<?php endif; ?>

			<section class="art-lms-course__toc" id="<?php echo esc_attr( self::CONTENTS_ID ); ?>">
				<div class="art-lms-course__toc-head">
					<h2 class="art-lms-course__toc-title"><?php esc_html_e( 'Содержание', 'art-lms' ); ?></h2>
					<?php if ( array() !== $blocks ) : ?>
						<button
							type="button"
							class="art-lms-course__toc-toggle"
							data-art-lms-contents-toggle
							data-expand-label="<?php echo esc_attr__( 'Развернуть', 'art-lms' ); ?>"
							data-collapse-label="<?php echo esc_attr__( 'Свернуть', 'art-lms' ); ?>"
							aria-expanded="false"
						><?php esc_html_e( 'Развернуть', 'art-lms' ); ?></button>
					<?php endif; ?>
				</div>
				<div class="art-lms-course__blocks">
					<?php foreach ( $blocks as $block ) : ?>
						<?php echo self::render_contents_block( $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
					<?php endforeach; ?>
				</div>
			</section>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render one collapsible block in the contents.
	 *
	 * @param WP_Post $block Block post.
	 * @return string
	 */
	private static function render_contents_block( $block ) {
		if ( ! $block instanceof WP_Post ) {
			return '';
		}

		$lessons    = self::get_visible_lessons( (int) $block->ID );
		$block_url  = self::get_item_url( (int) $block->ID );
		$block_name = self::get_item_title( $block );

		$toggle_label = sprintf(
			/* translators: %s: block title */
			__( 'Показать уроки блока «%s»', 'art-lms' ),
			$block_name
		);

		ob_start();
		?>
		<div class="art-lms-course__block">
			<div class="art-lms-course__block-head">
				<button
					type="button"
					class="art-lms-course__block-summary"
					aria-expanded="false"
					aria-label="<?php echo esc_attr( $toggle_label ); ?>"
					data-art-lms-block-toggle
				>
					<span class="screen-reader-text"><?php echo esc_html( $toggle_label ); ?></span>
				</button>
				<?php if ( '' !== $block_url ) : ?>
					<a class="art-lms-course__block-title" href="<?php echo esc_url( $block_url ); ?>"><?php echo esc_html( $block_name ); ?></a>
				<?php else : ?>
					<span class="art-lms-course__block-title"><?php echo esc_html( $block_name ); ?></span>
				<?php endif; ?>
				<?php echo self::render_status_badge( $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			</div>
			<div class="art-lms-course__block-body" hidden>
				<?php if ( array() === $lessons ) : ?>
					<p class="art-lms-course__empty"><?php esc_html_e( 'В этом блоке пока нет уроков.', 'art-lms' ); ?></p>
				<?php else : ?>
					<div class="art-lms-course__toc-list" role="list">
						<?php foreach ( $lessons as $index => $lesson ) : ?>
							<?php echo self::render_contents_lesson( $lesson, $index + 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render one lesson link in the contents.
	 *
	 * @param WP_Post $lesson Lesson post.
	 * @param int     $number Lesson number inside the block.
	 * @return string
	 */
	private static function render_contents_lesson( $lesson, $number ) {
		if ( ! $lesson instanceof WP_Post ) {
			return '';
		}

		$material_id = self::$material_id ? self::$material_id : Art_LMS_Course_Builder::get_item_material_id( (int) $lesson->ID );
		$url         = self::get_item_url( (int) $lesson->ID );
		$opened      = in_array( (int) $lesson->ID, self::get_opened_lesson_ids( $material_id ), true );
		$linear      = Art_LMS_Course_Builder::is_linear( $material_id );
		$available   = self::is_lesson_available( $material_id, (int) $lesson->ID );
		$locked      = $linear && ! $available && ! self::viewer_sees_as_manager();
		$classes     = 'art-lms-course__toc-item' . ( $opened ? ' is-opened' : '' ) . ( $locked ? ' is-locked' : '' );

		if ( '' === $url ) {
			return '';
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" role="listitem">
			<?php if ( $locked ) : ?>
				<div class="art-lms-course__toc-link is-locked">
					<span class="art-lms-course__toc-number" aria-hidden="true"><?php echo esc_html( (string) $number ); ?></span>
					<span class="art-lms-course__toc-label"><?php echo esc_html( self::get_item_title( $lesson ) ); ?></span>
					<?php echo self::render_status_badge( $lesson ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
				</div>
			<?php else : ?>
				<a class="art-lms-course__toc-link" href="<?php echo esc_url( $url ); ?>">
					<span class="art-lms-course__toc-number" aria-hidden="true"><?php echo esc_html( (string) $number ); ?></span>
					<span class="art-lms-course__toc-label"><?php echo esc_html( self::get_item_title( $lesson ) ); ?></span>
					<?php echo self::render_status_badge( $lesson ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
				</a>
			<?php endif; ?>
			<?php if ( $linear ) : ?>
				<?php echo self::render_lesson_lock( ! $locked ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Lock icon for linear course progress.
	 *
	 * @param bool $open Whether the lesson can be opened now.
	 * @return string
	 */
	private static function render_lesson_lock( $open ) {
		$label = $open ? __( 'материал открыт', 'art-lms' ) : __( 'откроется после просмотра предыдущего', 'art-lms' );
		$class = $open ? 'is-open' : 'is-closed';

		ob_start();
		?>
		<button
			type="button"
			class="art-lms-course__lock <?php echo esc_attr( $class ); ?>"
			aria-label="<?php echo esc_attr( $label ); ?>"
			data-art-lms-lock-tip
			data-tip="<?php echo esc_attr( $label ); ?>"
		>
			<?php if ( $open ) : ?>
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
					<path fill="currentColor" d="M17 9h-1V7a4 4 0 0 0-7.7-1.5 1 1 0 1 0 1.9.6A2 2 0 0 1 14 7v2H7a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2zm0 10H7v-8h10v8z"/>
				</svg>
			<?php else : ?>
				<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">
					<path fill="currentColor" d="M17 9h-1V7a4 4 0 0 0-8 0v2H7a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2zm-7-2a2 2 0 0 1 4 0v2h-4V7zm7 12H7v-8h10v8z"/>
				</svg>
			<?php endif; ?>
			<span class="art-lms-course__lock-tip" hidden><?php echo esc_html( $label ); ?></span>
		</button>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a block or lesson page.
	 *
	 * @param string $content Processed item content.
	 * @return string
	 */
	private static function render_item_page( $content ) {
		if ( ! self::$item instanceof WP_Post ) {
			return $content;
		}

		if ( Art_LMS_Course_Builder::LESSON_POST_TYPE === self::$item->post_type ) {
			return self::render_lesson_page( $content );
		}

		return self::render_block_page( $content );
	}

	/**
	 * Render a block page.
	 *
	 * @param string $content Processed block content.
	 * @return string
	 */
	private static function render_block_page( $content ) {
		$nav     = self::get_course_nav( (int) self::$item->ID );
		$lessons = self::get_visible_lessons( (int) self::$item->ID );
		$content = is_string( $content ) ? trim( $content ) : '';

		ob_start();
		?>
		<div class="art-lms-course" data-art-lms-course-builder="1">
			<?php echo self::render_view_bar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			<?php echo self::render_lesson_nav( $nav, 'top' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			<header class="art-lms-course__lesson-header">
				<h1 class="art-lms-course__lesson-title"><?php echo esc_html( self::get_item_title( self::$item ) ); ?></h1>
				<?php echo self::render_status_badge( self::$item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			</header>
			<?php if ( '' !== $content ) : ?>
				<div class="art-lms-course__lesson-content">
					<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Processed post content. ?>
				</div>
			<?php endif; ?>
			<?php if ( array() !== $lessons ) : ?>
				<section class="art-lms-course__toc">
					<h2 class="art-lms-course__toc-title"><?php esc_html_e( 'Уроки блока', 'art-lms' ); ?></h2>
					<div class="art-lms-course__toc-list" role="list">
						<?php foreach ( $lessons as $index => $lesson ) : ?>
							<?php echo self::render_contents_lesson( $lesson, $index + 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>
			<?php echo self::render_lesson_nav( $nav, 'bottom' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a lesson page with navigation buttons.
	 *
	 * @param string $content Processed lesson content.
	 * @return string
	 */
	private static function render_lesson_page( $content ) {
		$nav     = self::get_course_nav( (int) self::$item->ID );
		$content = is_string( $content ) ? $content : '';

		ob_start();
		?>
		<div class="art-lms-course" data-art-lms-course-builder="1">
			<?php echo self::render_view_bar(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			<?php echo self::render_lesson_nav( $nav, 'top' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			<header class="art-lms-course__lesson-header">
				<h1 class="art-lms-course__lesson-title"><?php echo esc_html( self::get_item_title( self::$item ) ); ?></h1>
				<?php echo self::render_status_badge( self::$item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
			</header>
			<div class="art-lms-course__lesson-content">
				<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Processed post content. ?>
			</div>
			<?php echo self::render_lesson_nav( $nav, 'bottom' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with escaping inside helper. ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Course navigation URLs for a block or lesson.
	 *
	 * Sequence: block, its lessons, next block, its lessons.
	 *
	 * @param int $item_id Block or lesson ID.
	 * @return array{prev:string,toc:string,next:string}
	 */
	private static function get_course_nav( $item_id ) {
		$contents = self::get_contents_url();
		$items    = self::get_course_sequence( self::$material_id );
		$index    = null;

		foreach ( $items as $position => $item ) {
			if ( (int) $item->ID === (int) $item_id ) {
				$index = $position;
				break;
			}
		}

		$prev = $contents;
		$next = $contents;

		if ( null !== $index && $index > 0 ) {
			$prev_url = self::get_item_url( (int) $items[ $index - 1 ]->ID );
			$prev     = '' !== $prev_url ? $prev_url : $contents;
		}

		if ( null !== $index && $index < count( $items ) - 1 ) {
			$next_url = self::get_item_url( (int) $items[ $index + 1 ]->ID );
			$next     = '' !== $next_url ? $next_url : $contents;
		}

		return array(
			'prev' => $prev,
			'toc'  => $contents,
			'next' => $next,
		);
	}

	/**
	 * Render lesson navigation buttons.
	 *
	 * @param array{prev:string,toc:string,next:string} $nav   Navigation URLs.
	 * @param string                                    $place top|bottom.
	 * @return string
	 */
	private static function render_lesson_nav( $nav, $place ) {
		$place = sanitize_key( $place );

		ob_start();
		?>
		<nav
			class="art-lms-course__nav art-lms-course__nav--<?php echo esc_attr( $place ); ?>"
			aria-label="<?php esc_attr_e( 'Навигация по курсу', 'art-lms' ); ?>"
		>
			<a class="art-lms-course__nav-btn art-lms-course__nav-prev" href="<?php echo esc_url( $nav['prev'] ); ?>"><?php esc_html_e( 'Назад', 'art-lms' ); ?></a>
			<a class="art-lms-course__nav-btn art-lms-course__nav-toc" href="<?php echo esc_url( $nav['toc'] ); ?>"><?php esc_html_e( 'Навигация', 'art-lms' ); ?></a>
			<a class="art-lms-course__nav-btn art-lms-course__nav-next" href="<?php echo esc_url( $nav['next'] ); ?>"><?php esc_html_e( 'Вперед', 'art-lms' ); ?></a>
		</nav>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Blocks and lessons in course order. Drafts stay only for the administrator.
	 *
	 * @param int $material_id Material ID.
	 * @return WP_Post[]
	 */
	private static function get_course_sequence( $material_id ) {
		$tree = self::get_course_tree( $material_id );

		return $tree['sequence'];
	}

	/**
	 * Material contents URL.
	 *
	 * @return string
	 */
	private static function get_contents_url() {
		$url = self::$material_id ? Art_LMS_Materials::get_url( self::$material_id ) : '';

		if ( '' === $url ) {
			return '';
		}

		return $url . '#' . self::CONTENTS_ID;
	}

	/**
	 * Drop empty intro markup.
	 *
	 * @param string $intro Processed material content.
	 * @return string
	 */
	private static function normalize_intro( $intro ) {
		$intro = is_string( $intro ) ? trim( $intro ) : '';

		if ( '' === $intro ) {
			return '';
		}

		if ( preg_match( '/<(img|video|audio|iframe|embed|object|figure|source)\b/i', $intro ) ) {
			return $intro;
		}

		return '' === trim( wp_strip_all_tags( $intro ) ) ? '' : $intro;
	}

	/**
	 * Item title with a fallback.
	 *
	 * @param WP_Post $post Block or lesson.
	 * @return string
	 */
	private static function get_item_title( $post ) {
		$title = $post instanceof WP_Post ? trim( (string) get_the_title( $post ) ) : '';

		if ( '' !== $title ) {
			return $title;
		}

		if ( $post instanceof WP_Post && Art_LMS_Course_Builder::BLOCK_POST_TYPE === $post->post_type ) {
			return __( 'Блок без названия', 'art-lms' );
		}

		return __( 'Без названия', 'art-lms' );
	}

	/**
	 * Administrator controls for the normal view and the student preview.
	 *
	 * @return string
	 */
	private static function render_view_bar() {
		if ( ! Art_LMS_Security::can_manage() ) {
			return '';
		}

		$student = self::is_student_view();
		$url     = wp_nonce_url(
			add_query_arg( self::STUDENT_VIEW_QUERY, $student ? 'admin' : 'student' ),
			'art_lms_course_view'
		);
		$label   = $student
			? __( 'Вернуться к просмотру администратора', 'art-lms' )
			: __( 'Смотреть как ученик', 'art-lms' );
		$text    = $student
			? __( 'Вы смотрите курс как ученик.', 'art-lms' )
			: __( 'Вы смотрите курс как администратор.', 'art-lms' );

		ob_start();
		?>
		<div class="art-lms-course__view-bar">
			<p class="art-lms-course__view-bar-text"><?php echo esc_html( $text ); ?></p>
			<a class="art-lms-course__view-bar-link" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Token stored in the student preview cookie.
	 *
	 * @return string
	 */
	private static function get_student_view_token() {
		return hash_hmac( 'sha256', 'art_lms_course_student_view|' . get_current_user_id(), wp_salt( 'auth' ) );
	}

	/**
	 * Store or clear the student preview cookie.
	 *
	 * @param string $value Cookie value. Empty clears the cookie.
	 */
	private static function set_student_view_cookie( $value ) {
		$expire = '' === $value ? time() - YEAR_IN_SECONDS : 0;

		setcookie(
			self::STUDENT_VIEW_COOKIE,
			$value,
			array(
				'expires'  => $expire,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);

		if ( '' === $value ) {
			unset( $_COOKIE[ self::STUDENT_VIEW_COOKIE ] );
			return;
		}

		$_COOKIE[ self::STUDENT_VIEW_COOKIE ] = $value;
	}

	/**
	 * Draft badge for administrator pages.
	 *
	 * @param WP_Post $post Block or lesson.
	 * @return string
	 */
	private static function render_status_badge( $post ) {
		if ( ! self::viewer_sees_drafts() || ! $post instanceof WP_Post || 'publish' === $post->post_status ) {
			return '';
		}

		return '<span class="art-lms-course__draft">' . esc_html__( 'Черновик', 'art-lms' ) . '</span>';
	}

	/**
	 * Mark the current request as not found.
	 */
	private static function mark_not_found() {
		global $wp_query;

		self::$not_found = true;
		self::$item      = null;
		self::$material_id = 0;

		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}

		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Material rewrite slug.
	 *
	 * @return string
	 */
	private static function get_material_rewrite_slug() {
		$post_type = get_post_type_object( Art_LMS_Materials::POST_TYPE );

		if ( $post_type && ! empty( $post_type->rewrite['slug'] ) ) {
			return (string) $post_type->rewrite['slug'];
		}

		return 'materials';
	}

	/**
	 * Parse a course path into request parts.
	 *
	 * @param string $path Relative request path.
	 * @return array{material:string,query_var:string,id:int}|null
	 */
	private static function parse_course_path( $path ) {
		$path = trim( (string) $path, '/' );
		$slug = preg_quote( self::get_material_rewrite_slug(), '#' );

		if ( ! preg_match( '#^' . $slug . '/([^/]+)/(block|les|lesson)/([0-9]+)(?:/(?:feed|rss|rss2|atom))?$#', $path, $matches ) ) {
			return null;
		}

		return array(
			'material'  => sanitize_title( $matches[1] ),
			'query_var' => 'block' === $matches[2] ? self::QUERY_BLOCK : self::QUERY_LESSON,
			'id'        => absint( $matches[3] ),
		);
	}

	/**
	 * Whether the current request still uses the old lesson path.
	 *
	 * @return bool
	 */
	private static function request_uses_legacy_lesson_segment() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );

		return (bool) preg_match( '#/lesson/[0-9]+/?$#', $path );
	}

	/**
	 * Request path relative to the site home.
	 *
	 * @param WP $wp Current WordPress environment.
	 * @return string
	 */
	private static function get_request_path( $wp ) {
		if ( isset( $wp->request ) && '' !== (string) $wp->request ) {
			return trim( (string) $wp->request, '/' );
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
		$home_path   = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		return $path;
	}
}

// phpcs:enable WordPress.Security.NonceVerification.Recommended
