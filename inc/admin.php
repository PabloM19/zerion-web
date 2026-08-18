<?php
/**
 * Theme setup screen.
 *
 * @package Zerion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the appearance submenu.
 */
function zerion_theme_admin_menu() {
	add_theme_page( __( 'Configuración de Zerion', 'zerion' ), __( 'Zerion', 'zerion' ), 'manage_options', 'zerion-theme', 'zerion_theme_admin_page' );
}
add_action( 'admin_menu', 'zerion_theme_admin_menu' );

/**
 * Render theme configuration.
 */
function zerion_theme_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$ids = zerion_theme_route_page_ids();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Configuración del tema Zerion', 'zerion' ); ?></h1>
		<?php if ( isset( $_GET['zerion-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configuración guardada.', 'zerion' ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Las rutas se crean como páginas reales de WordPress y la interfaz se sirve con HTML prerenderizado más hidratación React.', 'zerion' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="zerion_save_theme_settings">
			<?php wp_nonce_field( 'zerion_save_theme_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="zerion_contact_email"><?php esc_html_e( 'Email receptor', 'zerion' ); ?></label></th>
					<td><input class="regular-text" type="email" id="zerion_contact_email" name="zerion_contact_email" value="<?php echo esc_attr( zerion_theme_contact_email() ); ?>" required><p class="description"><?php esc_html_e( 'Las solicitudes se guardan en WordPress y se notifican a este email mediante wp_mail.', 'zerion' ); ?></p></td>
				</tr>
			</table>
			<?php submit_button( __( 'Guardar configuración', 'zerion' ) ); ?>
		</form>
		<hr>
		<h2><?php esc_html_e( 'Páginas y rutas', 'zerion' ); ?></h2>
		<p><?php printf( esc_html__( '%1$d de %2$d rutas están vinculadas a una página.', 'zerion' ), count( $ids ), count( zerion_theme_route_definitions() ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="zerion_sync_theme_pages">
			<?php wp_nonce_field( 'zerion_sync_theme_pages' ); ?>
			<?php submit_button( __( 'Crear o reparar todas las páginas', 'zerion' ), 'secondary' ); ?>
		</form>
		<table class="widefat striped" style="margin-top:18px">
			<thead><tr><th><?php esc_html_e( 'Ruta', 'zerion' ); ?></th><th><?php esc_html_e( 'Página', 'zerion' ); ?></th><th><?php esc_html_e( 'Estado', 'zerion' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( zerion_theme_route_definitions() as $definition ) :
				$key     = $definition['key'];
				$page_id = isset( $ids[ $key ] ) ? absint( $ids[ $key ] ) : 0;
				?>
				<tr>
					<td><code><?php echo esc_html( '/' . ( $definition['path'] ?: '' ) ); ?></code></td>
					<td><?php echo $page_id ? '<a href="' . esc_url( get_edit_post_link( $page_id ) ) . '">' . esc_html( get_the_title( $page_id ) ) . '</a>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
					<td><?php echo $page_id && get_post( $page_id ) ? esc_html__( 'Correcta', 'zerion' ) : esc_html__( 'Pendiente', 'zerion' ); ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * Save contact settings.
 */
function zerion_theme_save_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos suficientes.', 'zerion' ) );
	}
	check_admin_referer( 'zerion_save_theme_settings' );
	$email = isset( $_POST['zerion_contact_email'] ) ? sanitize_email( wp_unslash( $_POST['zerion_contact_email'] ) ) : '';
	if ( $email ) {
		update_option( 'zerion_theme_contact_email', $email, false );
	}
	wp_safe_redirect( add_query_arg( 'zerion-updated', '1', admin_url( 'themes.php?page=zerion-theme' ) ) );
	exit;
}
add_action( 'admin_post_zerion_save_theme_settings', 'zerion_theme_save_settings' );

/**
 * Repair managed pages on demand.
 */
function zerion_theme_repair_pages() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'No tienes permisos suficientes.', 'zerion' ) );
	}
	check_admin_referer( 'zerion_sync_theme_pages' );
	zerion_theme_sync_pages( true );
	wp_safe_redirect( add_query_arg( 'zerion-updated', '1', admin_url( 'themes.php?page=zerion-theme' ) ) );
	exit;
}
add_action( 'admin_post_zerion_sync_theme_pages', 'zerion_theme_repair_pages' );
