<?php
/**
 * 404 page.
 *
 * @package Zerion
 */
get_header();
?>
<main class="zerion-basic-page">
	<p class="eyebrow"><?php esc_html_e( 'Error 404', 'zerion' ); ?></p>
	<h1><?php esc_html_e( 'Esta ruta no existe.', 'zerion' ); ?></h1>
	<p><a href="<?php echo esc_url( zerion_theme_route_url( 'inicio' ) ); ?>"><?php esc_html_e( 'Volver al inicio', 'zerion' ); ?></a></p>
</main>
<?php get_footer(); ?>
