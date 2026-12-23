<?php
/** Load one About page with a stubbed HTTP client and transient store. */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

require ABSPATH . 'vendor/autoload.php';

$scenario                = json_decode( $argv[1], true, 512, JSON_THROW_ON_ERROR );
$GLOBALS['transients']   = array();
$GLOBALS['requests']     = array();

function get_transient( $key ) {
	return $GLOBALS['transients'][ $key ] ?? false;
}
function set_transient( $key, $value ) {
	$GLOBALS['transients'][ $key ] = $value;
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['requests'][] = array( $url, $args );
	return $GLOBALS['scenario']['response'];
}
function is_wp_error( $value ) {
	return null === $value;
}
function wp_remote_retrieve_response_code( $response ) {
	return $response['code'];
}
function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}
function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}
function wp_kses_post( $value ) {
	return preg_replace( '#<script\b.*?</script>#is', '', (string) $value );
}
function links_add_target( $value ) {
	return str_replace( '<a ', '<a target="_blank" ', $value );
}
function esc_url_raw( $url, $protocols ) {
	$url = str_replace( ' ', '%20', (string) $url );
	return in_array( parse_url( $url, PHP_URL_SCHEME ), $protocols, true ) ? $url : '';
}
function wp_date( $format, $timestamp ) {
	return gmdate( $format, $timestamp );
}

$service = new KiriminAjaOfficial\Services\HomeAboutService();

echo json_encode(
	array(
		'first'    => $service->page( $scenario['page'] ),
		'second'   => $service->page( $scenario['page'] ),
		'requests' => $GLOBALS['requests'],
	),
	JSON_THROW_ON_ERROR
);
