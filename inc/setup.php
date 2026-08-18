<?php
/**
 * Frontend and theme supports.
 *
 * @package Zerion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register theme capabilities.
 */
function zerion_theme_setup() {
	load_theme_textdomain( 'zerion', ZERION_THEME_PATH . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'align-wide' );
	register_nav_menus(
		array(
			'primary' => __( 'Navegación principal', 'zerion' ),
		)
	);
}
add_action( 'after_setup_theme', 'zerion_theme_setup' );

/**
 * Contact recipient configured for the theme.
 *
 * @return string
 */
function zerion_theme_contact_email() {
	$email = sanitize_email( get_option( 'zerion_theme_contact_email', 'eloy@zerion.es' ) );
	return $email ?: sanitize_email( get_option( 'admin_email' ) );
}

/**
 * Build the browser configuration.
 *
 * @return array<string, mixed>
 */
function zerion_theme_browser_config() {
	$key        = zerion_theme_current_route_key() ?: 'inicio';
	$definition = zerion_theme_route_definition( $key );
	return array(
		'currentRoute' => array(
			'page'   => $definition && ! empty( $definition['page'] ) ? $definition['page'] : 'inicio',
			'detail' => $definition && ! empty( $definition['detail'] ) ? $definition['detail'] : null,
		),
		'routeUrls'    => zerion_theme_route_urls(),
		'routeMeta'    => zerion_theme_route_meta_map(),
		'assetBase'    => untrailingslashit( ZERION_THEME_URL . '/assets' ),
		'restUrl'      => esc_url_raw( rest_url( 'zerion/v1/contact' ) ),
		'contactNonce' => wp_create_nonce( 'zerion_contact' ),
		'contactEmail' => zerion_theme_contact_email(),
	);
}

/**
 * Load the exact application stylesheet and bundled React runtime.
 */
function zerion_theme_enqueue_assets() {
	if ( zerion_theme_is_app_request() ) {
		$css_file = ZERION_THEME_PATH . '/assets/css/app.css';
		$js_file  = ZERION_THEME_PATH . '/assets/js/app.js';
		wp_enqueue_style( 'zerion-fonts', 'https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&family=Sora:wght@400;500;600;700&display=swap', array(), null );
		wp_enqueue_style( 'zerion-app', ZERION_THEME_URL . '/assets/css/app.css', array( 'zerion-fonts' ), is_readable( $css_file ) ? (string) filemtime( $css_file ) : ZERION_THEME_VERSION );
		wp_enqueue_script( 'zerion-app', ZERION_THEME_URL . '/assets/js/app.js', array(), is_readable( $js_file ) ? (string) filemtime( $js_file ) : ZERION_THEME_VERSION, true );
		wp_add_inline_script( 'zerion-app', 'window.ZERION_WP = ' . wp_json_encode( zerion_theme_browser_config(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';', 'before' );
	} else {
		wp_enqueue_style( 'zerion-theme', get_stylesheet_uri(), array(), ZERION_THEME_VERSION );
	}
}
add_action( 'wp_enqueue_scripts', 'zerion_theme_enqueue_assets', 999 );

/**
 * Remove WordPress presentation layers that can alter the application pages.
 */
function zerion_theme_dequeue_core_styles() {
	if ( ! zerion_theme_is_app_request() ) {
		return;
	}
	foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles' ) as $handle ) {
		wp_dequeue_style( $handle );
		wp_deregister_style( $handle );
	}
}
add_action( 'wp_enqueue_scripts', 'zerion_theme_dequeue_core_styles', 100 );

/**
 * Keep the application canvas independent from late plugin layout rules.
 */
function zerion_theme_style_guard() {
	if ( ! zerion_theme_is_app_request() ) {
		return;
	}
	echo '<style id="zerion-style-guard">html,body{min-height:100%}body.zerion-app-page{margin:0!important;padding:0!important;max-width:none!important}body.zerion-app-page #zerion-app{width:100%;min-height:100vh;margin:0!important;padding:0!important;max-width:none!important}body.zerion-app-page #zerion-app,body.zerion-app-page #zerion-app *,body.zerion-app-page #zerion-app *:before,body.zerion-app-page #zerion-app *:after{box-sizing:border-box}</style>' . "\n";
}
add_action( 'wp_head', 'zerion_theme_style_guard', 999 );

/**
 * Add a body marker for the integration stylesheet.
 *
 * @param string[] $classes Body classes.
 * @return string[]
 */
function zerion_theme_body_classes( $classes ) {
	if ( zerion_theme_is_app_request() ) {
		$classes[] = 'zerion-app-page';
		$key       = zerion_theme_current_route_key();
		if ( $key ) {
			$classes[] = 'zerion-wp-route-' . sanitize_html_class( str_replace( '/', '-', $key ) );
		}
	}
	return $classes;
}
add_filter( 'body_class', 'zerion_theme_body_classes' );

/**
 * Hide the frontend admin bar so logged-in previews retain the designed geometry.
 *
 * @param bool $show Existing setting.
 * @return bool
 */
function zerion_theme_front_admin_bar( $show ) {
	return is_admin() ? $show : false;
}
add_filter( 'show_admin_bar', 'zerion_theme_front_admin_bar' );

/**
 * Output lightweight SEO metadata when no major SEO plugin is handling it.
 */
function zerion_theme_head_metadata() {
	if ( ! zerion_theme_is_app_request() ) {
		return;
	}
	$definition = zerion_theme_current_route_definition();
	if ( ! $definition ) {
		return;
	}

	$has_seo_plugin = defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
	if ( $has_seo_plugin ) {
		return;
	}

	$title       = ! empty( $definition['documentTitle'] ) ? $definition['documentTitle'] : get_the_title();
	$description = ! empty( $definition['description'] ) ? $definition['description'] : '';
	$url         = zerion_theme_route_url( $definition['key'] );
	$image       = ZERION_THEME_URL . '/assets/images/og-zerion.jpg';

	if ( $description ) {
		echo '<meta name="description" content="' . esc_attr( $description ) . '">' . "\n";
	}
	echo '<meta property="og:type" content="website">' . "\n";
	echo '<meta property="og:locale" content="es_ES">' . "\n";
	echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
	echo '<meta property="og:description" content="' . esc_attr( $description ) . '">' . "\n";
	echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
	echo '<meta property="og:image" content="' . esc_url( $image ) . '">' . "\n";
	echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
}
add_action( 'wp_head', 'zerion_theme_head_metadata', 4 );

/**
 * Add font connection hints and a theme favicon when WordPress has no Site Icon.
 */
function zerion_theme_resource_hints() {
	if ( ! zerion_theme_is_app_request() ) {
		return;
	}
	echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
	echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
	if ( ! has_site_icon() ) {
		echo '<link rel="icon" href="' . esc_url( ZERION_THEME_URL . '/assets/images/zerion-mark.png' ) . '" sizes="32x32">' . "\n";
	}
}
add_action( 'wp_head', 'zerion_theme_resource_hints', 2 );

/**
 * Remove small legacy head/runtime features that are unnecessary here.
 */
function zerion_theme_clean_head() {
	remove_action( 'wp_head', 'wp_generator' );
	remove_action( 'wp_head', 'rsd_link' );
	remove_action( 'wp_head', 'wlwmanifest_link' );
	remove_action( 'wp_head', 'wp_shortlink_wp_head' );
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
}
add_action( 'init', 'zerion_theme_clean_head' );
