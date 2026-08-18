<?php
/**
 * Page fallback.
 *
 * @package Zerion
 */
get_header();
if ( zerion_theme_is_app_request() ) {
	zerion_theme_render_app();
} else {
	while ( have_posts() ) {
		the_post();
		echo '<main class="zerion-basic-page"><h1>' . esc_html( get_the_title() ) . '</h1>';
		the_content();
		echo '</main>';
	}
}
get_footer();
