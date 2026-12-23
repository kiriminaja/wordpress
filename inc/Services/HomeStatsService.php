<?php
namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Enums\ShipmentStatus;
use KiriminAjaOfficial\Repositories\HomeStatsRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Home page statistics. Every method returns null when the figures could not be read. */
final class HomeStatsService {
	private const int SOLD_ITEMS_LIMIT = 10;

	public function __construct( private readonly HomeStatsRepository $repository = new HomeStatsRepository() ) {}

	/**
	 * Turn request values into a range. Dates are calendar days in the site timezone.
	 *
	 * @param string $from   First day, Y-m-d.
	 * @param string $to     Last day, Y-m-d.
	 * @param string $column Date column to filter on.
	 * @return array<string, string>|null Null means all period.
	 */
	public function range( string $from, string $to, string $column = 'created_at' ): ?array {
		$timezone = wp_timezone();
		$start    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $timezone );
		$end      = \DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $timezone );
		if ( ! $start || ! $end || $start->format( 'Y-m-d' ) !== $from || $end->format( 'Y-m-d' ) !== $to || $end < $start || ! in_array( $column, HomeStatsRepository::DATE_COLUMNS, true ) ) {
			return null;
		}
		$end = $end->modify( '+1 day' );
		$utc = new \DateTimeZone( 'UTC' );
		$wib = new \DateTimeZone( 'Asia/Jakarta' );

		return array(
			'column'   => $column,
			'from'     => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'to'       => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'wib_from' => $start->setTimezone( $wib )->format( 'Y-m-d H:i:s' ),
			'wib_to'   => $end->setTimezone( $wib )->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Logistic overview cards. Canceled shipments are not counted.
	 *
	 * @param array<string, string>|null $range Date range.
	 * @return array<string, int>|null
	 */
	public function overview( ?array $range ): ?array {
		$rows = $this->repository->status_counts( $range );
		if ( null === $rows ) {
			return null;
		}
		$overview = array(
			'total'      => 0,
			'onDelivery' => 0,
			'delivered'  => 0,
			'returned'   => 0,
			'problem'    => 0,
		);
		foreach ( $rows as $row ) {
			$status = ShipmentStatus::fromValue( $row->status );
			if ( null === $status || ShipmentStatus::Canceled === $status ) {
				continue;
			}
			$count             = (int) $row->total;
			$overview['total'] += $count;
			$bucket            = match ( $status ) {
				ShipmentStatus::Shipped => 'onDelivery',
				ShipmentStatus::Finished => 'delivered',
				ShipmentStatus::Return, ShipmentStatus::Returned => 'returned',
				ShipmentStatus::Rejected => 'problem',
				default => null,
			};
			if ( null !== $bucket ) {
				$overview[ $bucket ] += $count;
			}
		}
		return $overview;
	}

	/**
	 * Courier performance, counting shipments the carrier has picked up.
	 *
	 * @param array<string, string>|null $range Shipped date range.
	 * @return array<int, array<string, mixed>>|null
	 */
	public function couriers( ?array $range ): ?array {
		$rows = $this->repository->courier_counts( $range );
		if ( null === $rows ) {
			return null;
		}
		$couriers = array();
		foreach ( $rows as $row ) {
			$status = ShipmentStatus::fromValue( $row->status );
			if ( ! in_array( $status, array( ShipmentStatus::Shipped, ShipmentStatus::Finished, ShipmentStatus::Return, ShipmentStatus::Returned ), true ) ) {
				continue;
			}
			$code              = (string) $row->service;
			$couriers[ $code ] ??= array(
				'code'      => $code,
				'name'      => $this->courier_name( $code ),
				'shipped'   => 0,
				'delivered' => 0,
				'returned'  => 0,
			);
			$count                         = (int) $row->total;
			$couriers[ $code ]['shipped'] += $count;
			if ( ShipmentStatus::Finished === $status ) {
				$couriers[ $code ]['delivered'] += $count;
			} elseif ( ShipmentStatus::Shipped !== $status ) {
				$couriers[ $code ]['returned'] += $count;
			}
		}
		usort( $couriers, static fn( array $a, array $b ): int => array( $b['shipped'], $a['code'] ) <=> array( $a['shipped'], $b['code'] ) );
		return $couriers;
	}

	/**
	 * Top sold products with their current name, SKU and thumbnail.
	 *
	 * @param array<string, string>|null $range Creation date range.
	 * @return array<int, array<string, mixed>>|null
	 */
	public function sold_items( ?array $range ): ?array {
		$rows = $this->repository->sold_items( $range, self::SOLD_ITEMS_LIMIT );
		if ( null === $rows ) {
			return null;
		}
		$items = array();
		foreach ( $rows as $row ) {
			// A deleted product keeps the name recorded on the order line.
			$product = wc_get_product( (int) $row->product_id );
			$image   = $product ? wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ) : false;
			$items[] = array(
				'id'    => (int) $row->product_id,
				'name'  => $product ? $product->get_name() : (string) $row->product_name,
				'sku'   => $product ? (string) $product->get_sku() : '',
				'image' => $image ? $image : ( function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'thumbnail' ) : '' ),
				'sold'  => (int) $row->total_sold,
			);
		}
		return $items;
	}

	private function courier_name( string $code ): string {
		$catalog = CourierServiceCatalog::known() + CourierServiceCatalog::instantServices();
		return (string) ( $catalog[ $code ]['name'] ?? strtoupper( str_replace( '_', ' ', $code ) ) );
	}
}
