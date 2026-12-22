<?php
/**
 * Isolated controller harness: real cancellation guard and response envelope.
 *
 * @package KiriminAjaOfficial
 */

namespace KiriminAjaOfficial\Repositories {
	final class PaymentRepository {
		public function reconcileCancelledPayments( string $pickup_number = '' ): bool {
			$GLOBALS['reschedule']['payment_calls'][] = array( 'reconcile', $pickup_number );
			return true;
		}

		public function getPaymentByPaymentId( $pickup_number ) {
			$GLOBALS['reschedule']['payment_calls'][] = array( 'read', $pickup_number );
			return (object) array( 'status' => 'cancelled' );
		}
	}

	final class TransactionRepository {}

	final class KiriminajaApiRepository {
		public function __call( $name, $arguments ) {
			++$GLOBALS['reschedule']['api_calls'];
			throw new \RuntimeException( 'Cancelled payment reached API: ' . $name );
		}
	}
}

namespace KiriminAjaOfficial\Services\ShippingProcessServices {
	final class GetShippingProcessPayment {}

	final class GetShippingProcessDetailService {
		public function __construct() {
			++$GLOBALS['reschedule']['detail_calls'];
			throw new \RuntimeException( 'Cancelled payment reached shipment detail/API lookup.' );
		}
	}
}

namespace KiriminAjaOfficial\Services\TransactionProcessServices {
	final class GetRequestPickupScheduleService {
		public function __call( $name, $arguments ) {
			++$GLOBALS['reschedule']['schedule_calls'];
			throw new \RuntimeException( 'Cancelled payment reached pickup schedule: ' . $name );
		}
	}
}

namespace {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
	define( 'KIRIOF_NONCE', 'reschedule-test' );

	function current_user_can( $capability ) {
		return 'manage_woocommerce' === $capability;
	}

	function wp_verify_nonce( $nonce, $action ) {
		return 'valid-nonce' === $nonce && KIRIOF_NONCE === $action;
	}

	function sanitize_text_field( $value ) {
		return trim( strip_tags( $value ) );
	}

	function wp_unslash( $value ) {
		return stripslashes( $value );
	}

	function __( $message, $domain ) {
		return $message;
	}

	function wp_send_json_error( $data ) {
		++$GLOBALS['reschedule']['json_calls'];
		echo json_encode( array( 'success' => false, 'data' => $data ), JSON_THROW_ON_ERROR );
		// Deliberately return to also verify the controller's explicit early return.
	}

	require_once __DIR__ . '/enum-autoload.php';
	require ABSPATH . 'inc/Utils/ServiceResponse.php';
	require ABSPATH . 'inc/Base/BaseService.php';
	require ABSPATH . 'inc/Contracts/TransactionPrintRepositoryInterface.php';
	require ABSPATH . 'inc/Services/PaymentCancellationService.php';
	require ABSPATH . 'inc/Controllers/ShippingProcessController.php';

	$GLOBALS['reschedule'] = array(
		'payment_calls'  => array(),
		'json_calls'     => 0,
		'detail_calls'   => 0,
		'schedule_calls' => 0,
		'api_calls'      => 0,
	);
	$_POST = array( 'data' => array( 'nonce' => 'valid-nonce', 'payment_id' => 'PICKUP-CANCELLED' ) );
	$print_repository = new class implements \KiriminAjaOfficial\Contracts\TransactionPrintRepositoryInterface {
		public function markPrintedByOrderIds( array $order_ids ): bool {
			throw new \RuntimeException( 'Unexpected print access.' );
		}
	};
	$controller = new \KiriminAjaOfficial\Controllers\ShippingProcessController(
		$print_repository,
		new \KiriminAjaOfficial\Services\ShippingProcessServices\GetShippingProcessPayment(),
		new \KiriminAjaOfficial\Repositories\TransactionRepository(),
		new \KiriminAjaOfficial\Repositories\KiriminajaApiRepository(),
		new \KiriminAjaOfficial\Services\TransactionProcessServices\GetRequestPickupScheduleService()
	);
	ob_start();
	$controller->getShippingReschedulePickup();
	$GLOBALS['reschedule']['json'] = ob_get_clean();
	$GLOBALS['reschedule']['returned'] = true;
	echo json_encode( $GLOBALS['reschedule'], JSON_THROW_ON_ERROR );
}
