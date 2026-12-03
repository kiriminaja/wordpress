<?php

namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Services\TransactionProcessServices\RecipientDataResolver;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/ExpressCancellationEligibility.php';

/**
 * Converts transaction query rows into a serializable UI contract.
 */
class TransactionListViewModelFactory {
	private RecipientDataResolver $recipient_resolver;
	private ShipmentLocationService $location_service;
	private ShippingDiscountCouponService $coupon_service;
	private TransactionOriginResolver $origin_resolver;

	public function __construct(
		?RecipientDataResolver $recipient_resolver = null,
		?ShipmentLocationService $location_service = null,
		?ShippingDiscountCouponService $coupon_service = null,
		?TransactionOriginResolver $origin_resolver = null
	) {
		$this->recipient_resolver = $recipient_resolver ?? new RecipientDataResolver();
		$this->location_service   = $location_service ?? new ShipmentLocationService();
		$this->coupon_service     = $coupon_service ?? new ShippingDiscountCouponService();
		$this->origin_resolver    = $origin_resolver ?? new TransactionOriginResolver( $this->location_service );
	}

	/**
	 * @param array<int, object> $results Query rows.
	 * @return array<int, array<string, mixed>>
	 */
	public function createRows( array $results, string $status_filter ): array {
		return array_values(
			array_map(
				fn ( $row ) => $this->createRow( $row, $status_filter ),
				$results
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function createRow( object $row, string $status_filter ): array {
		$delivery_type         = TransactionDeliveryType::resolve( $row );
		$is_express            = 'express' === $delivery_type;
		$helper                = kiriof_helper();
		$shipping_info         = json_decode( (string) ( $row->shipping_info ?? '{}' ) );
		$wc_order              = function_exists( 'wc_get_order' ) ? wc_get_order( $row->wc_order_id ) : false;
		$recipient             = $this->recipient_resolver->resolve( $wc_order, $shipping_info, $row );
		$phone_issue           = TransactionPhoneIssue::unbookedExpress( $row ) && ( ! empty( $row->kiriof_phone_issue ) || ! CheckoutPhoneValidation::valid( $recipient['phone'] ) );
		$billing_address       = $wc_order && method_exists( $wc_order, 'get_address' ) ? (array) $wc_order->get_address( 'billing' ) : array();
		$billing_name          = trim( (string) ( $billing_address['first_name'] ?? '' ) . ' ' . (string) ( $billing_address['last_name'] ?? '' ) );
		$recipient_name        = trim( $recipient['first_name'] . ' ' . $recipient['last_name'] );
		$billing_name          = '' !== $billing_name ? $billing_name : $recipient_name;
		$recipient_name        = '' !== $recipient_name ? $recipient_name : $billing_name;
		$payment_method        = $wc_order ? (string) $wc_order->get_payment_method() : (string) ( $shipping_info->_payment_method ?? '' );
		$is_cod                = 'cod' === $payment_method;
		$shipping_cost         = (float) ( $row->shipping_cost ?? 0 );
		$insurance_cost        = (float) ( $row->insurance_cost ?? 0 );
		$discount_amount       = (float) ( $row->discount_amount ?? 0 );
		$cod_fee               = (float) ( $row->cod_fee ?? 0 );
		$transaction_value     = (float) ( $row->transaction_value ?? 0 );
		$cod_value             = ShipmentDetailAmounts::expressCod( $row, $payment_method );
		$is_deficit            = ! empty( $row->is_deficit );
		$item_discount         = $wc_order ? (float) $wc_order->get_discount_total() : 0.0;
		$coupon_codes          = $wc_order ? (array) $wc_order->get_coupon_codes() : array();
		$coupon_scopes         = $this->coupon_service->splitCouponCodesByScope( $coupon_codes );
		$shipping_discount     = $wc_order ? max( 0.0, $shipping_cost - (float) $wc_order->get_shipping_total() ) : max( 0.0, $discount_amount );
		$paid_shipping         = $wc_order ? max( 0.0, (float) $wc_order->get_shipping_total() ) : max( 0.0, $shipping_cost - $shipping_discount );
		// Instant processing validates the saved carrier charge plus checkout admin fee.
		// Use that same total, not WooCommerce's separate shipping line or other fees.
		$instant_shipping_total = $shipping_cost + ( $is_express ? 0.0 : ShipmentDetailAmounts::adminFee( false, $row ) );
		$wc_total              = $wc_order ? (float) $wc_order->get_total() : 0.0;
		$wc_subtotal           = $wc_order ? (float) $wc_order->get_subtotal() : 0.0;
		$deficit_minimum       = $shipping_cost + $insurance_cost + $cod_fee;
		$effective_payout      = $wc_total - max( 0.0, $shipping_cost - $shipping_discount ) - $insurance_cost - $cod_fee;
		$post_status           = $this->effectiveWcStatus( $wc_order, $row );
		$is_processable        = 'wc-processing' === $post_status && 'new' === (string) $row->status;
		$awb                   = (string) ( $row->awb ?? '' );
		$order_id              = (string) ( $row->order_id ?? '' );
		$can_request_pickup    = $is_processable && ! $phone_issue && ( ! $is_deficit || $effective_payout >= 0 );
		$print_capable_filter  = in_array( $status_filter, array( 'all', 'processed' ), true );
		$can_print             = $is_express && '' !== $awb && 'request_pickup' === (string) $row->status;
		$can_cancel            = $is_express ? ExpressCancellationEligibility::canCancel( $row ) : InstantShipmentState::canCancel( $row );
		$can_remote_instant    = ! $is_express && 'new' !== (string) $row->status && in_array( strtolower( trim( (string) ( $row->service ?? '' ) ) ), array( 'gosend', 'grab_express' ), true );
		$can_request_pickup    = $is_express && $can_request_pickup;
		$can_process_instant   = ! $is_express && InstantShipmentContext::canProcess( $row ) && $wc_order
			&& ! in_array( $post_status, array( 'wc-cancelled', 'wc-completed', 'wc-refunded', 'wc-failed', 'wc-trash' ), true )
			&& ( $wc_order->is_paid() || 'wc-processing' === $post_status );
		$can_print             = $is_express ? $can_print : InstantLabelService::canPrint( $row );
		$instant_payment_id    = (string) ( $row->instant_payment_id ?? '' );
		$can_pay_instant       = ! $is_express && 'qris' === ( $row->instant_payment_method ?? '' )
			&& in_array( $row->instant_payment_status ?? '', array( 'pending', 'unpaid' ), true )
			&& 1 === preg_match( '/\A[A-Za-z0-9][A-Za-z0-9_-]{0,99}\z/', $instant_payment_id );
		$checkbox_disabled     = ! $can_print && ! $can_request_pickup && ! $can_process_instant;
		$origin                = $this->origin_resolver->resolve( $row );
		$origin_name           = $origin['name'];
		$origin_address        = $origin['address'];
		$origin_location_id    = $origin['locationId'];
		$is_ka_order           = 'wc-processing' === $post_status;
		$status_label          = $is_express && $is_deficit
			? __( 'COD Deficit', 'kiriminaja-official' )
			: ( $is_ka_order ? $helper->transactionStatusLabel( $row->status ) : $helper->wcStatusLabel( $post_status ) );
		// Label, tone and icon key must describe the same source. Only Processing
		// orders show the regular shipment enum, matching the existing precedence.
		$status_key            = $is_ka_order ? (string) $row->status : $post_status;
		$status_tone           = $is_ka_order ? $helper->packageStatusTone( (string) $row->status ) : $helper->wcStatusTone( $post_status );
		if ( $is_express && $is_deficit ) {
			$status_key  = 'cod_deficit';
			$status_tone = 'critical';
		}
		$status_presentation   = $is_express
			? array( 'key' => $status_key, 'label' => $status_label, 'tone' => $status_tone, 'deficit' => $is_deficit, 'tooltip' => '', 'issue' => false )
			: array_merge( InstantDeliveryStatus::describe( $row ), array( 'deficit' => false ) );
		if ( $phone_issue ) {
			$status_presentation['key'] = 'invalid_recipient_phone';
			$status_presentation['label'] = __( 'Invalid recipient phone', 'kiriminaja-official' );
			$status_presentation['tone'] = 'warning';
			$status_presentation['issue'] = TransactionPhoneIssue::message();
			$status_presentation['tooltip'] = TransactionPhoneIssue::message();
		}
		// An Instant shipment state must not conceal WooCommerce's order hold.
		// Prefer the live order over a potentially stale query status (legacy/HPOS).
		if ( ! $is_express && 'wc-on-hold' === $post_status ) {
			$status_presentation['key']   = 'wc-on-hold';
			$status_presentation['label'] = __( 'On Hold', 'kiriminaja-official' );
			$status_presentation['tone']  = 'warning';
		}
		if ( ! $is_express && $is_deficit ) {
			$status_presentation['issue'] = $status_presentation['issue'] ?: __( 'Instant order issue', 'kiriminaja-official' );
		}
		$address_lines         = array_values(
			array_filter(
				array(
					(string) $recipient['address_1'],
					(string) $recipient['address_2'],
					implode( ', ', array_filter( array( (string) ( $row->destination_sub_district ?? '' ), (string) $recipient['city'], $is_express ? (string) $recipient['state'] : $this->recipient_resolver->stateName( $recipient['country'], $recipient['state'] ) ) ) ),
					implode( ', ', array_filter( array( (string) $recipient['postcode'], (string) $recipient['country'] ) ) ),
				),
				static fn ( $value ) => '' !== trim( $value )
			)
		);

		return array(
			'deliveryType'    => $delivery_type,
			'vehicle'         => TransactionDeliveryType::normalizeVehicle( $row->vehicle ?? null ),
			'instantPayment'  => array(
				'method' => $is_express ? '' : (string) ( $row->instant_payment_method ?? '' ),
				'status' => $is_express ? '' : (string) ( $row->instant_payment_status ?? '' ),
				'id'     => $is_express ? '' : (string) ( $row->instant_payment_id ?? '' ),
			),
			'cancelled'       => in_array( (string) $row->status, array( 'canceled', 'cancelled' ), true ) || in_array( $post_status, array( 'wc-cancelled', 'cancelled' ), true ),
			'id'              => (int) ( $row->id ?? $row->wc_order_id ),
			'wcOrderId'       => (int) $row->wc_order_id,
			'wcOrderUrl'      => admin_url( 'post.php?post=' . (int) $row->wc_order_id . '&action=edit' ),
			'detailUrl'       => admin_url( 'admin.php?page=kiriminaja-transaction-detail&id=' . absint( $row->wc_order_id ?? $row->wp_wc_order_stat_order_id ?? 0 ) ),
			'createdAt'       => $this->formatDate( (string) ( $row->wc_date_created ?? '' ), $wc_order && method_exists( $wc_order, 'get_date_created' ) && $wc_order->get_date_created() ? $wc_order->get_date_created()->format( 'c' ) : '' ),
			'pickupAt'        => AdminDateFormatter::format( (string) ( $row->request_pickup_at ?? '' ) ),
			'shippedAt'       => AdminDateFormatter::format( (string) ( $row->shipped_at ?? '' ), $is_express ? 'Asia/Bangkok' : 'UTC' ),
			'finishedAt'      => AdminDateFormatter::format( (string) ( $row->finished_at ?? '' ), $is_express ? 'Asia/Bangkok' : 'UTC' ),
			'products'        => $this->productsSummary( $wc_order, $shipping_info, $row ),
			'customer'        => array( 'name' => $billing_name, 'phone' => (string) $recipient['phone'], 'phoneInvalid' => $phone_issue ),
			'courier'         => array(
				'code'         => strtolower( (string) ( $row->service ?? '' ) ),
				'service'      => $helper->formatServiceName( $row->service, $row->service_name ?? '' ),
				'paymentLabel' => $is_cod ? __( 'COD', 'kiriminaja-official' ) : __( 'NON COD', 'kiriminaja-official' ),
			),
			'status'          => $status_presentation,
			'printStatus'     => ! empty( $row->is_printed ) ? 'printed' : 'unprinted',
			'awb'             => $awb,
			'kaOrderId'       => $order_id,
			'route'           => array( 'origin' => $origin_name, 'destination' => $recipient_name, 'addressLines' => $address_lines ),
			'package'         => array(
				'itemPrice'        => $wc_order ? $wc_subtotal : $transaction_value,
				'adminFee'         => ShipmentDetailAmounts::adminFee( $wc_order, $row ),
				'weight'           => (float) ( $row->weight ?? 0 ),
				'quantity'         => isset( $row->quantity ) ? (int) $row->quantity : 1,
				'actualShipping'   => $is_express ? $shipping_cost : $instant_shipping_total,
				'paidShipping'     => $is_express ? $paid_shipping : $instant_shipping_total,
				'insurance'        => $insurance_cost,
				'codFee'           => $cod_fee,
				'codValue'         => $cod_value,
				'itemDiscount'     => $item_discount,
				'shippingDiscount' => $is_express ? $shipping_discount : 0.0,
				'itemCoupon'       => (string) ( $coupon_scopes['item'][0] ?? '' ),
				'shippingCoupon'   => (string) ( $coupon_scopes['shipping'][0] ?? '' ),
			),
			'selection'       => array(
				'disabled'  => $checkbox_disabled,
				'canPickup' => $can_request_pickup,
				'canProcess' => (bool) $can_process_instant,
				'canPrint'  => $can_print,
				'title'     => $phone_issue ? TransactionPhoneIssue::message() : ( $is_express ? $this->selectionTitle( $is_deficit, $effective_payout, $print_capable_filter, $can_print, $is_processable ) : ( $checkbox_disabled ? __( 'This Instant shipment cannot be processed or printed. Review its shipment and payment state.', 'kiriminaja-official' ) : '' ) ),
			),
			'actions'         => array(
				'paymentUrl'   => $can_pay_instant ? add_query_arg( array( 'key' => $instant_payment_id, 'instant_payment_id' => $instant_payment_id, 'open_payment' => '1' ), admin_url( 'admin.php?page=kiriminaja-request-pickup' ) ) : '',
				'track'        => $can_remote_instant && InstantTrackingPresentation::hasRoute( $row ),
				'reconcile'    => InstantShipmentState::canRecheck( $row ),
				'liveTrackingUrl' => $is_express ? '' : InstantTrackingPresentation::trackingUrl( $row ),
				'preview'      => true,
				'process'      => (bool) $can_process_instant,
				'changeOrigin' => $is_express && $is_processable,
				'adjustDeficit'=> $is_express && $is_deficit,
				'cancelDeficit'=> $is_express && $is_deficit,
				'print'        => $is_express ? ( '' !== $awb && 'request_pickup' === (string) $row->status ) : $can_print,
				'cancel'       => ( ! $is_express || ! $is_deficit ) && $can_cancel,
				'printUrl'     => $is_express
					? admin_url( 'admin-post.php?action=kiriof_resi_print&oids=' . rawurlencode( $order_id ) . '&_wpnonce=' . wp_create_nonce( 'kiriof_resi_print' ) )
					: ( $can_print ? admin_url( 'admin-post.php?action=kiriof_instant_labels&oids=' . rawurlencode( $order_id ) . '&_wpnonce=' . wp_create_nonce( 'kiriof_instant_labels' ) ) : '' ),
			),
			'actionData'      => array(
				'nonce'                => wp_create_nonce( KIRIOF_NONCE ),
				'kaOrderId'            => $order_id,
				'currentOrigin'        => $origin_name,
				'currentOriginAddress' => $origin_address,
				'currentLocationId'    => $origin_location_id,
				'currentCod'           => $wc_total,
				'codMinimum'           => $deficit_minimum,
				'codMaximum'           => (float) KIRIOF_MAX_COD_AMOUNT,
				'shippingCost'         => $shipping_cost,
				'insuranceFee'         => $insurance_cost,
				'codFee'               => $cod_fee,
				'itemPrice'            => $wc_subtotal,
				'itemDiscount'         => $item_discount,
				'shippingDiscount'     => $shipping_discount,
				'itemCoupon'           => (string) ( $coupon_scopes['item'][0] ?? '' ),
				'shippingCoupon'       => (string) ( $coupon_scopes['shipping'][0] ?? '' ),
			),
		);
	}

	/** Format valid dates using the list's existing UTC display convention. */
	private function formatDate( string $value, string $order_date = '' ): string {
		if ( '' !== $order_date ) {
			return AdminDateFormatter::format( $order_date );
		}
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		return AdminDateFormatter::format( $value, $hpos ? 'UTC' : wp_timezone_string() );
	}

	/**
	 * Prefer live WooCommerce line items, then the durable shipment snapshot.
	 *
	 * @param object|false $order WooCommerce order when available.
	 * @param object|null  $shipping_info Decoded shipment snapshot.
	 * @param object       $row Transaction row.
	 * @return string Product names and quantities for the list column.
	 */
	private function productsSummary( $order, $shipping_info, object $row ): string {
		$products = array();
		if ( $order && method_exists( $order, 'get_items' ) ) {
			foreach ( $order->get_items( 'line_item' ) as $item ) {
				$name = trim( (string) $item->get_name() );
				if ( '' !== $name ) {
					$products[] = $name . ' × ' . (int) $item->get_quantity();
				}
			}
		}
		if ( ! empty( $products ) ) {
			return implode( ', ', $products );
		}
		$items = $shipping_info->instant_items ?? $shipping_info->items ?? $shipping_info->products ?? array();
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				$item = (array) $item;
				$name = trim( (string) ( $item['name'] ?? $item['item_name'] ?? '' ) );
				if ( '' !== $name ) {
					$quantity   = $item['quantity'] ?? $item['qty'] ?? null;
					$products[] = $name . ( is_numeric( $quantity ) ? ' × ' . (int) $quantity : '' );
				}
			}
		}
		if ( ! empty( $products ) ) {
			return implode( ', ', $products );
		}
		$name     = trim( (string) ( $shipping_info->item_name ?? $row->item_name ?? '' ) );
		$quantity = $shipping_info->quantity ?? $shipping_info->qty ?? $row->quantity ?? null;
		return $name . ( '' !== $name && is_numeric( $quantity ) ? ' × ' . (int) $quantity : '' );
	}

	/** Prefer the live CRUD order for both legacy and HPOS query snapshots. */
	private function effectiveWcStatus( $order, object $row ): string {
		$candidates = array(
			$order && method_exists( $order, 'get_status' ) ? $order->get_status() : '',
			$row->post_status ?? '',
			$row->wc_status ?? '',
		);
		foreach ( $candidates as $candidate ) {
			if ( ! is_string( $candidate ) ) {
				continue;
			}
			$status = preg_replace( '/^wc-/', '', trim( $candidate ) );
			if ( 1 === preg_match( '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $status ) ) {
				return 'wc-' . $status;
			}
		}
		return 'wc-processing';
	}

	private function selectionTitle( bool $deficit, float $payout, bool $print_capable_filter, bool $can_print, bool $processable ): string {
		if ( $can_print ) {
			return '';
		}
		if ( $deficit && $payout < 0 ) {
			return __( 'Resolve the COD deficit before proceeding.', 'kiriminaja-official' );
		}
		if ( $print_capable_filter && ! $processable ) {
			return $can_print ? '' : __( 'Order must have an AWB and request pickup status before it can be printed.', 'kiriminaja-official' );
		}
		return $processable ? '' : __( 'Order must be in Processing status before it can be picked up.', 'kiriminaja-official' );
	}
}
