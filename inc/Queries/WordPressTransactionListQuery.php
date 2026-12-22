<?php

namespace KiriminAjaOfficial\Queries;

use KiriminAjaOfficial\Contracts\TransactionListQueryInterface;
use KiriminAjaOfficial\Services\TransactionDeliveryType;
use KiriminAjaOfficial\Services\ListDateRangeFilter;
use KiriminAjaOfficial\Services\CheckoutPhoneValidation;
use KiriminAjaOfficial\Services\TransactionPhoneIssueCache;
use KiriminAjaOfficial\Services\TransactionProcessServices\RecipientDataResolver;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- This read model supports both legacy posts and HPOS tables. Dynamic identifiers and EXISTS fragments come exclusively from fixed internal maps, while request values are prepared separately.

/**
 * WordPress database read model for the Transactions admin list.
 */
class WordPressTransactionListQuery implements TransactionListQueryInterface {
    /** @var object WordPress database connection. */
    private $wpdb;
    /** @var string Current list partition, also used by interface-less counts. */
    private $delivery_type = 'express';
    /** @var int[]|null Invalid unbooked order IDs, reused by list and counts in this request. */
    private $phone_issue_ids;

    public function __construct( $wpdb = null ) {
        if ( null === $wpdb ) {
            global $wpdb;
        }

        $this->wpdb = $wpdb;
    }

    #[\Override]
    public function getPage( array $filters, int $page, int $items_per_page ): array {
        $this->delivery_type = TransactionDeliveryType::normalize( $filters['delivery_type'] ?? 'express' );
        if ( 'order-issue' === self::normalizeStatusFilter( $filters['status'] ?? '' ) ) {
            $this->delivery_type = 'express';
        }
        $page           = max( 1, $page );
        $items_per_page = max( 1, $items_per_page );
        $page_data      = $this->queryPage( $filters, $items_per_page, $page );
        $total_pages    = (int) ceil( $page_data['total'] / $items_per_page );

        if ( $page > $total_pages && $total_pages > 0 ) {
            $page      = $total_pages;
            $page_data = $this->queryPage( $filters, $items_per_page, $page );
        }

        $phone_issue_ids = 'express' === $this->delivery_type ? $this->getPhoneIssueIds() : array();
        foreach ( (array) $page_data['results'] as $row ) {
            $row->kiriof_phone_issue = 'new' === (string) ( $row->status ?? '' ) && '' === trim( (string) ( $row->awb ?? '' ) )
                && '' === trim( (string) ( $row->pickup_number ?? '' ) )
                && in_array( (int) $row->wp_wc_order_stat_order_id, $phone_issue_ids, true );
        }

        return array(
            'results'        => $page_data['results'],
            'total'          => $page_data['total'],
            'page'           => $page,
            'items_per_page' => $items_per_page,
            'total_pages'    => $total_pages,
        );
    }

    private function queryPage( array $filters, int $per_page, int $current_page )
    {
        $wpdb = $this->wpdb;

        $offset = ( $current_page - 1 ) * $per_page;

        $key          = $filters['key'] ?? '';
        $filters      = array_merge( $filters, ListDateRangeFilter::normalize( $filters ) );
        $month        = $filters['month'];
        $status       = $this->normalizeStatusFilter( $filters['status'] ?? '' );
        $cod          = self::normalizeBinaryFilter( $filters['cod'] ?? $filters['payment'] ?? '' );
        $courier      = $this->normalizeCourierFilter( $filters['courier'] ?? '' );
        $print_status = self::normalizeBinaryFilter( $filters['print_status'] ?? '' );
        $month_like   = '';
        if ( '' !== $month ) {
            $month_like = $wpdb->esc_like( $month ) . '%';
        }

        $isMultiStatus = is_array( $status );
        $singleStatus = $isMultiStatus ? '' : $status;
        $isProcessedFilter  = ('processed' === $singleStatus);
        $isCancelledFilter  = ('wc-cancelled' === $singleStatus);
        $isAllFilter = ('all' === $singleStatus);
        $isDeficitFilter    = ('order-issue' === $singleStatus);
        $delivery_clause = $this->getDeliveryTypeClause( 'kiriminaja_transactions' );
        $regular_issue_clause = $delivery_clause;
        if ( 'express' === $this->delivery_type ) {
            $regular_issue_clause .= ' AND kiriminaja_transactions.is_deficit = 0' . $this->getPhoneIssueClause( 'kiriminaja_transactions', false );
        }

        if ( $isProcessedFilter && 'instant' === $this->delivery_type ) {
            // Reuse the regular list query without joining Express payments.
            $regular_issue_clause .= ' AND ' . $this->getInstantProcessedClause( 'kiriminaja_transactions' );
            $isProcessedFilter = false;
            $isAllFilter = true;
        }

        $cod_clause = '';
        if ('1' === $cod) {
            $cod_clause = 'AND kiriminaja_transactions.cod_fee > 0';
        } elseif ('0' === $cod) {
            $cod_clause = 'AND kiriminaja_transactions.cod_fee = 0';
        }

        $courier_clause = '';
        if ( is_array( $courier ) && count( $courier ) > 1 ) {
            $placeholders = implode( ', ', array_fill( 0, count( $courier ), '%s' ) );
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Placeholder count is derived from the normalized courier list.
            $courier_clause = $wpdb->prepare( "AND kiriminaja_transactions.service IN ({$placeholders})", ...$courier );
        } elseif ( is_array( $courier ) && count( $courier ) === 1 ) {
            $courier_clause = $wpdb->prepare( 'AND kiriminaja_transactions.service = %s', $courier[0] );
        }

        $print_status_clause = '';
        if ('1' === $print_status) {
            $print_status_clause = $wpdb->prepare('AND kiriminaja_transactions.is_printed = %d', 1);
        } elseif ('0' === $print_status) {
            $print_status_clause = $wpdb->prepare('AND kiriminaja_transactions.is_printed = %d', 0);
        }

        /**
         * Main Query - uses the active WooCommerce orders storage.
         *
         * Supports both legacy (wp_posts / shop_order CPT) and HPOS
         * (wp_wc_orders custom table). The local storage map returns the
         * correct table name and column aliases.
         */
        $o = $this->getOrdersTable();
        // Preserve existing date semantics: HPOS uses GMT; legacy posts use post_date.
        $date_clause = ListDateRangeFilter::sql( $wpdb, "orders_tbl.{$o['date']}", $filters );
        $shippable_order_clause = $this->getShippableOrderExistsSql( "orders_tbl.{$o['id']}" ) . $this->getVisibleOrderClause( 'orders_tbl', $o );

        $key_clause = '';
        if ('' !== $key) {
            if ( 'instant' === $this->delivery_type && 0 === strpos( $key, 'ipid:' ) ) {
                $key_clause = $wpdb->prepare(
                    'AND kiriminaja_transactions.instant_payment_id = %s',
                    sanitize_text_field( substr( $key, 5 ) )
                );
            } elseif (0 === strpos($key, 'pid:')) {
                $pickup_number = sanitize_text_field(substr($key, 4));
                $key_clause = $wpdb->prepare(
                    'AND kiriminaja_transactions.pickup_number = %s',
                    $pickup_number
                );
            } else {
                $key_escaped       = $wpdb->esc_like($key);
                $key_prefix        = $key_escaped . '%';
                $key_contains      = '%' . $key_escaped . '%';
                if ( ctype_digit( $key ) ) {
                    $key_clause = $wpdb->prepare(
                        "AND (orders_tbl.{$o['id']} = %d OR kiriminaja_transactions.awb LIKE %s OR kiriminaja_transactions.order_id LIKE %s)",
                        (int) $key,
                        $key_prefix,
                        $key_contains
                    );
                } else {
                    $key_clause = $wpdb->prepare(
                        "AND (orders_tbl.{$o['id']} = %s OR kiriminaja_transactions.awb LIKE %s OR kiriminaja_transactions.order_id LIKE %s)",
                        $key,
                        $key_prefix,
                        $key_contains
                    );
                }
            }
        }

        // Shared by every count and result branch, including payment and issue tabs.
        $key_clause .= $this->getAdvancedFilterClause( $filters, $o );

        // Keep each selected status branch grouped. This prevents the processed
        // branch from weakening the shipment/status guard of regular orders.
        if ( is_array( $status ) ) {
            $status_parts = array();
            $status_args  = array();
            $payment_join = '';
            $regular_statuses = array_values( array_diff( $status, array( 'all', 'order-issue' ) ) );
            $wc_statuses = array_values( array_intersect( $regular_statuses, array( 'wc-processing', 'wc-on-hold', 'wc-pending' ) ) );
            if ( $wc_statuses ) {
                $status_parts[] = "(orders_tbl.{$o['status']} IN (" . implode( ', ', array_fill( 0, count( $wc_statuses ), '%s' ) ) . ") AND kiriminaja_transactions.status = %s)";
                $status_args = array_merge( $status_args, $wc_statuses, array( 'new' ) );
            }
            if ( in_array( 'processed', $regular_statuses, true ) && 'express' === $this->delivery_type ) {
                // Match the working Processed-only payment join. LEFT JOIN keeps
                // cancelled/new rows without a payment when another status is selected.
                $payment_join = "LEFT JOIN {$wpdb->prefix}kiriminaja_payments multi_pay ON kiriminaja_transactions.pickup_number = multi_pay.pickup_number";
                $status_parts[] = "(kiriminaja_transactions.status != 'canceled' AND multi_pay.pickup_number IS NOT NULL)";
            }
            if ( in_array( 'processed', $regular_statuses, true ) && 'instant' === $this->delivery_type ) {
                $status_parts[] = '(' . $this->getInstantProcessedClause( 'kiriminaja_transactions' ) . ')';
            }
            if ( in_array( 'wc-cancelled', $regular_statuses, true ) ) {
                $status_parts[] = "(orders_tbl.{$o['status']} = %s)";
                $status_args[] = 'wc-cancelled';
            }
            if ( $status_parts ) {
                $base_where = "WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft') {$regular_issue_clause} {$cod_clause} {$courier_clause} {$print_status_clause} {$key_clause} {$shippable_order_clause} AND (" . implode( ' OR ', $status_parts ) . "){$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )";
                $from = "FROM {$o['table']} as orders_tbl INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id {$payment_join}";
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Status branches and their placeholders are assembled together from normalized values.
                $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT orders_tbl.{$o['id']}) {$from} {$base_where}", ...array_merge( $status_args, array( $month, $month_like ) ) ) );
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Status branches and their placeholders are assembled together from normalized values.
                $results = $wpdb->get_results( $wpdb->prepare( "SELECT orders_tbl.{$o['id']} as wc_order_id, orders_tbl.{$o['date']} as wc_date_created, orders_tbl.{$o['status']} as wc_status, orders_tbl.{$o['status']} as post_status, kiriminaja_transactions.* {$from} {$base_where} GROUP BY orders_tbl.{$o['id']} ORDER BY orders_tbl.{$o['date']} DESC LIMIT %d OFFSET %d", ...array_merge( $status_args, array( $month, $month_like, $per_page, $offset ) ) ) );
                $this->logDatabaseError();
                return array( 'results' => $results, 'total' => $total );
            }
        }

        if ($isDeficitFilter) {
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT orders_tbl.{$o['id']})
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft')
                        AND (kiriminaja_transactions.is_deficit = 1 {$this->getPhoneIssueClause( 'kiriminaja_transactions', true )})
                        {$delivery_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )",
                    $month,
                    $month_like
                )
            );
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        orders_tbl.{$o['id']} as wc_order_id,
                        orders_tbl.{$o['date']} as wc_date_created,
                        orders_tbl.{$o['status']} as wc_status,
                        orders_tbl.{$o['status']} as post_status,
                        kiriminaja_transactions.*
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft')
                        AND (kiriminaja_transactions.is_deficit = 1 {$this->getPhoneIssueClause( 'kiriminaja_transactions', true )})
                        {$delivery_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )
                    GROUP BY orders_tbl.{$o['id']}
                    ORDER BY orders_tbl.{$o['date']} DESC
                    LIMIT %d OFFSET %d",
                    $month,
                    $month_like,
                    $per_page,
                    $offset
                )
            );
        } elseif ($isProcessedFilter) {
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT orders_tbl.{$o['id']})
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    INNER JOIN {$wpdb->prefix}kiriminaja_payments as kiriminaja_payments
                        ON kiriminaja_transactions.pickup_number = kiriminaja_payments.pickup_number
                    WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft')
                        AND kiriminaja_transactions.status != 'canceled'
                        {$regular_issue_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )",
                    $month,
                    $month_like
                )
            );
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        orders_tbl.{$o['id']} as wc_order_id,
                        orders_tbl.{$o['date']} as wc_date_created,
                        orders_tbl.{$o['status']} as wc_status,
                        orders_tbl.{$o['status']} as post_status,
                        kiriminaja_transactions.*
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    INNER JOIN {$wpdb->prefix}kiriminaja_payments as kiriminaja_payments
                        ON kiriminaja_transactions.pickup_number = kiriminaja_payments.pickup_number
                    WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft')
                        AND kiriminaja_transactions.status != 'canceled'
                        {$regular_issue_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )
                    GROUP BY orders_tbl.{$o['id']}
                    ORDER BY orders_tbl.{$o['date']} DESC
                    LIMIT %d OFFSET %d",
                    $month,
                    $month_like,
                    $per_page,
                    $offset
                )
            );
        } elseif ($isCancelledFilter) {
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT orders_tbl.{$o['id']})
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    WHERE orders_tbl.{$o['status']} = %s
                        {$regular_issue_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )",
                    'wc-cancelled',
                    $month,
                    $month_like
                )
            );
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        orders_tbl.{$o['id']} as wc_order_id,
                        orders_tbl.{$o['date']} as wc_date_created,
                        orders_tbl.{$o['status']} as wc_status,
                        orders_tbl.{$o['status']} as post_status,
                        kiriminaja_transactions.*
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    WHERE orders_tbl.{$o['status']} = %s
                        {$regular_issue_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )
                    GROUP BY orders_tbl.{$o['id']}
                    ORDER BY orders_tbl.{$o['date']} DESC
                    LIMIT %d OFFSET %d",
                    'wc-cancelled',
                    $month,
                    $month_like,
                    $per_page,
                    $offset
                )
            );
        } elseif ($isAllFilter) {
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT orders_tbl.{$o['id']})
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft')
                        {$regular_issue_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )",
                    $month,
                    $month_like
                )
            );
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                    orders_tbl.{$o['id']} as wc_order_id,
                    orders_tbl.{$o['date']} as wc_date_created,
                    orders_tbl.{$o['status']} as wc_status,
                    orders_tbl.{$o['status']} as post_status,
                    kiriminaja_transactions.*
                FROM {$o['table']} as orders_tbl
                INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                    ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                WHERE orders_tbl.{$o['trash_field']} NOT IN ('trash','auto-draft')
                    {$regular_issue_clause}
                    {$cod_clause}
                    {$courier_clause}
                    {$print_status_clause}
                    {$key_clause}
                    {$shippable_order_clause}
                    {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )
                GROUP BY orders_tbl.{$o['id']}
                ORDER BY orders_tbl.{$o['date']} DESC
                LIMIT %d OFFSET %d",
                    $month,
                    $month_like,
                    $per_page,
                    $offset
                )
            );
        } else {
            // Status-specific filter (wc-processing, wc-on-hold, wc-pending)
            $total = (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT orders_tbl.{$o['id']})
                    FROM {$o['table']} as orders_tbl
                    INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                        ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                    WHERE orders_tbl.{$o['status']} = %s
                        AND kiriminaja_transactions.status = %s
                        {$regular_issue_clause}
                        {$cod_clause}
                        {$courier_clause}
                        {$print_status_clause}
                        {$key_clause}
                        {$shippable_order_clause}
                        {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )",
                    $status,
                    'new',
                    $month,
                    $month_like
                )
            );
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                    orders_tbl.{$o['id']} as wc_order_id,
                    orders_tbl.{$o['date']} as wc_date_created,
                    orders_tbl.{$o['status']} as wc_status,
                    orders_tbl.{$o['status']} as post_status,
                    kiriminaja_transactions.*
                FROM {$o['table']} as orders_tbl
                INNER JOIN {$wpdb->prefix}kiriminaja_transactions as kiriminaja_transactions
                    ON orders_tbl.{$o['id']} = kiriminaja_transactions.wp_wc_order_stat_order_id
                WHERE orders_tbl.{$o['status']} = %s
                    AND kiriminaja_transactions.status = %s
                    {$regular_issue_clause}
                    {$cod_clause}
                    {$courier_clause}
                    {$print_status_clause}
                    {$key_clause}
                    {$shippable_order_clause}
                    {$date_clause} AND ( %s = '' OR orders_tbl.{$o['date']} LIKE %s )
                GROUP BY orders_tbl.{$o['id']}
                ORDER BY orders_tbl.{$o['date']} DESC
                LIMIT %d OFFSET %d",
                    $status,
                    'new',
                    $month,
                    $month_like,
                    $per_page,
                    $offset
                )
            );
        }

        if (!empty($wpdb->last_error)) {
            $this->logDatabaseError();
        }

        return ['results' => $results, 'total' => $total];
    }


    /** A selected pair means either value, not an accidental COD-only filter. */
    public static function normalizeBinaryFilter( $value ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $selected = array_values( array_intersect( array( '0', '1' ), array_map( 'trim', explode( ',', $value ) ) ) );
        return 1 === count( $selected ) ? $selected[0] : '';
    }

    /**
     * Normalize a text field into literal OR terms. Services can join the returned
     * terms with commas for getPage; array-shaped request values are ignored.
     *
     * @param mixed $value Raw CSV text.
     * @return string[] Unique, nonempty literal terms.
     */
    public static function normalizeTextFilter( $value ): array {
        if ( ! is_string( $value ) ) {
            return array();
        }
        return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $value ) ), static function ( $term ) {
            return '' !== $term;
        } ) ) );
    }

    /** Build advanced predicates once, before choosing the status query branch. */
    private function getAdvancedFilterClause( array $filters, array $orders ): string {
        $wpdb = $this->wpdb;
        $sql  = '';
        foreach ( array( 'pickup' => 'request_pickup_at', 'shipped' => 'shipped_at', 'finished' => 'finished_at' ) as $key => $column ) {
            $range = ListDateRangeFilter::normalize( array(
                'date_from' => $filters[ $key . '_from' ] ?? '',
                'date_to'   => $filters[ $key . '_to' ] ?? '',
                'date_range_invalid' => ! empty( $filters[ $key . '_range_invalid' ] ),
            ) );
            $sql .= ListDateRangeFilter::sql( $wpdb, 'kiriminaja_transactions.' . $column, $range );
        }
        $order_id = 'orders_tbl.' . $orders['id'];
        $hpos     = 'id' === $orders['id'];
        foreach ( array( 'awb', 'ka_order_id', 'order_number', 'customer', 'product' ) as $field ) {
            $parts = array();
            foreach ( self::normalizeTextFilter( $filters[ $field ] ?? '' ) as $term ) {
                $like = '%' . $wpdb->esc_like( $term ) . '%';
                if ( 'awb' === $field || 'ka_order_id' === $field ) {
                    $column  = 'awb' === $field ? 'awb' : 'order_id';
                    $parts[] = $wpdb->prepare( "kiriminaja_transactions.{$column} LIKE %s", $like );
                } elseif ( 'order_number' === $field ) {
                    $meta_table = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
                    $meta_id    = $hpos ? 'order_id' : 'post_id';
                    $parts[]    = $wpdb->prepare(
                        "(CAST({$order_id} AS CHAR) LIKE %s OR EXISTS (SELECT 1 FROM {$meta_table} advanced_number WHERE advanced_number.{$meta_id} = {$order_id} AND advanced_number.meta_key IN ('_order_number', '_order_number_formatted', '_alg_wc_custom_order_number') AND advanced_number.meta_value LIKE %s))",
                        $like,
                        $like
                    );
                } elseif ( 'customer' === $field ) {
                    $parts[] = $this->getCustomerSearchClause( $order_id, $hpos, $like );
                } else {
                    $parts[] = $this->getProductSearchClause( $order_id, $like );
                }
            }
            if ( $parts ) {
                $sql .= ' AND (' . implode( ' OR ', $parts ) . ')';
            }
        }
        return $sql;
    }

    /** Invalid legacy JSON must never abort the whole list query. */
    private function getSnapshotDocument(): string {
        return "(CASE WHEN JSON_VALID(kiriminaja_transactions.shipping_info) THEN kiriminaja_transactions.shipping_info ELSE '{}' END)";
    }

    /** Search only recipient fields, never addresses or arbitrary snapshot values. */
    private function getCustomerSearchClause( string $order_id, bool $hpos, string $like ): string {
        $wpdb  = $this->wpdb;
        $parts = array();
        if ( $hpos ) {
            $table   = $wpdb->prefix . 'wc_order_addresses';
            $parts[] = $wpdb->prepare( "EXISTS (SELECT 1 FROM {$table} advanced_customer WHERE advanced_customer.order_id = {$order_id} AND advanced_customer.address_type IN ('billing', 'shipping') AND (advanced_customer.phone LIKE %s OR CONCAT_WS(' ', advanced_customer.first_name, advanced_customer.last_name) LIKE %s))", $like, $like );
        } else {
            foreach ( array( '_billing', '_shipping' ) as $prefix ) {
                $parts[] = $wpdb->prepare(
                    "EXISTS (SELECT 1 FROM {$wpdb->postmeta} advanced_customer WHERE advanced_customer.post_id = {$order_id} AND ((advanced_customer.meta_key = %s AND advanced_customer.meta_value LIKE %s) OR (advanced_customer.meta_key = %s AND CONCAT_WS(' ', advanced_customer.meta_value, (SELECT advanced_last.meta_value FROM {$wpdb->postmeta} advanced_last WHERE advanced_last.post_id = {$order_id} AND advanced_last.meta_key = %s LIMIT 1)) LIKE %s) OR (advanced_customer.meta_key = %s AND advanced_customer.meta_value LIKE %s)))",
                    $prefix . '_phone', $like, $prefix . '_first_name', $prefix . '_last_name', $like, $prefix . '_last_name', $like
                );
            }
        }
        $document = $this->getSnapshotDocument();
        foreach ( array( '_billing_', 'billing_', '_shipping_', 'shipping_', '' ) as $prefix ) {
            $phone   = '$.' . $prefix . 'phone';
            $first   = '$.' . $prefix . 'first_name';
            $last    = '$.' . $prefix . 'last_name';
            $parts[] = $wpdb->prepare( "(JSON_UNQUOTE(JSON_EXTRACT({$document}, %s)) LIKE %s OR CONCAT_WS(' ', NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$document}, %s)), 'null'), NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$document}, %s)), 'null')) LIKE %s)", $phone, $like, $first, $last, $like );
        }
        return '(' . implode( ' OR ', $parts ) . ')';
    }

    /** Order item names and both parent/variation SKUs work in either order store. */
    private function getProductSearchClause( string $order_id, string $like ): string {
        $wpdb     = $this->wpdb;
        $items    = $wpdb->prefix . 'woocommerce_order_items';
        $itemmeta = $wpdb->prefix . 'woocommerce_order_itemmeta';
        $posts    = $wpdb->prefix . 'posts';
        $parts    = array( $wpdb->prepare(
            "EXISTS (SELECT 1 FROM {$items} advanced_item WHERE advanced_item.order_id = {$order_id} AND advanced_item.order_item_type = 'line_item' AND (advanced_item.order_item_name LIKE %s OR EXISTS (SELECT 1 FROM {$itemmeta} advanced_product LEFT JOIN {$posts} advanced_variation ON advanced_variation.ID = advanced_product.meta_value INNER JOIN {$wpdb->postmeta} advanced_sku ON (advanced_sku.post_id = advanced_product.meta_value OR advanced_sku.post_id = advanced_variation.post_parent) AND advanced_sku.meta_key = '_sku' WHERE advanced_product.order_item_id = advanced_item.order_item_id AND advanced_product.meta_key IN ('_product_id', '_variation_id') AND advanced_sku.meta_value LIKE %s)))",
            $like,
            $like
        ) );
        $document = $this->getSnapshotDocument();
        // JSON_SEARCH applies LIKE escaping to decoded strings at explicit paths.
        foreach ( array( 'instant_items', 'items', 'products' ) as $collection ) {
            foreach ( array( 'name', 'item_name', 'sku' ) as $field ) {
                $parts[] = $wpdb->prepare( "JSON_SEARCH({$document}, 'one', %s, NULL, %s) IS NOT NULL", $like, '$.' . $collection . '[*].' . $field );
            }
        }
        $parts[] = $wpdb->prepare( "JSON_UNQUOTE(JSON_EXTRACT({$document}, '$.item_name')) LIKE %s", $like );
        return '(' . implode( ' OR ', $parts ) . ')';
    }

    /** Normalize CSV without accepting array-shaped request parameters. */
    public static function normalizeStatusFilter( $value ) {
        $regular = array( 'wc-processing', 'wc-on-hold', 'wc-pending', 'processed', 'wc-cancelled' );
        if ( ! is_string( $value ) ) {
            return 'all';
        }
        $tokens = array_values( array_unique( array_map( 'trim', explode( ',', substr( $value, 0, 2048 ), 64 ) ) ) );
        if ( in_array( 'all', $tokens, true ) ) {
            return 'all';
        }
        // The issue tab is a separate scope, never a member of a regular OR.
        if ( array( 'order-issue' ) === $tokens ) {
            return 'order-issue';
        }
        $selected = array_values( array_intersect( $tokens, $regular ) );
        if ( ! $selected || count( $selected ) === count( $regular ) ) {
            return 'all';
        }
        return count( $selected ) === 1 ? $selected[0] : $selected;
    }

    /** Bound query size and reject malformed courier codes rather than rewriting them. */
    public static function normalizeCourierFilter( $value ): array {
        if ( ! is_string( $value ) ) {
            return array();
        }
        $tokens = array_map( 'trim', explode( ',', substr( $value, 0, 4096 ), 51 ) );
        $codes = array();
        foreach ( array_slice( $tokens, 0, 50 ) as $token ) {
            if ( preg_match( '/\A[a-zA-Z0-9_-]{1,64}\z/', $token ) ) {
                $codes[] = $token;
            }
        }
        return array_values( array_unique( $codes ) );
    }

    /** Global pending delivery badges, independent of active list filters. */
    public function getDeliveryCounts(): array {
        $counts = ( new WordPressTransactionBadgeQuery( $this->wpdb ) )->getCounts( $this->getPhoneIssueIds() );
        return array( 'regular' => $counts['regular'], 'instant' => $counts['instant'], 'issue' => $counts['issue'] );
    }

    #[\Override]
    public function getStatusCounts(): array {
        $wpdb = $this->wpdb;
        $o = $this->getOrdersTable();
        $table = $wpdb->prefix . 'kiriminaja_transactions';
        $payments = $wpdb->prefix . 'kiriminaja_payments';
        $phone_issue_ids = $this->getPhoneIssueIds();
        $regular_clause = $this->getDeliveryTypeClause( 't' );
        if ( 'express' === $this->delivery_type ) {
            $regular_clause .= ' AND t.is_deficit = 0' . $this->getPhoneIssueClause( 't', false, $phone_issue_ids );
        }
        $issue_clause = $this->getPhoneIssueClause( 't', true, $phone_issue_ids );
        $express_clause = $this->getDeliveryTypeClause( 't', 'express' );
        $shippable_clause = $this->getShippableOrderExistsSql( "p.{$o['id']}" ) . $this->getVisibleOrderClause( 'p', $o );
        $not_trash = "p.{$o['trash_field']} NOT IN ('trash','auto-draft')";
        $processed_clause = 'instant' === $this->delivery_type
            ? $this->getInstantProcessedClause( 't' )
            : "t.status != 'canceled' AND EXISTS (SELECT 1 FROM {$payments} pay WHERE pay.pickup_number = t.pickup_number)";

        // Tabs overlap and intentionally differ in order-type and trash restrictions.
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COUNT(DISTINCT CASE WHEN p.{$o['type_col']} = %s AND {$not_trash} {$regular_clause} THEN p.{$o['id']} END) AS all_count,
                COUNT(DISTINCT CASE WHEN p.{$o['status']} = %s AND t.status = %s {$regular_clause} THEN p.{$o['id']} END) AS processing_count,
                COUNT(DISTINCT CASE WHEN p.{$o['status']} = %s AND t.status = %s {$regular_clause} THEN p.{$o['id']} END) AS on_hold_count,
                COUNT(DISTINCT CASE WHEN p.{$o['status']} = %s AND t.status = %s {$regular_clause} THEN p.{$o['id']} END) AS pending_count,
                COUNT(DISTINCT CASE WHEN p.{$o['status']} = %s {$regular_clause} THEN p.{$o['id']} END) AS cancelled_count,
                COUNT(DISTINCT CASE WHEN {$not_trash} AND {$processed_clause} {$regular_clause} THEN p.{$o['id']} END) AS processed_count,
                COUNT(DISTINCT CASE WHEN {$not_trash} AND (t.is_deficit = 1 {$issue_clause}) {$express_clause} THEN p.{$o['id']} END) AS issue_count
            FROM {$o['table']} p
            INNER JOIN {$table} t ON p.{$o['id']} = t.wp_wc_order_stat_order_id
            WHERE 1 = 1 {$shippable_clause}",
            $o['type_value'],
            'wc-processing',
            'new',
            'wc-on-hold',
            'new',
            'wc-pending',
            'new',
            'wc-cancelled'
        ) );
        $this->logDatabaseError();
        if ( ! empty( $wpdb->last_error ) ) {
            $row = null;
        }
        return array(
            'all'           => (int) ( $row->all_count ?? 0 ),
            'wc-processing' => (int) ( $row->processing_count ?? 0 ),
            'wc-on-hold'    => (int) ( $row->on_hold_count ?? 0 ),
            'wc-pending'    => (int) ( $row->pending_count ?? 0 ),
            'wc-cancelled'  => (int) ( $row->cancelled_count ?? 0 ),
            'processed'     => (int) ( $row->processed_count ?? 0 ),
            'order-issue'   => (int) ( $row->issue_count ?? 0 ),
        );
    }

    #[\Override]
    public function getCouriers(): array {
        $cache_key = 'kiriof_distinct_couriers_visible_v2_' . $this->delivery_type;
        if ( function_exists( 'get_transient' ) ) {
            $cached = get_transient( $cache_key );
            if ( false !== $cached ) {
                return (array) $cached;
            }
        }

        $table = $this->wpdb->prefix . 'kiriminaja_transactions';
        $orders = $this->getOrdersTable();
        $clause = $this->getShippableOrderExistsSql( 't.wp_wc_order_stat_order_id' ) . " AND EXISTS (SELECT 1 FROM {$orders['table']} visible_order WHERE visible_order.{$orders['id']} = t.wp_wc_order_stat_order_id" . $this->getVisibleOrderClause( 'visible_order', $orders ) . ')';
        $results = $this->wpdb->get_results( "SELECT DISTINCT service FROM {$table} t WHERE service IS NOT NULL AND service != '' {$this->getDeliveryTypeClause( 't' )} {$clause} ORDER BY service ASC" );
        $this->logDatabaseError();
        if ( empty( $this->wpdb->last_error ) && function_exists( 'set_transient' ) ) {
            set_transient( $cache_key, $results, HOUR_IN_SECONDS );
        }
        return (array) $results;
    }

    #[\Override]
    public function getOldestCreatedAt(): ?string {
        $table = $this->wpdb->prefix . 'kiriminaja_transactions';
        $orders = $this->getOrdersTable();
        $clause = $this->getShippableOrderExistsSql( 'wp_wc_order_stat_order_id' ) . " AND EXISTS (SELECT 1 FROM {$orders['table']} visible_order WHERE visible_order.{$orders['id']} = {$table}.wp_wc_order_stat_order_id" . $this->getVisibleOrderClause( 'visible_order', $orders ) . ')';
        $created_at = $this->wpdb->get_var( "SELECT created_at FROM {$table} WHERE created_at IS NOT NULL {$clause} ORDER BY created_at ASC LIMIT 1" );
        $this->logDatabaseError();
        return null === $created_at || '' === (string) $created_at ? null : (string) $created_at;
    }

    private function getOrdersTable(): array {
        $prefix = $this->wpdb->prefix;
        if ( class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
            return array( 'table' => "{$prefix}wc_orders", 'id' => 'id', 'date' => 'date_created_gmt', 'status' => 'status', 'type_col' => 'type', 'type_value' => 'shop_order', 'trash_field' => 'status' );
        }
        return array( 'table' => "{$prefix}posts", 'id' => 'ID', 'date' => 'post_date', 'status' => 'post_status', 'type_col' => 'post_type', 'type_value' => 'shop_order', 'trash_field' => 'post_status' );
    }

    /** Apply the same authoritative WooCommerce order visibility to all list branches. */
    private function getVisibleOrderClause( string $alias, array $orders ): string {
        return " AND {$alias}.{$orders['type_col']} = 'shop_order' AND {$alias}.{$orders['status']} NOT IN ('trash','wc-trash','auto-draft','wc-auto-draft','draft','wc-draft','checkout-draft','wc-checkout-draft')";
    }

    private function getShippableOrderExistsSql( string $order_id_expression ): string {
        $order_items = $this->wpdb->prefix . 'woocommerce_order_items';
        $itemmeta = $this->wpdb->prefix . 'woocommerce_order_itemmeta';
        $postmeta = $this->wpdb->postmeta;
        return "AND EXISTS (SELECT 1 FROM {$order_items} oi LEFT JOIN {$itemmeta} oim_var ON oim_var.order_item_id = oi.order_item_id AND oim_var.meta_key = '_variation_id' LEFT JOIN {$postmeta} pm_var ON pm_var.post_id = oim_var.meta_value AND pm_var.meta_key = '_virtual' LEFT JOIN {$itemmeta} oim_prod ON oim_prod.order_item_id = oi.order_item_id AND oim_prod.meta_key = '_product_id' LEFT JOIN {$postmeta} pm_prod ON pm_prod.post_id = oim_prod.meta_value AND pm_prod.meta_key = '_virtual' WHERE oi.order_id = {$order_id_expression} AND oi.order_item_type = 'line_item' AND COALESCE(NULLIF(pm_var.meta_value, ''), pm_prod.meta_value, 'no') <> 'yes')";
    }

    private function logDatabaseError(): void {
        if ( ! empty( $this->wpdb->last_error ) && function_exists( 'kiriof_log' ) ) {
            kiriof_log( 'error', (string) $this->wpdb->last_error );
        }
    }

    /** Booking evidence is separate from lifecycle mapping: status code zero is valid. */
    private function getInstantProcessedClause( string $alias ): string {
        return "{$alias}.status IN ('request_pickup','shipped','finished','return','returned','rejected') AND {$alias}.instant_payment_id IS NOT NULL AND {$alias}.instant_payment_id != '' AND {$alias}.instant_status_code IS NOT NULL";
    }

    private function getPhoneIssueClause( string $alias, bool $include, ?array $ids = null ): string {
        $ids = $ids ?? $this->getPhoneIssueIds();
        if ( ! $ids ) {
            return '';
        }
        // Only internal aliases and integer IDs enter these prepared fragments.
        $prefix   = $include ? ' OR ' : ' AND ';
        $negation = $include ? '' : 'NOT ';
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Integer placeholders and arguments derive from the same candidate ID list.
        return $prefix . $negation . $this->wpdb->prepare(
            "({$alias}.status = 'new' AND TRIM(COALESCE({$alias}.awb, '')) = '' AND TRIM(COALESCE({$alias}.pickup_number, '')) = '' AND {$alias}.wp_wc_order_stat_order_id IN (" . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . '))',
            ...$ids
        );
    }

    public function getPhoneIssueIds(): array {
        $cache_available = class_exists( TransactionPhoneIssueCache::class ) && TransactionPhoneIssueCache::available();
        $revision = $cache_available ? TransactionPhoneIssueCache::revision() : null;
        if ( ! $cache_available && null !== $this->phone_issue_ids ) {
            return $this->phone_issue_ids;
        }
        if ( $cache_available ) {
            $cached = TransactionPhoneIssueCache::get( $revision );
            if ( null !== $cached ) {
                $this->phone_issue_ids = $cached;
                return $cached;
            }
        }
        $this->phone_issue_ids = array();
        if ( ! function_exists( 'wc_get_order' ) ) {
            return $this->phone_issue_ids;
        }

        $o        = $this->getOrdersTable();
        $table    = $this->wpdb->prefix . 'kiriminaja_transactions';
        $clause   = $this->getShippableOrderExistsSql( "p.{$o['id']}" );
        $cursor   = 0;
        $resolver = new RecipientDataResolver();
        do {
            // Keyset batches bound memory; only new Express rows without booking evidence hydrate orders.
            $rows = $this->wpdb->get_results( $this->wpdb->prepare(
                "SELECT t.id, t.wp_wc_order_stat_order_id, t.shipping_info FROM {$table} t INNER JOIN {$o['table']} p ON p.{$o['id']} = t.wp_wc_order_stat_order_id WHERE t.id > %d AND t.delivery_type = %s AND t.status = %s AND TRIM(COALESCE(t.awb, '')) = '' AND TRIM(COALESCE(t.pickup_number, '')) = '' AND p.{$o['trash_field']} NOT IN ('trash','auto-draft') {$clause} {$this->getVisibleOrderClause( 'p', $o )} ORDER BY t.id ASC LIMIT 200",
                $cursor,
                'express',
                'new'
            ) );
            $this->logDatabaseError();
            if ( ! empty( $this->wpdb->last_error ) ) {
                $ids = $this->phone_issue_ids;
                $this->phone_issue_ids = null;
                return $ids;
            }
            foreach ( (array) $rows as $row ) {
                $cursor = (int) $row->id;
                $order  = wc_get_order( (int) $row->wp_wc_order_stat_order_id );
                $snapshot  = json_decode( (string) ( $row->shipping_info ?? '' ) );
                $recipient = $resolver->resolve( $order, $snapshot, $row );
                if ( ! CheckoutPhoneValidation::valid( $recipient['phone'] ) ) {
                    $this->phone_issue_ids[] = (int) $row->wp_wc_order_stat_order_id;
                }
            }
        } while ( count( (array) $rows ) === 200 );

        $this->phone_issue_ids = array_values( array_unique( $this->phone_issue_ids ) );
        if ( $cache_available ) {
            TransactionPhoneIssueCache::put( $revision, $this->phone_issue_ids );
        }
        return $this->phone_issue_ids;
    }

    private function getDeliveryTypeClause( string $alias, ?string $delivery_type = null ): string {
        return $this->wpdb->prepare( "AND {$alias}.delivery_type = %s", $delivery_type ?? $this->delivery_type );
    }
}
