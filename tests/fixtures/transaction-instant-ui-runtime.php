<?php
/** Isolated production view-model execution with WordPress/service collaborators stubbed. */
namespace Automattic\WooCommerce\Utilities {
    class OrderUtil {
        public static function custom_orders_table_usage_is_enabled(): bool { return $GLOBALS['admin_date_hpos'] ?? false; }
    }
}
namespace KiriminAjaOfficial\Services {
    class ShipmentLocationService {
        public function repository() { return new class { public function getAll($active): array { return []; } }; }
    }
    class PluginUpdateNoticeService { public function get_toolbar_update() { return null; } }
    class ShippingDiscountCouponService {
        public function splitCouponCodesByScope($codes): array { return ['item' => [], 'shipping' => []]; }
    }
    class TransactionOriginResolver {
        public function __construct($service) {}
        public function resolve($row): array { return ['name' => 'Origin', 'address' => '', 'locationId' => 1, 'phone' => '', 'addressLines' => []]; }
    }
}
namespace {
    define('ABSPATH', dirname(__DIR__, 2) . '/');
    define('KIRIOF_URL', '/plugin/');
    define('KIRIOF_NONCE', 'test');
    define('KIRIOF_MAX_COD_AMOUNT', 1000000);
    function __($text, $domain): string { return $text; }
    function admin_url($url): string { return $url; }
    function add_query_arg($args, $url): string { return $url . '&' . http_build_query($args); }
    function absint($value): int { return abs((int) $value); }
    function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
    function esc_url_raw($url, $protocols = null): string {
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), $protocols ?? ['http', 'https'], true) ? $url : '';
    }
    function wp_create_nonce($action): string { return 'nonce'; }
    require __DIR__ . '/admin-date-stubs.php';
    function kiriof_helper() {
        return new class extends \KiriminAjaOfficial\Base\Helper {
            public function __construct() {}
            public function formatServiceName($service, $name): string { return (string) $service; }
        };
    }
    require ABSPATH . 'inc/Base/BaseInit.php';
    require ABSPATH . 'inc/Base/Helper.php';
    require_once __DIR__ . '/enum-autoload.php';
    require ABSPATH . 'inc/Services/TransactionDeliveryType.php';
    require ABSPATH . 'inc/Services/CheckoutPhoneValidation.php';
    require ABSPATH . 'inc/Services/TransactionPhoneIssue.php';
    require ABSPATH . 'inc/Services/ShipmentDetailPayment.php';
    require ABSPATH . 'inc/Services/ShipmentDetailAmounts.php';
    require ABSPATH . 'inc/Services/InstantDeliveryStatus.php';
    require ABSPATH . 'inc/Services/AdminDateFormatter.php';
    // Load the production static lifecycle guards; no repository instance is needed.
    require ABSPATH . 'inc/Services/InstantShipmentState.php';
    require ABSPATH . 'inc/Services/InstantTrackingPresentation.php';
    require ABSPATH . 'inc/Services/GoogleMapsSettings.php';
    require ABSPATH . 'inc/Services/InstantDetailMapData.php';
    require ABSPATH . 'inc/Services/TransactionProcessServices/RecipientDataResolver.php';
    require ABSPATH . 'inc/Services/InstantShipmentContext.php';
    require ABSPATH . 'inc/Services/InstantLabelService.php';
    require ABSPATH . 'inc/Services/ShipmentActionEligibility.php';
    require ABSPATH . 'inc/Services/TransactionListViewModelFactory.php';
    require ABSPATH . 'inc/Services/TransactionDetailPageData.php';
    function wc_get_order($id) {
        global $fixture_order;
        return (int) $id === 10 ? $fixture_order : false;
    }

    function renderTransactionFixture(array $payload): array {
        global $fixture_order;
        $GLOBALS['admin_date_options'] = $payload['date_options'] ?? [];
        $GLOBALS['admin_date_hpos'] = $payload['hpos'] ?? false;
        // Keep legacy display-only cases orderless. Return the same fake on every
        // lookup: the factory and real label guard independently load the WC order.
        $fixture_order = isset($payload['wc_order']) && is_array($payload['wc_order'])
            ? new class($payload['wc_order']) {
                public function __construct(private array $data) {}
                public function get_status(): string { return $this->data['status'] ?? 'processing'; }
                public function get_date_created() { return empty($this->data['date_created']) ? null : new \DateTimeImmutable($this->data['date_created']); }
                public function is_paid(): bool { return $this->data['paid'] ?? false; }
                public function get_address($type): array { return $this->data['address'] ?? []; }
                public function get_meta($key, $single = true): string { return ''; }
                public function get_payment_method(): string { return 'bacs'; }
                public function get_discount_total(): float { return 0; }
                public function get_coupon_codes(): array { return []; }
                public function get_shipping_total(): float { return 12000; }
                public function get_total(): float { return 62000; }
                public function get_subtotal(): float { return 50000; }
                public function get_items($type = 'line_item'): array {
                    return [new class {
                        public function get_product() { return false; } // Deleted product.
                        public function get_name(): string { return 'Current WC item'; }
                        public function get_quantity(): int { return 1; }
                        public function get_total(): float { return 50000; }
                    }];
                }
            } : false;
        unset($payload['wc_order']);
        $row = (object) array_merge([
            'id' => 1, 'wc_order_id' => 10, 'wp_wc_order_stat_order_id' => 10, 'wc_date_created' => '2025-01-01',
            'status' => 'new', 'service' => 'jne', 'post_status' => 'wc-processing',
            'awb' => 'AWB-1', 'order_id' => 'KA-1',
        ], $payload);
        if (in_array($payload['mode'] ?? '', ['detail', 'fallback'], true)) {
            $data = new \KiriminAjaOfficial\Services\TransactionDetailPageData();
            return ($payload['mode'] === 'fallback' ? $data->prepareFallback($row, 'Test fallback') : $data->prepare($row))['transaction'];
        }
        return (new \KiriminAjaOfficial\Services\TransactionListViewModelFactory())->createRows([$row], $payload['status_filter'] ?? 'all')[0];
    }

    // Each render creates fresh services and resets the only mutable fixture
    // global (the WC order). Loaded production classes have no static caches.
    if (($argv[1] ?? '') === '--batch') {
        $payloads = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        $rows = [];
        foreach ($payloads as $payload) {
            $rows[] = renderTransactionFixture($payload);
        }
        echo json_encode($rows, JSON_THROW_ON_ERROR);
    } else {
        echo json_encode(renderTransactionFixture(json_decode($argv[1] ?? '{}', true) ?: []), JSON_THROW_ON_ERROR);
    }
}
