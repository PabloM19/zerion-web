<?php
/**
 * Generic fallback.
 *
 * @package Zerion
 */
get_header();
echo '<main class="zerion-basic-page">';
if ( have_posts() ) {
	while ( have_posts() ) {
		the_post();
		echo '<article><h1>' . esc_html( get_the_title() ) . '</h1>';
		the_content();
		echo '</article>';
	}
} else {
	echo '<h1>' . esc_html__( 'No se ha encontrado contenido.', 'zerion' ) . '</h1>';
}
echo '</main>';
get_footer();
