<?php
namespace KiriminAjaOfficial\Repositories;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only aggregates for the Home page, computed from the store's own shipments.
 *
 * A range is either null (all period) or a column plus half-open bounds in both clocks
 * the table uses: Express webhooks write shipped_at and finished_at in WIB, every other
 * value is UTC.
 */
final class HomeStatsRepository {
	public const array DATE_COLUMNS = array( 'created_at', 'request_pickup_at', 'shipped_at', 'finished_at' );

	/**
	 * Shipment count per local status.
	 *
	 * @param array<string, string>|null $range Date range.
	 * @return array<int, object>|null Rows, or null when the query failed.
	 */
	public function status_counts( ?array $range ): ?array {
		global $wpdb;
		[ $filtered, $column, $from, $to, $wib_from, $wib_to ] = $this->range_values( $range );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live dashboard figures from the plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT status, COUNT(*) AS total FROM %i
				WHERE ( %d = 0
					OR ( delivery_type = 'instant' AND %i >= %s AND %i < %s )
					OR ( delivery_type <> 'instant' AND %i >= %s AND %i < %s ) )
				GROUP BY status",
				$wpdb->prefix . 'kiriminaja_transactions',
				$filtered,
				$column,
				$from,
				$column,
				$to,
				$column,
				$wib_from,
				$column,
				$wib_to
			)
		);

		return $this->rows( $rows );
	}

	/**
	 * Shipment count per courier and local status.
	 *
	 * @param array<string, string>|null $range Date range.
	 * @return array<int, object>|null Rows, or null when the query failed.
	 */
	public function courier_counts( ?array $range ): ?array {
		global $wpdb;
		[ $filtered, $column, $from, $to, $wib_from, $wib_to ] = $this->range_values( $range );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live dashboard figures from the plugin table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT service, status, COUNT(*) AS total FROM %i
				WHERE service <> ''
					AND ( %d = 0
						OR ( delivery_type = 'instant' AND %i >= %s AND %i < %s )
						OR ( delivery_type <> 'instant' AND %i >= %s AND %i < %s ) )
				GROUP BY service, status",
				$wpdb->prefix . 'kiriminaja_transactions',
				$filtered,
				$column,
				$from,
				$column,
				$to,
				$column,
				$wib_from,
				$column,
				$wib_to
			)
		);

		return $this->rows( $rows );
	}

	/**
	 * Best selling products among orders that have a live KiriminAja shipment.
	 *
	 * Order items live in the same tables for both legacy and HPOS order storage.
	 *
	 * @param array<string, string>|null $range Date range on the shipment's creation.
	 * @param int                        $limit Maximum products.
	 * @return array<int, object>|null Rows, or null when the query failed.
	 */
	public function sold_items( ?array $range, int $limit ): ?array {
		global $wpdb;
		[ $filtered, , $from, $to ] = $this->range_values( $range );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live dashboard figures; WooCommerce has no aggregate API for this join.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CAST( COALESCE( NULLIF( variation.meta_value, '0' ), product.meta_value ) AS UNSIGNED ) AS product_id,
					MAX( items.order_item_name ) AS product_name,
					SUM( CAST( quantity.meta_value AS UNSIGNED ) ) AS total_sold
				FROM %i AS items
				INNER JOIN %i AS product ON product.order_item_id = items.order_item_id AND product.meta_key = '_product_id'
				INNER JOIN %i AS quantity ON quantity.order_item_id = items.order_item_id AND quantity.meta_key = '_qty'
				LEFT JOIN %i AS variation ON variation.order_item_id = items.order_item_id AND variation.meta_key = '_variation_id'
				WHERE items.order_item_type = 'line_item'
					AND items.order_id IN (
						SELECT wp_wc_order_stat_order_id FROM %i
						WHERE status NOT IN ( 'canceled', 'rejected' )
							AND ( %d = 0 OR ( created_at >= %s AND created_at < %s ) )
					)
				GROUP BY product_id
				ORDER BY total_sold DESC, product_id ASC
				LIMIT %d",
				$wpdb->prefix . 'woocommerce_order_items',
				$wpdb->prefix . 'woocommerce_order_itemmeta',
				$wpdb->prefix . 'woocommerce_order_itemmeta',
				$wpdb->prefix . 'woocommerce_order_itemmeta',
				$wpdb->prefix . 'kiriminaja_transactions',
				$filtered,
				$from,
				$to,
				$limit
			)
		);

		return $this->rows( $rows );
	}

	/**
	 * Placeholder values that keep one static query for filtered and all-period reads.
	 *
	 * @param array<string, string>|null $range Date range.
	 * @return array{int, string, string, string, string, string}
	 */
	private function range_values( ?array $range ): array {
		if ( null === $range || ! in_array( $range['column'], self::DATE_COLUMNS, true ) ) {
			// MySQL rejects an empty datetime literal even in a branch that cannot match.
			$none = '1000-01-01 00:00:00';
			return array( 0, 'created_at', $none, $none, $none, $none );
		}
		$express_wib = in_array( $range['column'], array( 'shipped_at', 'finished_at' ), true );

		return array(
			1,
			$range['column'],
			$range['from'],
			$range['to'],
			$express_wib ? $range['wib_from'] : $range['from'],
			$express_wib ? $range['wib_to'] : $range['to'],
		);
	}

	/**
	 * Tell a failed query apart from an empty result.
	 *
	 * @param mixed $rows Query result.
	 * @return array<int, object>|null
	 */
	private function rows( $rows ): ?array {
		global $wpdb;
		return empty( $wpdb->last_error ) && is_array( $rows ) ? $rows : null;
	}
}
