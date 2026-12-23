<?php
namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Services\TransactionProcessServices\RecipientDataResolver;
use KiriminAjaOfficial\Enums\DeliveryType;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit();
}

require_once __DIR__ . '/ShipmentDetailAmounts.php';
require_once __DIR__ . '/ShipmentDetailPayment.php';
require_once __DIR__ . '/ExpressCancellationEligibility.php';

/**
 * Converts one regular-delivery transaction into the Svelte detail workspace contract.
 */
class TransactionDetailPageData
{
    private readonly RecipientDataResolver $recipient_resolver;
    private readonly ShipmentLocationService $location_service;
    private readonly ShippingDiscountCouponService $coupon_service;
    private readonly TransactionOriginResolver $origin_resolver;

    public function __construct(
        ?RecipientDataResolver $recipient_resolver = null,
        ?ShipmentLocationService $location_service = null,
        ?ShippingDiscountCouponService $coupon_service = null,
        ?TransactionOriginResolver $origin_resolver = null,
    ) {
        $this->recipient_resolver =
            $recipient_resolver ?? new RecipientDataResolver();
        $this->location_service =
            $location_service ?? new ShipmentLocationService();
        $this->coupon_service =
            $coupon_service ?? new ShippingDiscountCouponService();
        $this->origin_resolver =
            $origin_resolver ??
            new TransactionOriginResolver($this->location_service);
    }

    /** @return array<int,array{id:int,name:string,address:string}> */
    private function shipment_locations(): array
    {
        return array_values(
            array_map(function ($location): array {
                return [
                    "id" => (int) ($location->id ?? 0),
                    "name" =>
                        (string) ($location->name ??
                            ($location->location_name ?? "")),
                    "address" => $this->location_service->formatAddress(
                        $location,
                    ),
                ];
            }, $this->location_service->repository()->getAll(true)),
        );
    }

    /**
     * @param object $transaction Transaction database row.
     * @return array<string,mixed>
     */
    public function prepare(object $transaction): array
    {
        $warnings = [];
        try {
            $wc_order = function_exists("wc_get_order")
                ? wc_get_order((int) ($transaction->wp_wc_order_stat_order_id ?? 0))
                : false;
        } catch (\Throwable $error) {
            $wc_order = false;
            $warnings[] = $this->record_warning( $transaction, 'wc_order', $error );
        }

        $shipping_info = json_decode((string) ($transaction->shipping_info ?? "{}"));
        try {
            $recipient = $this->recipient_resolver->resolve($wc_order, $shipping_info, $transaction);
        } catch (\Throwable $error) {
            $recipient = array_fill_keys(array('first_name', 'last_name', 'phone', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country'), '');
            $warnings[] = $this->record_warning( $transaction, 'recipient', $error );
        }
        try {
            $origin = $this->origin_resolver->resolve($transaction);
        } catch (\Throwable $error) {
            $origin = array('name' => __('Default origin', 'kiriminaja-official'), 'phone' => '', 'address' => '', 'addressLines' => array(), 'locationId' => 0);
            $warnings[] = $this->record_warning( $transaction, 'origin', $error );
        }
        $sender = array('name' => $origin['name'], 'phone' => $origin['phone'], 'address' => $origin['addressLines']);
        $shipping = (float) ($transaction->shipping_cost ?? 0);
        $insurance = (float) ($transaction->insurance_cost ?? 0);
        $cod_fee = (float) ($transaction->cod_fee ?? 0);
        $admin_fee = ShipmentDetailAmounts::adminFee( $wc_order, $transaction );
        $discount = max(0, (float) ($transaction->discount_amount ?? 0));
        $cod_value = ShipmentDetailAmounts::expressCod( $transaction, $wc_order && method_exists( $wc_order, 'get_payment_method' ) ? (string) $wc_order->get_payment_method() : '' );
        $payment_label = $cod_fee > 0 ? __("COD", "kiriminaja-official") : __("Non-COD", "kiriminaja-official");
        $status = (string) ($transaction->status ?? "new");
        $awb = (string) ($transaction->awb ?? "");
        $is_deficit = !empty($transaction->is_deficit);
        $delivery_type = TransactionDeliveryType::resolve( $transaction );
        $is_express = 'express' === $delivery_type;
        $can_cancel = $is_express ? (!$is_deficit && ExpressCancellationEligibility::canCancel($transaction)) : InstantShipmentState::canCancel($transaction);
        $can_remote_instant = !$is_express && "new" !== $status && in_array(strtolower(trim((string) ($transaction->service ?? ""))), array("gosend", "grab_express"), true);
        $order_url = $wc_order && method_exists($wc_order, "get_edit_order_url") ? (string) $wc_order->get_edit_order_url() : "";
        $payment = ShipmentDetailPayment::forTransaction( $transaction );
        $buyer_payment_status = $this->buyer_payment_status( $wc_order );
        $subtotal = $wc_order && method_exists($wc_order, 'get_subtotal') ? (float) $wc_order->get_subtotal() : 0.0;
        $order_total = $wc_order && method_exists($wc_order, 'get_total') ? (float) $wc_order->get_total() : $subtotal + max(0.0, $shipping - $discount) + $insurance + $cod_fee + $admin_fee;
        $shipping_discount = $wc_order && method_exists($wc_order, 'get_shipping_total') ? max(0.0, $shipping - (float) $wc_order->get_shipping_total()) : $discount;
        $paid_shipping = $wc_order && method_exists($wc_order, 'get_shipping_total') ? max(0.0, (float) $wc_order->get_shipping_total()) : max(0.0, $shipping - $shipping_discount);
        $total_shipping = $paid_shipping + $insurance + $cod_fee;
        try {
            $courier_name = kiriof_helper()->formatServiceName($transaction->service ?? "", $transaction->service_name ?? "");
        } catch (\Throwable $error) {
            $courier_name = (string) ($transaction->service_name ?? $transaction->service ?? "");
            $warnings[] = $this->record_warning( $transaction, 'courier', $error );
        }
        try {
            $items = $this->items($wc_order);
        } catch (\Throwable $error) {
            $items = array();
            $warnings[] = $this->record_warning( $transaction, 'items', $error );
        }
        try {
            $notes = $this->notes($wc_order);
        } catch (\Throwable $error) {
            $notes = array();
            $warnings[] = $this->record_warning( $transaction, 'notes', $error );
        }
        try {
            $action_data = $this->action_data($transaction, $wc_order, $origin, $shipping, $insurance, $cod_fee);
        } catch (\Throwable $error) {
            $action_data = array('nonce' => wp_create_nonce(KIRIOF_NONCE), 'kaOrderId' => (string) ($transaction->order_id ?? ''), 'currentOrigin' => $origin['name'], 'currentOriginAddress' => $origin['address'], 'currentLocationId' => $origin['locationId'], 'currentCod' => 0, 'codMinimum' => $shipping + $insurance + $cod_fee, 'codMaximum' => (float) KIRIOF_MAX_COD_AMOUNT, 'shippingCost' => $shipping, 'insuranceFee' => $insurance, 'codFee' => $cod_fee, 'itemPrice' => 0, 'itemDiscount' => 0, 'shippingDiscount' => 0, 'itemCoupon' => '', 'shippingCoupon' => '');
            $warnings[] = $this->record_warning( $transaction, 'actions', $error );
        }
        $print_url =
            $is_express && "" !== (string) ($transaction->awb ?? "")
                ? admin_url(
                    "admin-post.php?action=kiriof_resi_print&oids=" .
                        rawurlencode((string) ($transaction->order_id ?? "")) .
                        "&_wpnonce=" .
                        wp_create_nonce("kiriof_resi_print"),
                )
                : "";

        if (!$is_express && InstantLabelService::canPrint($transaction)) {
            $print_url = admin_url('admin-post.php?action=kiriof_instant_labels&oids=' . rawurlencode((string) ($transaction->order_id ?? '')) . '&_wpnonce=' . wp_create_nonce('kiriof_instant_labels'));
        }

        $toolbar = [
            "logoUrl" => KIRIOF_URL . "assets/admin/img/icon-128x128.png",
            "rootUrl" => admin_url("admin.php?page=kiriminaja-transaction&delivery_type=" . ( $is_express ? "express" : "instant" )),
            "rootLabel" => __("Transactions", "kiriminaja-official"),
            "title" =>
                "#" .
                (string) ($transaction->wp_wc_order_stat_order_id ??
                    $transaction->id),
            "menu" => $this->toolbar_menu(),
        ];
        try {
            $toolbar_update = ( new PluginUpdateNoticeService() )->get_toolbar_update();
        } catch ( \Throwable $error ) {
            $toolbar_update = null;
            $warnings[] = $this->record_warning( $transaction, 'toolbar', $error );
        }
        if ($toolbar_update) {
            $toolbar["update"] = $toolbar_update;
        }
        if (class_exists(RevampAnnouncementService::class)) {
            $toolbar = RevampAnnouncementService::attach_announcement($toolbar);
        }

        return [
            "toolbar" => $toolbar,
            "shipmentLocations" => $this->safe_shipment_locations( $transaction, $warnings ),
            "locationsUrl" => admin_url(
                "admin.php?page=kiriminaja-setting&section=warehouse",
            ),
            "transaction" => [
                "deliveryType" => $delivery_type,
                "vehicle" => TransactionDeliveryType::normalizeVehicle($transaction->vehicle ?? null),
                "id" => (int) ($transaction->id ?? 0),
                "orderId" => (string) ($transaction->order_id ?? ""),
                "orderNumber" =>
                    "#" .
                    (string) ($transaction->wp_wc_order_stat_order_id ?? ""),
                "orderUrl" => $order_url,
                "createdAt" => $this->date($transaction->created_at ?? ""),
                "printed" => ! empty( $transaction->is_printed ),
                "paymentLabel" => $is_express ? $payment_label : (string) ($transaction->instant_payment_method ?? ""),
                "isCod" => $is_express && $cod_fee > 0,
                "supportsLiveTracking" => $is_express && "" !== $awb && "-" !== $awb && "" !== (string) ($transaction->order_id ?? ""),
                "pickupNumber" => (string) ($transaction->pickup_number ?? ""),
                "status" => $this->status_presentation($transaction),
                "steps" => $this->steps($transaction, $status),
                "sender" => $sender,
                "recipient" => [
                    "name" => trim(
                        (string) $recipient["first_name"] .
                            " " .
                            (string) $recipient["last_name"],
                    ),
                    "phone" => (string) $recipient["phone"],
                    "email" => $wc_order && method_exists( $wc_order, 'get_billing_email' ) ? sanitize_email( (string) $wc_order->get_billing_email() ) : "",
                    "address" => array_values(
                        array_filter([
                            (string) $recipient["address_1"],
                            (string) $recipient["address_2"],
                            implode(
                                ", ",
                                array_filter([
                                    (string) ($transaction->destination_sub_district ??
                                        ""),
                                    (string) $recipient["city"],
                                    (string) $recipient["state"],
                                ]),
                            ),
                            implode(
                                ", ",
                                array_filter([
                                    (string) $recipient["postcode"],
                                    (string) $recipient["country"],
                                ]),
                            ),
                        ]),
                    ),
                ],
                "package" => [
                    "weight" => (int) ($transaction->weight ?? 0),
                    "length" => (float) ($transaction->length ?? 0),
                    "width" => (float) ($transaction->width ?? 0),
                    "height" => (float) ($transaction->height ?? 0),
                ],
                "items" => $items,
                "notes" => $notes,
                "shipment" => [
                    "courier" => [
                        "code" => strtolower(
                            (string) ($transaction->service ?? ""),
                        ),
                        "service" => $courier_name,
                    ],
                    "awb" => $awb,
                    "buyerPaymentStatus" => $buyer_payment_status,
                    "paymentStatus" => $payment["status"],
                    "paymentMethod" => $payment["method"],
                    "paymentId" => $payment["id"],
                    "costs" => [
                        "orderTotal" => $order_total,
                        "subtotal" => $subtotal,
                        "totalShipping" => $total_shipping,
                        "actualShipping" => $shipping,
                        "shippingDiscount" => $shipping_discount,
                        "shipping" => $paid_shipping,
                        "insurance" => $insurance,
                        "codFee" => $cod_fee,
                        "adminFee" => $admin_fee,
                        "itemDiscount" => $wc_order
                            ? (float) $wc_order->get_discount_total()
                            : 0.0,
                        "total" => max(
                            0,
                            $paid_shipping + $insurance + $cod_fee + $admin_fee,
                        ),
                    ],
                    "codValue" => $cod_value,
                    "printUrl" => $print_url,
                    "liveTrackingUrl" => $is_express ? "" : InstantTrackingPresentation::trackingUrl($transaction),
                    "routeMap" => InstantDetailMapData::prepare($transaction),
                    "trackingOrder" => (string) ($transaction->order_id ?? ""),
                ],
                "actions" => [
                    "print" => ShipmentActionEligibility::canPrint( $transaction ),
                    "track" => ShipmentActionEligibility::canTrack( $transaction ),
                    "reconcile" => InstantShipmentState::canRecheck($transaction),
                    "changeOrigin" => $is_express && "new" === $status,
                    "adjustDeficit" => $is_express && $is_deficit,
                    "cancelDeficit" => $is_express && $is_deficit,
                    "cancel" => $can_cancel,
                    "data" => $action_data,
                ],
            ],
            "ajax" => [
                "url" => admin_url("admin-ajax.php"),
                "nonce" => wp_create_nonce(KIRIOF_NONCE),
                "printPreviewNonce" => wp_create_nonce("kiriof_resi_print"),
            ],
            "bootstrapError" => empty( $warnings ) ? "" : __( 'Some optional transaction details could not be loaded. See the KiriminAja log for diagnostics.', 'kiriminaja-official' ),
            "i18n" => $this->i18n(),
            "map" => $is_express ? null : InstantDetailMapData::mapConfig(),
        ];
    }

    /** Shopper payment status is separate from merchant carrier payment evidence. */
    private function buyer_payment_status( $order ): string {
        try {
            if ( $order && method_exists( $order, 'is_paid' ) ) {
                return $order->is_paid() ? __( 'Paid', 'kiriminaja-official' ) : __( 'Unpaid', 'kiriminaja-official' );
            }
        } catch ( \Throwable $error ) {
            // Unknown WC payment status stays unknown.
        }
        return '';
    }

    private function record_warning( object $transaction, string $section, \Throwable $error ): string {
        kiriof_log( 'error', 'Transaction detail section failed.', array( 'transaction_id' => (int) ( $transaction->id ?? 0 ), 'section' => $section, 'message' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine() ) );
        return $section;
    }

    private function safe_shipment_locations( object $transaction, array &$warnings ): array {
        try {
            return $this->shipment_locations();
        } catch ( \Throwable $error ) {
            $warnings[] = $this->record_warning( $transaction, 'shipment_locations', $error );
            return array();
        }
    }

    /**
     * Minimal detail payload used when optional WooCommerce/location enrichment
     * fails for a legacy transaction. Keeps the admin page usable while the
     * exact exception remains available in the KiriminAja log.
     *
     * @param object $transaction Transaction database row.
     * @param string $message Logged bootstrap error reference.
     * @return array<string,mixed>
     */
    public function prepareFallback(object $transaction, string $message): array
    {
        $status = (string) ($transaction->status ?? "new");
        $order_id = (string) ($transaction->order_id ?? "");
        $wc_order_id = (int) ($transaction->wp_wc_order_stat_order_id ?? 0);
        $shipping = (float) ($transaction->shipping_cost ?? 0);
        $insurance = (float) ($transaction->insurance_cost ?? 0);
        $cod_fee = (float) ($transaction->cod_fee ?? 0);
        try {
            $wc_order = function_exists( 'wc_get_order' ) ? wc_get_order( $wc_order_id ) : false;
        } catch ( \Throwable $error ) {
            $wc_order = false;
        }
        $admin_fee = ShipmentDetailAmounts::adminFee( $wc_order, $transaction );
        $discount = max( 0.0, (float) ( $transaction->discount_amount ?? 0 ) );
        $paid_shipping = max( 0.0, $shipping - $discount );
        try {
            if ( $wc_order && method_exists( $wc_order, 'get_shipping_total' ) ) {
                // WC records what the buyer actually paid, even after carrier rate drift.
                $paid_shipping = max( 0.0, (float) $wc_order->get_shipping_total() );
                $discount = max( 0.0, $shipping - $paid_shipping );
            }
        } catch ( \Throwable $error ) {
            // Retain the persisted shipment calculation when WC shipping is unavailable.
        }
        $order_total = $paid_shipping + $insurance + $cod_fee + $admin_fee;
        try {
            if ( $wc_order && method_exists( $wc_order, 'get_total' ) ) {
                $order_total = (float) $wc_order->get_total();
            }
        } catch ( \Throwable $error ) {
            // Keep the known shipment-only fallback; never infer fees from totals.
        }
        $is_deficit = !empty($transaction->is_deficit);
        $delivery_type = TransactionDeliveryType::resolve($transaction);
        $is_express = "express" === $delivery_type;
        $payment = ShipmentDetailPayment::forTransaction( $transaction );
        $buyer_payment_status = $this->buyer_payment_status( $wc_order );

        return [
            "toolbar" => [
                "logoUrl" => KIRIOF_URL . "assets/admin/img/icon-128x128.png",
                "rootUrl" => admin_url("admin.php?page=kiriminaja-transaction&delivery_type=" . ( $is_express ? "express" : "instant" )),
                "rootLabel" => __("Transactions", "kiriminaja-official"),
                "title" => "#" . ($wc_order_id ?: (int) ($transaction->id ?? 0)),
                "menu" => $this->toolbar_menu(),
            ],
            "shipmentLocations" => [],
            "locationsUrl" => admin_url("admin.php?page=kiriminaja-setting&section=warehouse"),
            "bootstrapError" => $message,
            "transaction" => [
                "deliveryType" => $delivery_type,
                "vehicle" => TransactionDeliveryType::normalizeVehicle($transaction->vehicle ?? null),
                "id" => (int) ($transaction->id ?? 0),
                "orderId" => $order_id,
                "orderNumber" => "#" . $wc_order_id,
                "orderUrl" => $wc_order_id ? admin_url("admin.php?page=wc-orders&action=edit&id=" . $wc_order_id) : "",
                "createdAt" => $this->date($transaction->created_at ?? ""),
                "printed" => ! empty( $transaction->is_printed ),
                "paymentLabel" => $is_express ? ($cod_fee > 0 ? __("COD", "kiriminaja-official") : __("Non-COD", "kiriminaja-official")) : (string) ($transaction->instant_payment_method ?? ""),
                "isCod" => $is_express && $cod_fee > 0,
                "supportsLiveTracking" => false,
                "pickupNumber" => (string) ($transaction->pickup_number ?? ""),
                "status" => $this->status_presentation($transaction),
                "steps" => $this->steps($transaction, $status),
                "sender" => ["name" => __("Default origin", "kiriminaja-official"), "phone" => "", "address" => []],
                "recipient" => ["name" => "", "phone" => "", "address" => []],
                "package" => ["weight" => (int) ($transaction->weight ?? 0), "length" => (float) ($transaction->length ?? 0), "width" => (float) ($transaction->width ?? 0), "height" => (float) ($transaction->height ?? 0)],
                "items" => [],
                "notes" => [],
                "shipment" => [
                    "courier" => ["code" => strtolower((string) ($transaction->service ?? "")), "service" => (string) ($transaction->service_name ?? $transaction->service ?? "")],
                    "awb" => (string) ($transaction->awb ?? ""),
                    "buyerPaymentStatus" => $buyer_payment_status,
                    "paymentStatus" => $payment["status"],
                    "paymentMethod" => $payment["method"],
                    "paymentId" => $payment["id"],
                    "costs" => ["orderTotal" => $order_total, "subtotal" => 0, "totalShipping" => $paid_shipping + $insurance + $cod_fee, "actualShipping" => $shipping, "shippingDiscount" => $discount, "shipping" => $paid_shipping, "insurance" => $insurance, "codFee" => $cod_fee, "adminFee" => $admin_fee, "itemDiscount" => 0, "total" => $paid_shipping + $insurance + $cod_fee + $admin_fee],
                    "codValue" => ShipmentDetailAmounts::expressCod( $transaction, '' ),
                    "printUrl" => "",
                    "liveTrackingUrl" => $is_express ? "" : InstantTrackingPresentation::trackingUrl($transaction),
                    "routeMap" => InstantDetailMapData::prepare($transaction),
                    "trackingOrder" => $order_id,
                ],
                "actions" => ["print" => false,
                    "track" => false, "reconcile" => false, "changeOrigin" => false, "adjustDeficit" => false, "cancelDeficit" => false, "cancel" => false, "data" => ["nonce" => wp_create_nonce(KIRIOF_NONCE), "kaOrderId" => $order_id, "currentOrigin" => "", "currentOriginAddress" => "", "currentLocationId" => 0, "currentCod" => 0, "codMinimum" => $shipping + $insurance + $cod_fee, "codMaximum" => (float) KIRIOF_MAX_COD_AMOUNT, "shippingCost" => $shipping, "insuranceFee" => $insurance, "codFee" => $cod_fee, "itemPrice" => 0, "itemDiscount" => 0, "shippingDiscount" => 0, "itemCoupon" => "", "shippingCoupon" => ""]],
            ],
            "ajax" => ["url" => admin_url("admin-ajax.php"), "nonce" => wp_create_nonce(KIRIOF_NONCE), "printPreviewNonce" => wp_create_nonce("kiriof_resi_print")],
            "i18n" => $this->i18n(),
            "map" => $is_express ? null : InstantDetailMapData::mapConfig(),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function items($order): array
    {
        if (!$order || !method_exists($order, "get_items")) {
            return [];
        }
        $items = [];
        foreach ($order->get_items("line_item") as $item) {
            $product = method_exists($item, "get_product") ? $item->get_product() : false;
            $sku = $product && method_exists($product, "get_sku") ? $product->get_sku() : "";
            $items[] = [
                "name" => (string) $item->get_name(),
                "quantity" => (int) $item->get_quantity(),
                "total" => (float) $item->get_total(),
                "sku" => (string) $sku,
            ];
        }
        return $items;
    }

    /** @return array<int,array<string,string>> */
    private function notes($order): array
    {
        if (!$order) {
            return [];
        }
        $notes = [];
        $customer_note = method_exists($order, "get_customer_note")
            ? trim((string) $order->get_customer_note())
            : "";
        if ("" !== $customer_note) {
            $notes[] = [
                "label" => __("Customer note", "kiriminaja-official"),
                "content" => $customer_note,
            ];
        }
        if (
            function_exists("wc_get_order_notes") &&
            method_exists($order, "get_id")
        ) {
            foreach (
                wc_get_order_notes([
                    "order_id" => $order->get_id(),
                    "type" => "customer",
                ])
                as $note
            ) {
                $content = trim(
                    wp_strip_all_tags((string) ($note->content ?? "")),
                );
                if ("" !== $content && $content !== $customer_note) {
                    $notes[] = [
                        "label" => __("Order note", "kiriminaja-official"),
                        "content" => $content,
                    ];
                }
            }
        }
        return $notes;
    }

    /** @return array<string,mixed> */
    private function action_data(
        object $transaction,
        $order,
        array $origin,
        float $shipping,
        float $insurance,
        float $cod_fee,
    ): array {
        $shipping_discount = $order
            ? max(0, $shipping - (float) $order->get_shipping_total())
            : max(0, (float) ($transaction->discount_amount ?? 0));
        $coupon_scopes = $order
            ? $this->coupon_service->splitCouponCodesByScope(
                (array) $order->get_coupon_codes(),
            )
            : ["item" => [], "shipping" => []];
        $origin_address = is_array($origin["address"] ?? null)
            ? implode(", ", $origin["address"])
            : (string) ($origin["address"] ?? "");
        return [
            "nonce" => wp_create_nonce(KIRIOF_NONCE),
            "kaOrderId" => (string) ($transaction->order_id ?? ""),
            "currentOrigin" => $origin["name"],
            "currentOriginAddress" => $origin_address,
            "currentLocationId" => $origin["locationId"],
            "currentCod" => $order ? (float) $order->get_total() : 0,
            "codMinimum" => $shipping + $insurance + $cod_fee,
            "codMaximum" => defined("KIRIOF_MAX_COD_AMOUNT")
                ? (float) KIRIOF_MAX_COD_AMOUNT
                : 3000000.0,
            "shippingCost" => $shipping,
            "insuranceFee" => $insurance,
            "codFee" => $cod_fee,
            "itemPrice" => $order ? (float) $order->get_subtotal() : 0,
            "itemDiscount" => $order ? (float) $order->get_discount_total() : 0,
            "shippingDiscount" => $shipping_discount,
            "itemCoupon" => (string) ($coupon_scopes["item"][0] ?? ""),
            "shippingCoupon" => (string) ($coupon_scopes["shipping"][0] ?? ""),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function steps(object $transaction, string $status): array
    {
        $stages = [
            [
                "key" => "created",
                "label" => __("Created", "kiriminaja-official"),
                "date" => $transaction->created_at ?? "",
            ],
            [
                "key" => "pickup",
                "label" => __("Shipment Request", "kiriminaja-official"),
                "date" => $transaction->request_pickup_at ?? "",
            ],
            [
                "key" => "shipping",
                "label" => __("Shipping", "kiriminaja-official"),
                "date" => $transaction->shipped_at ?? "",
            ],
            [
                "key" => "delivered",
                "label" => __("Delivered", "kiriminaja-official"),
                "date" => $transaction->finished_at ?? "",
            ],
        ];
        $completed = [
            "created" => true,
            "pickup" => in_array(
                $status,
                ["request_pickup", "pending", "shipped", "finished"],
                true,
            ),
            "shipping" => in_array($status, ["shipped", "finished"], true),
            "delivered" => "finished" === $status,
        ];
        $instant = DeliveryType::Instant === TransactionDeliveryType::of( $transaction );
        if ( $instant ) {
            $key = InstantDeliveryStatus::describe( $transaction )['key'];
            $completed = array(
                'created' => true,
                'pickup' => '' !== trim( (string) ( $transaction->request_pickup_at ?? '' ) ) || in_array( $key, array( 'ready_delivered', 'on_delivery', 'finish' ), true ),
                'shipping' => '' !== trim( (string) ( $transaction->shipped_at ?? '' ) ) || in_array( $key, array( 'on_delivery', 'finish' ), true ),
                'delivered' => 'finish' === $key,
            );
        }
        foreach ($stages as &$stage) {
            $stage["completed"] = $completed[$stage["key"]];
            $stage["date"] = AdminDateFormatter::format( (string) $stage["date"], ! $instant && in_array( $stage["key"], array( "shipping", "delivered" ), true ) ? "Asia/Bangkok" : "UTC" );
            unset($stage["key"]);
        }
        return $stages;
    }

    private function date($value): string
    {
        return AdminDateFormatter::format( (string) $value );
    }
    private function status_presentation(object $transaction): array
    {
        if (DeliveryType::Instant === TransactionDeliveryType::of($transaction)) {
            $presentation = InstantDeliveryStatus::describe($transaction);
            if (!empty($transaction->is_deficit)) {
                $presentation['issue'] = $presentation['issue'] ?: __('Instant order issue', 'kiriminaja-official');
            }
            return $presentation;
        }
        $status = (string) ($transaction->status ?? 'new');
        return ['label' => $this->status_label($status), 'tone' => $this->status_tone($status), 'tooltip' => '', 'issue' => false];
    }

    private function status_label(string $status): string
    {
        $labels = [
            "new" => __("Waiting for Shipment", "kiriminaja-official"),
            "request_pickup" => __("Request Pickup", "kiriminaja-official"),
            "pending" => __("Pending", "kiriminaja-official"),
            "shipped" => __("Shipped", "kiriminaja-official"),
            "finished" => __("Delivered", "kiriminaja-official"),
            "canceled" => __("Cancelled", "kiriminaja-official"),
            "rejected" => __("Rejected", "kiriminaja-official"),
            "return" => __("Return", "kiriminaja-official"),
            "returned" => __("Returned", "kiriminaja-official"),
        ];
        return $labels[$status] ?? ucfirst($status);
    }
    private function status_tone(string $status): string
    {
        if ("new" === $status) {
            return "info";
        }
        if ("finished" === $status) {
            return "success";
        }
        if ("shipped" === $status) {
            return "teal";
        }
        if (
            in_array(
                $status,
                ["canceled", "rejected", "return", "returned"],
                true,
            )
        ) {
            return "danger";
        }
        if (in_array($status, ["request_pickup", "pending"], true)) {
            return "info";
        }
        return "primary";
    }
    /** @return array<string,mixed> */
    private function toolbar_menu(): array
    {
        return [
            "label" => __("More actions", "kiriminaja-official"),
            "items" => [
                [
                    "label" => __("Get Help", "kiriminaja-official"),
                    "href" => "https://help.kiriminaja.com/category/plugin",
                ],
                [
                    "label" => __("Go to Dashboard", "kiriminaja-official"),
                    "href" => "https://app.kiriminaja.com",
                ],
            ],
        ];
    }
    /** @return array<string,string> */
    private function i18n(): array
    {
        return [
            "vehicle" => __("Vehicle", "kiriminaja-official"),
            "motor" => __("Motor", "kiriminaja-official"),
            "mobil" => __("Mobil", "kiriminaja-official"),
            "buyerPaymentStatus" => __("Buyer Payment Status", "kiriminaja-official"),
            "vehicleUnavailable" => __("Vehicle unavailable", "kiriminaja-official"),
            "paymentMethod" => __("Payment method", "kiriminaja-official"),
            "paymentStatus" => __("Payment status", "kiriminaja-official"),
            "paymentId" => __("Payment ID", "kiriminaja-official"),
            "instantCancel" => __("Cancel Instant shipment", "kiriminaja-official"),
            "instantRecheck" => __("Recheck booking", "kiriminaja-official"),
            "instantRecheckDescription" => __("Check whether this uncertain booking exists. This does not create another shipment or clear the retry guard. If no shipment is found, contact support to confirm the booking was not accepted.", "kiriminaja-official"),
            "instantResult_reconciled" => __("Booking evidence checked", "kiriminaja-official"),
            "instantCancelTerms" => __("Confirm cancellation of this Instant shipment only. This does not cancel the WooCommerce order or issue a WooCommerce refund. A cancellation request may still be pending.", "kiriminaja-official"),
            "instantOperationDescription" => __("Review this shipment before continuing.", "kiriminaja-official"),
            "instantOperationUnknown" => __("Unable to confirm the operation. Contact support before trying again.", "kiriminaja-official"),
            "instantResult_tracked" => __("Tracking available", "kiriminaja-official"),
            "instantTrackingDescription" => __("Follow the courier tracking page for this shipment.", "kiriminaja-official"),
            "instantTrackingUnavailable" => __("The courier has not provided a live tracking link for this shipment yet. Check again later.", "kiriminaja-official"),
            "instantTrackingPending" => __("Tracking was checked recently or is still being checked. Please wait a moment before refreshing.", "kiriminaja-official"),
            "instantTrackingEmbedHint" => __("If the courier page does not display here, open it in a new tab.", "kiriminaja-official"),
            "instantTrackingLoading" => __("Loading live tracking…", "kiriminaja-official"),
            "instantTrackingError" => __("Unable to load live tracking. Refresh tracking to try again.", "kiriminaja-official"),
            "instantTrackingUnavailableTitle" => __("Live tracking is not available yet", "kiriminaja-official"),
            "instantTrackingErrorTitle" => __("Live tracking could not be loaded", "kiriminaja-official"),
            "instantTrackingRefresh" => __("Refresh tracking", "kiriminaja-official"),
            "openInNewTab" => __("Open in new tab", "kiriminaja-official"),
            "instantResult_not_found" => __("Shipment not found", "kiriminaja-official"),
            "instantResult_cancel_requested" => __("Cancellation requested", "kiriminaja-official"),
            "instantResult_cancel_rejected" => __("Cancellation rejected", "kiriminaja-official"),
            "instantCancelRejected" => __("Cancellation was rejected. The shipment status has not changed. You may try again after checking the shipment.", "kiriminaja-official"),
            "instantResult_canceled" => __("Shipment canceled", "kiriminaja-official"),
            "instantClose" => __("Close", "kiriminaja-official"),
            "instantResult_unknown" => __("Unknown outcome", "kiriminaja-official"),
            "instantIssue" => __("Instant order issue", "kiriminaja-official"),
            "pickupId" => __("Pickup ID", "kiriminaja-official"),
            "printLabel" => __("Print Label", "kiriminaja-official"),
            "liveTracking" => __("Live Tracking", "kiriminaja-official"),
            "routeMap" => __("Delivery route", "kiriminaja-official"),
            "routeRecorded" => __("Recorded route data — not live tracking.", "kiriminaja-official"),
            "routeIllustration" => __("Illustrative straight-line connection — not a driving route or live tracking.", "kiriminaja-official"),
            "routeUnavailable" => __("Saved delivery coordinates are unavailable.", "kiriminaja-official"),
            "routeMapError" => __("Unable to load the delivery map.", "kiriminaja-official"),
            "routeOrigin" => __("Saved pickup location", "kiriminaja-official"),
            "routeDestination" => __("Saved delivery location", "kiriminaja-official"),
            "routeStart" => __("Recorded route start", "kiriminaja-official"),
            "routeEnd" => __("Recorded route end", "kiriminaja-official"),
            "sender" => __("Sender", "kiriminaja-official"),
            "recipient" => __("Recipient", "kiriminaja-official"),
            "detail" => __( "Detail", "kiriminaja-official" ),
            "createdAt" => __( "Created at", "kiriminaja-official" ),
            "printed" => __( "Printed", "kiriminaja-official" ),
            "pending" => __( "Pending", "kiriminaja-official" ),
            "shipmentProgress" => __( "Shipment progress", "kiriminaja-official" ),
            "copyPaymentId" => __( "Copy Payment ID", "kiriminaja-official" ),
            "copied" => __( "Copied", "kiriminaja-official" ),
            "contactRecipient" => __("Contact Recipient", "kiriminaja-official"),
            "package" => __("Package", "kiriminaja-official"),
            "detailPackageProduct" => __(
                "Detail Package & Product",
                "kiriminaja-official",
            ),
            "orderDetail" => __("Order Detail", "kiriminaja-official"),
            "products" => __("Products", "kiriminaja-official"),
            "orderNotes" => __("Order notes", "kiriminaja-official"),
            "shipment" => __("Shipment", "kiriminaja-official"),
            "airwaybill" => __("Airwaybill", "kiriminaja-official"),
            "copyAwb" => __("Copy AWB", "kiriminaja-official"),
            "pickup" => __("Pickup", "kiriminaja-official"),
            "weight" => __("Weight", "kiriminaja-official"),
            "dimensions" => __("Dimensions", "kiriminaja-official"),
            "orderId" => __("Order ID", "kiriminaja-official"),
            "totalShipping" => __("Total Shipping", "kiriminaja-official"),
            "orderSubtotal" => __("Order Subtotal", "kiriminaja-official"),
            "actualShipping" => __("Actual Shipping", "kiriminaja-official"),
            "shippingDiscount" => __(
                "Shipping Discount",
                "kiriminaja-official",
            ),
            "itemDiscount" => __("Item Discount", "kiriminaja-official"),
            "shipping" => __("Shipping", "kiriminaja-official"),
            "insurance" => __("Insurance", "kiriminaja-official"),
            "codFee" => __("COD Fee", "kiriminaja-official"),
            "adminFee" => __("Admin Fee", "kiriminaja-official"),
            "discount" => __("Discount", "kiriminaja-official"),
            "total" => __("Total", "kiriminaja-official"),
            "codValue" => __("COD value", "kiriminaja-official"),
            "tracking" => __("Tracking history", "kiriminaja-official"),
            "trackingUnavailable" => __( "Tracking not available", "kiriminaja-official" ),
            "trackingEmpty" => __(
                "No tracking history is available yet.",
                "kiriminaja-official",
            ),
            "trackingError" => __(
                "Unable to load tracking history.",
                "kiriminaja-official",
            ),
            "changeOrigin" => __("Change Origin", "kiriminaja-official"),
            "currentShipmentOrigin" => __(
                "Current shipment origin",
                "kiriminaja-official",
            ),
            "changeToShipmentOrigin" => __(
                "Change to shipment origin",
                "kiriminaja-official",
            ),
            "selectShipmentOrigin" => __(
                "Select shipment origin",
                "kiriminaja-official",
            ),
            "manageShipmentLocations" => __(
                "Manage shipment locations",
                "kiriminaja-official",
            ),
            "selectedCourier" => __("Selected courier", "kiriminaja-official"),
            "selectCourier" => __("Select courier", "kiriminaja-official"),
            "orderBreakdown" => __("Order summary", "kiriminaja-official"),
            "orderTotal" => __("Order total", "kiriminaja-official"),
            "blocked" => __("Blocked", "kiriminaja-official"),
            "codPaidByBuyer" => __("COD Paid By Buyer", "kiriminaja-official"),
            "estimatedCodPayout" => __(
                "Estimated COD Payout",
                "kiriminaja-official",
            ),
            "changeShipmentOrigin" => __(
                "Change Shipment Origin",
                "kiriminaja-official",
            ),
            "changeOriginDescription" => __(
                "Choose another active shipment origin, then review the available courier before confirming.",
                "kiriminaja-official",
            ),
            "shipmentOrigin" => __("Shipment origin", "kiriminaja-official"),
            "noShipmentOrigins" => __(
                "No alternate shipment origin is available.",
                "kiriminaja-official",
            ),
            "checkingShipping" => __(
                "Checking available couriers…",
                "kiriminaja-official",
            ),
            "courierConsent" => __(
                "I agree to replace the unavailable courier with the selected service.",
                "kiriminaja-official",
            ),
            "confirm" => __("Confirm change", "kiriminaja-official"),
            "processing" => __("Processing…", "kiriminaja-official"),
            "loading" => __("Loading…", "kiriminaja-official"),
            "retry" => __("Retry", "kiriminaja-official"),
            "close" => __("Close", "kiriminaja-official"),
            "actionError" => __(
                "Unable to complete this action.",
                "kiriminaja-official",
            ),
            "adjustDeficit" => __("Adjust Deficit", "kiriminaja-official"),
            "cancelDeficit" => __(
                "Cancel deficit order",
                "kiriminaja-official",
            ),
            "confirmProcess" => __("Confirm & process", "kiriminaja-official"),
            "cancelShipment" => __("Cancel shipment", "kiriminaja-official"),
            "cancelShipmentDescription" => __(
                "Provide a reason before cancelling this shipment.",
                "kiriminaja-official",
            ),
            "cancelReason" => __("Cancellation reason", "kiriminaja-official"),
            "cancelReasonHint" => __(
                "Enter at least 4 characters.",
                "kiriminaja-official",
            ),
            "cancelReasonInvalid" => __(
                "Enter at least 4 characters.",
                "kiriminaja-official",
            ),
            "cancel" => __("Cancel", "kiriminaja-official"),
        ];
    }
}
