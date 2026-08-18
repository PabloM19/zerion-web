<?php
/**
 * Functional contact forms and private lead storage.
 *
 * @package Zerion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register a private admin-only record for every valid submission.
 */
function zerion_theme_register_leads() {
	register_post_type(
		'zerion_lead',
		array(
			'labels' => array(
				'name'          => __( 'Solicitudes', 'zerion' ),
				'singular_name' => __( 'Solicitud', 'zerion' ),
				'menu_name'     => __( 'Solicitudes', 'zerion' ),
				'all_items'     => __( 'Todas las solicitudes', 'zerion' ),
				'edit_item'     => __( 'Ver solicitud', 'zerion' ),
			),
			'public'              => false,
			'publicly_queryable'  => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'menu_icon'           => 'dashicons-email-alt',
			'supports'            => array( 'title' ),
			'capability_type'     => 'post',
			'map_meta_cap'        => true,
		)
	);
}
add_action( 'init', 'zerion_theme_register_leads' );

/**
 * Register the public form endpoint.
 */
function zerion_theme_register_contact_endpoint() {
	register_rest_route(
		'zerion/v1',
		'/contact',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'zerion_theme_handle_contact',
			'permission_callback' => '__return_true',
		)
	);
}
add_action( 'rest_api_init', 'zerion_theme_register_contact_endpoint' );

/**
 * Return a privacy-preserving rate-limit key.
 *
 * @return string
 */
function zerion_theme_rate_key() {
	$ip = '';
	foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' ) as $header ) {
		if ( ! empty( $_SERVER[ $header ] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) );
			break;
		}
	}
	if ( false !== strpos( $ip, ',' ) ) {
		$ip = trim( explode( ',', $ip )[0] );
	}
	return 'zerion_contact_' . substr( hash_hmac( 'sha256', $ip ?: 'unknown', wp_salt( 'nonce' ) ), 0, 32 );
}

/**
 * Validate same-origin browser requests when an Origin header is available.
 *
 * @return bool
 */
function zerion_theme_contact_origin_is_valid() {
	$origin = get_http_origin();
	if ( ! $origin ) {
		return true;
	}
	$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
	$site_host   = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	return $origin_host && $site_host && strtolower( $origin_host ) === strtolower( $site_host );
}

/**
 * Process one submission.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response|WP_Error
 */
function zerion_theme_handle_contact( WP_REST_Request $request ) {
	if ( ! zerion_theme_contact_origin_is_valid() ) {
		return new WP_Error( 'zerion_origin', __( 'Origen de formulario no válido.', 'zerion' ), array( 'status' => 403 ) );
	}

	$data = $request->get_json_params();
	if ( ! is_array( $data ) ) {
		return new WP_Error( 'zerion_payload', __( 'La solicitud no contiene datos válidos.', 'zerion' ), array( 'status' => 400 ) );
	}

	// Honeypot and minimum completion time: answer bots as if accepted without storing anything.
	$honeypot  = isset( $data['website'] ) ? trim( sanitize_text_field( $data['website'] ) ) : '';
	$started   = isset( $data['startedAt'] ) ? (float) $data['startedAt'] : 0;
	$elapsed   = $started > 0 ? ( microtime( true ) * 1000 ) - $started : 9999;
	if ( $honeypot || $elapsed < 1200 ) {
		return new WP_REST_Response( array( 'success' => true, 'message' => __( 'Solicitud recibida.', 'zerion' ), 'emailSent' => true ), 200 );
	}

	$rate_key = zerion_theme_rate_key();
	$count    = absint( get_transient( $rate_key ) );
	if ( $count >= 8 ) {
		return new WP_Error( 'zerion_rate_limit', __( 'Se han enviado demasiadas solicitudes. Prueba de nuevo más tarde.', 'zerion' ), array( 'status' => 429 ) );
	}

	$kind       = isset( $data['kind'] ) && 'marketplace' === $data['kind'] ? 'marketplace' : 'contact';
	$name       = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
	$company    = isset( $data['company'] ) ? sanitize_text_field( $data['company'] ) : '';
	$email      = isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '';
	$message    = isset( $data['message'] ) ? sanitize_textarea_field( $data['message'] ) : '';
	$need       = isset( $data['need'] ) ? sanitize_key( $data['need'] ) : '';
	$solution   = isset( $data['solutionTitle'] ) ? sanitize_text_field( $data['solutionTitle'] ) : '';
	$solution_id = isset( $data['solutionId'] ) ? sanitize_title( $data['solutionId'] ) : '';
	$diagnostic = isset( $data['diagnosticContext'] ) ? sanitize_textarea_field( $data['diagnosticContext'] ) : '';
	$page_url   = isset( $data['pageUrl'] ) ? esc_url_raw( $data['pageUrl'] ) : '';
	$consent    = ! empty( $data['consent'] );

	if ( ! $name || ! $company || ! is_email( $email ) || ! $message || ! $consent ) {
		return new WP_Error( 'zerion_required', __( 'Revisa los campos obligatorios y el consentimiento.', 'zerion' ), array( 'status' => 422 ) );
	}

	if ( strlen( $name ) > 160 || strlen( $company ) > 200 || strlen( $message ) > 6000 || strlen( $diagnostic ) > 6000 ) {
		return new WP_Error( 'zerion_length', __( 'Alguno de los campos supera la longitud permitida.', 'zerion' ), array( 'status' => 422 ) );
	}

	set_transient( $rate_key, $count + 1, 15 * MINUTE_IN_SECONDS );

	$label = 'marketplace' === $kind ? __( 'Marketplace', 'zerion' ) : __( 'Contacto web', 'zerion' );
	$title = sprintf( '%1$s — %2$s — %3$s', $label, $company ?: $name, current_time( 'Y-m-d H:i' ) );
	$post  = wp_insert_post(
		array(
			'post_type'   => 'zerion_lead',
			'post_status' => 'private',
			'post_title'  => wp_strip_all_tags( $title ),
		),
		true
	);

	if ( is_wp_error( $post ) ) {
		return new WP_Error( 'zerion_store', __( 'No se ha podido guardar la solicitud.', 'zerion' ), array( 'status' => 500 ) );
	}

	$fields = array(
		'_zerion_kind'       => $kind,
		'_zerion_name'       => $name,
		'_zerion_company'    => $company,
		'_zerion_email'      => $email,
		'_zerion_message'    => $message,
		'_zerion_need'       => $need,
		'_zerion_solution'   => $solution,
		'_zerion_solution_id'=> $solution_id,
		'_zerion_diagnostic' => $diagnostic,
		'_zerion_page_url'   => $page_url,
		'_zerion_consent'    => '1',
	);
	foreach ( $fields as $meta_key => $meta_value ) {
		update_post_meta( $post, $meta_key, $meta_value );
	}

	$recipient = zerion_theme_contact_email();
	$subject   = 'marketplace' === $kind
		? sprintf( '[Zerion] Solicitud marketplace · %s · %s', $solution ?: $solution_id, $company )
		: sprintf( '[Zerion] Consulta web · %s', $company );

	$body_lines = array(
		'Tipo: ' . $label,
		'Nombre: ' . $name,
		'Empresa: ' . $company,
		'Email: ' . $email,
	);
	if ( $solution || $solution_id ) {
		$body_lines[] = 'Solución: ' . ( $solution ?: $solution_id );
	}
	if ( $need ) {
		$body_lines[] = 'Necesidad: ' . $need;
	}
	$body_lines[] = '';
	$body_lines[] = 'Mensaje:';
	$body_lines[] = $message;
	if ( $diagnostic ) {
		$body_lines[] = '';
		$body_lines[] = 'Resumen del diagnóstico:';
		$body_lines[] = $diagnostic;
	}
	if ( $page_url ) {
		$body_lines[] = '';
		$body_lines[] = 'Página de origen: ' . $page_url;
	}
	$body_lines[] = '';
	$body_lines[] = 'Registro en WordPress: ' . admin_url( 'post.php?post=' . absint( $post ) . '&action=edit' );

	$headers = array(
		'Content-Type: text/plain; charset=UTF-8',
		'Reply-To: ' . $name . ' <' . $email . '>',
	);
	$sent = wp_mail( $recipient, wp_strip_all_tags( $subject ), implode( "\n", $body_lines ), $headers );
	update_post_meta( $post, '_zerion_email_sent', $sent ? '1' : '0' );

	return new WP_REST_Response(
		array(
			'success'   => true,
			'message'   => $sent ? __( 'La solicitud se ha enviado correctamente.', 'zerion' ) : __( 'La solicitud se ha guardado correctamente.', 'zerion' ),
			'emailSent' => (bool) $sent,
		),
		201
	);
}

/**
 * Add a read-only details box to lead records.
 */
function zerion_theme_lead_metaboxes() {
	add_meta_box( 'zerion-lead-details', __( 'Datos de la solicitud', 'zerion' ), 'zerion_theme_render_lead_metabox', 'zerion_lead', 'normal', 'high' );
}
add_action( 'add_meta_boxes_zerion_lead', 'zerion_theme_lead_metaboxes' );

/**
 * Render lead data in wp-admin.
 *
 * @param WP_Post $post Lead post.
 */
function zerion_theme_render_lead_metabox( $post ) {
	$rows = array(
		__( 'Tipo', 'zerion' )        => get_post_meta( $post->ID, '_zerion_kind', true ),
		__( 'Nombre', 'zerion' )      => get_post_meta( $post->ID, '_zerion_name', true ),
		__( 'Empresa', 'zerion' )     => get_post_meta( $post->ID, '_zerion_company', true ),
		__( 'Email', 'zerion' )       => get_post_meta( $post->ID, '_zerion_email', true ),
		__( 'Solución', 'zerion' )    => get_post_meta( $post->ID, '_zerion_solution', true ),
		__( 'Necesidad', 'zerion' )   => get_post_meta( $post->ID, '_zerion_need', true ),
		__( 'Mensaje', 'zerion' )     => get_post_meta( $post->ID, '_zerion_message', true ),
		__( 'Diagnóstico', 'zerion' ) => get_post_meta( $post->ID, '_zerion_diagnostic', true ),
		__( 'Página', 'zerion' )      => get_post_meta( $post->ID, '_zerion_page_url', true ),
		__( 'Email enviado', 'zerion' ) => '1' === get_post_meta( $post->ID, '_zerion_email_sent', true ) ? __( 'Sí', 'zerion' ) : __( 'No', 'zerion' ),
	);
	echo '<table class="widefat striped"><tbody>';
	foreach ( $rows as $label => $value ) {
		if ( '' === (string) $value ) {
			continue;
		}
		echo '<tr><th style="width:180px">' . esc_html( $label ) . '</th><td>' . nl2br( esc_html( $value ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/**
 * Customize lead list columns.
 *
 * @param array<string, string> $columns Existing columns.
 * @return array<string, string>
 */
function zerion_theme_lead_columns( $columns ) {
	return array(
		'cb'      => $columns['cb'],
		'title'   => __( 'Solicitud', 'zerion' ),
		'company' => __( 'Empresa', 'zerion' ),
		'email'   => __( 'Email', 'zerion' ),
		'kind'    => __( 'Tipo', 'zerion' ),
		'sent'    => __( 'Aviso', 'zerion' ),
		'date'    => $columns['date'],
	);
}
add_filter( 'manage_zerion_lead_posts_columns', 'zerion_theme_lead_columns' );

/**
 * Fill custom lead columns.
 *
 * @param string $column Column name.
 * @param int    $post_id Lead ID.
 */
function zerion_theme_lead_column_content( $column, $post_id ) {
	$map = array(
		'company' => '_zerion_company',
		'email'   => '_zerion_email',
		'kind'    => '_zerion_kind',
	);
	if ( isset( $map[ $column ] ) ) {
		echo esc_html( get_post_meta( $post_id, $map[ $column ], true ) );
	} elseif ( 'sent' === $column ) {
		echo '1' === get_post_meta( $post_id, '_zerion_email_sent', true ) ? esc_html__( 'Enviado', 'zerion' ) : esc_html__( 'Guardado', 'zerion' );
	}
}
add_action( 'manage_zerion_lead_posts_custom_column', 'zerion_theme_lead_column_content', 10, 2 );
