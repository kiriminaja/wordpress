<?php
namespace KiriminAja\Base\Config {
	class KiriminAjaConfig {
		public static function apiKey() { return new self(); }
		public function getKey() { return 'fixture-private-token'; }
	}
}
namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'KIRIOF_SDK_DEBUG', 'disabled' !== ( $argv[1] ?? '' ) );
	function wp_json_encode( $value ) { return json_encode( $value ); }
	function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
	function kiriof_log( $level, $message, $context ) {
		if ( 'logger-failure' === ( $GLOBALS['argv'][1] ?? '' ) ) { throw new \RuntimeException( 'Logger unavailable' ); }
		$GLOBALS['logs'][] = array( $level, $message, $context );
	}
	require __DIR__ . '/../../inc/Infrastructure/InstantDiagnosticRedactor.php';
	require __DIR__ . '/../../inc/Infrastructure/SdkDiagnostics.php';
	$GLOBALS['logs'] = array();
	$mode = $argv[1] ?? '';
	if ( in_array( $mode, array( 'depth-budget', 'decoded-budget', 'numeric-keys', 'transport-failure' ), true ) ) {
		$response = array( 'status' => true );
		if ( 'depth-budget' === $mode ) {
			$response = array_fill( 0, 10000, true );
			for ( $depth = 0; $depth < 16; ++$depth ) {
				$response = array( 'data' => $response );
			}
			$normalize = new \ReflectionMethod( \KiriminAjaOfficial\Infrastructure\SdkDiagnostics::class, 'normalize' );
			echo json_encode( $normalize->invoke( null, $response ), JSON_THROW_ON_ERROR );
			exit;
		}
		if ( 'decoded-budget' === $mode ) {
			$response = array_fill( 0, 1000, json_encode( array_fill( 0, 1000, 0 ), JSON_THROW_ON_ERROR ) );
		}
		if ( 'numeric-keys' === $mode ) {
			$response = array(
				'data'    => (object) array( '0' => true, '123456789' => false ),
				'results' => array( 123456789 => true, 987654321 => false ),
				'message' => '{"0":true,"123456789":false}',
				'items'   => array( true, false ),
				'nested'  => (object) array( '0' => true ),
				'text'    => '{"0":true}',
			);
		}
		\KiriminAjaOfficial\Infrastructure\SdkDiagnostics::response( 'POST', 'api/mitra/couriers', 'transport-failure' !== $mode, $response, array( 'error_code' => 'transport-failure' === $mode ? 'transport_exception' : 'transport_success' ), array() );
		echo json_encode( $GLOBALS['logs'], JSON_THROW_ON_ERROR );
		exit;
	}
	\KiriminAjaOfficial\Infrastructure\SdkDiagnostics::response( 'POST', 'api/mitra/v2/get_payment/private-path-id?secret=private-query', true, array(
		'name' => 'SUCCESS',
		'data' => array( 'payment_id' => 11392876, 'status' => 9, 'amount' => 17000, 'qr_content' => 'private-qr', 'qr_url' => null, 'pin' => 123456, 'token' => 'fixture-private-token', 'receiver_name' => 'Private Buyer', 'nested' => (object) array( 'payment_status' => 'unpaid', 'data' => (object) array( 'email' => 'private@example.test', 'amount' => 998877, 'message' => '{"data":{"phone":"private-json-phone","name":"Private JSON Buyer"}}', 'private-dynamic-key' => 'Private dynamic value' ) ) ),
	), array( 'http_status' => 200 ), array() );
	\KiriminAjaOfficial\Infrastructure\SdkDiagnostics::exception( 'payment', new \RuntimeException( 'Authorization: Bearer fixture-private-token' ) );
	$unsafe = new class implements \JsonSerializable {
		public $status = true;
		public $data;
		public function jsonSerialize(): mixed { throw new \RuntimeException( 'Serializer must not run' ); }
	};
	$unsafe->data = $unsafe;
	\KiriminAjaOfficial\Infrastructure\SdkDiagnostics::response( 'SDK', '', true, $unsafe, array(), array() );
	echo json_encode( $GLOBALS['logs'], JSON_THROW_ON_ERROR );
}
