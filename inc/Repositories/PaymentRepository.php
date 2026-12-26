<?php
namespace KiriminAjaOfficial\Repositories;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PaymentRepository{
    public $table;
    /**
     * Repair unpaid payments only when every member shipment is cancelled.
     *
     * The joined aggregate includes all members, not just a webhook/page subset.
     * Paid payments are deliberately preserved; cancellation is not a refund.
     *
     * @param string $pickup_number Optional pickup scope; empty repairs historical rows.
     * @return bool Whether the database operation succeeded (including no changes).
     */
    public function reconcileCancelledPayments( string $pickup_number = '' ): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i AS p
                INNER JOIN (
                    SELECT pickup_number FROM %i
                    WHERE pickup_number IS NOT NULL AND pickup_number != ''
                    GROUP BY pickup_number
                    HAVING COUNT(*) > 0 AND SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('canceled', 'cancelled') THEN 0 ELSE 1 END) = 0
                ) AS cancelled_pickups ON cancelled_pickups.pickup_number = p.pickup_number
                SET p.status = 'cancelled'
                WHERE p.status IN ('unpaid', '') AND ( %s = '' OR p.pickup_number = %s )",
                $this->table,
                $wpdb->prefix . 'kiriminaja_transactions',
                $pickup_number,
                $pickup_number
            )
        );

        return false !== $updated && empty( $wpdb->last_error );
    }

    public function __construct(){
        global $wpdb;
        $this->table = $wpdb->prefix . 'kiriminaja_payments';
    }
    public function getPaymentById($id){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $query = $wpdb->get_row(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM `{$this->table}` WHERE `id` = %d",
                $id
            ) 
        );
        if (strlen(@$wpdb->last_error ?? '') > 0){
            \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            return false;
        }
        return $query;
    }
    
    public function getPaymentByPaymentId($paymentId){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $query = $wpdb->get_row( 
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE pickup_number = %s", 
                $paymentId
            )
        );
        if (strlen(@$wpdb->last_error ?? '') > 0){
            \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            return false;
        }
        return $query;
    }
    
    public function getPaymentByOldestDate(){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $query = $wpdb->get_row( 
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE created_at IS NOT NULL ORDER BY created_at ASC"
            )
        );
        if (strlen(@$wpdb->last_error ?? '') > 0){
            \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            return false;
        }
        return $query;
    }
    public function updatePaymentByCallback($payloads){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->update($this->table, $payloads['changes'], $payloads['condition']);
        if (strlen(@$wpdb->last_error ?? '') > 0){
            \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            return false;
        }
        return true;
    }

    /**
     * Update a payment and verify idempotent zero-row writes.
     *
     * @param array $payloads Update changes and conditions.
     * @return bool
     */
    public function updatePaymentByCallbackVerified( $payloads ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->update( $this->table, $payloads['changes'], $payloads['condition'] );
        if ( false === $updated || strlen( @$wpdb->last_error ?? '' ) > 0 ) {
            if ( strlen( @$wpdb->last_error ?? '' ) > 0 ) {
                \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            }
            return false;
        }

        if ( $updated > 0 ) {
            return true;
        }

        $pickup_number = $payloads['condition']['pickup_number'] ?? '';
        if ( '' === (string) $pickup_number ) {
            return false;
        }

        $payment = $this->getPaymentByPaymentId( $pickup_number );
        if ( ! $payment ) {
            return false;
        }

        foreach ( $payloads['changes'] as $field => $value ) {
            if ( ! property_exists( $payment, $field ) || (string) $payment->{$field} !== (string) $value ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Count of "Waiting for Payment" rows shown on the Shipment Process page.
     *
     * Mirrors the list query in templates/request-pickup/index.php which
     * groups by pickup_number, so we use COUNT(DISTINCT pickup_number) to
     * match what the merchant sees in the table when the "Waiting for
     * Payment" tab is selected (kiriminaja_payments.status = 'unpaid').
     */
    public function getCountUnpaid(){
        return $this->getCountByStatus( 'unpaid' );
    }

    /**
     * Distinct pickup count for an arbitrary payment status (e.g. 'unpaid',
     * 'paid'). Pass null/empty string to count every pickup regardless of
     * status — useful for the "All" filter pill on the Payments page.
     *
     * Always returns an int (0 on error) so callers can format it directly.
     */
    public function getCountByStatus( $status ){
        global $wpdb;

        if ( null === $status || '' === $status || 'all' === $status ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $count = $wpdb->get_var( "SELECT COUNT(DISTINCT pickup_number) FROM {$this->table}" );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $count = $wpdb->get_var(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT COUNT(DISTINCT pickup_number) FROM {$this->table} WHERE status = %s",
                    $status
                )
            );
        }

        if ( strlen( @$wpdb->last_error ?? '' ) > 0 ) {
            \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            return 0;
        }
        return (int) $count;
    }
    public function createPayment($payload){
        global $wpdb;
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "INSERT INTO {$this->table} (
                `pickup_number`, 
                `status`, 
                `method`, 
                `order_amt`, 
                `pickup_schedule`, 
                `created_at`
                ) VALUES (%s, %s, %s, %s, %s, %s)",
                $payload['pickup_number'],  // %s
                $payload['status'],        // %s
                $payload['method'],        // %s
                $payload['order_amt'], // %s
                $payload['pickup_schedule'], // %s
                $payload['created_at']      // %s
            )
        );
        
        if (strlen(@$wpdb->last_error ?? '') > 0){
            \KiriminAjaOfficial\Utils\FailureLog::database( __METHOD__, (string) $wpdb->last_error );
            return false;
        }
        return true;
    }
}
