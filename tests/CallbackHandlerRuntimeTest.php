<?php
use KiriminAjaOfficial\Services\CallbackHandlerService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', PLUGIN_DIR . '/' );
}

if ( ! function_exists( 'kiriof_log' ) ) {
    function kiriof_log( $level, $message, $context = array(), $source = null ) {
        $GLOBALS['kiriof_callback_test_logs'][] = compact( 'level', 'message', 'context', 'source' );
        return true;
    }
}

// Model the production recursive helper without loading WordPress/plugin bootstrap.
if ( ! function_exists( 'kiriof_sanitize_recursive' ) ) {
    function kiriof_sanitize_recursive( $value ) {
        if ( is_object( $value ) || is_array( $value ) ) {
            $clean = is_object( $value ) ? new stdClass() : array();
            foreach ( $value as $key => $item ) {
                $key = is_string( $key ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) : $key;
                if ( is_object( $clean ) ) {
                    $clean->{$key} = kiriof_sanitize_recursive( $item );
                } else {
                    $clean[$key] = kiriof_sanitize_recursive( $item );
                }
            }
            return $clean;
        }
        return is_scalar( $value )
            ? trim( preg_replace( '/%[a-f0-9]{2}/i', '', preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) ) )
            : null;
    }
}

if ( ! function_exists( 'kiriof_helper' ) ) {
    function kiriof_helper() {
        return new CallbackHelperFake();
    }
}

if ( ! function_exists( 'wc_get_order' ) ) {
    function wc_get_order( $orderId ) {
        return $GLOBALS['kiriof_callback_test_orders'][ $orderId ] ?? false;
    }
}

if ( ! function_exists( 'remove_action' ) ) {
    function remove_action( $hook, $callback ) {
        $GLOBALS['kiriof_callback_test_hooks'][] = array( 'remove', $hook, $callback );
        return true;
    }
}

if ( ! function_exists( 'add_action' ) ) {
    function add_action( $hook, $callback ) {
        $GLOBALS['kiriof_callback_test_hooks'][] = array( 'add', $hook, $callback );
        return true;
    }
}

require_once PLUGIN_DIR . '/inc/Utils/ServiceResponse.php';
require_once PLUGIN_DIR . '/inc/Base/BaseService.php';
require_once PLUGIN_DIR . '/inc/Services/CallbackHandlerService.php';

final class CallbackHandlerRuntimeTest extends TestCase {
    #[Test]
    public function concurrent_cancellation_cannot_be_overwritten_by_processed_callback(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $payments = new CallbackPaymentRepositoryFake( array( 'PICKUP-1' => $this->payment( 'PICKUP-1', 'cod', 'unpaid' ) ) );
        $payments->cancelBeforeUpdate = true;
        $service = new CallbackHandlerService( $transactions, $payments, 'test-token' );
        $body = (object) array( 'method' => 'processed_packages', 'packages' => array( (object) array( 'order_id' => 'ORDER-1', 'awb' => 'AWB-1' ) ) );
        $response = $service->header( array( 'Authorization' => 'Bearer test-token' ) )->body( $body )->call();
        $this->assertSame( 503, $response->status );
        $this->assertSame( 'cancelled', $payments->payments['PICKUP-1']->status );
        $this->assertSame( array(), $payments->updatedPickupNumbers );
        $response = $service->header( array( 'Authorization' => 'Bearer test-token' ) )->body( $body )->call();
        $this->assertSame( 200, $response->status );
        $this->assertSame( 'cancelled', $payments->payments['PICKUP-1']->status );
    }

    protected function setUp(): void {
        $GLOBALS['kiriof_callback_test_logs'] = array();
        $GLOBALS['kiriof_callback_test_hooks'] = array();
        $GLOBALS['kiriof_callback_test_orders'] = array();
    }

    #[Test]
    public function processed_packages_updates_each_distinct_pickup(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-2' ),
            )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array(
                'PICKUP-1' => $this->payment( 'PICKUP-1', 'cod', 'unpaid' ),
                'PICKUP-2' => $this->payment( 'PICKUP-2', 'top', 'unpaid' ),
            )
        );

        $response = $this->service( $transactionRepository, $paymentRepository )->call();

        $this->assertSame( array(
            'status' => 200,
            'kiriof_callback_test_logs' => array(),
            'updatedOrderIds' => array( 'ORDER-1', 'ORDER-2' ),
            'updatedPickupNumbers' => array( 'PICKUP-1', 'PICKUP-2' ),
            'payments PICKUP-1 status' => 'paid',
            'payments PICKUP-2 status' => 'paid',
        ), array(
            'status' => $response->status,
            'kiriof_callback_test_logs' => $GLOBALS['kiriof_callback_test_logs'],
            'updatedOrderIds' => $transactionRepository->updatedOrderIds,
            'updatedPickupNumbers' => $paymentRepository->updatedPickupNumbers,
            'payments PICKUP-1 status' => $paymentRepository->payments['PICKUP-1']->status,
            'payments PICKUP-2 status' => $paymentRepository->payments['PICKUP-2']->status,
        ) );
    }

    #[Test]
    public function processed_packages_returns_retryable_failure_for_partial_match(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array( 'PICKUP-1' => $this->payment( 'PICKUP-1', 'cod', 'unpaid' ) )
        );

        $response = $this->service( $transactionRepository, $paymentRepository )->call();

        $this->assertSame( array(
            'status' => 503,
            'data unmatched_order_ids' => array( 'ORDER-2' ),
            'updatedOrderIds' => array(),
            'updatedPickupNumbers' => array(),
        ), array(
            'status' => $response->status,
            'data unmatched_order_ids' => $response->data['unmatched_order_ids'],
            'updatedOrderIds' => $transactionRepository->updatedOrderIds,
            'updatedPickupNumbers' => $paymentRepository->updatedPickupNumbers,
        ) );
    }

    #[Test]
    #[DataProvider( 'qrisPaymentProvider' )]
    public function processed_packages_uses_matching_qris_payment_confirmation( array $payment, string $expected_status ): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-2' ),
            )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array(
                'PICKUP-1' => $this->payment( 'PICKUP-1', 'qris', 'unpaid' ),
                'PICKUP-2' => $this->payment( 'PICKUP-2', 'qris', 'unpaid' ),
            )
        );
        $service = $this->service( $transactionRepository, $paymentRepository );
        $service->body->payment = (object) $payment;
        $service->body->packages = array( (object) array( 'order_id' => 'ORDER-1', 'status' => 105 ) );

        $response = $service->call();

        $this->assertSame( 200, $response->status );
        $this->assertSame( 'AWB-1', $transactionRepository->transactions['ORDER-1']->awb );
        $this->assertSame( $expected_status, $paymentRepository->payments['PICKUP-1']->status );
        $this->assertSame( 'unpaid', $paymentRepository->payments['PICKUP-2']->status );
        $this->assertSame( 'paid' === $expected_status ? array( 'PICKUP-1' ) : array(), $paymentRepository->updatedPickupNumbers );
    }

    public static function qrisPaymentProvider(): array {
        return array(
            'numeric paid code with QR still present' => array( array( 'payment_id' => 'PICKUP-1', 'status_code' => 0, 'qr_content' => 'test-qr', 'pay_time' => '2026-10-14T07:07:04Z' ), 'paid' ),
            'string paid code' => array( array( 'payment_id' => 'PICKUP-1', 'status_code' => '0' ), 'paid' ),
            'paid timestamp' => array( array( 'payment_id' => 'PICKUP-1', 'paid_at' => '2026-10-14T07:07:04Z' ), 'paid' ),
            'paid label' => array( array( 'payment_id' => 'PICKUP-1', 'payment_status' => 'paid' ), 'paid' ),
            'unpaid code with QR generation time' => array( array( 'payment_id' => 'PICKUP-1', 'status_code' => 9, 'pay_time' => '2026-10-14T07:07:04Z' ), 'unpaid' ),
            'missing status' => array( array( 'payment_id' => 'PICKUP-1' ), 'unpaid' ),
            'mismatched payment ID' => array( array( 'payment_id' => 'OTHER-PICKUP', 'status_code' => 0 ), 'unpaid' ),
            'missing payment ID' => array( array( 'status_code' => 0 ), 'unpaid' ),
        );
    }

    #[Test]
    public function confirmed_qris_payment_write_failure_is_retryable_and_replay_is_idempotent(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $payments = new CallbackPaymentRepositoryFake( array( 'PICKUP-1' => $this->payment( 'PICKUP-1', 'qris', 'unpaid' ) ) );
        $payments->failedPickupNumbers = array( 'PICKUP-1' );
        $service = $this->eventService( $transactions, $payments, 'processed_packages', array( (object) array( 'order_id' => 'ORDER-1', 'awb' => 'AWB-1' ) ) );
        $service->body->payment = (object) array( 'payment_id' => 'PICKUP-1', 'status_code' => 0 );

        $this->assertSame( 503, $service->call()->status );
        $this->assertSame( 'unpaid', $payments->payments['PICKUP-1']->status );
        $payments->failedPickupNumbers = array();
        $this->assertSame( 200, $service->call()->status );
        $this->assertSame( 200, $service->call()->status );
        $this->assertSame( 'paid', $payments->payments['PICKUP-1']->status );
    }

    #[Test]
    public function processed_packages_returns_retryable_failure_when_write_is_not_verified(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-2' ),
            )
        );
        $transactionRepository->failedOrderIds = array( 'ORDER-2' );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array(
                'PICKUP-1' => $this->payment( 'PICKUP-1', 'cod', 'unpaid' ),
                'PICKUP-2' => $this->payment( 'PICKUP-2', 'cod', 'unpaid' ),
            )
        );

        $response = $this->service( $transactionRepository, $paymentRepository )->call();

        $this->assertSame( array(
            'status' => 503,
            'data failed_order_ids' => array( 'ORDER-2' ),
            'updatedPickupNumbers' => array(),
            'kiriof_callback_test_logs level' => 'error',
            'kiriof_callback_test_logs context failed_order_ids' => array( 'ORDER-2' ),
        ), array(
            'status' => $response->status,
            'data failed_order_ids' => $response->data['failed_order_ids'],
            'updatedPickupNumbers' => $paymentRepository->updatedPickupNumbers,
            'kiriof_callback_test_logs level' => $GLOBALS['kiriof_callback_test_logs'][0]['level'],
            'kiriof_callback_test_logs context failed_order_ids' => $GLOBALS['kiriof_callback_test_logs'][0]['context']['failed_order_ids'],
        ) );
    }

    #[Test]
    public function processed_packages_keeps_unpaid_qris_waiting(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-1' ),
            )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array( 'PICKUP-1' => $this->payment( 'PICKUP-1', 'qris', 'unpaid' ) )
        );

        $response = $this->service( $transactionRepository, $paymentRepository )->call();

        $this->assertSame( array(
            'status' => 200,
            'kiriof_callback_test_logs' => array(),
            'payments PICKUP-1 status' => 'unpaid',
            'updatedPickupNumbers' => array(),
        ), array(
            'status' => $response->status,
            'kiriof_callback_test_logs' => $GLOBALS['kiriof_callback_test_logs'],
            'payments PICKUP-1 status' => $paymentRepository->payments['PICKUP-1']->status,
            'updatedPickupNumbers' => $paymentRepository->updatedPickupNumbers,
        ) );
    }

    #[Test]
    public function processed_packages_accepts_verified_idempotent_updates(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1', 'AWB-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-2', 'AWB-2' ),
            )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array(
                'PICKUP-1' => $this->payment( 'PICKUP-1', 'cod', 'paid' ),
                'PICKUP-2' => $this->payment( 'PICKUP-2', 'cod', 'paid' ),
            )
        );

        $response = $this->service( $transactionRepository, $paymentRepository )->call();

        $this->assertSame( array(
            'status' => 200,
            'kiriof_callback_test_logs' => array(),
            'updatedOrderIds' => array( 'ORDER-1', 'ORDER-2' ),
            'updatedPickupNumbers' => array( 'PICKUP-1', 'PICKUP-2' ),
        ), array(
            'status' => $response->status,
            'kiriof_callback_test_logs' => $GLOBALS['kiriof_callback_test_logs'],
            'updatedOrderIds' => $transactionRepository->updatedOrderIds,
            'updatedPickupNumbers' => $paymentRepository->updatedPickupNumbers,
        ) );
    }

    #[Test]
    public function processed_packages_returns_retryable_failure_when_payment_write_fails(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-1' ),
            )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array( 'PICKUP-1' => $this->payment( 'PICKUP-1', 'cod', 'unpaid' ) )
        );
        $paymentRepository->failedPickupNumbers = array( 'PICKUP-1' );

        $response = $this->service( $transactionRepository, $paymentRepository )->call();

        $this->assertSame( array(
            'status' => 503,
            'data pickup_numbers' => array( 'PICKUP-1' ),
        ), array(
            'status' => $response->status,
            'data pickup_numbers' => $response->data['pickup_numbers'],
        ) );
    }

    #[Test]
    public function authorization_header_is_case_insensitive(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array(
                $this->transaction( 'ORDER-1', 'PICKUP-1' ),
                $this->transaction( 'ORDER-2', 'PICKUP-1' ),
            )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake(
            array( 'PICKUP-1' => $this->payment( 'PICKUP-1', 'qris', 'unpaid' ) )
        );
        $service = $this->service( $transactionRepository, $paymentRepository );
        $service->header( array( 'authorization' => 'secret' ) );

        $this->assertSame( 200, $service->call()->status );
    }

    #[Test]
    public function invalid_authorization_returns_non_retryable_unauthorized_status(): void {
        $transactionRepository = new CallbackTransactionRepositoryFake( array() );
        $paymentRepository     = new CallbackPaymentRepositoryFake( array() );
        $service               = $this->service( $transactionRepository, $paymentRepository );
        $service->header( array( 'Authorization' => 'Bearer wrong-secret' ) );

        $response = $service->call();

        $this->assertSame( array(
            'status' => 401,
            'message' => 'Authorization failed',
            'kiriof_callback_test_logs count' => 1,
            'kiriof_callback_test_logs level' => 'warning',
            'excludes wrong-secret' => false,
        ), array(
            'status' => $response->status,
            'message' => $response->message,
            'kiriof_callback_test_logs count' => count( $GLOBALS['kiriof_callback_test_logs'] ),
            'kiriof_callback_test_logs level' => $GLOBALS['kiriof_callback_test_logs'][0]['level'],
            'excludes wrong-secret' => str_contains( json_encode( $GLOBALS['kiriof_callback_test_logs'] ), 'wrong-secret' ),
        ) );
    }

    #[Test]
    #[DataProvider( 'packageEventProvider' )]
    public function package_event_updates_expected_transaction_and_order(
        string $method,
        array $packageData,
        array $expectedChanges,
        ?string $expectedOrderStatus,
        bool $expectsCancelGuard
    ): void {
        $transactionRepository = new CallbackTransactionRepositoryFake(
            array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) )
        );
        $paymentRepository = new CallbackPaymentRepositoryFake( array() );
        $order = new CallbackOrderFake( 'processing' );
        $GLOBALS['kiriof_callback_test_orders'][1] = $order;

        $response = $this->eventService(
            $transactionRepository,
            $paymentRepository,
            $method,
            array( (object) array_merge( array( 'order_id' => 'ORDER-1' ), $packageData ) )
        )->call();

        $this->assertSame( array(
            'status' => 200,
            'kiriof_callback_test_logs' => array(),
        ), array(
            'status' => $response->status,
            'kiriof_callback_test_logs' => $GLOBALS['kiriof_callback_test_logs'],
        ) );
        $changes = array();
        foreach ( $expectedChanges as $field => $value ) {
            $changes[$field] = $transactionRepository->transactions['ORDER-1']->{$field};
        }
        $this->assertSame( $expectedChanges, $changes );
        $this->assertSame( array(
            'updatedStatus' => $expectedOrderStatus,
            'guardActive' => null === $expectedOrderStatus ? array() : array( $expectsCancelGuard ),
            'guardReleased' => true,
            'kiriof_callback_test_hooks' => array(),
        ), array(
            'updatedStatus' => $order->updatedStatus,
            'guardActive' => $order->guardActive,
            'guardReleased' => ! \KiriminAjaOfficial\Services\OrderCancellationGuard::isActive( 1 ),
            'kiriof_callback_test_hooks' => $GLOBALS['kiriof_callback_test_hooks'],
        ) );
        $replay = $this->eventService( $transactionRepository, $paymentRepository, $method, array( (object) array_merge( array( 'order_id' => 'ORDER-1' ), $packageData ) ) )->call();
        $this->assertSame( array(
            'status' => 200,
            'kiriof_callback_test_logs' => array(),
        ), array(
            'status' => $replay->status,
            'kiriof_callback_test_logs' => $GLOBALS['kiriof_callback_test_logs'],
        ) );
    }

    #[Test]
    public function batch_cancellation_guards_every_order_and_never_rewires_the_listener(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', '' ), $this->transaction( 'ORDER-2', '' ) ) );
        $transactions->transactions['ORDER-2']->wp_wc_order_stat_order_id = 2;
        $orders = array( 1 => new CallbackOrderFake( 'processing' ), 2 => new CallbackOrderFake( 'processing' ) );
        $GLOBALS['kiriof_callback_test_orders'] = $orders;

        $response = $this->eventService(
            $transactions,
            new CallbackPaymentRepositoryFake( array() ),
            'canceled_packages',
            array( (object) array( 'order_id' => 'ORDER-1' ), (object) array( 'order_id' => 'ORDER-2' ) )
        )->call();

        $this->assertSame( 200, $response->status );
        $this->assertSame( array( 'cancelled', 'cancelled' ), array( $orders[1]->updatedStatus, $orders[2]->updatedStatus ) );
        $this->assertSame( array( true ), $orders[1]->guardActive );
        $this->assertSame( array( true ), $orders[2]->guardActive );
        $this->assertSame( array(), $GLOBALS['kiriof_callback_test_hooks'] );
    }

    public static function packageEventProvider(): array {
        return array(
            'return finished' => array(
                'return_finished_packages',
                array( 'date' => '2026-07-30 10:00:00' ),
                array( 'return_finished_at' => '2026-07-30 10:00:00', 'status' => 'returned' ),
                'cancelled',
                false,
            ),
            'shipped' => array(
                'shipped_packages',
                array( 'shipped_at' => '2026-07-30 11:00:00' ),
                array( 'shipped_at' => '2026-07-30 11:00:00', 'status' => 'shipped' ),
                null,
                false,
            ),
            'finished' => array(
                'finished_packages',
                array( 'finished_at' => '2026-07-30 12:00:00' ),
                array( 'finished_at' => '2026-07-30 12:00:00', 'status' => 'finished' ),
                'completed',
                false,
            ),
            'returned' => array(
                'returned_packages',
                array( 'returned_at' => '2026-07-30 13:00:00' ),
                array( 'returned_at' => '2026-07-30 13:00:00', 'status' => 'return' ),
                null,
                false,
            ),
            'validated' => array(
                'validated_packages',
                array( 'shipping_cost' => '25000' ),
                array( 'shipping_cost' => '25000' ),
                null,
                false,
            ),
            'rejected' => array(
                'rejected_packages',
                array( 'rejected_at' => '2026-07-30 14:00:00', 'reason' => 'Invalid address' ),
                array( 'rejected_at' => '2026-07-30 14:00:00', 'rejected_reason' => 'Invalid address', 'status' => 'rejected' ),
                null,
                false,
            ),
            'canceled' => array(
                'canceled_packages',
                array( 'canceled_at' => '2026-07-30 15:00:00' ),
                array( 'canceled_at' => '2026-07-30 15:00:00', 'status' => 'canceled' ),
                'cancelled',
                true,
            ),
        );
    }

    #[Test]
    #[DataProvider( 'invalidRoutingProvider' )]
    public function invalid_raw_routing_is_rejected_before_lookup( $body ): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $payments = new CallbackPaymentRepositoryFake( array() );
        $service = $this->service( $transactions, $payments )->body( $body );
        $response = $service->call();
        $this->assertSame( array(
            'status' => 400,
            'message' => 'Invalid callback payload',
            'kiriof_callback_test_logs count' => 1,
            'kiriof_callback_test_logs level' => 'warning',
            'data' => array(),
            'lookupOrderIds' => array(),
            'updatedOrderIds' => array(),
            'updatedPickupNumbers' => array(),
        ), array(
            'status' => $response->status,
            'message' => $response->message,
            'kiriof_callback_test_logs count' => count( $GLOBALS['kiriof_callback_test_logs'] ),
            'kiriof_callback_test_logs level' => $GLOBALS['kiriof_callback_test_logs'][0]['level'],
            'data' => $response->data,
            'lookupOrderIds' => $transactions->lookupOrderIds,
            'updatedOrderIds' => $transactions->updatedOrderIds,
            'updatedPickupNumbers' => $payments->updatedPickupNumbers,
        ) );
    }

    public static function invalidRoutingProvider(): array {
        $cases = array(
            'body array' => array(),
            'method object' => (object) array( 'method' => new stdClass(), 'data' => array() ),
            'missing collection' => (object) array( 'method' => 'validated_packages' ),
            'collection object' => (object) array( 'method' => 'validated_packages', 'data' => new stdClass() ),
            'null collection' => (object) array( 'method' => 'validated_packages', 'data' => null ),
        );
        foreach ( array( 'HTML' => '<b>ORDER-1</b>', 'percent encoded' => 'ORDER%2d-1', 'leading whitespace' => ' ORDER-1', 'trailing whitespace' => 'ORDER-1 ', 'empty' => '', 'too long' => str_repeat( 'a', 101 ), 'integer' => 123, 'null' => null, 'array' => array(), 'object' => new stdClass() ) as $i => $id ) {
            $cases['id-' . $i] = (object) array( 'method' => 'validated_packages', 'data' => array( (object) array( 'order_id' => $id ) ) );
        }
        foreach ( array(
            'missing identity' => array( (object) array() ), 'null package' => array( null ),
            'duplicate identities' => array( array( 'order_id' => 'ORDER-1' ), array( 'order_id' => 'ORDER-1' ) ),
            'oversize batch' => array_fill( 0, 201, array( 'order_id' => 'ORDER-1' ) ),
        ) as $i => $packages ) {
            $cases['packages-' . $i] = (object) array( 'method' => 'validated_packages', 'packages' => $packages );
        }
        return array_map( static fn( $body ) => array( $body ), $cases );
    }

    #[Test]
    public function express_values_are_sanitized_only_after_exact_routing(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $service = $this->eventService( $transactions, new CallbackPaymentRepositoryFake( array() ), 'rejected_packages',
            array( array( 'order_id' => 'ORDER-1', 'reason' => ' <b>Invalid</b> %41address ', 'rejected_at' => '<b>2026-07-30</b>' ) ) );
        $this->assertSame( array(
            'call status' => 200,
            'lookupOrderIds' => array( array( 'ORDER-1' ) ),
            'transactions ORDER-1 rejected_reason' => 'Invalid address',
            'transactions ORDER-1 rejected_at' => '2026-07-30',
        ), array(
            'call status' => $service->call()->status,
            'lookupOrderIds' => $transactions->lookupOrderIds,
            'transactions ORDER-1 rejected_reason' => $transactions->transactions['ORDER-1']->rejected_reason,
            'transactions ORDER-1 rejected_at' => $transactions->transactions['ORDER-1']->rejected_at,
        ) );
    }

    #[Test]
    public function empty_data_uses_packages_and_empty_batch_keeps_no_order_id_response(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( '123', 'PICKUP-1' ) ) );
        $service = $this->service( $transactions, new CallbackPaymentRepositoryFake( array() ) );
        $service->body( (object) array( 'method' => 'validated_packages', 'data' => array(), 'packages' => array( array( 'order_id' => '123', 'shipping_cost' => 25000 ) ) ) );
        $this->assertSame( array(
            'call status' => 200,
            'lookupOrderIds' => array( array( '123' ) ),
        ), array(
            'call status' => $service->call()->status,
            'lookupOrderIds' => $transactions->lookupOrderIds,
        ) );
        $service->body( (object) array( 'method' => 'validated_packages', 'data' => array() ) );
        $this->assertSame( array(
            'call message' => 'No Order ID Found',
            'packages' => array(),
            'processing' => null,
        ), array(
            'call message' => $service->call()->message,
            'packages' => $service->packages,
            'processing' => $service->processing,
        ) );
    }

    #[Test]
    public function maximum_batch_and_identity_length_are_accepted_without_transformation(): void {
        $packages = array();
        $rows = array();
        for ( $i = 0; $i < 200; ++$i ) {
            $id = str_pad( 'ORDER_' . $i, 100, '-' );
            $packages[] = array( 'order_id' => $id, 'shipping_cost' => '25000' );
            $rows[] = $this->transaction( $id, 'PICKUP-1' );
        }
        $transactions = new CallbackTransactionRepositoryFake( $rows );
        $service = $this->eventService( $transactions, new CallbackPaymentRepositoryFake( array() ), 'validated_packages', $packages );
        $this->assertSame( array(
            'call status' => 200,
            'lookupOrderIds' => array_column( $packages, 'order_id' ),
            'updatedOrderIds count' => 200,
        ), array(
            'call status' => $service->call()->status,
            'lookupOrderIds' => $transactions->lookupOrderIds[0],
            'updatedOrderIds count' => count( $transactions->updatedOrderIds ),
        ) );
    }

    #[Test]
    public function raw_authorization_cannot_be_sanitized_into_a_match(): void {
        foreach ( array( 'Bearer <b>secret</b>', 'Bearer se%41cret', array( 'Bearer secret' ), new stdClass() ) as $header ) {
            $transactions = new CallbackTransactionRepositoryFake( array() );
            $service = $this->service( $transactions, new CallbackPaymentRepositoryFake( array() ) );
            $service->header( array( 'Authorization' => $header ) );
            $this->assertSame( array(
                'call status' => 401,
                'lookupOrderIds' => array(),
            ), array(
                'call status' => $service->call()->status,
                'lookupOrderIds' => $transactions->lookupOrderIds,
            ) );
        }
    }

    #[Test]
    public function mixed_delivery_batch_has_one_specific_warning_without_mutation(): void {
        $express = $this->transaction( 'ORDER-1', 'PICKUP-1' );
        $instant = $this->transaction( 'ORDER-2', 'PICKUP-2' );
        $instant->delivery_type = 'instant';
        $transactions = new CallbackTransactionRepositoryFake( array( $express, $instant ) );
        $response = $this->service( $transactions, new CallbackPaymentRepositoryFake( array() ) )->call();
        $this->assertSame( array(
            'status' => 400,
            'updatedOrderIds' => array(),
            'kiriof_callback_test_logs count' => 1,
            'kiriof_callback_test_logs level' => 'warning',
            'contains mixed Express and Instant' => true,
        ), array(
            'status' => $response->status,
            'updatedOrderIds' => $transactions->updatedOrderIds,
            'kiriof_callback_test_logs count' => count( $GLOBALS['kiriof_callback_test_logs'] ),
            'kiriof_callback_test_logs level' => $GLOBALS['kiriof_callback_test_logs'][0]['level'],
            'contains mixed Express and Instant' => str_contains( $GLOBALS['kiriof_callback_test_logs'][0]['message'], 'mixed Express and Instant' ),
        ) );
    }

    #[Test]
    public function cancellation_reconciles_pickups_only_after_verified_package_updates_and_replays(): void {
        $transactions = new CallbackTransactionRepositoryFake( array(
            $this->transaction( 'ORDER-1', 'PICKUP-1' ),
            $this->transaction( 'ORDER-2', 'PICKUP-2' ),
            $this->transaction( 'ORDER-3', '' ),
        ) );
        $payments = new CallbackPaymentRepositoryFake( array() );
        $payments->transactions = $transactions;
        $GLOBALS['kiriof_callback_test_orders'][1] = new CallbackOrderFake( 'processing' );
        $service = $this->eventService( $transactions, $payments, 'canceled_packages', array(
            array( 'order_id' => 'ORDER-1' ), array( 'order_id' => 'ORDER-2' ), array( 'order_id' => 'ORDER-3' ),
        ) );

        $this->assertSame( 200, $service->call()->status );
        $this->assertSame( array( 'PICKUP-1', 'PICKUP-2' ), $payments->reconciledPickupNumbers );
        $this->assertSame( array( array( 'canceled', 'canceled', 'canceled' ), array( 'canceled', 'canceled', 'canceled' ) ), $payments->reconciliationSnapshots );
        $this->assertSame( 200, $service->call()->status );
        $this->assertSame( array( 'PICKUP-1', 'PICKUP-2', 'PICKUP-1', 'PICKUP-2' ), $payments->reconciledPickupNumbers );
        $this->assertSame( array(), $payments->updatedPickupNumbers );
    }

    #[Test]
    public function cancellation_does_not_reconcile_after_a_package_write_failure(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $transactions->failedOrderIds = array( 'ORDER-1' );
        $payments = new CallbackPaymentRepositoryFake( array() );
        $response = $this->eventService( $transactions, $payments, 'canceled_packages', array( array( 'order_id' => 'ORDER-1' ) ) )->call();

        $this->assertSame( 503, $response->status );
        $this->assertSame( array( 'ORDER-1' ), $response->data['failed_order_ids'] );
        $this->assertSame( array(), $payments->reconciledPickupNumbers );
    }

    #[Test]
    public function cancellation_reconciles_only_callback_pickups_not_unrelated_repository_rows(): void {
        $transactions = new CallbackTransactionRepositoryFake( array(
            $this->transaction( 'ORDER-1', 'PICKUP-1' ),
            $this->transaction( 'ORDER-2', 'PICKUP-2' ),
        ) );
        $payments = new CallbackPaymentRepositoryFake( array() );
        $GLOBALS['kiriof_callback_test_orders'][1] = new CallbackOrderFake( 'processing' );
        $response = $this->eventService( $transactions, $payments, 'canceled_packages', array( array( 'order_id' => 'ORDER-1' ) ) )->call();

        $this->assertSame( 200, $response->status );
        $this->assertSame( array( 'PICKUP-1' ), $payments->reconciledPickupNumbers );
        $this->assertSame( array( 'ORDER-1' ), $transactions->updatedOrderIds );
    }

    #[Test]
    public function cancellation_reconciliation_failure_is_retryable_and_replay_can_repair_it(): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $payments = new CallbackPaymentRepositoryFake( array() );
        $payments->failedReconciliationPickupNumbers = array( 'PICKUP-1' );
        $GLOBALS['kiriof_callback_test_orders'][1] = new CallbackOrderFake( 'processing' );
        $service = $this->eventService( $transactions, $payments, 'canceled_packages', array( array( 'order_id' => 'ORDER-1' ) ) );

        $response = $service->call();
        $this->assertSame( 503, $response->status );
        $this->assertSame( array( 'PICKUP-1' ), $response->data['pickup_numbers'] );
        $this->assertSame( array(), $response->data['failed_order_ids'] );
        $this->assertSame( 'canceled', $transactions->transactions['ORDER-1']->status );
        $this->assertSame( 'error', $GLOBALS['kiriof_callback_test_logs'][0]['level'] );
        $payments->failedReconciliationPickupNumbers = array();
        $this->assertSame( 200, $service->call()->status );
        $this->assertSame( array( 'PICKUP-1', 'PICKUP-1' ), $payments->reconciledPickupNumbers );
    }

    #[Test]
    #[DataProvider( 'cancelledPaymentMethodProvider' )]
    public function processed_packages_never_revives_a_cancelled_payment( string $method ): void {
        $transactions = new CallbackTransactionRepositoryFake( array( $this->transaction( 'ORDER-1', 'PICKUP-1' ) ) );
        $payments = new CallbackPaymentRepositoryFake( array( 'PICKUP-1' => $this->payment( 'PICKUP-1', $method, 'cancelled' ) ) );
        $service = $this->eventService( $transactions, $payments, 'processed_packages', array( array( 'order_id' => 'ORDER-1', 'awb' => 'AWB-1' ) ) );
        $service->body->payment = (object) array( 'payment_id' => 'PICKUP-1', 'status_code' => 0 );

        $this->assertSame( 200, $service->call()->status );
        $this->assertSame( 'AWB-1', $transactions->transactions['ORDER-1']->awb );
        $this->assertSame( 'cancelled', $payments->payments['PICKUP-1']->status );
        $this->assertSame( array(), $payments->updatedPickupNumbers );
        $this->assertSame( array(), $payments->reconciledPickupNumbers );
    }

    public static function cancelledPaymentMethodProvider(): array {
        return array( 'QRIS paid evidence' => array( 'qris' ), 'COD' => array( 'cod' ), 'TOP' => array( 'top' ) );
    }

    private function service( $transactionRepository, $paymentRepository ): CallbackHandlerService {
        return $this->eventService(
            $transactionRepository,
            $paymentRepository,
            'processed_packages',
            array(
                (object) array( 'order_id' => 'ORDER-1', 'awb' => 'AWB-1' ),
                (object) array( 'order_id' => 'ORDER-2', 'awb' => 'AWB-2' ),
            )
        );
    }

    private function eventService( $transactionRepository, $paymentRepository, $method, $packages ): CallbackHandlerService {
        $body = (object) array(
            'method' => $method,
            'data'   => $packages,
        );

        return ( new CallbackHandlerService( $transactionRepository, $paymentRepository, 'secret' ) )
            ->header( array( 'Authorization' => 'Bearer secret' ) )
            ->body( $body );
    }

    private function transaction( $orderId, $pickupNumber, $awb = '' ): object {
        return (object) array(
            'order_id'                    => $orderId,
            'pickup_number'               => $pickupNumber,
            'awb'                         => $awb,
            'wp_wc_order_stat_order_id'   => 1,
        );
    }

    private function payment( $pickupNumber, $method, $status ): object {
        return (object) array(
            'pickup_number' => $pickupNumber,
            'method'        => $method,
            'status'        => $status,
        );
    }
}

final class CallbackHelperFake {
    public function dateConvertGMT( $date ) {
        return $date;
    }
}

final class CallbackOrderFake {
    public ?string $updatedStatus = null;
    public array $guardActive = array();
    private string $status;

    public function __construct( $status ) {
        $this->status = $status;
    }

    public function get_status() {
        return $this->status;
    }

    public function update_status( $status ) {
        $order_id = array_search( $this, $GLOBALS['kiriof_callback_test_orders'], true );
        $this->guardActive[] = \KiriminAjaOfficial\Services\OrderCancellationGuard::isActive( $order_id );
        $this->status        = $status;
        $this->updatedStatus = $status;
    }
}

final class CallbackTransactionRepositoryFake {
    public array $transactions;
    public array $lookupOrderIds = array();
    public array $failedOrderIds = array();
    public array $updatedOrderIds = array();

    public function __construct( $transactions ) {
        $this->transactions = array();
        foreach ( $transactions as $transaction ) {
            $this->transactions[ $transaction->order_id ] = $transaction;
        }
    }

    public function getTransactionByOrderIds( $orderIds ) {
        $this->lookupOrderIds[] = $orderIds;
        return array_values( array_intersect_key( $this->transactions, array_flip( $orderIds ) ) );
    }

    public function updateTransactionByCallbackVerified( $payload ) {
        $orderId = $payload['condition']['order_id'];
        if ( in_array( $orderId, $this->failedOrderIds, true ) ) {
            return false;
        }
        foreach ( $payload['changes'] as $field => $value ) {
            $this->transactions[ $orderId ]->{$field} = $value;
        }
        $this->updatedOrderIds[] = $orderId;
        return true;
    }
}

final class CallbackPaymentRepositoryFake {
    public bool $cancelBeforeUpdate = false;
    public array $reconciledPickupNumbers = array();
    public array $failedReconciliationPickupNumbers = array();
    public array $reconciliationSnapshots = array();
    public ?CallbackTransactionRepositoryFake $transactions = null;

    public function reconcileCancelledPayments( string $pickup_number = '' ): bool {
        $this->reconciledPickupNumbers[] = $pickup_number;
        if ( null !== $this->transactions ) {
            $this->reconciliationSnapshots[] = array_values( array_map(
                static fn( $transaction ) => $transaction->status ?? '',
                $this->transactions->transactions
            ) );
        }
        return ! in_array( $pickup_number, $this->failedReconciliationPickupNumbers, true );
    }

    public array $payments;
    public array $failedPickupNumbers = array();
    public array $updatedPickupNumbers = array();

    public function __construct( $payments ) {
        $this->payments = $payments;
    }

    public function getPaymentByPaymentId( $pickupNumber ) {
        return $this->payments[ $pickupNumber ] ?? false;
    }

    public function updatePaymentByCallbackVerified( $payload ) {
        $pickupNumber = $payload['condition']['pickup_number'];
        if ( $this->cancelBeforeUpdate ) {
            $this->payments[ $pickupNumber ]->status = 'cancelled';
            $this->cancelBeforeUpdate = false;
        }
        if ( isset( $payload['condition']['status'] ) && $payload['condition']['status'] !== $this->payments[ $pickupNumber ]->status ) {
            return false;
        }
        if ( in_array( $pickupNumber, $this->failedPickupNumbers, true ) ) {
            return false;
        }
        foreach ( $payload['changes'] as $field => $value ) {
            $this->payments[ $pickupNumber ]->{$field} = $value;
        }
        $this->updatedPickupNumbers[] = $pickupNumber;
        return true;
    }
}
