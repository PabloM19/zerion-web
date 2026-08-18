<?php
/**
 * Zerion theme bootstrap.
 *
 * @package Zerion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ZERION_THEME_VERSION', '1.0.0' );
define( 'ZERION_THEME_PATH', get_template_directory() );
define( 'ZERION_THEME_URL', get_template_directory_uri() );

require_once ZERION_THEME_PATH . '/inc/routes.php';
require_once ZERION_THEME_PATH . '/inc/setup.php';
require_once ZERION_THEME_PATH . '/inc/forms.php';
require_once ZERION_THEME_PATH . '/inc/admin.php';
