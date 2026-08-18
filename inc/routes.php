<?php
/**
 * Route pages, SEO metadata and prerendered application output.
 *
 * @package Zerion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load the generated route catalogue.
 *
 * @return array<int, array<string, mixed>>
 */
function zerion_theme_route_definitions() {
	static $definitions = null;
	if ( null !== $definitions ) {
		return $definitions;
	}

	$file = ZERION_THEME_PATH . '/config/routes.json';
	if ( ! is_readable( $file ) ) {
		$definitions = array();
		return $definitions;
	}

	$decoded     = json_decode( (string) file_get_contents( $file ), true );
	$definitions = is_array( $decoded ) ? $decoded : array();
	return $definitions;
}

/**
 * Find one route definition.
 *
 * @param string $key Route key.
 * @return array<string, mixed>|null
 */
function zerion_theme_route_definition( $key ) {
	foreach ( zerion_theme_route_definitions() as $definition ) {
		if ( isset( $definition['key'] ) && $definition['key'] === $key ) {
			return $definition;
		}
	}
	return null;
}

/**
 * Convert a route key to the token used in prerendered HTML.
 *
 * @param string $key Route key.
 * @return string
 */
function zerion_theme_route_token( $key ) {
	$token = preg_replace( '/[^A-Za-z0-9]+/', '_', strtoupper( $key ) );
	return '__ZERION_ROUTE_URL_' . trim( (string) $token, '_' ) . '__';
}

/**
 * Convert a route key to its prerender fragment filename.
 *
 * @param string $key Route key.
 * @return string
 */
function zerion_theme_fragment_filename( $key ) {
	$filename = preg_replace( '/[^A-Za-z0-9]+/', '--', $key );
	return strtolower( trim( (string) $filename, '-' ) ) . '.html';
}

/**
 * Get managed page IDs.
 *
 * @return array<string, int>
 */
function zerion_theme_route_page_ids() {
	$value = get_option( 'zerion_theme_route_pages', array() );
	return is_array( $value ) ? array_map( 'absint', $value ) : array();
}

/**
 * Locate an existing managed page by route metadata.
 *
 * @param string $key Route key.
 * @return int
 */
function zerion_theme_find_route_page( $key ) {
	$pages = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_zerion_route_key',
			'meta_value'     => $key,
			'no_found_rows'  => true,
		)
	);
	return empty( $pages ) ? 0 : absint( $pages[0] );
}

/**
 * Create or repair every WordPress page required by the application.
 *
 * @param bool $force Whether to refresh managed titles and excerpts.
 * @return array<string, int>|WP_Error
 */
function zerion_theme_sync_pages( $force = false ) {
	$definitions = zerion_theme_route_definitions();
	if ( empty( $definitions ) ) {
		return new WP_Error( 'zerion_routes_missing', __( 'No se ha encontrado el catálogo de rutas del tema.', 'zerion' ) );
	}

	$stored = zerion_theme_route_page_ids();
	$ids    = array();

	foreach ( $definitions as $definition ) {
		$key = isset( $definition['key'] ) ? sanitize_text_field( $definition['key'] ) : '';
		if ( '' === $key ) {
			continue;
		}

		$parent_key = isset( $definition['parentKey'] ) ? sanitize_text_field( $definition['parentKey'] ) : '';
		$parent_id  = $parent_key && isset( $ids[ $parent_key ] ) ? absint( $ids[ $parent_key ] ) : 0;
		$slug       = ! empty( $definition['detail'] ) ? sanitize_title( $definition['detail'] ) : sanitize_title( $definition['page'] );
		$title      = isset( $definition['wpTitle'] ) ? sanitize_text_field( $definition['wpTitle'] ) : $slug;
		$excerpt    = isset( $definition['description'] ) ? sanitize_textarea_field( $definition['description'] ) : '';
		$page_id    = isset( $stored[ $key ] ) && get_post( $stored[ $key ] ) ? absint( $stored[ $key ] ) : 0;

		if ( ! $page_id ) {
			$page_id = zerion_theme_find_route_page( $key );
		}

		if ( ! $page_id && 'inicio' !== $key ) {
			$path     = isset( $definition['path'] ) ? trim( sanitize_text_field( $definition['path'] ), '/' ) : '';
			$existing = $path ? get_page_by_path( $path, OBJECT, 'page' ) : null;
			$page_id  = $existing instanceof WP_Post ? (int) $existing->ID : 0;
		}

		if ( ! $page_id && 'inicio' === $key ) {
			$existing = get_page_by_path( 'inicio', OBJECT, 'page' );
			$page_id  = $existing instanceof WP_Post ? (int) $existing->ID : 0;
		}

		$post_data = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_parent'  => $parent_id,
			'post_excerpt' => $excerpt,
			'menu_order'   => isset( $definition['menuOrder'] ) ? absint( $definition['menuOrder'] ) : 0,
		);

		if ( $page_id ) {
			$post_data['ID'] = $page_id;
			if ( ! $force ) {
				$current = get_post( $page_id );
				if ( $current instanceof WP_Post ) {
					$post_data['post_title']   = $current->post_title ?: $title;
					$post_data['post_excerpt'] = $current->post_excerpt ?: $excerpt;
				}
			}
			$result = wp_update_post( wp_slash( $post_data ), true );
		} else {
			$post_data['post_content'] = '<!-- Zerion route: ' . esc_html( $key ) . ' -->\n<p>' . esc_html( $excerpt ) . '</p>';
			$result                    = wp_insert_post( wp_slash( $post_data ), true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$page_id     = absint( $result );
		$ids[ $key ] = $page_id;
		update_post_meta( $page_id, '_zerion_route_key', $key );
		update_post_meta( $page_id, '_zerion_route_page', sanitize_key( $definition['page'] ) );
		update_post_meta( $page_id, '_zerion_route_detail', isset( $definition['detail'] ) ? sanitize_title( $definition['detail'] ) : '' );
		update_post_meta( $page_id, '_zerion_noindex', ! empty( $definition['noindex'] ) ? '1' : '0' );
		update_post_meta( $page_id, '_wp_page_template', 'templates/zerion-app.php' );
	}

	update_option( 'zerion_theme_route_pages', $ids, false );

	if ( isset( $ids['inicio'] ) ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', absint( $ids['inicio'] ) );
	}

	if ( '' === (string) get_option( 'permalink_structure' ) ) {
		update_option( 'permalink_structure', '/%postname%/' );
	}

	flush_rewrite_rules();
	return $ids;
}

/**
 * Run initial setup when the theme is activated.
 */
function zerion_theme_after_switch() {
	zerion_theme_sync_pages( false );
}
add_action( 'after_switch_theme', 'zerion_theme_after_switch' );

/**
 * Resolve one route URL from its managed page.
 *
 * @param string $key Route key.
 * @return string
 */
function zerion_theme_route_url( $key ) {
	$ids = zerion_theme_route_page_ids();
	if ( isset( $ids[ $key ] ) && get_post( $ids[ $key ] ) ) {
		$url = get_permalink( $ids[ $key ] );
		if ( $url ) {
			return $url;
		}
	}

	$definition = zerion_theme_route_definition( $key );
	if ( ! $definition ) {
		return home_url( '/' );
	}

	$path = isset( $definition['path'] ) ? trim( (string) $definition['path'], '/' ) : '';
	return $path ? home_url( '/' . $path . '/' ) : home_url( '/' );
}

/**
 * Map every route to its public URL.
 *
 * @return array<string, string>
 */
function zerion_theme_route_urls() {
	$urls = array();
	foreach ( zerion_theme_route_definitions() as $definition ) {
		if ( ! empty( $definition['key'] ) ) {
			$urls[ $definition['key'] ] = zerion_theme_route_url( $definition['key'] );
		}
	}
	return $urls;
}

/**
 * Determine the current application route.
 *
 * @return string
 */
function zerion_theme_current_route_key() {
	if ( is_front_page() ) {
		return 'inicio';
	}

	$post_id = get_queried_object_id();
	if ( $post_id ) {
		$key = (string) get_post_meta( $post_id, '_zerion_route_key', true );
		if ( $key ) {
			return $key;
		}
	}

	return '';
}

/**
 * Whether the current request should use the Zerion application shell.
 *
 * @return bool
 */
function zerion_theme_is_app_request() {
	return '' !== zerion_theme_current_route_key();
}

/**
 * Get current route definition.
 *
 * @return array<string, mixed>|null
 */
function zerion_theme_current_route_definition() {
	$key = zerion_theme_current_route_key();
	return $key ? zerion_theme_route_definition( $key ) : null;
}

/**
 * Build metadata consumed by the client-side router.
 *
 * @return array<string, array<string, mixed>>
 */
function zerion_theme_route_meta_map() {
	$map = array();
	foreach ( zerion_theme_route_definitions() as $definition ) {
		if ( empty( $definition['key'] ) ) {
			continue;
		}
		$key         = $definition['key'];
		$map[ $key ] = array(
			'title'       => isset( $definition['documentTitle'] ) ? $definition['documentTitle'] : $definition['wpTitle'],
			'description' => isset( $definition['description'] ) ? $definition['description'] : '',
			'canonical'   => zerion_theme_route_url( $key ),
			'noindex'     => ! empty( $definition['noindex'] ),
		);
	}
	return $map;
}

/**
 * Render the prerendered application and leave it ready for React hydration.
 */
function zerion_theme_render_app() {
	$key        = zerion_theme_current_route_key() ?: 'inicio';
	$fragment   = ZERION_THEME_PATH . '/prerender/' . zerion_theme_fragment_filename( $key );
	$html       = is_readable( $fragment ) ? (string) file_get_contents( $fragment ) : '';
	$asset_base = trailingslashit( ZERION_THEME_URL . '/assets' );
	$email      = zerion_theme_contact_email();

	if ( $html ) {
		$html = str_replace( '__ZERION_ASSET_BASE__/', $asset_base, $html );
		$html = str_replace( '__ZERION_ASSET_BASE__', untrailingslashit( $asset_base ), $html );
		$html = str_replace( '__ZERION_CONTACT_EMAIL__', $email, $html );
		foreach ( zerion_theme_route_urls() as $route_key => $url ) {
			$html = str_replace( zerion_theme_route_token( $route_key ), esc_url( $url ), $html );
		}
	}

	echo '<div id="zerion-app" data-route-key="' . esc_attr( $key ) . '">';
	// The fragment is generated from the theme source and only receives escaped substitutions above.
	echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo '</div>';
	echo '<noscript><style>.reveal{opacity:1!important;transform:none!important}.scroll-progress,.floating-cta{display:none!important}</style></noscript>';
}

/**
 * Force exact titles on direct page loads.
 *
 * @param string $title Existing title.
 * @return string
 */
function zerion_theme_document_title( $title ) {
	$definition = zerion_theme_current_route_definition();
	if ( $definition && ! empty( $definition['documentTitle'] ) ) {
		return $definition['documentTitle'];
	}
	return $title;
}
add_filter( 'pre_get_document_title', 'zerion_theme_document_title', 20 );

/**
 * Add route-aware robots rules.
 *
 * @param array<string, bool|string> $robots Robots directives.
 * @return array<string, bool|string>
 */
function zerion_theme_robots( $robots ) {
	$definition = zerion_theme_current_route_definition();
	if ( $definition && ! empty( $definition['noindex'] ) ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
	}
	return $robots;
}
add_filter( 'wp_robots', 'zerion_theme_robots' );

/**
 * Keep intentionally non-indexable routing parents out of the core sitemap.
 *
 * @param array<string, mixed> $args Query arguments.
 * @param string               $post_type Post type.
 * @return array<string, mixed>
 */
function zerion_theme_sitemap_args( $args, $post_type ) {
	if ( 'page' !== $post_type ) {
		return $args;
	}

	$ids     = zerion_theme_route_page_ids();
	$exclude = array();
	foreach ( zerion_theme_route_definitions() as $definition ) {
		if ( ! empty( $definition['noindex'] ) && isset( $ids[ $definition['key'] ] ) ) {
			$exclude[] = absint( $ids[ $definition['key'] ] );
		}
	}
	if ( $exclude ) {
		$args['post__not_in'] = array_values( array_unique( array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $exclude ) ) );
	}
	return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'zerion_theme_sitemap_args', 10, 2 );
