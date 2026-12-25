<?php
/**
 * Auto-embed VK and Rutube video links across the site.
 *
 * WordPress already turns a YouTube or Vimeo URL into a player. VK and Rutube
 * are not in that list, so a pasted link stays a link. While ART LMS is active,
 * a standalone VK or Rutube video URL becomes the service player.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Embeds
 */
class Art_LMS_Embeds {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_handlers' ), 20 );
		add_filter( 'the_content', array( __CLASS__, 'convert_content' ), 12 );
		add_filter( 'widget_text_content', array( __CLASS__, 'convert_content' ), 12 );
		add_filter( 'widget_block_content', array( __CLASS__, 'convert_content' ), 12 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Register classic embed handlers so [embed] and the editor preview work.
	 */
	public static function register_handlers() {
		wp_embed_register_handler(
			'art_lms_rutube',
			'#^https?://(?:www\.)?rutube\.ru/#i',
			array( __CLASS__, 'handle_embed' )
		);

		wp_embed_register_handler(
			'art_lms_vk',
			'#^https?://(?:(?:m|www)\.)?(?:vk\.com|vk\.ru|vkvideo\.ru)/#i',
			array( __CLASS__, 'handle_embed' )
		);
	}

	/**
	 * Embed handler callback.
	 *
	 * @param array  $matches Regex matches.
	 * @param array  $attr    Embed attributes.
	 * @param string $url     Matched URL.
	 * @param array  $rawattr Raw attributes.
	 * @return string|false Iframe HTML, or false when the URL is not a video.
	 */
	public static function handle_embed( $matches, $attr, $url, $rawattr ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Required embed handler signature.
		unset( $matches, $attr, $rawattr );

		$iframe = self::get_iframe_html( $url );

		return '' !== $iframe ? $iframe : false;
	}

	/**
	 * Replace standalone VK and Rutube video links with players.
	 *
	 * A link is converted only when it is the whole paragraph, the whole embed
	 * wrapper, or a URL on its own line. A link inside a sentence stays a link.
	 *
	 * @param string $content Content HTML.
	 * @return string
	 */
	public static function convert_content( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}

		if ( false === stripos( $content, 'rutube.ru' ) && false === stripos( $content, 'vk.com' ) && false === stripos( $content, 'vk.ru' ) && false === stripos( $content, 'vkvideo.ru' ) ) {
			return $content;
		}

		$converted = preg_replace_callback(
			'#<div([^>]*\bwp-block-embed__wrapper\b[^>]*)>\s*(.*?)\s*</div>#is',
			array( __CLASS__, 'replace_embed_wrapper' ),
			$content
		);

		if ( is_string( $converted ) ) {
			$content = $converted;
		}

		$converted = preg_replace_callback(
			'#<p(?:\s[^>]*)?>\s*(.*?)\s*</p>#is',
			array( __CLASS__, 'replace_paragraph' ),
			$content
		);

		if ( is_string( $converted ) ) {
			$content = $converted;
		}

		$converted = preg_replace_callback(
			'#^(?:\s*)(https?://[^\s<>"\']+)(?:\s*)$#im',
			array( __CLASS__, 'replace_bare_url' ),
			$content
		);

		return is_string( $converted ) ? $converted : $content;
	}

	/**
	 * Enqueue player sizing on the front end.
	 */
	public static function enqueue_assets() {
		if ( is_admin() ) {
			return;
		}

		wp_enqueue_style(
			'art-lms-embeds',
			ART_LMS_PLUGIN_URL . 'assets/css/embeds.css',
			array(),
			ART_LMS_VERSION
		);
	}

	/**
	 * Build player markup for a supported video URL.
	 *
	 * @param string $url Video URL.
	 * @return string Empty string when the URL cannot be embedded.
	 */
	public static function get_player_html( $url ) {
		$iframe = self::get_iframe_html( $url );

		if ( '' === $iframe ) {
			return '';
		}

		$provider = self::get_provider( $url );

		return '<figure class="art-lms-embed art-lms-embed--' . esc_attr( $provider ) . '"><div class="art-lms-embed__player">' . $iframe . '</div></figure>';
	}

	/**
	 * Replace a block embed wrapper that still contains only a video URL.
	 *
	 * @param array<int, string> $matches Regex matches.
	 * @return string
	 */
	private static function replace_embed_wrapper( $matches ) {
		$inner = isset( $matches[2] ) ? trim( wp_strip_all_tags( $matches[2] ) ) : '';
		$url   = self::normalize_standalone_url( $inner );
		$iframe = '' !== $url ? self::get_iframe_html( $url ) : '';

		if ( '' === $iframe ) {
			return $matches[0];
		}

		return '<div' . $matches[1] . '>' . $iframe . '</div>';
	}

	/**
	 * Replace a paragraph that contains only a video URL or a link to it.
	 *
	 * @param array<int, string> $matches Regex matches.
	 * @return string
	 */
	private static function replace_paragraph( $matches ) {
		$url    = self::extract_standalone_url( isset( $matches[1] ) ? $matches[1] : '' );
		$player = '' !== $url ? self::get_player_html( $url ) : '';

		return '' !== $player ? $player : $matches[0];
	}

	/**
	 * Replace a bare video URL that sits on its own line.
	 *
	 * @param array<int, string> $matches Regex matches.
	 * @return string
	 */
	private static function replace_bare_url( $matches ) {
		$url    = isset( $matches[1] ) ? $matches[1] : '';
		$player = self::get_player_html( $url );

		return '' !== $player ? $player : $matches[0];
	}

	/**
	 * Read a URL from paragraph HTML when the paragraph is only that URL.
	 *
	 * @param string $inner Paragraph inner HTML.
	 * @return string
	 */
	private static function extract_standalone_url( $inner ) {
		$inner = trim( (string) $inner );

		if ( '' === $inner ) {
			return '';
		}

		if ( preg_match( '#^<a\s[^>]*href=(["\'])(https?://[^"\']+)\1[^>]*>(.*?)</a>$#is', $inner, $link ) ) {
			$href = html_entity_decode( $link[2], ENT_QUOTES, 'UTF-8' );
			$text = trim( wp_strip_all_tags( $link[3] ) );
			$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );

			if ( ! self::link_text_is_url( $text, $href ) ) {
				return '';
			}

			return self::normalize_standalone_url( $href );
		}

		return self::normalize_standalone_url( html_entity_decode( wp_strip_all_tags( $inner ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Whether visible link text is the same address as the href.
	 *
	 * @param string $text Link text.
	 * @param string $href Link URL.
	 * @return bool
	 */
	private static function link_text_is_url( $text, $href ) {
		if ( '' === $text ) {
			return false;
		}

		if ( ! preg_match( '#^https?://#i', $text ) ) {
			return false;
		}

		return untrailingslashit( $text ) === untrailingslashit( $href );
	}

	/**
	 * Accept a string only when it is a single http(s) URL.
	 *
	 * @param string $value Candidate URL.
	 * @return string
	 */
	private static function normalize_standalone_url( $value ) {
		$value = trim( (string) $value );

		if ( ! preg_match( '#^https?://[^\s<>"\']+$#i', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Provider slug for a URL, or empty string.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function get_provider( $url ) {
		if ( self::parse_rutube_url( $url ) ) {
			return 'rutube';
		}

		if ( self::parse_vk_url( $url ) ) {
			return 'vk';
		}

		return '';
	}

	/**
	 * Build an iframe for a supported video URL.
	 *
	 * @param string $url Video URL.
	 * @return string
	 */
	private static function get_iframe_html( $url ) {
		$url = html_entity_decode( trim( (string) $url ), ENT_QUOTES, 'UTF-8' );

		$rutube = self::parse_rutube_url( $url );
		if ( $rutube ) {
			return self::render_iframe( $rutube['src'], __( 'Видео Rutube', 'art-lms' ) );
		}

		$vk = self::parse_vk_url( $url );
		if ( $vk ) {
			return self::render_iframe( $vk['src'], __( 'Видео VK', 'art-lms' ) );
		}

		return '';
	}

	/**
	 * Render a player iframe.
	 *
	 * @param string $src   Player URL.
	 * @param string $title Accessible title.
	 * @return string
	 */
	private static function render_iframe( $src, $title ) {
		return sprintf(
			'<iframe src="%1$s" title="%2$s" width="720" height="405" allow="autoplay; encrypted-media; fullscreen; picture-in-picture; clipboard-write" allowfullscreen loading="lazy"></iframe>',
			esc_url( $src ),
			esc_attr( $title )
		);
	}

	/**
	 * Parse a Rutube video URL into a player address.
	 *
	 * @param string $url URL.
	 * @return array{src:string}|null
	 */
	private static function parse_rutube_url( $url ) {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['path'] ) ) {
			return null;
		}

		$host = strtolower( (string) $parts['host'] );
		if ( 'rutube.ru' !== $host && 'www.rutube.ru' !== $host ) {
			return null;
		}

		$path = (string) $parts['path'];
		if ( ! preg_match( '#^/(?:video/(?:private/)?|shorts/|live/video/|play/embed/|video/embed/)([A-Za-z0-9]{8,64})/?$#', $path, $match ) ) {
			return null;
		}

		$src = 'https://rutube.ru/play/embed/' . rawurlencode( $match[1] ) . '/';

		if ( ! empty( $parts['query'] ) ) {
			$query = array();
			parse_str( (string) $parts['query'], $query );
			if ( ! empty( $query['p'] ) && is_string( $query['p'] ) && preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $query['p'] ) ) {
				$src = add_query_arg( 'p', $query['p'], $src );
			}
		}

		return array( 'src' => $src );
	}

	/**
	 * Parse a VK video URL into a player address.
	 *
	 * A plain watch link does not contain the player hash. The hash is requested
	 * from VK and cached. If VK does not return one, the player is built from
	 * the owner and video numbers alone.
	 *
	 * @param string $url URL.
	 * @return array{src:string}|null
	 */
	private static function parse_vk_url( $url ) {
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}

		$host = strtolower( (string) $parts['host'] );
		$host = preg_replace( '/^(?:m|www)\./', '', $host );

		if ( ! in_array( $host, array( 'vk.com', 'vk.ru', 'vkvideo.ru' ), true ) ) {
			return null;
		}

		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
		}

		$oid  = '';
		$id   = '';
		$hash = '';

		if ( preg_match( '#/(?:video|clip)(-?\d+)_(\d+)/?$#', $path, $match ) ) {
			$oid = $match[1];
			$id  = $match[2];
		} elseif ( ! empty( $query['z'] ) && is_string( $query['z'] ) && preg_match( '/^(?:video|clip)(-?\d+)_(\d+)/', $query['z'], $match ) ) {
			$oid = $match[1];
			$id  = $match[2];
		} elseif ( false !== stripos( $path, 'video_ext.php' ) && isset( $query['oid'], $query['id'] ) ) {
			$oid = (string) $query['oid'];
			$id  = (string) $query['id'];
			if ( ! empty( $query['hash'] ) && is_string( $query['hash'] ) ) {
				$hash = $query['hash'];
			}
		}

		if ( ! preg_match( '/^-?\d{1,20}$/', $oid ) || ! preg_match( '/^\d{1,20}$/', $id ) ) {
			return null;
		}

		if ( '' !== $hash && ! preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $hash ) ) {
			$hash = '';
		}

		if ( '' === $hash ) {
			$hash = self::fetch_vk_embed_hash( $oid, $id );
		}

		$src = add_query_arg(
			array_filter(
				array(
					'oid'  => $oid,
					'id'   => $id,
					'hd'   => '2',
					'hash' => $hash,
				)
			),
			'https://vk.ru/video_ext.php'
		);

		return array( 'src' => $src );
	}

	/**
	 * Ask VK for the embed hash of a public video.
	 *
	 * @param string $oid Owner ID.
	 * @param string $id  Video ID.
	 * @return string Empty string when VK does not return a hash.
	 */
	private static function fetch_vk_embed_hash( $oid, $id ) {
		$cache_key = 'art_lms_vk_hash_' . md5( $oid . '_' . $id );
		$cached    = get_transient( $cache_key );

		if ( is_string( $cached ) ) {
			return $cached;
		}

		$endpoint = add_query_arg(
			array(
				'url' => 'https://vk.com/video' . $oid . '_' . $id,
				'v'   => '5.199',
			),
			'https://api.vk.com/method/video.getOembed'
		);

		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 5,
			)
		);

		$hash = '';

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$html = '';

			if ( is_array( $body ) && isset( $body['response']['html'] ) && is_string( $body['response']['html'] ) ) {
				$html = $body['response']['html'];
			}

			if ( preg_match( '/\ssrc=["\']([^"\']+)["\']/', $html, $match ) ) {
				$src   = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
				$parts = wp_parse_url( $src );
				$host  = is_array( $parts ) && ! empty( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
				$path  = is_array( $parts ) && ! empty( $parts['path'] ) ? (string) $parts['path'] : '';

				if ( in_array( $host, array( 'vk.com', 'vk.ru', 'vkvideo.ru' ), true ) && false !== stripos( $path, 'video_ext.php' ) && ! empty( $parts['query'] ) ) {
					$query = array();
					parse_str( (string) $parts['query'], $query );

					$same_video = isset( $query['oid'], $query['id'] ) && (string) $query['oid'] === (string) $oid && (string) $query['id'] === (string) $id;
					if ( $same_video && ! empty( $query['hash'] ) && is_string( $query['hash'] ) && preg_match( '/^[A-Za-z0-9_-]{1,128}$/', $query['hash'] ) ) {
						$hash = $query['hash'];
					}
				}
			}
		}

		set_transient( $cache_key, $hash, '' !== $hash ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );

		return $hash;
	}
}
