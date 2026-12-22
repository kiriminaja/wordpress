<?php
/** Reports whether a request context maintains the default location. */
error_reporting( E_ALL );
define( 'ABSPATH', __DIR__ );
$context = json_decode( $argv[1] ?? '{}', true, 512, JSON_THROW_ON_ERROR );
if ( ! empty( $context['cli'] ) ) { define( 'WP_CLI', true ); }
function is_admin() { return ! empty( $GLOBALS['context']['admin'] ); }
function wp_doing_ajax() { return ! empty( $GLOBALS['context']['ajax'] ); }
function wp_doing_cron() { return ! empty( $GLOBALS['context']['cron'] ); }
require dirname( __DIR__, 2 ) . '/inc/Init.php';
echo json_encode( ( new ReflectionMethod( 'KiriminAjaOfficial\Init', 'should_seed_default_location' ) )->invoke( null ) );
