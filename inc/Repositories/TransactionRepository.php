<?php
namespace KiriminAjaOfficial\Repositories;

use KiriminAjaOfficial\Contracts\TransactionPrintRepositoryInterface;
use KiriminAjaOfficial\Queries\WordPressTransactionBadgeQuery;
use KiriminAjaOfficial\Services\TransactionDeliveryType;
use KiriminAjaOfficial\Services\TransactionPhoneIssueCache;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN placeholders are generated from normalized order IDs and receive matching variadic replacements.

// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- All queries use wpdb::prepare() correctly, table names must be interpolated
class TransactionRepository implements TransactionPrintRepositoryInterface {
    public $table;
    private $wpdb;
    
    public function __construct(){
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table = $wpdb->prefix . 'kiriminaja_transactions';
    }
    
    /**
     * Whether WooCommerce HPOS (custom orders table) is the active storage.
     */
    private function isHPOS() {
        return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }

    /**
     * Return the orders table name and column aliases depending on storage.
     * HPOS  → {prefix}wc_orders  (id, date_created_gmt, status)
     * Legacy → {prefix}posts      (ID, post_date, post_status, post_type)
     */
    public function getOrdersTable() {
        $prefix = $this->wpdb->prefix;
        if ( $this->isHPOS() ) {
            return [
                'table'       => "{$prefix}wc_orders",
                'id'          => 'id',
                'date'        => 'date_created_gmt',
                'status'      => 'status',
                'type_col'    => 'type',
                'type_value'  => 'shop_order',
                'trash_field' => 'status',
            ];
        }
        return [
            'table'       => "{$prefix}posts",
            'id'          => 'ID',
            'date'        => 'post_date',
            'status'      => 'post_status',
            'type_col'    => 'post_type',
            'type_value'  => 'shop_order',
            'trash_field' => 'post_status',
        ];
    }

    public function getShippableOrderExistsSql( string $orderIdExpression ): string {
        $order_items_table     = $this->wpdb->prefix . 'woocommerce_order_items';
        $order_itemmeta_table  = $this->wpdb->prefix . 'woocommerce_order_itemmeta';
        $postmeta_table        = $this->wpdb->postmeta;

        return "AND EXISTS (
            SELECT 1
            FROM {$order_items_table} oi
            LEFT JOIN {$order_itemmeta_table} oim_var
                ON oim_var.order_item_id = oi.order_item_id
                AND oim_var.meta_key = '_variation_id'
            LEFT JOIN {$postmeta_table} pm_var
                ON pm_var.post_id = oim_var.meta_value
                AND pm_var.meta_key = '_virtual'
            LEFT JOIN {$order_itemmeta_table} oim_prod
                ON oim_prod.order_item_id = oi.order_item_id
                AND oim_prod.meta_key = '_product_id'
            LEFT JOIN {$postmeta_table} pm_prod
                ON pm_prod.post_id = oim_prod.meta_value
                AND pm_prod.meta_key = '_virtual'
            WHERE oi.order_id = {$orderIdExpression}
                AND oi.order_item_type = 'line_item'
                AND COALESCE(NULLIF(pm_var.meta_value, ''), pm_prod.meta_value, 'no') <> 'yes'
        )";
    }

    /**
     * Check for database errors and log them
     * @param string $operation Calling method.
     * @return bool
     */
    private function hasError( string $operation ){
        if (!empty($this->wpdb->last_error)) {
            \KiriminAjaOfficial\Utils\FailureLog::database( $operation, (string) $this->wpdb->last_error );
            return true;
        }
        return false;
    }
    
    public function getTransactionByOrderIds($orderIds){
        if (empty($orderIds)) {
            return [];
        }
        
        $count = count($orderIds);
        $placeholders = implode(',', array_fill(0, $count, '%s'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_results(
            $this->wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE order_id IN ({$placeholders})",
                ...$orderIds
            )
        );
        return $this->hasError( __METHOD__ ) ? false : $query;
    }

    /**
     * Find an unambiguous transaction for verified Store API replay.
     *
     * @param int|string $id Positive WooCommerce order ID.
     * @return object|null|false Single transaction, absence, or lookup/ambiguity failure.
     */
    public function getUniqueTransactionByWCOrderId( $id ) {
        if ( ! ( is_int( $id ) || is_string( $id ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $id ) || (int) $id <= 0 || (string) (int) $id !== (string) $id ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Replay must detect duplicate rows instead of accepting the first match.
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE wp_wc_order_stat_order_id = %d LIMIT 2",
                (int) $id
            )
        );
        if ( $this->hasError( __METHOD__ ) || ! is_array( $rows ) || count( $rows ) > 1 ) {
            return false;
        }

        return empty( $rows ) ? null : ( is_object( $rows[0] ) ? $rows[0] : false );
    }
    
    public function getTransactionById( int $id ) {
        $id = absint( $id );
        if ( 0 === $id ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_row(
            $this->wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE `id` = %d",
                $id
            )
        );

        return $this->hasError( __METHOD__ ) ? false : $query;
    }

    public function getTransactionByOrderId($orderId){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_row( 
            $this->wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE `order_id` = %s",
                $orderId
            )
        );
        
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    
    /**
     * Atomically reserve an unbooked instant shipment before any remote submission.
     *
     * @param string $order_id KiriminAja order ID.
     * @return bool Whether exactly one transaction was claimed.
     */
    public function claimInstantDispatch( string $order_id ): bool {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write; invalidate only after a successful claim.
        $updated = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->table}
                SET status = 'pending'
                WHERE order_id = %s
                    AND delivery_type = 'instant'
                    AND service IN ('gosend', 'grab_express')
                    AND status = 'new'
                    AND (instant_payment_id IS NULL OR instant_payment_id = '')
                    AND (awb IS NULL OR awb = '')
                    AND instant_status_code IS NULL",
                $order_id
            )
        );

        if ( 1 !== $updated || ! empty( $this->wpdb->last_error ) ) {
            return false;
        }

        $this->invalidateCouriersCache();
        return true;
    }

    /**
     * Release an unbooked claim only when dispatch aborts before calling the API.
     * Never use this after a remote submission, including an ambiguous response.
     *
     * @param string $order_id KiriminAja order ID.
     * @return bool Whether exactly one pending transaction was released.
     */
    public function releaseInstantDispatch( string $order_id ): bool {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic write; invalidate only after a successful release.
        $updated = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->table}
                SET status = 'new'
                WHERE order_id = %s
                    AND delivery_type = 'instant'
                    AND service IN ('gosend', 'grab_express')
                    AND status = 'pending'
                    AND (instant_payment_id IS NULL OR instant_payment_id = '')
                    AND (awb IS NULL OR awb = '')
                    AND instant_status_code IS NULL",
                $order_id
            )
        );

        if ( 1 !== $updated || ! empty( $this->wpdb->last_error ) ) {
            return false;
        }

        $this->invalidateCouriersCache();
        return true;
    }

    /**
     * Fence cancellation before DELETE without inventing a remote lifecycle status.
     *
     * @param string $id KiriminAja order ID.
     * @param int    $expected_code Last confirmed, cancellable remote status code.
     * @param string $attempt_id Optional unique cancellation attempt token.
     * @return bool Whether exactly one Instant transaction was claimed.
     */
    public function claimInstantCancellation( string $id, int $expected_code, string $attempt_id = '' ): bool {
        if ( ! in_array( $expected_code, array( 100, 105, 110 ), true ) ) {
            return false;
        }
        if ( '' !== $attempt_id && 1 !== preg_match( '/^[A-Za-z0-9_-]{1,100}$/D', $attempt_id ) ) {
            return false;
        }
        $marker = 'Instant cancellation requires reconciliation.';
        if ( '' !== $attempt_id ) {
            $marker .= ':' . $attempt_id;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic claim; invalidate only after success.
        $updated = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->table}
                SET rejected_reason = %s
                WHERE order_id = %s
                    AND delivery_type = 'instant'
                    AND service IN ('gosend', 'grab_express')
                    AND status IN ('pending', 'request_pickup')
                    AND instant_status_code IN (100, 105, 110)
                    AND instant_status_code = %d
                    AND (rejected_reason IS NULL OR (rejected_reason <> 'Instant cancellation requires reconciliation.' AND rejected_reason NOT LIKE %s))
                    AND instant_payment_id IS NOT NULL
                    AND instant_payment_id <> ''
                    AND instant_payment_status = 'paid'
                    AND awb IS NOT NULL
                    AND awb <> ''",
                $marker,
                $id,
                $expected_code,
                'Instant cancellation requires reconciliation.:%'
            )
        );

        if ( 1 !== $updated || ! empty( $this->wpdb->last_error ) ) {
            return false;
        }

        $this->invalidateCouriersCache();
        return true;
    }

    /**
     * Compare and swap Instant lifecycle metadata without changing its identity.
     * Expected values are a stored snapshot: never sanitize or normalize them.
     *
     * @param string $id KiriminAja order ID.
     * @param array  $expected Stored lifecycle fields, including status and code.
     * @param array  $changes Incoming lifecycle metadata.
     * @return bool Whether the guarded write succeeded or its exact final state exists.
     */
    public function compareAndSwapInstant( string $id, array $expected, array $changes ): bool {
        $fields = array(
            'status', 'instant_status_code', 'instant_payment_status', 'instant_payment_id',
            'instant_payment_method', 'awb', 'live_tracking_url', 'rejected_reason',
            'created_at', 'request_pickup_at', 'shipped_at', 'return_finished_at',
            'finished_at', 'rejected_at', 'returned_at', 'canceled_at',
            'shipping_info', 'shipment_location_snapshot', 'vehicle', 'shipping_cost',
        );
        if ( '' === $id || empty( $changes ) || ! array_key_exists( 'status', $expected ) || ! array_key_exists( 'instant_status_code', $expected ) ) {
            return false;
        }
        $condition = array( 'order_id' => $id, 'delivery_type' => 'instant' );
        foreach ( $expected as $field => $value ) {
            if ( array_key_exists( $field, $condition ) ) {
                if ( $condition[ $field ] !== $value ) {
                    return false;
                }
                continue;
            }
            if ( ! in_array( $field, $fields, true ) || ( null !== $value && ! is_scalar( $value ) ) ) {
                return false;
            }
            $condition[ $field ] = $value;
        }
        foreach ( $changes as $field => $value ) {
            if ( ! in_array( $field, $fields, true ) || ( null !== $value && ! is_scalar( $value ) ) ) {
                return false;
            }
        }
        // Validate incoming metadata only; immutable partitions are not in the allowlist.
        $changes = $this->normalizeDeliveryChanges( $changes );
        if ( false === $changes ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Guarded atomic lifecycle write.
        $updated = $this->wpdb->update( $this->table, $changes, $condition );
        if ( false === $updated || ! empty( $this->wpdb->last_error ) ) {
            return false;
        }
        if ( $updated > 0 ) {
            $this->invalidatePhoneIssueCache();
            return true;
        }

        $transaction = $this->getTransactionByOrderId( $id );
        if ( ! is_object( $transaction ) ) {
            return false;
        }
        // Replaced expectations must match the new value; every other guard stays
        // mandatory. In particular, a metadata-only write cannot bypass a status race.
        foreach ( array_merge( $condition, $changes ) as $field => $value ) {
            if ( ! property_exists( $transaction, $field ) ) {
                return false;
            }
            $stored = $transaction->{$field};
            if ( null === $stored || null === $value ) {
                if ( $stored !== $value ) {
                    return false;
                }
            } elseif ( (string) $stored !== (string) $value ) {
                return false;
            }
        }
        return true;
    }

    public function getTransactionByWCOrderNumber($wp_wc_order_stat_order_id){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_row(
            $this->wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE `wp_wc_order_stat_order_id` = %d",
                $wp_wc_order_stat_order_id
            )
        );
        
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    
    public function getTransactionByWCOrderNumberForTracking($wp_wc_order_stat_order_id){
        $wp_wc_order_stat_order_id = absint( $wp_wc_order_stat_order_id );
        if ( 0 === $wp_wc_order_stat_order_id ) {
            return false;
        }

        $transactions_table = esc_sql( $this->table );
        $wc_stats_table     = esc_sql( $this->wpdb->prefix . 'wc_order_stats' );
        $posts_table        = esc_sql( $this->wpdb->posts );
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $query = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT 
                    t.*, 
                    w.date_paid as wc_date_paid,
                    p.post_status as wc_post_status
                FROM {$transactions_table} t
                INNER JOIN {$wc_stats_table} w ON t.wp_wc_order_stat_order_id = w.order_id
                INNER JOIN {$posts_table} p ON w.order_id = p.ID
                WHERE t.wp_wc_order_stat_order_id = %d AND p.post_status != %s
                GROUP BY t.wp_wc_order_stat_order_id",
                $wp_wc_order_stat_order_id,
                'trash'
            )
        );
        
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    public function getTransactionByAWBforTracking($trackingNumber){
        $trackingNumber = trim( (string) $trackingNumber );
        if ( '' === $trackingNumber ) {
            return false;
        }

        $normalizedTrackingNumber = preg_replace( '/[^A-Za-z0-9]/', '', $trackingNumber );
        if ( '' === $normalizedTrackingNumber ) {
            $normalizedTrackingNumber = $trackingNumber;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $get_wc_orderid = $this->wpdb->get_row( 
            $this->wpdb->prepare(
                //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT wp_wc_order_stat_order_id FROM {$this->table} WHERE `awb` = %s OR REPLACE(REPLACE(`awb`, '-', ''), ' ', '') = %s OR `order_id` = %s OR REPLACE(REPLACE(`order_id`, '-', ''), ' ', '') = %s OR `wp_wc_order_stat_order_id` = %d",
                $trackingNumber,
                $normalizedTrackingNumber,
                $trackingNumber,
                $normalizedTrackingNumber,
                absint( $trackingNumber )
            )
        );
        if ($this->hasError( __METHOD__ ) || !$get_wc_orderid) {
            return false;
        }
        return $this->getTransactionByWCOrderNumberForTracking($get_wc_orderid->wp_wc_order_stat_order_id);
    }
    
    public function getTransactionByPickupNumber($pickupNumber){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_results( 
            $this->wpdb->prepare(
                //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE pickup_number = %s",
                $pickupNumber
            )
        );
        
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    
    /** Keep courier edits and the indexed partition in the same write. */
    private function normalizeDeliveryChanges( array $changes, array $condition = array() ): array|false {
        $changes = $this->normalizeInstantMetadata( $changes );
        if ( false === $changes ) {
            return false;
        }
        $partition_changed = array_key_exists( 'service', $changes ) || array_key_exists( 'delivery_type', $changes );
        $existing          = null;

        if ( $partition_changed ) {
            if ( array_key_exists( 'order_id', $condition ) && '' !== (string) $condition['order_id'] ) {
                $existing = $this->getTransactionByOrderId( $condition['order_id'] );
            } elseif ( array_key_exists( 'wp_wc_order_stat_order_id', $condition ) && '' !== (string) $condition['wp_wc_order_stat_order_id'] ) {
                $existing = $this->getTransactionByWCOrderId( $condition['wp_wc_order_stat_order_id'] );
            }

            // A lookup error must not turn a partial write into a destructive write.
            if ( false === $existing ) {
                return false;
            }
        }

        if ( $partition_changed ) {
            $classification = is_object( $existing ) ? get_object_vars( $existing ) : array();
            $classification = array_merge( $classification, $changes );
            // A new courier must not inherit the old courier's explicit partition.
            if ( array_key_exists( 'service', $changes ) && ! array_key_exists( 'delivery_type', $changes ) ) {
                unset( $classification['delivery_type'] );
            }
            $changes['delivery_type'] = TransactionDeliveryType::resolve( $classification );

            if ( 'instant' === $changes['delivery_type'] && ! array_key_exists( 'vehicle', $changes ) ) {
                $changes['vehicle'] = is_object( $existing ) ? TransactionDeliveryType::normalizeVehicle( $existing->vehicle ?? null ) : null;
            } else {
                $changes['vehicle'] = 'instant' === $changes['delivery_type'] ? TransactionDeliveryType::normalizeVehicle( $changes['vehicle'] ?? null ) : null;
            }
            $this->invalidateCouriersCache();
        } elseif ( array_key_exists( 'vehicle', $changes ) ) {
            $changes['vehicle'] = TransactionDeliveryType::normalizeVehicle( $changes['vehicle'] );
        }
        return $changes;
    }

    /** Validate only supplied metadata; omitted fields must never clear stored values. */
    private function normalizeInstantMetadata( array $changes ): array|false {
        foreach ( array( 'instant_status_code', 'instant_payment_status', 'instant_payment_method', 'instant_payment_id', 'destination_latitude', 'destination_longitude', 'live_tracking_url' ) as $field ) {
            if ( ! array_key_exists( $field, $changes ) || null === $changes[ $field ] ) {
                continue;
            }
            $value = $changes[ $field ];
            if ( 'instant_status_code' === $field ) {
                if ( ! is_int( $value ) && ! ( is_string( $value ) && preg_match( '/^[0-9]+$/D', $value ) ) ) {
                    return false;
                }
                $digits = ltrim( (string) $value, '0' );
                // The persisted column is a signed MySQL INT, not a platform-sized PHP integer.
                if ( $value < 0 || strlen( $digits ) > 10 || ( 10 === strlen( $digits ) && strcmp( $digits, '2147483647' ) > 0 ) ) {
                    return false;
                }
                $changes[ $field ] = (int) $digits;
            } elseif ( 'destination_latitude' === $field || 'destination_longitude' === $field ) {
                if ( ! ( is_int( $value ) || is_float( $value ) || is_string( $value ) ) || ! is_numeric( $value ) ) {
                    return false;
                }
                $value = (float) $value;
                $limit = 'destination_latitude' === $field ? 90 : 180;
                if ( ! is_finite( $value ) || $value < -$limit || $value > $limit ) {
                    return false;
                }
                $changes[ $field ] = $value;
            } else {
                if ( ! is_string( $value ) ) {
                    return false;
                }
                if ( 'instant_payment_id' === $field && ( function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value ) ) > 100 ) {
                    return false;
                }
                if ( 'live_tracking_url' === $field ) {
                    $value = trim( $value );
                    if ( '' !== $value && ( ! filter_var( $value, FILTER_VALIDATE_URL ) || ! in_array( strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) ), array( 'https', 'http' ), true ) ) ) {
                        return false;
                    }
                    $changes[ $field ] = esc_url_raw( $value, array( 'https', 'http' ) );
                    continue;
                }
                if ( 'instant_payment_status' === $field || 'instant_payment_method' === $field ) {
                    $value   = strtolower( trim( $value ) );
                    $allowed = 'instant_payment_status' === $field ? array( 'paid', 'unpaid', 'pending', 'refunded' ) : array( 'credit', 'qris', 'top' );
                    if ( ! in_array( $value, $allowed, true ) ) {
                        return false;
                    }
                } else {
                    $value = sanitize_text_field( $value );
                }
                $changes[ $field ] = $value;
            }
        }
        return $changes;
    }

    public function updateTransactionByCallback($payloads){
        $payloads['changes'] = $this->normalizeDeliveryChanges( $payloads['changes'], $payloads['condition'] ?? array() );
        if ( false === $payloads['changes'] ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $this->wpdb->update($this->table, $payloads['changes'], $payloads['condition']);
        if ( false !== $updated && empty( $this->wpdb->last_error ) ) {
            $this->invalidatePhoneIssueCache();
        }
        
        return false !== $updated && !$this->hasError( __METHOD__ );
    }

    /**
     * Update a transaction and verify idempotent zero-row writes.
     *
     * @param array $payloads Update changes and conditions.
     * @return bool
     */
    public function updateTransactionByCallbackVerified( $payloads ) {
        $payloads['changes'] = $this->normalizeDeliveryChanges( $payloads['changes'], $payloads['condition'] ?? array() );
        if ( false === $payloads['changes'] ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $this->wpdb->update( $this->table, $payloads['changes'], $payloads['condition'] );

        if ( false === $updated || $this->hasError( __METHOD__ ) ) {
            return false;
        }

        if ( $updated > 0 ) {
            $this->invalidatePhoneIssueCache();
            return true;
        }

        $order_id = $payloads['condition']['order_id'] ?? '';
        if ( '' === (string) $order_id ) {
            return false;
        }

        $transaction = $this->getTransactionByOrderId( $order_id );
        if ( ! $transaction ) {
            return false;
        }

        foreach ( $payloads['changes'] as $field => $value ) {
            if ( ! property_exists( $transaction, $field ) || (string) $transaction->{$field} !== (string) $value ) {
                return false;
            }
        }

        return true;
    }
    
    /**
     * Alias for getTransactionByPickupNumber
     * @deprecated Use getTransactionByPickupNumber instead
     */
    public function getTransactionDataByPickupNumber($pickupNumber){
        return $this->getTransactionByPickupNumber($pickupNumber);
    }
    public function getTransactionByWCOrderId($WCOrderId){
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_row( 
            $this->wpdb->prepare(
                //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM {$this->table} WHERE wp_wc_order_stat_order_id = %d",
                $WCOrderId
            )
        );
        
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    
    public function createTransaction($payload){
        $payload = $this->normalizeInstantMetadata( $payload );
        if ( false === $payload ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $inserted = $this->wpdb->query(
            $this->wpdb->prepare(
                //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "INSERT INTO {$this->table} 
                (
                    `order_id`, 
                    `shipping_info`, 
                    `destination_sub_district_id`, 
                    `destination_sub_district`, 
                    `status`, 
                    `service`, 
                    `service_name`, 
                    `delivery_type`,
                    `vehicle`,
                    `weight`, 
                    `width`, 
                    `height`, 
                    `length`, 
                    `shipping_cost`, 
                    `insurance_cost`, 
                    `cod_fee`, 
                    `transaction_value`, 
                    `created_at`, 
                    `wp_wc_order_stat_order_id`,
                    `discount_amount`,
                    `discount_percentage`,
                    `woocommerce_discount_amount`,
                    `woocommerce_discount_description`,
                    `is_deficit`,
                    `cod_minimum`,
                    `shipment_location_id`,
                    `shipment_location_snapshot`,
                    `instant_status_code`,
                    `instant_payment_status`,
                    `instant_payment_method`,
                    `instant_payment_id`,
                    `destination_latitude`,
                    `destination_longitude`,
                    `live_tracking_url`
                ) 
                VALUES (%s, %s, %d, %s, %s, %s, %s, %s, NULLIF(%s, ''), %d, %f, %f, %f, %f, %f, %f, %f, %s, %d, %f, %f, %f, %s, %d, %f, %d, %s, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''))",
                $payload['order_id'],
                $payload['shipping_info'],
                $payload['destination_sub_district_id'],
                $payload['destination_sub_district'],
                $payload['status'],
                $payload['service'],
                $payload['service_name'],
                TransactionDeliveryType::resolve( $payload ),
                TransactionDeliveryType::normalizeVehicle( $payload['vehicle'] ?? null ) ?? '',
                $payload['weight'],
                $payload['width'],
                $payload['height'],
                $payload['length'],
                $payload['shipping_cost'],
                $payload['insurance_cost'],
                $payload['cod_fee'],
                $payload['transaction_value'],
                $payload['created_at'],
                $payload['wp_wc_order_stat_order_id'],
                $payload['discount_amount'] ?? null,
                $payload['discount_percentage'] ?? null,
                $payload['woocommerce_discount_amount'] ?? 0,
                $payload['woocommerce_discount_description'] ?? null,
                $payload['is_deficit'] ?? 0,
                $payload['cod_minimum'] ?? null,
                $payload['shipment_location_id'] ?? null,
                $payload['shipment_location_snapshot'] ?? null,
                $payload['instant_status_code'] ?? '',
                $payload['instant_payment_status'] ?? '',
                $payload['instant_payment_method'] ?? '',
                $payload['instant_payment_id'] ?? '',
                $payload['destination_latitude'] ?? '',
                $payload['destination_longitude'] ?? '',
                $payload['live_tracking_url'] ?? ''
            )
        );
        $this->invalidateCouriersCache();
        return false !== $inserted && !$this->hasError( __METHOD__ );
    }
    public function getTransactionByOldestDate(){
        $shippable_order_clause = $this->getShippableOrderExistsSql( 'wp_wc_order_stat_order_id' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $shippable_order_clause is built from controlled internal SQL fragments only.
        $query = $this->wpdb->get_row(
            "SELECT * FROM {$this->table} WHERE created_at IS NOT NULL {$shippable_order_clause} ORDER BY created_at ASC LIMIT 1"
        );
        
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    public function getTransactionByOrderIdsForResiPrint($orderIds){
        if (empty($orderIds)) {
            return [];
        }
        
        $prefix = $this->wpdb->prefix;
        $count = count($orderIds);
        $placeholders = implode(', ', array_fill(0, $count, '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        $query = $this->wpdb->get_results( 
            $this->wpdb->prepare(
                //phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT 
                    t.*,
                    p.post_excerpt as checkout_note,
                    COUNT(w.product_id) as item_count
                FROM {$this->table} t
                INNER JOIN {$prefix}posts p ON t.wp_wc_order_stat_order_id = p.ID
                INNER JOIN {$prefix}wc_order_product_lookup w ON t.wp_wc_order_stat_order_id = w.order_id
                WHERE t.order_id IN ({$placeholders})
                GROUP BY t.wp_wc_order_stat_order_id",
                ...$orderIds
            )
         );
         
        return $this->hasError( __METHOD__ ) ? false : $query;
    }
    /**
     * @deprecated Typo in method name, use getTransactionByOrderIds instead
     */
    public function getTransctionByOrderIds($orderIds){
        return $this->getTransactionByOrderIds($orderIds);
    }
    public function getCountTransactionProcessNew(){
        // Phone issues change the badge partition, never the total pending order count.
        return ( new WordPressTransactionBadgeQuery( $this->wpdb ) )->getCounts( array() )['total'];
    }

    /**
     * Distinct order count for the Transactions list.
     * Pass null/empty/'all' to count every status — used by the "All"
     * pill on the Transactions page so the badge matches the rendered rows.
     */
    public function getCountByPostStatus( $postStatus ){
        $o = $this->getOrdersTable();
        $shippable_order_clause = $this->getShippableOrderExistsSql( "p.{$o['id']}" );

        if ( null === $postStatus || '' === $postStatus || 'all' === $postStatus ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $query = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.{$o['id']})
                    FROM {$o['table']} p
                    INNER JOIN {$this->table} t
                        ON p.{$o['id']} = t.wp_wc_order_stat_order_id
                    WHERE p.{$o['type_col']} = %s
                        AND p.{$o['trash_field']} NOT IN ('trash','auto-draft')
                        {$shippable_order_clause}",
                    $o['type_value']
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        } else {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $query = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.{$o['id']})
                    FROM {$o['table']} p
                    INNER JOIN {$this->table} t
                        ON p.{$o['id']} = t.wp_wc_order_stat_order_id
                    WHERE p.{$o['status']} = %s
                        AND t.status = %s
                        {$shippable_order_clause}",
                    $postStatus,
                    'new'
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        }

        return $this->hasError( __METHOD__ ) ? 0 : (int) $query;
    }

    /**
     * Count distinct orders that have already been processed — i.e. have
     * a matching record in kiriminaja_payments (synced with the Payments
     * / Request Pickup page). Excludes cancelled transactions.
     */
    public function getCountProcessed() {
        $o = $this->getOrdersTable();
        $shippable_order_clause = $this->getShippableOrderExistsSql( "p.{$o['id']}" );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $query = $this->wpdb->get_var(
            "SELECT COUNT(DISTINCT p.{$o['id']})
            FROM {$o['table']} p
            INNER JOIN {$this->table} t
                ON p.{$o['id']} = t.wp_wc_order_stat_order_id
            INNER JOIN {$this->wpdb->prefix}kiriminaja_payments pay
                ON t.pickup_number = pay.pickup_number
            WHERE p.{$o['trash_field']} NOT IN ('trash','auto-draft')
                AND t.status != 'canceled'
                {$shippable_order_clause}"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $this->hasError( __METHOD__ ) ? 0 : (int) $query;
    }

    /**
     * Count distinct orders that are cancelled in WooCommerce and have
     * a KiriminAja transaction record.
     */
    public function getCountCancelled() {
        $o = $this->getOrdersTable();
        $shippable_order_clause = $this->getShippableOrderExistsSql( "p.{$o['id']}" );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $query = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(DISTINCT p.{$o['id']})
                FROM {$o['table']} p
                INNER JOIN {$this->table} t
                    ON p.{$o['id']} = t.wp_wc_order_stat_order_id
                WHERE p.{$o['status']} = %s
                    {$shippable_order_clause}",
                'wc-cancelled'
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $this->hasError( __METHOD__ ) ? 0 : (int) $query;
    }

    /**
     * Count distinct orders flagged as COD deficit (is_deficit = 1).
     */
    public function getCountDeficit(): int {
        $o = $this->getOrdersTable();
        $shippable_order_clause = $this->getShippableOrderExistsSql( "p.{$o['id']}" );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $query = $this->wpdb->get_var(
            "SELECT COUNT(DISTINCT p.{$o['id']})
            FROM {$o['table']} p
            INNER JOIN {$this->table} t
                ON p.{$o['id']} = t.wp_wc_order_stat_order_id
            WHERE p.{$o['trash_field']} NOT IN ('trash','auto-draft')
                AND t.is_deficit = 1
                {$shippable_order_clause}"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $this->hasError( __METHOD__ ) ? 0 : (int) $query;
    }

    public function getDistinctCouriers() {
        $cache_key = 'kiriof_distinct_couriers';
        $cached    = get_transient($cache_key);
        if (false !== $cached) {
            return $cached;
        }

        $shippable_order_clause = $this->getShippableOrderExistsSql( 't.wp_wc_order_stat_order_id' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $shippable_order_clause is built from controlled internal SQL fragments only.
        $results = $this->wpdb->get_results(
            "SELECT DISTINCT service FROM {$this->table} t WHERE service IS NOT NULL AND service != '' {$shippable_order_clause} ORDER BY service ASC"
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if ($this->hasError( __METHOD__ )) {
            return [];
        }

        set_transient($cache_key, $results, HOUR_IN_SECONDS);
        return $results;
    }

    public function invalidateCouriersCache() {
        $this->invalidatePhoneIssueCache();
        delete_transient('kiriof_distinct_couriers');
        delete_transient('kiriof_distinct_couriers_express');
        delete_transient('kiriof_distinct_couriers_instant');
        delete_transient('kiriof_distinct_couriers_visible_v2_express');
        delete_transient('kiriof_distinct_couriers_visible_v2_instant');
    }

    private function invalidatePhoneIssueCache(): void {
        if ( class_exists( TransactionPhoneIssueCache::class ) ) {
            TransactionPhoneIssueCache::invalidate();
        }
    }

    /**
     * Mark transactions as printed by KiriminAja order ID.
     *
     * @param string[] $order_ids KiriminAja order IDs.
     * @return bool
     */
    #[\Override]
    public function markPrintedByOrderIds( array $order_ids ): bool {
        $order_ids = array_values(
            array_filter(
                array_map( 'strval', $order_ids ),
                static function ( $order_id ) {
                    return '' !== $order_id;
                }
            )
        );

        if ( empty( $order_ids ) ) {
            return true;
        }

        $placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%s' ) );
        $query_args   = array_merge(
            array(
                1,
                current_time( 'mysql' ),
            ),
            $order_ids
        );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholder list is generated from normalized order IDs and receives the matching variadic replacements.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN placeholders match the normalized order IDs in $query_args.
        $updated = $this->wpdb->query(
            $this->wpdb->prepare(
                "UPDATE {$this->table}
                SET is_printed = %d, printed_at = %s
                WHERE order_id IN ({$placeholders})",
                ...$query_args
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

        return false !== $updated && ! $this->hasError( __METHOD__ );
    }

    /**
     * Update COD-related values for a transaction (used by COD adjustment flow).
     *
     * @param string $kaOrderId  KiriminAja order ID (order_id column).
     * @param array  $values {
     *   @type float $cod              New total COD amount.
     *   @type float $cod_fee          New COD fee.
     *   @type float $cod_minimum      New COD minimum.
     *   @type int   $is_deficit       0 or 1.
     * }
     * @return bool
     */
    public function updateTransactionCodValues( string $kaOrderId, array $values ): bool {
        $allowed = [ 'transaction_value', 'cod_fee', 'cod_minimum', 'is_deficit' ];
        $updateData = array_intersect_key( $values, array_flip( $allowed ) );

        if ( empty( $updateData ) ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $this->wpdb->update(
            $this->table,
            $updateData,
            [ 'order_id' => $kaOrderId ]
        );

        return ! $this->hasError( __METHOD__ );
    }

    /**
     * Update the shipment (pickup) origin assigned to a transaction.
     *
     * @param string $kaOrderId  KiriminAja order id.
     * @param int    $locationId Shipment location id.
     * @param string $snapshot   JSON snapshot of the chosen location.
     * @return bool
     */
    public function updateTransactionShipmentLocation( string $kaOrderId, int $locationId, string $snapshot, array $courier = array() ): bool {
        $changes = array_merge( [
                'shipment_location_id'       => $locationId,
                'shipment_location_snapshot' => $snapshot,
            ], array_intersect_key( $courier, array_flip( array( 'service', 'service_name', 'shipping_cost', 'discount_amount' ) ) ) );

        return $this->updateTransactionByCallbackVerified(
            array(
                'changes'   => $changes,
                'condition' => array( 'order_id' => $kaOrderId ),
            )
        );
    }

    public function updateTransaction($payload){
        $updateData = [
            'destination_sub_district_id' => $payload['destination_sub_district_id'],
            'destination_sub_district' => $payload['destination_sub_district'],
            'service' => $payload['service'],
            'service_name' => $payload['service_name'],
            'shipping_cost' => $payload['shipping_cost'],
            'insurance_cost' => $payload['insurance_cost'],
            'cod_fee' => $payload['cod_fee'],
        ];
        
        // Add discount fields if provided
        if (isset($payload['discount_amount'])) {
            $updateData['discount_amount'] = $payload['discount_amount'];
        }
        if (isset($payload['discount_percentage'])) {
            $updateData['discount_percentage'] = $payload['discount_percentage'];
        }
        if (isset($payload['woocommerce_discount_amount'])) {
            $updateData['woocommerce_discount_amount'] = $payload['woocommerce_discount_amount'];
        }
        if (isset($payload['woocommerce_discount_description'])) {
            $updateData['woocommerce_discount_description'] = $payload['woocommerce_discount_description'];
        }
        if (isset($payload['is_deficit'])) {
            $updateData['is_deficit'] = $payload['is_deficit'];
        }
        if (isset($payload['cod_minimum'])) {
            $updateData['cod_minimum'] = $payload['cod_minimum'];
        }
        
        $where = ['wp_wc_order_stat_order_id' => $payload['wp_wc_order_stat_order_id']];
        
        $changes = $this->normalizeDeliveryChanges( array_merge( $updateData, array_intersect_key( $payload, array_flip( array( 'delivery_type', 'vehicle', 'instant_status_code', 'instant_payment_status', 'instant_payment_method', 'instant_payment_id', 'destination_latitude', 'destination_longitude', 'live_tracking_url' ) ) ) ), $where );
        if ( false === $changes ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $this->wpdb->update($this->table, $changes, $where);
        $this->invalidateCouriersCache();
        return false !== $updated && !$this->hasError( __METHOD__ );
    }
}
