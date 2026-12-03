<?php
/** Isolated WordPress HTTP doubles for account pairing. No network requests. */
require dirname( __DIR__, 2 ) . '/vendor/autoload.php';
define( 'ABSPATH', __DIR__ );
function __( $text, $domain = '' ) { return $text; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_bloginfo( $key ) { return 'https://shop.example'; }
function home_url( $path ) { return 'https://shop.example/'; }
function add_query_arg( $key, $value, $url ) { return $url . '?' . $key . '=' . $value; }
function esc_url_raw( $url ) { return $url; }
function kiriof_log( $level, $message, $context ) { $GLOBALS['logs'][] = $context; }
function wp_remote_post( $url, $args ) {
	$GLOBALS['requests'][] = array( 'url' => $url, 'args' => $args );
	if ( $GLOBALS['reply'] instanceof Throwable ) { throw $GLOBALS['reply']; }
	return $GLOBALS['reply'];
}
function is_wp_error( $reply ) { return $reply instanceof stdClass; }
function wp_remote_retrieve_response_code( $reply ) { return $reply['code']; }
function wp_remote_retrieve_body( $reply ) { return $reply['body']; }

$repository = new class() extends \KiriminAjaOfficial\Repositories\KiriminajaApiRepository {
	public function __construct() { $this->base_url = 'https://client.example'; }
	public function post( $endpoint, $body = array(), $context = array(), $args = array() ) { throw new RuntimeException( 'SDK must not be used for pairing' ); }
};
$settings = new class() extends \KiriminAjaOfficial\Repositories\SettingRepository {
	public function __construct() {}
	public function storeIntegrationData( $payload ) { throw new RuntimeException( 'Failed pairing must never write settings' ); }
};
$cases = array(
	'success' => array( 'code' => 200, 'body' => json_encode( array( 'status' => true, 'result' => array( 'api_key' => 'private-api-key', 'oid_prefix' => 'ORDER' ) ) ) ),
	'transport' => new stdClass(),
	'exception' => new RuntimeException( 'private-setup-key private-api-key' ),
	'http_400' => array( 'code' => 400, 'body' => '{"status":false,"message":"private-setup-key"}' ),
	'http_503' => array( 'code' => 503, 'body' => 'private-api-key' ),
	'redirect' => array( 'code' => 302, 'body' => '' ),
	'rejected' => array( 'code' => 200, 'body' => '{"status":false,"message":"private-setup-key"}' ),
	'html' => array( 'code' => 200, 'body' => '<html>private-setup-key</html>' ),
	'list' => array( 'code' => 200, 'body' => '[]' ),
	'missing_status' => array( 'code' => 200, 'body' => '{}' ),
	'wrong_status_type' => array( 'code' => 200, 'body' => '{"status":"true"}' ),
	'missing_credentials' => array( 'code' => 200, 'body' => '{"status":true,"result":{}}' ),
	'empty_credentials' => array( 'code' => 200, 'body' => '{"status":true,"result":{"api_key":" ","oid_prefix":"ORDER"}}' ),
	'wrong_credentials' => array( 'code' => 200, 'body' => '{"status":true,"result":{"api_key":[],"oid_prefix":"ORDER"}}' ),
);
$output = array();
foreach ( $cases as $name => $reply ) {
	$GLOBALS['reply'] = $reply;
	$GLOBALS['requests'] = array();
	$GLOBALS['logs'] = array();
	$result = $repository->processSetupKey( array( 'setup_key' => 'private-setup-key', 'callback_url' => 'https://shop.example/?feed=kiriminaja-callback' ) );
	$service = null;
	if ( 'success' !== $name ) {
		$service = ( new \KiriminAjaOfficial\Services\SettingService( $settings, $repository ) )->processingSetupKey( 'private-setup-key' );
	}
	$output[ $name ] = array( 'result' => $result, 'service' => $service, 'requests' => $GLOBALS['requests'], 'logs' => $GLOBALS['logs'] );
}
echo json_encode( $output, JSON_THROW_ON_ERROR );
