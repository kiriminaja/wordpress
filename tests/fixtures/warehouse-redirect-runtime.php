<?php
/** Runs the real registration and admin_init callback against WordPress doubles. */
define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
$input = json_decode( $argv[1], true, 512, JSON_THROW_ON_ERROR );
$_GET  = $input['query'];
$hooks = array();
$location = null;
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $value ) ); }
function wp_unslash( $value ) { return $value; }
function wp_doing_ajax() { return ! empty( $GLOBALS['input']['ajax'] ); }
function current_user_can( $capability ) { return 'manage_woocommerce' === $capability && $GLOBALS['input']['allowed']; }
function admin_url( $path ) { return 'https://shop.test/wp-admin/' . $path; }
function wp_safe_redirect( $url ) { $GLOBALS['location'] = $url; }
register_shutdown_function( static function () { echo json_encode( array( 'location' => $GLOBALS['location'] ) ); } );
require ABSPATH . 'inc/Controllers/WarehouseController.php';
( new \KiriminAjaOfficial\Controllers\WarehouseController() )->register();
foreach ( $hooks['admin_init'] as $callback ) {
	$callback();
}
