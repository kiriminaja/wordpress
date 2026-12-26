<?php
/** Runs production failure paths and prints what each one logs. */
namespace KiriminAjaOfficial\Repositories {
	class TransactionRepository {
		public function getTransactionByWCOrderId( $id ) {
			return (object) array( 'order_id' => 'KA-1', 'delivery_type' => 'express', 'service' => 'jne', 'status' => 'request_pickup', 'awb' => 'AWB-1', 'wp_wc_order_stat_order_id' => $id );
		}
		public function getTransactionByOrderId( $id ) { return $this->getTransactionByWCOrderId( 10 ); }
		public function updateTransactionByCallback( $payload ) { return true; }
	}
}
namespace {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
	function __( $text, $domain = '' ) { return $text; }
	function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
	function absint( $value ) { return abs( (int) $value ); }
	function wp_json_encode( $value ) { return json_encode( $value ); }
	function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
	function plugin_dir_url( $file ) { return '/plugin/'; }
	function plugin_basename( $file ) { return basename( $file ); }
	function home_url() { return 'https://example.test/'; }
	function kiriof_helper() { return new class() { public function dateConvertGMT( $date ) { return $date; } }; }
	function wc_get_order( $id ) { return $GLOBALS['order']; }
	function kiriof_log( ...$args ) {
		$GLOBALS['logs'][] = $args;
		// Emulate a database log handler, whose own query clears the previous error.
		if ( isset( $GLOBALS['wpdb'] ) ) { $GLOBALS['wpdb']->last_error = ''; }
	}
	require ABSPATH . 'vendor/autoload.php';

	$logs  = array();
	$input = json_decode( $argv[2] ?? '{}', true, 512, JSON_THROW_ON_ERROR );
	$out   = array();

	if ( 'database' === $argv[1] ) {
		$wpdb = (object) array( 'last_error' => $input['error'] );
		\KiriminAjaOfficial\Utils\FailureLog::database( 'KiriminAjaOfficial\Repositories\PaymentRepository::getPaymentById', $wpdb->last_error );
		\KiriminAjaOfficial\Utils\FailureLog::database( 'KiriminAjaOfficial\Repositories\PaymentRepository::getPaymentById', $wpdb->last_error );
		$out['last_error'] = $wpdb->last_error;
	} elseif ( 'exception' === $argv[1] ) {
		\KiriminAjaOfficial\Utils\FailureLog::exception( 'kiriminaja_checkout', 'create_shipment', new \RuntimeException( 'Private Buyer 08123456789' ), array( 'order_id' => 7 ) );
	} elseif ( 'sdk' === $argv[1] ) {
		$response = isset( $input['message'] ) ? new \KiriminAja\Responses\ServiceResponse( $input['status'], $input['message'], null ) : $input['body'];
		\KiriminAjaOfficial\Infrastructure\SdkDiagnostics::response( 'SDK', '', $input['transport'] ?? true, $response, array(), array() );
	} elseif ( 'cancel' === $argv[1] ) {
		$order = new class() {
			public array $notes = array();
			public function get_status() { return 'cancelled'; }
			public function add_order_note( $note ) { $this->notes[] = $note; }
		};
		$api = new class( $input['response'] ) extends \KiriminAjaOfficial\Repositories\KiriminajaApiRepository {
			public function __construct( private array $response ) {}
			public function cancelShipment( $awb, $reason ) { return $this->response; }
		};
		$repository = new \KiriminAjaOfficial\Repositories\TransactionRepository();
		$controller = ( new \ReflectionClass( \KiriminAjaOfficial\Controllers\TransactionProcessController::class ) )->newInstanceWithoutConstructor();
		( new \ReflectionProperty( $controller, 'transactionRepository' ) )->setValue( $controller, $repository );
		( new \ReflectionProperty( $controller, 'cancelTransactionService' ) )->setValue( $controller, new \KiriminAjaOfficial\Services\TransactionProcessServices\CancelTransactionService( $repository, $api ) );
		$controller->handleWcOrderCancelled( 10 );
		$out['notes'] = $order->notes;
	} elseif ( 'checkout' === $argv[1] ) {
		// No dependencies are configured, so the classic shipment cannot be created.
		$service = ( new \ReflectionClass( \KiriminAjaOfficial\Services\CheckoutServices\CreateTransactionService::class ) )->newInstanceWithoutConstructor();
		( new \ReflectionProperty( $service, 'payload' ) )->setValue( $service, array( 'order_id' => 0 ) );
		$out['status'] = $service->call()->status;
	}
	echo json_encode( $out + array( 'logs' => $logs ), JSON_THROW_ON_ERROR );
}
