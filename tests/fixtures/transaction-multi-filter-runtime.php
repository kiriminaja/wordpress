<?php
/** Subprocess runtime harness: captures generated SQL without executing a database. */

declare(strict_types=1);

namespace Automattic\WooCommerce\Utilities {
    final class OrderUtil {
        public static bool $enabled = false;
        public static function custom_orders_table_usage_is_enabled(): bool { return self::$enabled; }
    }
}

namespace {
    define('ABSPATH', dirname(__DIR__, 2) . '/');
    require_once __DIR__ . '/enum-autoload.php';
    require_once dirname(__DIR__, 2) . '/inc/Services/TransactionDeliveryType.php';
    require_once dirname(__DIR__, 2) . '/inc/Contracts/TransactionListQueryInterface.php';
    require_once dirname(__DIR__, 2) . '/inc/Services/ListDateRangeFilter.php';
    require_once dirname(__DIR__, 2) . '/inc/Queries/WordPressTransactionListQuery.php';

    function sanitize_text_field($value): string { return trim(strip_tags((string) $value)); }
    function wp_unslash($value) { return $value; }
    if ( 'visibility' === ( json_decode( $argv[1] ?? '{}', true )['mode'] ?? '' ) ) {
        require_once ABSPATH . 'inc/Services/TransactionProcessServices/RecipientDataResolver.php';
        function wc_get_order( $id ) { return false; }
    }

    final class TransactionMultiFilterRuntimeWpdb {
        public string $prefix = 'wp_';
        public string $postmeta = 'wp_postmeta';
        public string $last_error = '';
        public array $queries = [];
        public array $prepared = [];
        public function esc_like($value): string { return addcslashes((string) $value, '_%\\'); }
        public function prepare($sql, ...$values): string {
            $this->prepared[] = ['sql' => $sql, 'values' => $values];
            $index = 0;
            // Replace original placeholders once: user text containing %s or %d
            // must not become a new placeholder during this fake's substitution.
            $result = preg_replace_callback('/%[sd]/', function ($match) use ($values, &$index) {
                if (!array_key_exists($index, $values)) {
                    throw new \RuntimeException('Missing prepare argument');
                }
                $value = $values[$index++];
                return '%d' === $match[0] ? (string) (int) $value : "'" . str_replace("'", "''", (string) $value) . "'";
            }, $sql);
            if ($index !== count($values)) {
                throw new \RuntimeException('Extra prepare argument');
            }
            // wpdb protects percent signs in prepared fragments before those
            // fragments enter an outer prepare (placeholder_escape()).
            return str_replace('%', '{fixture-percent}', $result);
        }
        public function get_var($sql) { $this->queries[] = str_replace('{fixture-percent}', '%', $sql); return '55'; }
        public function get_row($sql) { $this->queries[] = str_replace('{fixture-percent}', '%', $sql); return (object) []; }
        public function get_results($sql): array { $this->queries[] = str_replace('{fixture-percent}', '%', $sql); return []; }
    }

    $payload = json_decode($argv[1] ?? '{}', true) ?: [];
    if (($payload['mode'] ?? 'query') === 'renderer') {
        require_once dirname(__DIR__, 2) . '/inc/Services/TransactionListRenderService.php';
        $_GET = $payload['get'] ?? [];
        $ref = new \ReflectionClass(\KiriminAjaOfficial\Services\TransactionListRenderService::class);
        $service = $ref->newInstanceWithoutConstructor();
        $method = $ref->getMethod('getFilters');
        echo json_encode($method->invoke($service), JSON_THROW_ON_ERROR);
        exit;
    }

    \Automattic\WooCommerce\Utilities\OrderUtil::$enabled = !empty($payload['hpos']);
    $wpdb = new TransactionMultiFilterRuntimeWpdb();
    $query = new \KiriminAjaOfficial\Queries\WordPressTransactionListQuery($wpdb);
    $filters = $payload['filters'] ?? ['key'=>'', 'month'=>'', 'status'=>'all', 'cod'=>'', 'courier'=>'', 'print_status'=>''];
    $page = $query->getPage($filters, (int) ($payload['page'] ?? 1), (int) ($payload['per_page'] ?? 25));
    if ( 'visibility' === ( $payload['mode'] ?? '' ) ) {
        $query->getStatusCounts();
        $query->getCouriers();
        $query->getOldestCreatedAt();
    }
    echo json_encode(['page' => $page, 'queries' => $wpdb->queries, 'prepared' => $wpdb->prepared, 'last_error' => $wpdb->last_error], JSON_THROW_ON_ERROR);
}
