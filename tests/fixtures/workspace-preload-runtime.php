<?php
/** Execute the production preload hook with WordPress URL/enqueue boundaries stubbed. */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'KIRIOF_DIR', ABSPATH );
require ABSPATH . 'vendor/autoload.php';

function wp_script_is( $handle, $status ) {
	return 'kiriof-admin-workspace' === $handle && 'enqueued' === $status && 'yes' === $GLOBALS['argv'][2];
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) );
}
function wp_unslash( $value ) {
	return stripslashes( $value );
}
function esc_url( $value ) {
	return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
}
function add_query_arg( $key, $value, $url ) {
	return $url . '?' . rawurlencode( $key ) . '=' . rawurlencode( $value );
}

function wp_enqueue_style( $handle, $src, $deps, $version ) {
	$GLOBALS['styles'][] = compact( 'handle', 'src', 'version' );
}

$_GET = array( 'page' => $argv[1], 'section' => $argv[3] ?? '' );
$enqueue = ( new ReflectionClass( \KiriminAjaOfficial\Base\Enqueue::class ) )->newInstanceWithoutConstructor();
$enqueue->plugin_url = 'https://fixture.test/shop/wp-content/plugins/kiriminaja-official/';
if ( 'tag' === ( $argv[4] ?? '' ) ) {
	foreach ( array( 'kiriof-workspace-chunk-core-abc', 'other-style' ) as $handle ) {
		echo $enqueue->filter_workspace_chunk_style_tag( "<link rel='stylesheet' id='{$handle}-css' href='x.css' media='all' />\n", $handle );
	}
	return;
}
if ( 'styles' === ( $argv[4] ?? '' ) ) {
	$GLOBALS['styles'] = array();
	$enqueue->enqueue_workspace_chunk_styles();
	echo json_encode( $GLOBALS['styles'], JSON_THROW_ON_ERROR );
	return;
}
$enqueue->preload_workspace_modules();
