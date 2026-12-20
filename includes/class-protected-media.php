<?php
/**
 * Protect media files embedded in LMS materials.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Protected_Media
 */
class Art_LMS_Protected_Media {

	const QUERY_VAR = 'art_lms_media';

	const MATERIAL_ATTACHMENT_META = '_art_lms_attachment_ids';

	const ATTACHMENT_MATERIALS_META = '_art_lms_linked_material_ids';

	const REWRITE_VERSION_OPTION = 'art_lms_protected_media_rewrite_version';

	/**
	 * Register hooks.
	 *
	 * Called from Art_LMS_Plugin::init() during the `init` action — register the rewrite
	 * rule immediately instead of nesting another `init` callback.
	 */
	public static function init() {
		self::register_rewrite();
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_var' ) );
		add_action( 'parse_request', array( __CLASS__, 'parse_media_request' ), 0 );
		add_action( 'save_post_' . Art_LMS_Materials::POST_TYPE, array( __CLASS__, 'sync_material_attachments' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'cleanup_deleted_material' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_protected_media' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_protect_attachment_page' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_block_direct_upload_request' ), 0 );
		add_filter( 'the_content', array( __CLASS__, 'filter_material_content_urls' ), 20 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_guard_attachment' ), 10, 3 );
	}

	/**
	 * Register rewrite rule for protected downloads.
	 */
	public static function register_rewrite() {
		add_rewrite_rule(
			'^art-lms-media/([0-9]+)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]',
			'top'
		);
	}

	/**
	 * Flush rewrite rules when plugin version changes.
	 */
	public static function maybe_flush_rewrites() {
		if ( get_option( self::REWRITE_VERSION_OPTION ) === ART_LMS_VERSION ) {
			return;
		}

		self::register_rewrite();
		flush_rewrite_rules( false );
		update_option( self::REWRITE_VERSION_OPTION, ART_LMS_VERSION, false );
	}

	/**
	 * Register public query var.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function register_query_var( $vars ) {
		$vars[] = self::QUERY_VAR;

		return $vars;
	}

	/**
	 * Mark protected-media requests even when rewrite rules are stale.
	 *
	 * @param WP $wp Current WordPress environment instance.
	 */
	public static function parse_media_request( $wp ) {
		$attachment_id = self::get_attachment_id_from_path( self::get_request_path_from_wp( $wp ) );

		if ( ! $attachment_id ) {
			return;
		}

		$wp->query_vars[ self::QUERY_VAR ] = $attachment_id;
		unset( $wp->query_vars['pagename'], $wp->query_vars['page'], $wp->query_vars['name'], $wp->query_vars['error'] );
	}

	/**
	 * Extract attachment ID from an art-lms-media path.
	 *
	 * @param string $path Relative request path.
	 * @return int
	 */
	public static function get_attachment_id_from_path( $path ) {
		$path = trim( (string) $path, '/' );

		if ( ! preg_match( '#^art-lms-media/([0-9]+)/?$#', $path, $matches ) ) {
			return 0;
		}

		return absint( $matches[1] );
	}

	/**
	 * Get request path from WP environment.
	 *
	 * @param WP $wp Current WordPress environment instance.
	 * @return string
	 */
	public static function get_request_path_from_wp( $wp ) {
		if ( isset( $wp->request ) ) {
			return trim( (string) $wp->request, '/' );
		}

		return self::normalize_relative_path( self::get_raw_request_path() );
	}

	/**
	 * Read current request path from server vars.
	 *
	 * @return string
	 */
	private static function get_raw_request_path() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
	}

	/**
	 * Strip subdirectory home path from request path.
	 *
	 * @param string $path Raw request path.
	 * @return string
	 */
	private static function normalize_relative_path( $path ) {
		$path      = trim( (string) $path, '/' );
		$home_path = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( $home_path && 0 === strpos( $path, $home_path ) ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		return $path;
	}

	/**
	 * Resolve attachment ID from query var or request path.
	 *
	 * @return int
	 */
	public static function get_requested_attachment_id() {
		$attachment_id = absint( get_query_var( self::QUERY_VAR ) );

		if ( $attachment_id ) {
			return $attachment_id;
		}

		if ( ! empty( $_GET[ self::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public download route.
			return absint( wp_unslash( $_GET[ self::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		return self::get_attachment_id_from_path( self::normalize_relative_path( self::get_raw_request_path() ) );
	}

	/**
	 * Sync attachment registry when a material is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function sync_material_attachments( $post_id, $post ) {
		if ( ! $post instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $post->post_type ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$new_ids = self::collect_attachment_ids_from_content( (string) $post->post_content );
		$old_ids = get_post_meta( $post_id, self::MATERIAL_ATTACHMENT_META, true );

		if ( ! is_array( $old_ids ) ) {
			$old_ids = array();
		}

		$old_ids = array_map( 'absint', $old_ids );
		$new_ids = array_map( 'absint', $new_ids );

		foreach ( array_diff( $old_ids, $new_ids ) as $attachment_id ) {
			self::unlink_attachment_from_material( $attachment_id, $post_id );
		}

		foreach ( array_diff( $new_ids, $old_ids ) as $attachment_id ) {
			self::link_attachment_to_material( $attachment_id, $post_id );
		}

		update_post_meta( $post_id, self::MATERIAL_ATTACHMENT_META, $new_ids );
	}

	/**
	 * Remove material links when a material post is deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function cleanup_deleted_material( $post_id ) {
		if ( Art_LMS_Materials::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}

		$attachment_ids = get_post_meta( $post_id, self::MATERIAL_ATTACHMENT_META, true );

		if ( ! is_array( $attachment_ids ) ) {
			return;
		}

		foreach ( $attachment_ids as $attachment_id ) {
			self::unlink_attachment_from_material( absint( $attachment_id ), $post_id );
		}

		delete_post_meta( $post_id, self::MATERIAL_ATTACHMENT_META );
	}

	/**
	 * Whether an attachment is linked to LMS materials.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_protected_attachment( $attachment_id ) {
		return ! empty( self::get_linked_material_ids( $attachment_id ) );
	}

	/**
	 * Get material IDs linked to an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<int, int>
	 */
	public static function get_linked_material_ids( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id ) {
			return array();
		}

		$material_ids = get_post_meta( $attachment_id, self::ATTACHMENT_MATERIALS_META, true );

		if ( ! is_array( $material_ids ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'absint', $material_ids ) ) );
	}

	/**
	 * Check whether the current user may access a protected attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $user_id         Optional user ID.
	 * @return bool
	 */
	public static function user_can_access_attachment( $attachment_id, $user_id = 0 ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return true;
		}

		$material_ids = self::get_linked_material_ids( $attachment_id );

		if ( empty( $material_ids ) ) {
			return true;
		}

		$user_id = $user_id ? absint( $user_id ) : get_current_user_id();

		if ( $user_id && user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		foreach ( $material_ids as $material_id ) {
			if ( $user_id && user_can( $user_id, 'edit_post', $material_id ) ) {
				return true;
			}

			if ( Art_LMS_Materials::user_can_view_material( $material_id, $user_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build a protected download URL for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function get_download_url( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id ) {
			return '';
		}

		return home_url( user_trailingslashit( 'art-lms-media/' . $attachment_id ) );
	}

	/**
	 * Serve protected media through WordPress.
	 */
	public static function maybe_serve_protected_media() {
		$attachment_id = self::get_requested_attachment_id();

		if ( ! $attachment_id ) {
			return;
		}

		if ( ! self::is_protected_attachment( $attachment_id ) ) {
			wp_safe_redirect( wp_get_attachment_url( $attachment_id ) );
			exit;
		}

		if ( ! self::user_can_access_attachment( $attachment_id ) ) {
			$material_ids = self::get_linked_material_ids( $attachment_id );
			$return_url   = ! empty( $material_ids ) ? Art_LMS_Materials::get_url( (int) $material_ids[0] ) : '';

			wp_safe_redirect( Art_LMS_Materials::get_account_gate_url( $return_url, is_user_logged_in() ) );
			exit;
		}

		status_header( 200 );
		self::serve_attachment_file( $attachment_id );
	}

	/**
	 * Protect attachment permalink pages for LMS files.
	 */
	public static function maybe_protect_attachment_page() {
		if ( is_admin() || ! is_attachment() ) {
			return;
		}

		$attachment_id = get_queried_object_id();

		if ( ! self::is_protected_attachment( $attachment_id ) || self::user_can_access_attachment( $attachment_id ) ) {
			return;
		}

		wp_safe_redirect( Art_LMS_Materials::get_account_gate_url( '', is_user_logged_in() ) );
		exit;
	}

	/**
	 * Block direct /wp-content/uploads/ requests when PHP handles them.
	 */
	public static function maybe_block_direct_upload_request() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( self::get_requested_attachment_id() || is_attachment() ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		if ( '' === $request_uri || false === strpos( $request_uri, '/wp-content/uploads/' ) ) {
			return;
		}

		$attachment_id = self::resolve_attachment_id_from_url( home_url( wp_parse_url( $request_uri, PHP_URL_PATH ) ) );

		if ( ! $attachment_id || ! self::is_protected_attachment( $attachment_id ) || self::user_can_access_attachment( $attachment_id ) ) {
			return;
		}

		status_header( 403 );
		nocache_headers();
		wp_die(
			esc_html__( 'Доступ к файлу ограничен.', 'art-lms' ),
			esc_html__( 'Доступ запрещён', 'art-lms' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Replace direct upload URLs with protected download URLs in material content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function filter_material_content_urls( $content ) {
		if ( ! is_singular( Art_LMS_Materials::POST_TYPE ) || ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		$material_id = get_queried_object_id();

		if ( ! Art_LMS_Materials::user_can_view_material( $material_id ) ) {
			return $content;
		}

		return (string) preg_replace_callback(
			'#https?://[^"\'\s>]+/wp-content/uploads/[^"\'\s>]+#i',
			array( __CLASS__, 'replace_upload_url_callback' ),
			$content
		);
	}

	/**
	 * Replace a single upload URL when it belongs to a protected attachment.
	 *
	 * @param array<int, string> $matches Regex matches.
	 * @return string
	 */
	public static function replace_upload_url_callback( $matches ) {
		$url = html_entity_decode( (string) ( $matches[0] ?? '' ), ENT_QUOTES, get_bloginfo( 'charset' ) );

		if ( '' === $url ) {
			return (string) ( $matches[0] ?? '' );
		}

		$attachment_id = self::resolve_attachment_id_from_url( $url );

		if ( ! $attachment_id || ! self::is_protected_attachment( $attachment_id ) ) {
			return (string) ( $matches[0] ?? '' );
		}

		return esc_url( self::get_download_url( $attachment_id ) );
	}

	/**
	 * Block REST access to protected attachments without purchase.
	 *
	 * @param mixed           $result  Response to replace.
	 * @param WP_REST_Server  $server  REST server instance.
	 * @param WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public static function rest_guard_attachment( $result, $server, $request ) {
		unset( $server );

		if ( null !== $result || ! ( $request instanceof WP_REST_Request ) ) {
			return $result;
		}

		if ( ! preg_match( '#^/wp/v2/media/(\d+)$#', (string) $request->get_route(), $matches ) ) {
			return $result;
		}

		$attachment_id = absint( $matches[1] );

		if ( ! $attachment_id || ! self::is_protected_attachment( $attachment_id ) || self::user_can_access_attachment( $attachment_id ) ) {
			return $result;
		}

		return new WP_Error(
			'art_lms_rest_forbidden',
			__( 'Доступ к файлу ограничен.', 'art-lms' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Collect attachment IDs used inside material content.
	 *
	 * @param string $content Material post content.
	 * @return array<int, int>
	 */
	public static function collect_attachment_ids_from_content( $content ) {
		$content = (string) $content;

		if ( '' === $content ) {
			return array();
		}

		$attachment_ids = array();

		if ( function_exists( 'parse_blocks' ) && has_blocks( $content ) ) {
			$attachment_ids = array_merge( $attachment_ids, self::collect_attachment_ids_from_blocks( parse_blocks( $content ) ) );
		}

		if ( preg_match_all( '/\bwp-image-(\d+)\b/', $content, $matches ) ) {
			foreach ( $matches[1] as $attachment_id ) {
				$attachment_ids[] = absint( $attachment_id );
			}
		}

		if ( preg_match_all( '#https?://[^"\'\s>]+/wp-content/uploads/[^"\'\s>]+#i', $content, $url_matches ) ) {
			foreach ( $url_matches[0] as $url ) {
				$attachment_id = self::resolve_attachment_id_from_url( html_entity_decode( $url, ENT_QUOTES, get_bloginfo( 'charset' ) ) );

				if ( $attachment_id ) {
					$attachment_ids[] = $attachment_id;
				}
			}
		}

		$attachment_ids = array_values( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) );

		return array_values(
			array_filter(
				$attachment_ids,
				static function ( $attachment_id ) {
					return 'attachment' === get_post_type( $attachment_id );
				}
			)
		);
	}

	/**
	 * Walk block tree and collect attachment IDs.
	 *
	 * @param array<int, array<string, mixed>> $blocks Block list.
	 * @return array<int, int>
	 */
	private static function collect_attachment_ids_from_blocks( array $blocks ) {
		$attachment_ids = array();

		foreach ( $blocks as $block ) {
			if ( ! empty( $block['attrs']['id'] ) ) {
				$attachment_ids[] = absint( $block['attrs']['id'] );
			}

			if ( ! empty( $block['attrs']['ids'] ) && is_array( $block['attrs']['ids'] ) ) {
				foreach ( $block['attrs']['ids'] as $attachment_id ) {
					$attachment_ids[] = absint( $attachment_id );
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$attachment_ids = array_merge( $attachment_ids, self::collect_attachment_ids_from_blocks( $block['innerBlocks'] ) );
			}
		}

		return $attachment_ids;
	}

	/**
	 * Resolve attachment ID from a file URL, including resized variants.
	 *
	 * @param string $url File URL.
	 * @return int
	 */
	private static function resolve_attachment_id_from_url( $url ) {
		$url = esc_url_raw( (string) $url );

		if ( '' === $url ) {
			return 0;
		}

		$attachment_id = attachment_url_to_postid( $url );

		if ( $attachment_id ) {
			return (int) $attachment_id;
		}

		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( ! is_string( $path ) || '' === $path ) {
			return 0;
		}

		$file          = wp_basename( $path );
		$original_file = preg_replace( '/-\d+x\d+(?=\.[^.]+$)/', '', $file );

		if ( ! is_string( $original_file ) || $original_file === $file ) {
			return 0;
		}

		$original_url = home_url( trailingslashit( dirname( $path ) ) . $original_file );

		return (int) attachment_url_to_postid( $original_url );
	}

	/**
	 * Link attachment to a material.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $material_id   Material ID.
	 */
	private static function link_attachment_to_material( $attachment_id, $material_id ) {
		$attachment_id = absint( $attachment_id );
		$material_id   = absint( $material_id );

		if ( ! $attachment_id || ! $material_id ) {
			return;
		}

		$material_ids = self::get_linked_material_ids( $attachment_id );

		if ( in_array( $material_id, $material_ids, true ) ) {
			return;
		}

		$material_ids[] = $material_id;
		update_post_meta( $attachment_id, self::ATTACHMENT_MATERIALS_META, $material_ids );
	}

	/**
	 * Unlink attachment from a material.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $material_id   Material ID.
	 */
	private static function unlink_attachment_from_material( $attachment_id, $material_id ) {
		$attachment_id = absint( $attachment_id );
		$material_id   = absint( $material_id );

		if ( ! $attachment_id || ! $material_id ) {
			return;
		}

		$material_ids = array_values(
			array_diff(
				self::get_linked_material_ids( $attachment_id ),
				array( $material_id )
			)
		);

		if ( empty( $material_ids ) ) {
			delete_post_meta( $attachment_id, self::ATTACHMENT_MATERIALS_META );
			return;
		}

		update_post_meta( $attachment_id, self::ATTACHMENT_MATERIALS_META, $material_ids );
	}

	/**
	 * Stream an attachment file to the browser.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	private static function serve_attachment_file( $attachment_id ) {
		$path = get_attached_file( $attachment_id );

		if ( ! $path || ! is_readable( $path ) ) {
			wp_die(
				esc_html__( 'Файл не найден.', 'art-lms' ),
				esc_html__( 'Ошибка', 'art-lms' ),
				array( 'response' => 404 )
			);
		}

		$mime  = get_post_mime_type( $attachment_id );
		$size  = (int) filesize( $path );
		$range = self::parse_byte_range( $size );

		if ( false === $range ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}

		nocache_headers();

		// iOS Safari plays <video>/<audio> only when the server honours byte ranges.
		header( 'Accept-Ranges: bytes' );

		if ( $mime ) {
			header( 'Content-Type: ' . $mime );
		}

		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( wp_basename( $path ) ) . '"' );

		list( $start, $end, $is_partial ) = $range;

		$length = $end - $start + 1;

		if ( $is_partial ) {
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}

		header( 'Content-Length: ' . (string) $length );

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'HEAD' === $method || $length < 1 ) {
			exit;
		}

		self::stream_file_range( $path, $start, $length );
		exit;
	}

	/**
	 * Parse a single "Range: bytes=…" request header.
	 *
	 * @param int $size File size in bytes.
	 * @return array{0:int,1:int,2:bool}|false [start, end, is_partial] or false when unsatisfiable.
	 */
	private static function parse_byte_range( $size ) {
		$full = array( 0, max( 0, $size - 1 ), false );

		if ( empty( $_SERVER['HTTP_RANGE'] ) || $size < 1 ) {
			return $full;
		}

		$header = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) );

		// Multiple ranges are not supported: fall back to the whole file.
		if ( ! preg_match( '/^bytes=(\d*)-(\d*)$/', $header, $matches ) ) {
			return $full;
		}

		if ( '' === $matches[1] && '' === $matches[2] ) {
			return false;
		}

		if ( '' === $matches[1] ) {
			$suffix = (int) $matches[2];

			if ( $suffix < 1 ) {
				return false;
			}

			return array( max( 0, $size - $suffix ), $size - 1, true );
		}

		$start = (int) $matches[1];
		$end   = '' === $matches[2] ? $size - 1 : min( (int) $matches[2], $size - 1 );

		if ( $start >= $size || $start > $end ) {
			return false;
		}

		return array( $start, $end, true );
	}

	/**
	 * Send part of a file to the browser in chunks.
	 *
	 * @param string $path   Absolute file path.
	 * @param int    $start  First byte.
	 * @param int    $length Number of bytes.
	 */
	private static function stream_file_range( $path, $start, $length ) {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary file streaming with byte ranges.
		$handle = fopen( $path, 'rb' );

		if ( ! $handle ) {
			return;
		}

		if ( $start > 0 ) {
			fseek( $handle, $start );
		}

		$remaining = $length;

		while ( $remaining > 0 && ! feof( $handle ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Binary file streaming with byte ranges.
			$chunk = fread( $handle, (int) min( 65536, $remaining ) );

			if ( false === $chunk || '' === $chunk ) {
				break;
			}

			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw binary file contents.
			$remaining -= strlen( $chunk );
			flush();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Binary file streaming with byte ranges.
		fclose( $handle );
	}
}
