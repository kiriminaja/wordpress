<?php
/** Cancels a deficit order through the real handler, listener, service and repository. */
namespace KiriminAjaOfficial\Base {
    class BaseInit { public function logThis( ...$args ) {} }
}
namespace KiriminAjaOfficial\Repositories {
    class KiriminajaApiRepository {
        public array $calls = array();
        public bool $accept = true;
        public function cancelShipment( $awb, $reason ) {
            $this->calls[] = array( $awb, $reason );
            // The carrier refuses a shipment it has already cancelled.
            return $this->accept && 1 === count( $this->calls )
                ? array( 'status' => true, 'data' => array() )
                : array( 'status' => false, 'data' => 'Carrier refused' );
        }
    }
}
namespace {
    define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
    define( 'KIRIOF_NONCE', 'test' );
    function __( $text, $domain = '' ) { return $text; }
    function current_user_can( $capability ) { return true; }
    function wp_verify_nonce( $nonce, $action ) { return true; }
    function sanitize_text_field( $value ) { return $value; }
    function wp_unslash( $value ) { return $value; }
    function kiriof_sanitize_recursive( $value ) { return $value; }
    function kiriof_helper() { return new class { public function dateConvertGMT( $date ) { return $date; } }; }
    function kiriof_log( $level, $message, $context = array() ) { $GLOBALS['logs'][] = array( $level, $context ); }
    function wc_get_order( $id ) { return $GLOBALS['order']; }
    final class JsonResponse extends Error {
        public function __construct( public readonly bool $success, public readonly mixed $data ) { parent::__construct(); }
    }
    function wp_send_json_success( $data ) { throw new JsonResponse( true, $data ); }
    function wp_send_json_error( $data ) { throw new JsonResponse( false, $data ); }
    require ABSPATH . 'vendor/autoload.php';

    $input           = json_decode( $argv[1], true, 512, JSON_THROW_ON_ERROR );
    $GLOBALS['logs'] = array();

    /** Behaves like wpdb, which removes strict SQL modes: an unknown enum value is stored as ''. */
    $GLOBALS['wpdb'] = new class( $input ) {
        private const STATUSES = array( 'new', 'request_pickup', 'pending', 'finished', 'shipped', 'return', 'returned', 'rejected', 'canceled' );
        public string $prefix = 'wp_';
        public string $last_error = '';
        public array $row;
        private string $write;
        public function __construct( array $input ) {
            $this->write = $input['write'] ?? 'ok';
            $this->row   = array_replace(
                array( 'order_id' => 'KA-1', 'delivery_type' => 'express', 'service' => 'jne', 'status' => 'request_pickup', 'awb' => 'AWB-1', 'is_deficit' => '1', 'canceled_at' => null, 'wp_wc_order_stat_order_id' => '10' ),
                $input['row'] ?? array()
            );
        }
        public function prepare( $sql, ...$args ) { return $sql; }
        public function get_row( $sql ) { return (object) $this->row; }
        public function update( $table, $changes, $condition ) {
            if ( 'error' === $this->write ) {
                $this->last_error = 'Lost connection';
                return false;
            }
            if ( 'no_match' === $this->write ) {
                return 0;
            }
            if ( isset( $changes['status'] ) && ! in_array( $changes['status'], self::STATUSES, true ) ) {
                $changes['status'] = '';
            }
            $this->row = array_replace( $this->row, $changes );
            return 1;
        }
    };

    $repository = new \KiriminAjaOfficial\Repositories\TransactionRepository();
    $api        = new \KiriminAjaOfficial\Repositories\KiriminajaApiRepository();
    $api->accept = $input['accept'] ?? true;

    $listener = ( new ReflectionClass( \KiriminAjaOfficial\Controllers\TransactionProcessController::class ) )->newInstanceWithoutConstructor();
    ( new ReflectionProperty( $listener, 'transactionRepository' ) )->setValue( $listener, $repository );
    ( new ReflectionProperty( $listener, 'cancelTransactionService' ) )->setValue(
        $listener,
        new \KiriminAjaOfficial\Services\TransactionProcessServices\CancelTransactionService( $repository, $api )
    );

    $GLOBALS['order'] = new class( $listener ) {
        public string $status = 'processing';
        public array $meta = array( 'cod-deficit' => '1' );
        public array $notes = array();
        public int $saves = 0;
        public function __construct( private object $listener ) {}
        public function get_status() { return $this->status; }
        public function update_status( $status, $note = '' ) {
            $changed      = $status !== $this->status;
            $this->status = $status;
            if ( $changed && 'cancelled' === $status ) {
                $this->listener->handleWcOrderCancelled( 10 );
            }
            return true;
        }
        public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
        public function add_order_note( $note ) { $this->notes[] = $note; }
        public function save() { ++$this->saves; }
    };

    $_POST      = array( 'data' => array( 'nonce' => 'test', 'order_package_id' => 'KA-1' ) );
    $controller = new \KiriminAjaOfficial\Controllers\CodAdjustmentController(
        $repository,
        ( new ReflectionClass( \KiriminAjaOfficial\Repositories\CodFeeApiRepository::class ) )->newInstanceWithoutConstructor(),
        $api
    );
    $response = null;
    try {
        $controller->handleCancelDeficit();
    } catch ( JsonResponse $sent ) {
        $response = array( 'success' => $sent->success, 'data' => $sent->data );
    }

    echo json_encode(
        array(
            'response'     => $response,
            'calls'        => $api->calls,
            'row'          => $GLOBALS['wpdb']->row,
            'order'        => get_object_vars( $GLOBALS['order'] ),
            'logs'         => $GLOBALS['logs'],
            'guard_active' => \KiriminAjaOfficial\Services\OrderCancellationGuard::isActive( 10 ),
        ),
        JSON_THROW_ON_ERROR
    );
}
