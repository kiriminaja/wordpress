<?php

declare(strict_types=1);

use KiriminAjaOfficial\Queries\WordPressTransactionListQuery;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', PLUGIN_DIR . '/' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}

require_once PLUGIN_DIR . '/inc/Contracts/TransactionListQueryInterface.php';
require_once PLUGIN_DIR . '/inc/Services/TransactionDeliveryType.php';
require_once PLUGIN_DIR . '/inc/Services/ListDateRangeFilter.php';
require_once PLUGIN_DIR . '/inc/Queries/WordPressTransactionBadgeQuery.php';
require_once PLUGIN_DIR . '/inc/Queries/WordPressTransactionListQuery.php';
require_once PLUGIN_DIR . '/inc/Contracts/TransactionPrintRepositoryInterface.php';
require_once PLUGIN_DIR . '/inc/Repositories/TransactionRepository.php';

final class TransactionListQueryRuntimeTest extends TestCase
{
    #[Test]
    public function visible_order_predicate_is_shared_by_every_list_count_and_auxiliary_query(): void {
        foreach ( array( false, true ) as $hpos ) {
            foreach ( array( 'express', 'instant' ) as $delivery ) {
                foreach ( array( 'all', 'processed', 'wc-cancelled', 'order-issue', 'wc-processing,processed,wc-cancelled', 'wc-processing', 'wc-on-hold', 'wc-pending' ) as $status ) {
                    $result = $this->advancedFixture( array( 'mode' => 'visibility', 'hpos' => $hpos, 'filters' => array( 'status' => $status, 'month' => '', 'delivery_type' => $delivery ) ) );
                    // One phone-candidate scan, count/list pair, status aggregate,
                    // courier options and oldest date must all retain visibility.
                    $this->assertCount( 6, $result['queries'], $delivery . '/' . $status );
                    foreach ( $result['queries'] as $sql ) {
                        $alias = str_contains( $sql, 'visible_order' ) ? 'visible_order' : ( str_contains( $sql, 'orders_tbl' ) ? 'orders_tbl' : 'p' );
                        $type = $hpos ? 'type' : 'post_type';
                        $state = $hpos ? 'status' : 'post_status';
                        $this->assertStringContainsString( "{$alias}.{$type} = 'shop_order' AND {$alias}.{$state} NOT IN ('trash','wc-trash','auto-draft','wc-auto-draft','draft','wc-draft','checkout-draft','wc-checkout-draft')", $sql, $delivery . '/' . $status );
                        if ( 'visible_order' === $alias ) {
                            $this->assertStringContainsString( 'EXISTS (SELECT 1 FROM wp_' . ( $hpos ? 'wc_orders' : 'posts' ) . ' visible_order WHERE visible_order.' . ( $hpos ? 'id' : 'ID' ) . ' = ', $sql );
                        }
                    }
                }
            }
        }
    }

    private function advancedFixture( array $payload ): array {
        $output = array();
        $status = 1;
        exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/transaction-multi-filter-runtime.php' ) . ' ' . escapeshellarg( json_encode( $payload, JSON_THROW_ON_ERROR ) ) . ' 2>&1', $output, $status );
        $this->assertSame( 0, $status, implode( "\n", $output ) );
        return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
    }

    #[Test]
    public function advanced_text_terms_are_prepared_literal_or_groups_and_fields_are_anded_in_both_stores(): void {
        $needle = "O'Reilly_50% %s' OR 1=1 --";
        $like = '%' . addcslashes( $needle, '_%\\' ) . '%';
        foreach ( array( false, true ) as $hpos ) {
            $result = $this->advancedFixture( array( 'hpos' => $hpos, 'filters' => array(
                'status' => 'all', 'customer' => $needle . ',Jane Doe',
                'product' => 'Blue shirt,SKU_20%', 'awb' => 'AWB_1%,AWB2',
                'ka_order_id' => 'KA_1,KA2', 'order_number' => 'INV_1,INV2',
            ) ) );
            $this->assertSame( '', $result['last_error'] );
            $this->assertCount( 2, $result['queries'] );
            $bindings = array_merge( ...array_column( $result['prepared'], 'values' ) );
            $this->assertContains( $like, $bindings );
            foreach ( array( 'Blue shirt', 'SKU_20%', 'AWB_1%', 'INV_1', 'KA_1', 'Jane Doe' ) as $term ) {
                $this->assertContains( '%' . addcslashes( $term, '_%\\' ) . '%', $bindings );
            }
            foreach ( $result['prepared'] as $prepared ) {
                if ( in_array( $like, $prepared['values'], true ) ) {
                    $this->assertStringNotContainsString( $needle, $prepared['sql'] );
                    $this->assertStringContainsString( '%s', $prepared['sql'] );
                }
            }
            foreach ( $result['queries'] as $sql ) {
                $id = 'orders_tbl.' . ( $hpos ? 'id' : 'ID' );
                $this->assertStringContainsString( 'FROM wp_' . ( $hpos ? 'wc_orders' : 'posts' ) . ' as orders_tbl', $sql );
                $this->assertStringContainsString( "AND (kiriminaja_transactions.awb LIKE '%AWB\\_1\\%%' OR kiriminaja_transactions.awb LIKE '%AWB2%') AND (kiriminaja_transactions.order_id", $sql );
                $this->assertStringContainsString( 'advanced_number.' . ( $hpos ? 'order_id' : 'post_id' ) . ' = ' . $id, $sql );
                $this->assertStringContainsString( 'FROM wp_' . ( $hpos ? 'wc_orders_meta' : 'postmeta' ) . ' advanced_number', $sql );
                $this->assertStringContainsString( "'_order_number_formatted', '_alg_wc_custom_order_number'", $sql );
                $this->assertStringContainsString( 'advanced_item.order_id = ' . $id, $sql );
                $this->assertStringContainsString( "advanced_product.meta_key IN ('_product_id', '_variation_id')", $sql );
                $this->assertStringContainsString( 'advanced_sku.post_id = advanced_variation.post_parent', $sql );
                $this->assertStringContainsString( "advanced_sku.meta_key = '_sku'", $sql );
                $this->assertStringContainsString( "CASE WHEN JSON_VALID(kiriminaja_transactions.shipping_info) THEN kiriminaja_transactions.shipping_info ELSE '{}' END", $sql );
                foreach ( array( '_billing_', 'billing_', '_shipping_', 'shipping_', '' ) as $prefix ) {
                    foreach ( array( 'phone', 'first_name', 'last_name' ) as $field ) {
                        $this->assertStringContainsString( '$.' . $prefix . $field, $sql );
                    }
                }
                foreach ( array( 'instant_items', 'items', 'products' ) as $collection ) {
                    foreach ( array( 'name', 'item_name', 'sku' ) as $field ) {
                        $this->assertStringContainsString( '$.' . $collection . '[*].' . $field, $sql );
                    }
                }
                $this->assertStringContainsString( '$.item_name', $sql );
                if ( $hpos ) {
                    $this->assertStringContainsString( "advanced_customer.address_type IN ('billing', 'shipping')", $sql );
                    $this->assertStringContainsString( 'advanced_customer.phone LIKE', $sql );
                } else {
                    foreach ( array( '_billing_phone', '_shipping_phone', '_billing_first_name', '_shipping_last_name' ) as $key ) {
                        $this->assertStringContainsString( $key, $sql );
                    }
                }
                // Closing each field before AND prevents a customer's OR terms
                // from escaping into the independent product predicate.
                $this->assertStringContainsString( ")) AND ((EXISTS (SELECT 1 FROM wp_woocommerce_order_items advanced_item", $sql );
            }
        }
    }

    #[Test]
    public function advanced_dates_are_inclusive_and_invalid_ranges_fail_closed_in_every_query_branch(): void {
        foreach ( array( false, true ) as $hpos ) {
            foreach ( array( 'express', 'instant' ) as $delivery ) {
                foreach ( array( 'all', 'wc-processing', 'processed', 'wc-cancelled', 'order-issue', 'wc-processing,processed,wc-cancelled' ) as $status ) {
                    $filters = array( 'status' => $status, 'delivery_type' => $delivery );
                    $columns = array( 'date' => 'orders_tbl.' . ( $hpos ? 'date_created_gmt' : 'post_date' ), 'pickup' => 'kiriminaja_transactions.request_pickup_at', 'shipped' => 'kiriminaja_transactions.shipped_at', 'finished' => 'kiriminaja_transactions.finished_at' );
                    foreach ( $columns as $period => $column ) {
                        $filters[ $period . '_from' ] = '2024-02-29';
                        $filters[ $period . '_to' ] = '2024-02-29';
                    }
                    $result = $this->advancedFixture( array( 'hpos' => $hpos, 'filters' => $filters ) );
                    $this->assertCount( 2, $result['queries'] );
                    foreach ( $result['queries'] as $sql ) {
                        foreach ( $columns as $column ) {
                            $this->assertStringContainsString( $column . " >= '2024-02-29 00:00:00'", $sql );
                            $this->assertStringContainsString( $column . " < '2024-03-01 00:00:00'", $sql );
                        }
                    }
                    foreach ( array( 'pickup', 'shipped', 'finished' ) as $period ) {
                        foreach ( array( '2024-02-30', '2024-03-02', array( '2024-02-29' ) ) as $invalid ) {
                            $bad = $filters;
                            $bad[ $period . '_from' ] = $invalid;
                            $result = $this->advancedFixture( array( 'hpos' => $hpos, 'filters' => $bad ) );
                            foreach ( $result['queries'] as $sql ) {
                                $this->assertStringContainsString( 'AND 1 = 0', $sql, $delivery . '/' . $status . '/' . $period );
                            }
                        }
                    }
                }
            }
        }
    }

    #[Test]
    public function binary_pairs_and_array_shaped_text_do_not_accidentally_filter_rows(): void {
        foreach ( array( '0,1', '1,0,1', ' 0 , 1 ', array( '1' ), 'invalid', '' ) as $value ) {
            $this->assertSame( '', WordPressTransactionListQuery::normalizeBinaryFilter( $value ) );
        }
        $this->assertSame( '0', WordPressTransactionListQuery::normalizeBinaryFilter( '0,0' ) );
        $this->assertSame( '1', WordPressTransactionListQuery::normalizeBinaryFilter( '1,1' ) );
        $this->assertSame( array( 'Jane Doe', 'SKU_10%' ), WordPressTransactionListQuery::normalizeTextFilter( ' Jane Doe,,SKU_10%,Jane Doe ' ) );
        $result = $this->advancedFixture( array( 'filters' => array( 'status' => 'all', 'cod' => '0,1', 'print_status' => '1,0', 'customer' => array( 'bad' ), 'product' => array( 'bad' ) ) ) );
        foreach ( $result['queries'] as $sql ) {
            $this->assertStringNotContainsString( 'cod_fee >', $sql );
            $this->assertStringNotContainsString( 'cod_fee =', $sql );
            $this->assertStringNotContainsString( 'is_printed =', $sql );
            $this->assertStringNotContainsString( 'advanced_customer', $sql );
            $this->assertStringNotContainsString( 'advanced_item', $sql );
        }
    }

    #[Test]
    public function renderer_uses_real_normalizers_and_rejects_dates_changed_by_sanitization(): void {
        $filters = $this->advancedFixture( array( 'mode' => 'renderer', 'get' => array(
            'status' => 'wc-processing, wc-on-hold,unknown', 'courier' => ' jne,jne,pos,bad code ',
            'cod' => '1,0,1', 'print_status' => '0,1', 'customer' => 'Jane Doe,John Smith',
            'product' => array( 'not scalar' ), 'awb' => '<b>AWB_1%</b>',
            'pickup_from' => '<b>2024-02-29</b>', 'shipped_from' => array( '2024-02-29' ),
            'finished_from' => '2024-03-02', 'finished_to' => '2024-03-01',
        ) ) );
        $this->assertSame( 'wc-processing,wc-on-hold', $filters['status'] );
        $this->assertSame( 'jne,pos', $filters['courier'] );
        $this->assertSame( '0,1', $filters['cod'] );
        $this->assertSame( '0,1', $filters['print_status'] );
        $this->assertSame( 'Jane Doe,John Smith', $filters['customer'] );
        $this->assertSame( '', $filters['product'] );
        $this->assertSame( 'AWB_1%', $filters['awb'] );
        foreach ( array( 'pickup', 'shipped', 'finished' ) as $period ) {
            $this->assertTrue( $filters[ $period . '_range_invalid' ] );
            // Exercise the actual renderer -> query handoff, not just a flag.
            $invalid = $period . '_range_invalid';
            $result = $this->advancedFixture( array( 'filters' => array( 'status' => 'all', $period . '_from' => $filters[ $period . '_from' ], $period . '_to' => $filters[ $period . '_to' ], $invalid => $filters[ $invalid ] ) ) );
            foreach ( $result['queries'] as $sql ) {
                $this->assertStringContainsString( 'AND 1 = 0', $sql, $period . ' invalid renderer range must not widen the query.' );
            }
        }
    }

    #[Test]
    public function sidebar_total_equals_the_sum_of_shared_pending_delivery_badges(): void {
        $previous_wpdb = $GLOBALS['wpdb'] ?? null;
        $wpdb = new TransactionListQueryWpdbFake();
        $GLOBALS['wpdb'] = $wpdb;
        try {
            $repository = new \KiriminAjaOfficial\Repositories\TransactionRepository();
            $counts = ( new WordPressTransactionListQuery( $wpdb ) )->getDeliveryCounts();
            $this->assertSame( array_sum( $counts ), $repository->getCountTransactionProcessNew() );
            $this->assertCount( 2, $wpdb->badge_queries );
            $this->assertSame( $wpdb->badge_queries[0], $wpdb->badge_queries[1] );
        } finally {
            $GLOBALS['wpdb'] = $previous_wpdb;
        }
    }

    #[Test]
    public function missing_or_failed_pending_badge_results_return_zero_counts(): void {
        $wpdb = new TransactionListQueryWpdbFake();
        $wpdb->badge_result = null;
        $query = new \KiriminAjaOfficial\Queries\WordPressTransactionBadgeQuery( $wpdb );
        $empty = array( 'regular' => 0, 'instant' => 0, 'issue' => 0, 'total' => 0 );
        $this->assertSame( $empty, $query->getCounts() );
        $wpdb->badge_result = (object) array( 'regular' => 3, 'instant' => 2, 'issue' => 1, 'total' => 6 );
        $wpdb->last_error = 'Database unavailable';
        $this->assertSame( $empty, $query->getCounts() );
    }

    #[Test]
    public function delivery_tab_counts_share_pending_order_scope_and_preserve_active_partition(): void {
        $wpdb = new TransactionListQueryWpdbFake();
        $query = new WordPressTransactionListQuery( $wpdb );
        $query->getPage( $this->filters('all') + array( 'delivery_type' => 'instant' ), 1, 25 );
        $before = count( $wpdb->badge_queries );
        $this->assertSame( array( 'regular' => 3, 'instant' => 2, 'issue' => 1 ), $query->getDeliveryCounts() );
        $sql = array_slice( $wpdb->badge_queries, $before );
        $this->assertCount( 1, $sql );
        // Executed database tests pin pending scope and partition predicates.
        // This fake checks that requesting badges does not mutate instance scope.
        $before_status = count( $wpdb->status_queries );
        $query->getStatusCounts();
        $status_queries = array_slice( $wpdb->status_queries, $before_status );
        $this->assertCount( 1, $status_queries );
        $this->assertStringContainsString( "delivery_type = 'instant'", $status_queries[0] );
    }

    #[Test]
    public function status_partition_is_preserved_with_cold_and_warm_phone_issue_caches(): void {
        foreach ( array( 'cold' => 1, 'warm' => 0 ) as $mode => $expected_scans ) {
            $output = array();
            $status = 1;
            exec(
                escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/transaction-count-partition-runtime.php' ) . ' ' . escapeshellarg( $mode ) . ' 2>&1',
                $output,
                $status
            );
            $this->assertSame( 0, $status, implode( "\n", $output ) );
            $result = json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
            $this->assertSame( $expected_scans, $result['phone_scans'], $mode );
            $this->assertCount( 1, $result['status_queries'], $mode );
            $this->assertStringContainsString( "delivery_type = 'instant'", $result['status_queries'][0], $mode );
            $this->assertStringContainsString( "delivery_type = 'express'", $result['status_queries'][0], 'Issue counts remain Express-only.' );
        }
    }


    #[Test]
    public function all_filter_preserves_filters_legacy_storage_and_page_clamping(): void
    {
        $wpdb = new TransactionListQueryWpdbFake();
        $query = new WordPressTransactionListQuery($wpdb);

        $page = $query->getPage($this->filters('all'), 9, 25);

        $this->assertSame(3, $page['page']);
        $this->assertSame(55, $page['total']);
        $this->assertSame(3, $page['total_pages']);
        $this->assertSame($wpdb->list_results, $page['results']);
        $this->assertCount(4, $wpdb->list_queries, 'An out-of-range page must rerun count and rows at the clamped page.');

        // Real SQL tests cover filters, physical products and storage selection.
        $this->assertStringContainsString('LIMIT 25 OFFSET 50', $wpdb->list_queries[3]);
    }


    #[Test]
    public function status_counts_couriers_and_oldest_date_are_exposed_by_the_read_model(): void
    {
        $wpdb = new TransactionListQueryWpdbFake();
        $query = new WordPressTransactionListQuery($wpdb);

        $this->assertSame(
            array(
                'all' => 55,
                'wc-processing' => 55,
                'wc-on-hold' => 55,
                'wc-pending' => 55,
                'wc-cancelled' => 55,
                'processed' => 55,
                'order-issue' => 55,
            ),
            $query->getStatusCounts()
        );
        $this->assertSame($wpdb->list_results, $query->getCouriers());
        $this->assertSame('2024-03-12 08:00:00', $query->getOldestCreatedAt());

        $all_sql = implode("\n", $wpdb->queries);
        $this->assertStringContainsString('SELECT DISTINCT service', $all_sql);
        $this->assertStringContainsString('ORDER BY created_at ASC LIMIT 1', $all_sql);
    }

    #[Test]
    public function failed_status_aggregate_returns_integer_zero_counts(): void {
        $wpdb = new TransactionListQueryWpdbFake();
        $wpdb->last_error = 'Database unavailable';
        $counts = ( new WordPressTransactionListQuery( $wpdb ) )->getStatusCounts();
        $this->assertSame( array_fill_keys( array( 'all', 'wc-processing', 'wc-on-hold', 'wc-pending', 'wc-cancelled', 'processed', 'order-issue' ), 0 ), $counts );
    }

    private function filters(string $status): array
    {
        return array(
            'key' => 'KA-10',
            'month' => '2025-02',
            'status' => $status,
            'cod' => '1',
            'courier' => 'jne',
            'print_status' => '0',
        );
    }
}

final class TransactionListQueryWpdbFake
{
    public string $prefix = 'wp_';
    public string $postmeta = 'wp_postmeta';
    public string $last_error = '';
    public array $queries = array();
    public array $badge_queries = array();
    public array $list_queries = array();
    public array $phone_queries = array();
    public array $status_queries = array();
    public array $list_results;
    public ?object $badge_result;

    public function __construct()
    {
        $this->list_results = array((object) array('wc_order_id' => 10, 'order_id' => 'KA-10'));
        $this->badge_result = (object) array( 'regular' => '3', 'instant' => '2', 'issue' => '1', 'total' => '6' );
    }

    public function esc_like($value): string
    {
        return addcslashes((string) $value, '_%\\');
    }

    public function prepare($sql, ...$values): string
    {
        foreach ($values as $value) {
            $position = strpos($sql, is_int($value) ? '%d' : '%s');
            if (false === $position) {
                continue;
            }
            $placeholder = substr($sql, $position, 2);
            $replacement = '%d' === $placeholder ? (string) $value : "'" . str_replace("'", "''", (string) $value) . "'";
            $sql = substr_replace($sql, $replacement, $position, 2);
        }
        return $sql;
    }

    public function get_var($sql)
    {
        $this->queries[] = $sql;
        $this->list_queries[] = $sql;
        if (false !== strpos($sql, 'ORDER BY created_at ASC')) {
            return '2024-03-12 08:00:00';
        }
        return '55';
    }

    public function get_row($sql)
    {
        $this->queries[] = $sql;
        if ( str_contains( $sql, 'AS all_count' ) ) {
            $this->status_queries[] = $sql;
            return (object) array_fill_keys( array( 'all_count', 'processing_count', 'on_hold_count', 'pending_count', 'cancelled_count', 'processed_count', 'issue_count' ), '55' );
        }
        $this->badge_queries[] = $sql;
        return $this->badge_result;
    }

    public function get_results($sql): array
    {
        $this->queries[] = $sql;
        if ( str_contains( $sql, 'ORDER BY t.id ASC LIMIT 200' ) ) {
            $this->phone_queries[] = $sql;
            return array();
        }
        $this->list_queries[] = $sql;
        return $this->list_results;
    }
}
