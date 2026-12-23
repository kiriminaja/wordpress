<?php
/** Call the Home statistics AJAX handler with stubbed WordPress guards. */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
define( 'KIRIOF_NONCE', 'kiriof-nonce' );

require ABSPATH . 'vendor/autoload.php';

$scenario = json_decode( $argv[1], true, 512, JSON_THROW_ON_ERROR );
$_POST    = $scenario['post'];

function __( $text ) {
	return $text;
}
function current_user_can() {
	return $GLOBALS['scenario']['authorized'];
}
function wp_verify_nonce( $nonce, $action ) {
	return 'valid' === $nonce && 'kiriof-nonce' === $action;
}
function sanitize_text_field( $value ) {
	return trim( (string) $value );
}
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) );
}
function wp_unslash( $value ) {
	return $value;
}
function wp_timezone() {
	return new DateTimeZone( 'Asia/Jakarta' );
}
function wp_send_json_error( $data, $status = null ) {
	echo json_encode( array( 'success' => false, 'status' => $status ) );
	exit( 0 );
}
function wp_send_json_success( $data ) {
	echo json_encode( array( 'success' => true, 'data' => $data, 'queries' => $GLOBALS['wpdb']->queries ) );
	exit( 0 );
}

$GLOBALS['wpdb'] = new class() {
	public string $prefix     = 'wp_';
	public string $last_error = '';
	/** @var array<int, array<int, mixed>> */
	public array $queries = array();

	public function prepare( $query, ...$values ) {
		$this->queries[] = $values;
		return $query;
	}

	public function get_results() {
		return array();
	}
};

( new KiriminAjaOfficial\Controllers\HomeController() )->stats();
