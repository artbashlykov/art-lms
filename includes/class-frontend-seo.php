<?php
/**
 * Document title and Open Graph for LMS public routes.
 *
 * Virtual checkout/login/password routes leave the main query as the posts
 * index (ART Starter «Блог»), so messengers scrape the wrong preview. Materials
 * redirect guests before bots can read the post title — serve a meta-only shell.
 *
 * @package Art_LMS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Art_LMS_Frontend_Seo
 */
class Art_LMS_Frontend_Seo {

	/**
	 * Cached context for the current request.
	 *
	 * @var array{type:string,title:string,description:string,url:string,image:string}|null
	 */
	private static $context = null;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_document_title' ), 20 );
		add_filter( 'wpseo_title', array( __CLASS__, 'filter_document_title' ), 20 );
		add_filter( 'wpseo_opengraph_title', array( __CLASS__, 'filter_og_title' ), 20 );
		add_filter( 'wpseo_twitter_title', array( __CLASS__, 'filter_og_title' ), 20 );
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'filter_meta_description' ), 20 );
		add_filter( 'wpseo_opengraph_desc', array( __CLASS__, 'filter_meta_description' ), 20 );
		add_filter( 'wpseo_twitter_description', array( __CLASS__, 'filter_meta_description' ), 20 );
		add_filter( 'wpseo_canonical', array( __CLASS__, 'filter_canonical_url' ), 20 );
		add_filter( 'wpseo_opengraph_url', array( __CLASS__, 'filter_canonical_url' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'output_meta_tags' ), 1 );
	}

	/**
	 * Whether the request looks like a social / messenger link-preview crawler.
	 *
	 * @return bool
	 */
	public static function is_link_preview_bot() {
		$ua_raw = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ua     = strtolower( $ua_raw );

		if ( '' === $ua ) {
			return false;
		}

		$needles = array(
			'telegrambot',
			'twitterbot',
			'facebookexternalhit',
			'facebot',
			'linkedinbot',
			'slackbot',
			'discordbot',
			'whatsapp',
			'vkshare',
			'odklbot',
			'skypeuripreview',
			'embedly',
			'quora link preview',
			'pinterest',
			'redditbot',
			'bitlybot',
			'xing-contenttabreceiver',
		);

		foreach ( $needles as $needle ) {
			if ( false !== strpos( $ua, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * For link-preview bots without material access: print SEO shell and exit.
	 *
	 * @param int $material_id Material post ID.
	 * @return bool True when a preview document was served.
	 */
	public static function maybe_serve_material_preview_for_crawler( $material_id ) {
		$material_id = absint( $material_id );

		if ( ! $material_id || ! self::is_link_preview_bot() ) {
			return false;
		}

		$post = get_post( $material_id );

		if ( ! $post instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( 'publish' !== $post->post_status ) {
			return false;
		}

		self::$context = self::build_material_context( $material_id );
		self::serve_preview_document();
	}

	/**
	 * For link-preview bots without course access: print SEO shell and exit.
	 *
	 * @param WP_Post $item        Block or lesson.
	 * @param int     $material_id Material ID.
	 * @return bool True when a preview document was served.
	 */
	public static function maybe_serve_course_item_preview_for_crawler( $item, $material_id ) {
		$material_id = absint( $material_id );

		if ( ! $item instanceof WP_Post || ! $material_id || ! self::is_link_preview_bot() ) {
			return false;
		}

		$material = get_post( $material_id );

		if ( ! $material instanceof WP_Post || Art_LMS_Materials::POST_TYPE !== $material->post_type ) {
			return false;
		}

		if ( 'publish' !== $material->post_status ) {
			return false;
		}

		self::$context = self::build_course_item_context( $item, $material_id, false );
		self::serve_preview_document();
	}

	/**
	 * Print a meta-only preview document and stop.
	 */
	private static function serve_preview_document() {
		if ( ! is_array( self::$context ) ) {
			return;
		}

		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );

		$title       = self::$context['title'];
		$description = self::$context['description'];
		$url         = self::$context['url'];
		$image       = self::$context['image'];
		$site_name   = self::get_site_name();

		echo '<!DOCTYPE html><html ' . get_language_attributes() . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- language_attributes() is escaped by WP.
		echo '<head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
		echo '<title>' . esc_html( self::format_document_title( $title ) ) . '</title>';
		self::print_open_graph_tags( $title, $description, $url, $image, $site_name );
		echo '<meta name="robots" content="noindex,nofollow">';
		echo '</head><body>';
		echo '<h1>' . esc_html( $title ) . '</h1>';

		if ( '' !== $description ) {
			echo '<p>' . esc_html( $description ) . '</p>';
		}

		echo '</body></html>';
		exit;
	}

	/**
	 * Override full document title for LMS routes.
	 *
	 * @param string $title Current title.
	 * @return string
	 */
	public static function filter_document_title( $title ) {
		$context = self::get_context();

		if ( null === $context ) {
			return $title;
		}

		$formatted = self::format_document_title( $context['title'] );

		return '' !== $formatted ? $formatted : $title;
	}

	/**
	 * Open Graph / Twitter title without the site-name suffix when possible.
	 *
	 * @param string $title Current title.
	 * @return string
	 */
	public static function filter_og_title( $title ) {
		$context = self::get_context();

		if ( null === $context || '' === $context['title'] ) {
			return $title;
		}

		return $context['title'];
	}

	/**
	 * Meta / OG description for LMS routes.
	 *
	 * @param string $description Current description.
	 * @return string
	 */
	public static function filter_meta_description( $description ) {
		$context = self::get_context();

		if ( null === $context || '' === $context['description'] ) {
			return $description;
		}

		return $context['description'];
	}

	/**
	 * Canonical / OG URL for LMS routes.
	 *
	 * @param string $url Current URL.
	 * @return string
	 */
	public static function filter_canonical_url( $url ) {
		$context = self::get_context();

		if ( null === $context || '' === $context['url'] ) {
			return $url;
		}

		return $context['url'];
	}

	/**
	 * Print Open Graph tags when Yoast is not handling them.
	 */
	public static function output_meta_tags() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return;
		}

		$context = self::get_context();

		if ( null === $context ) {
			return;
		}

		self::print_open_graph_tags(
			$context['title'],
			$context['description'],
			$context['url'],
			$context['image'],
			self::get_site_name()
		);

		if ( '' !== $context['description'] ) {
			echo '<meta name="description" content="' . esc_attr( $context['description'] ) . '">' . "\n";
		}
	}

	/**
	 * Resolve SEO context for the current front request.
	 *
	 * @return array{type:string,title:string,description:string,url:string,image:string}|null
	 */
	private static function get_context() {
		if ( null !== self::$context ) {
			return self::$context;
		}

		if ( is_admin() ) {
			return null;
		}

		if ( class_exists( 'Art_LMS_Checkout' ) && Art_LMS_Checkout::is_checkout_request() ) {
			self::$context = self::build_checkout_context();
			return self::$context;
		}

		if ( class_exists( 'Art_LMS_Custom_Login' ) && Art_LMS_Custom_Login::is_login_request() && Art_LMS_Custom_Login::is_enabled() ) {
			self::$context = self::build_login_context();
			return self::$context;
		}

		if ( class_exists( 'Art_LMS_Custom_Password' ) && Art_LMS_Custom_Password::is_password_request() && Art_LMS_Custom_Password::is_enabled() ) {
			self::$context = self::build_password_context();
			return self::$context;
		}

		if ( is_singular( Art_LMS_Materials::POST_TYPE ) ) {
			$material_id = get_queried_object_id();

			if ( $material_id && Art_LMS_Materials::user_can_view_material( $material_id ) ) {
				self::$context = self::build_material_context( $material_id );
				return self::$context;
			}
		}

		if ( class_exists( 'Art_LMS_Course_Frontend' ) && Art_LMS_Course_Frontend::is_course_item_request() ) {
			$item        = Art_LMS_Course_Frontend::get_current_item();
			$material_id = Art_LMS_Course_Frontend::get_current_material_id();

			if ( $item instanceof WP_Post && $material_id ) {
				self::$context = self::build_course_item_context( $item, $material_id, true );
				return self::$context;
			}
		}

		return null;
	}

	/**
	 * Checkout title: product name when a button is selected, else form heading.
	 *
	 * @return array{type:string,title:string,description:string,url:string,image:string}
	 */
	private static function build_checkout_context() {
		$button_id = self::get_checkout_button_id();
		$title     = Art_LMS_Settings::get_checkout_form_title();
		$description = '';
		$image       = '';

		if ( $button_id && '' === Art_LMS_Payment_Buttons::get_checkout_unavailable_reason( $button_id ) ) {
			$product_name = Art_LMS_Payment_Buttons::get_product_name( $button_id );

			if ( '' !== $product_name ) {
				$title = $product_name;
			}

			$meta = Art_LMS_Payment_Buttons::get_meta( $button_id );
			$bits = array();

			if ( $product_name ) {
				$bits[] = $product_name;
			}

			if ( ! empty( $meta['price'] ) ) {
				$bits[] = Art_LMS_Payment_Buttons::format_price( $meta['price'] );
			}

			$access_label = Art_LMS_Payment_Buttons::get_checkout_access_label_for_meta( $meta );

			if ( '' !== $access_label ) {
				$bits[] = $access_label;
			}

			$description = implode( ' — ', $bits );

			$thumb_id = (int) get_post_thumbnail_id( $button_id );

			if ( $thumb_id ) {
				$image = (string) wp_get_attachment_image_url( $thumb_id, 'large' );
			}
		}

		$url = Art_LMS_Settings::get_checkout_url( $button_id );

		if ( ! $url ) {
			$url = home_url( '/' );
		}

		return array(
			'type'        => 'checkout',
			'title'       => $title,
			'description' => $description,
			'url'         => $url,
			'image'       => $image,
		);
	}

	/**
	 * @return array{type:string,title:string,description:string,url:string,image:string}
	 */
	private static function build_login_context() {
		$form = Art_LMS_Settings::get_login_form();
		$title = trim( (string) ( $form['title_text'] ?? '' ) );

		if ( '' === $title ) {
			$title = __( 'Вход', 'art-lms' );
		}

		$description = '';

		if ( 'yes' === ( $form['subtitle_enabled'] ?? 'no' ) ) {
			$description = trim( (string) ( $form['subtitle_text'] ?? '' ) );
		}

		$url = Art_LMS_Custom_Login::get_url();

		return array(
			'type'        => 'login',
			'title'       => $title,
			'description' => $description,
			'url'         => $url ? $url : home_url( '/' ),
			'image'       => '',
		);
	}

	/**
	 * @return array{type:string,title:string,description:string,url:string,image:string}
	 */
	private static function build_password_context() {
		$mode  = Art_LMS_Custom_Password::get_current_mode();
		$lost  = Art_LMS_Settings::get_password_lost_form();
		$reset = Art_LMS_Settings::get_password_reset_form();

		if ( 'reset' === $mode ) {
			$title       = trim( (string) ( $reset['title_text'] ?? '' ) );
			$description = ( 'yes' === ( $reset['subtitle_enabled'] ?? 'no' ) )
				? trim( (string) ( $reset['subtitle_text'] ?? '' ) )
				: '';

			if ( '' === $title ) {
				$title = __( 'Новый пароль', 'art-lms' );
			}
		} else {
			$title       = trim( (string) ( $lost['title_text'] ?? '' ) );
			$description = ( 'yes' === ( $lost['subtitle_enabled'] ?? 'no' ) )
				? trim( (string) ( $lost['subtitle_text'] ?? '' ) )
				: '';

			if ( '' === $title ) {
				$title = __( 'Сброс пароля', 'art-lms' );
			}
		}

		$url = Art_LMS_Custom_Password::get_lostpassword_url();

		return array(
			'type'        => 'password',
			'title'       => $title,
			'description' => $description,
			'url'         => $url ? $url : home_url( '/' ),
			'image'       => '',
		);
	}

	/**
	 * Public SEO fields for a material (no paid body content).
	 *
	 * @param int $material_id Material ID.
	 * @return array{type:string,title:string,description:string,url:string,image:string}
	 */
	private static function build_material_context( $material_id ) {
		$material_id = absint( $material_id );
		$title       = get_the_title( $material_id );
		$title       = is_string( $title ) ? trim( $title ) : '';

		if ( '' === $title ) {
			$title = __( 'Материал', 'art-lms' );
		}

		$description = self::get_material_public_description( $material_id );
		$url         = Art_LMS_Materials::get_url( $material_id );
		$image       = '';
		$thumb_id    = (int) get_post_thumbnail_id( $material_id );

		if ( $thumb_id ) {
			$image = (string) wp_get_attachment_image_url( $thumb_id, 'large' );
		}

		return array(
			'type'        => 'material',
			'title'       => $title,
			'description' => $description,
			'url'         => $url ? $url : home_url( '/' ),
			'image'       => $image,
		);
	}

	/**
	 * Public SEO fields for a block or lesson. Never uses the paid body.
	 *
	 * @param WP_Post $item         Block or lesson.
	 * @param int     $material_id  Material ID.
	 * @param bool    $allow_item_title Whether the published item title may be shown.
	 * @return array{type:string,title:string,description:string,url:string,image:string}
	 */
	private static function build_course_item_context( $item, $material_id, $allow_item_title ) {
		$context = self::build_material_context( $material_id );
		$url     = class_exists( 'Art_LMS_Course_Frontend' ) ? Art_LMS_Course_Frontend::get_item_url( (int) $item->ID ) : '';

		if ( $allow_item_title && 'publish' === $item->post_status ) {
			$title = get_the_title( $item );
			$title = is_string( $title ) ? trim( $title ) : '';

			if ( '' !== $title ) {
				$context['title'] = $title;
			}
		}

		$context['type'] = 'course-item';
		$context['url']  = $url ? $url : $context['url'];

		return $context;
	}

	/**
	 * Safe public description: excerpt only, never full protected content.
	 *
	 * @param int $material_id Material ID.
	 * @return string
	 */
	private static function get_material_public_description( $material_id ) {
		$raw = get_post_field( 'post_excerpt', $material_id );

		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			return self::normalize_description( $raw );
		}

		$title = get_the_title( $material_id );
		$title = is_string( $title ) ? trim( $title ) : '';

		if ( '' === $title ) {
			return '';
		}

		/* translators: %s: material title */
		return sprintf( __( 'Материал «%s»', 'art-lms' ), $title );
	}

	/**
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function normalize_description( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = preg_replace( '/\s+/u', ' ', $text );
		$text = is_string( $text ) ? trim( $text ) : '';

		if ( '' === $text ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, 300 );
		}

		return substr( $text, 0, 300 );
	}

	/**
	 * @return int
	 */
	private static function get_checkout_button_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public shareable checkout query arg.
		if ( empty( $_GET[ Art_LMS_Payment_Buttons::CHECKOUT_QUERY_ARG ] ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public shareable checkout query arg.
		return absint( wp_unslash( $_GET[ Art_LMS_Payment_Buttons::CHECKOUT_QUERY_ARG ] ) );
	}

	/**
	 * @param string $title Page title without site name.
	 * @return string
	 */
	private static function format_document_title( $title ) {
		$title = trim( (string) $title );

		if ( '' === $title ) {
			return '';
		}

		$site = self::get_site_name();

		if ( '' === $site || 0 === strcasecmp( $title, $site ) ) {
			return $title;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress title separator filter.
		$sep = apply_filters( 'document_title_separator', '-' );
		$sep = is_string( $sep ) && '' !== $sep ? $sep : '-';

		return $title . ' ' . $sep . ' ' . $site;
	}

	/**
	 * @return string
	 */
	private static function get_site_name() {
		return trim( (string) get_bloginfo( 'name', 'display' ) );
	}

	/**
	 * Echo Open Graph (+ Twitter) tags.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
	 * @param string $url         Canonical URL.
	 * @param string $image       Image URL.
	 * @param string $site_name   Site name.
	 */
	private static function print_open_graph_tags( $title, $description, $url, $image, $site_name ) {
		$title = trim( (string) $title );

		if ( '' === $title ) {
			return;
		}

		echo '<meta property="og:type" content="website">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";

		if ( '' !== $description ) {
			echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n";
		}

		if ( '' !== $url ) {
			echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
		}

		if ( '' !== $site_name ) {
			echo '<meta property="og:site_name" content="' . esc_attr( $site_name ) . '">' . "\n";
		}

		if ( '' !== $image ) {
			echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
		}

		echo '<meta name="twitter:card" content="' . esc_attr( '' !== $image ? 'summary_large_image' : 'summary' ) . '">' . "\n";
		echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";

		if ( '' !== $description ) {
			echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '">' . "\n";
		}

		if ( '' !== $image ) {
			echo '<meta name="twitter:image" content="' . esc_url( $image ) . '">' . "\n";
		}
	}
}
