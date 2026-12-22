<?php

namespace KiriminAjaOfficial\Queries;

use KiriminAjaOfficial\Contracts\PaymentListQueryInterface;
use KiriminAjaOfficial\Services\ListDateRangeFilter;
use KiriminAjaOfficial\Enums\PaymentStatus;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This read-only payment/transaction aggregate requires uncached SQL.

/**
 * WordPress database read model for the Payments admin list.
 */
class WordPressPaymentListQuery implements PaymentListQueryInterface {
    /** @var object WordPress database connection. */
    private $wpdb;

    /**
     * @param object|null $wpdb WordPress database connection.
     */
    public function __construct( $wpdb = null ) {
        if ( null === $wpdb ) {
            global $wpdb;
        }

        $this->wpdb = $wpdb;
    }

    /** {@inheritDoc} */
    #[\Override]
    public function getPage( array $filters, int $page, int $items_per_page ): array {
        $wpdb = $this->wpdb;
        $page = max( 1, $page );
        $items_per_page = max( 1, $items_per_page );
        $filters = array_merge( $filters, ListDateRangeFilter::normalize( $filters ) );
        $groups = $this->getPaymentGroupsSql();
        $status = PaymentStatus::fromValue( $filters['status'] )->value ?? '';
        // Filter after aggregation so payment group membership and totals stay intact.
        $date_sql = ListDateRangeFilter::sql( $wpdb, 'created_at', $filters );
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Groups are fixed SQL with %i-prepared identifiers; date bounds are separately prepared and filter values are prepared below.
        $total = (int) $wpdb->get_var( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Groups use fixed SQL with prepared identifiers; date SQL contains only validated, separately prepared bounds.
            "SELECT COUNT(*) FROM ({$groups}) payment_groups WHERE ( %d = 0 OR payment_identity LIKE %s ) AND ( %d = 0 OR created_at LIKE %s ) AND ( %d = 0 OR status = %s )" . "{$date_sql}",
            '' !== $filters['key'] ? 1 : 0,
            '%' . $wpdb->esc_like( $filters['key'] ) . '%',
            '' !== $filters['month'] ? 1 : 0,
            $wpdb->esc_like( $filters['month'] ) . '%',
            '' !== $status ? 1 : 0,
            $status
        ) );
        $total_pages = (int) ceil( $total / $items_per_page );
        if ( $total_pages > 0 ) {
            $page = min( $page, $total_pages );
        }
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Same fixed aggregate and separately prepared date bounds as the count; filter and pagination values are prepared below.
        $results = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same fixed aggregate and separately prepared date bounds as the count; filter and pagination values are prepared here.
            "SELECT * FROM ({$groups}) payment_groups WHERE ( %d = 0 OR payment_identity LIKE %s ) AND ( %d = 0 OR created_at LIKE %s ) AND ( %d = 0 OR status = %s )" . "{$date_sql}" . ' ORDER BY created_at DESC, row_key ASC LIMIT %d, %d',
            '' !== $filters['key'] ? 1 : 0,
            '%' . $wpdb->esc_like( $filters['key'] ) . '%',
            '' !== $filters['month'] ? 1 : 0,
            $wpdb->esc_like( $filters['month'] ) . '%',
            '' !== $status ? 1 : 0,
            $status,
            ( $page - 1 ) * $items_per_page,
            $items_per_page
        ) );
        // Fetch complete membership separately: GROUP_CONCAT is length limited and
        // can silently omit orders from the authorized payment refresh request.
        $instant_ids = array();
        foreach ( $results as $row ) {
            $row->order_ids = array();
            if ( 'instant' === $row->delivery_type ) {
                $instant_ids[] = (string) $row->instant_payment_id;
            }
        }
        if ( $instant_ids ) {
            $member_args = array();
            foreach ( $instant_ids as $instant_id ) {
                $member_args[] = $instant_id;
                $member_args[] = $wpdb->prefix . 'kiriminaja_transactions';
                $member_args[] = 'instant';
                $member_args[] = $instant_id;
            }
            // Compare the column directly with literals so its collation wins even
            // when the connection differs. Return the page identity for PHP grouping.
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Each UNION branch has four placeholders and four corresponding arguments in the flattened array.
            $members = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only the branch count is dynamic; each branch prepares its identifier and all values.
                implode( ' UNION ALL ', array_fill( 0, count( $instant_ids ), 'SELECT %s AS instant_payment_id, order_id FROM %i WHERE delivery_type = %s AND instant_payment_id = %s' ) ) . ' ORDER BY order_id ASC',
                $member_args
            ) );
            $order_ids = array();
            foreach ( $members as $member ) {
                $order_ids[ (string) $member->instant_payment_id ][] = (string) $member->order_id;
            }
            foreach ( $results as $row ) {
                if ( 'instant' === $row->delivery_type ) {
                    $row->order_ids = $order_ids[ (string) $row->instant_payment_id ] ?? array();
                }
            }
        }
        $this->logDatabaseError();
        return array( 'results' => $results, 'page' => $page, 'items_per_page' => $items_per_page, 'total_pages' => $total_pages, 'total' => $total );
    }

    /** {@inheritDoc} */
    #[\Override]
    public function getStatusCounts(): array {
        $wpdb = $this->wpdb;
        $counts = array( 'all' => 0 ) + array_fill_keys( array_column( PaymentStatus::cases(), 'value' ), 0 );
        $groups = $this->getPaymentGroupsSql();
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Groups are fixed SQL with %i-prepared table identifiers; status literals are fixed and there are no request values.
        $rows = $wpdb->get_results( "SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'unpaid' THEN 1 ELSE 0 END) AS unpaid, SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS paid, SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending, SUM(CASE WHEN status = 'refunded' THEN 1 ELSE 0 END) AS refunded, SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled FROM ({$groups}) payment_groups" );
        if ( ! empty( $rows ) ) {
            $counts['all'] = (int) $rows[0]->total;
            foreach ( array_column( PaymentStatus::cases(), 'value' ) as $status ) {
                $counts[ $status ] = (int) $rows[0]->{$status};
            }
        }
        $this->logDatabaseError();
        return $counts;
    }

    /** {@inheritDoc} */
    #[\Override]
    public function getOldestCreatedAt(): ?string {
        $groups = $this->getPaymentGroupsSql();
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Groups are fixed SQL with %i-prepared plugin table names; this query has no request values.
        $created_at = $this->wpdb->get_var( "SELECT created_at FROM ({$groups}) payment_groups WHERE created_at IS NOT NULL ORDER BY created_at ASC LIMIT 1" );
        $this->logDatabaseError();
        return null === $created_at || '' === (string) $created_at ? null : (string) $created_at;
    }

    /**
     * One read-only identity per payment, before any list filtering or pagination.
     * Legacy payments retain their original join (including historical delivery
     * types). Instant never borrows a pickup number or a remote payment amount.
     * Conflicting/unknown group states are pending, not inferred to be paid.
     */
    private function getPaymentGroupsSql(): string {
        return $this->wpdb->prepare(
            "SELECT CONCAT('express:', kiriminaja_payments.pickup_number) AS row_key,
                'express' AS delivery_type, kiriminaja_payments.pickup_number AS payment_identity,
                kiriminaja_payments.pickup_number, '' AS instant_payment_id,
                MIN(kiriminaja_payments.created_at) AS created_at,
                MAX(kiriminaja_payments.pickup_schedule) AS pickup_schedule,
                MAX(kiriminaja_payments.order_amt) AS order_amt,
                MAX(kiriminaja_payments.method) AS method,
                CASE WHEN MAX(kiriminaja_payments.status) = 'cancelled' THEN 'cancelled' WHEN MAX(LOWER(kiriminaja_payments.method)) = 'top' THEN 'paid' ELSE MAX(kiriminaja_payments.status) END AS status,
                SUM(CASE WHEN kiriminaja_transactions.cod_fee = 0 THEN kiriminaja_transactions.shipping_cost - COALESCE(kiriminaja_transactions.discount_amount, 0) + kiriminaja_transactions.insurance_cost ELSE 0 END) AS cost
            FROM %i AS kiriminaja_payments
            INNER JOIN %i AS kiriminaja_transactions ON kiriminaja_payments.pickup_number = kiriminaja_transactions.pickup_number
            GROUP BY kiriminaja_payments.pickup_number
            UNION ALL
            SELECT CONCAT('instant:', t.instant_payment_id) AS row_key,
                'instant' AS delivery_type, t.instant_payment_id AS payment_identity,
                '' AS pickup_number, t.instant_payment_id,
                MIN(COALESCE(t.request_pickup_at, t.created_at)) AS created_at,
                NULL AS pickup_schedule, COUNT(*) AS order_amt,
                CASE WHEN COUNT(DISTINCT COALESCE(t.instant_payment_method, '')) = 1 THEN MAX(t.instant_payment_method) ELSE '' END AS method,
                CASE WHEN COUNT(DISTINCT COALESCE(t.instant_payment_status, '')) = 1
                    AND MAX(t.instant_payment_status) IN ('paid','unpaid','pending','refunded')
                    THEN MAX(t.instant_payment_status) ELSE 'pending' END AS status,
                SUM(t.shipping_cost - COALESCE(t.discount_amount, 0) + COALESCE(t.insurance_cost, 0)) AS cost
            FROM %i AS t
            WHERE t.delivery_type = 'instant' AND t.instant_payment_id IS NOT NULL AND t.instant_payment_id != ''
            GROUP BY t.instant_payment_id",
            $this->wpdb->prefix . 'kiriminaja_payments',
            $this->wpdb->prefix . 'kiriminaja_transactions',
            $this->wpdb->prefix . 'kiriminaja_transactions'
        );
    }

    /**
     * Log database failures without leaking the database dependency to the template.
     */
    private function logDatabaseError(): void {
        if ( empty( $this->wpdb->last_error ) ) {
            return;
        }

        if ( function_exists( 'kiriof_log' ) ) {
            kiriof_log( 'error', (string) $this->wpdb->last_error );
        }
    }
}
