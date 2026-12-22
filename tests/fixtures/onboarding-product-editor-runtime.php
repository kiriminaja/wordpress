<?php
/** Isolated Woo CRUD and AJAX boundary fixture. */
namespace KiriminAjaOfficial\Contracts { interface TrackingPageRepositoryInterface {} }
namespace KiriminAjaOfficial\Repositories { class SettingRepository {} }
namespace {
	define( 'ABSPATH', __DIR__ );
	define( 'KIRIOF_NONCE', 'editor' );
	$scenario = $argv[1] ?? 'list';
	$saved = array();
	$setters = array();
	$queries = array();
	$reply = null;
	function __( $text, $domain = '' ) { return $text; }
	function esc_html__( $text, $domain = '' ) { return htmlspecialchars( $text, ENT_QUOTES ); }
	function sanitize_text_field( $text ) { return strip_tags( $text ); }
	function wp_unslash( $value ) { return is_array( $value ) ? array_map( 'wp_unslash', $value ) : ( is_string( $value ) ? stripslashes( $value ) : $value ); }
	function wp_verify_nonce( $nonce, $action ) { return 'valid' === $nonce && 'editor' === $action; }
	function current_user_can( $cap, $id = 0 ) { global $scenario; return ! ( 'forbidden' === $scenario || ( in_array( $scenario, array( 'denied', 'parent-denied' ), true ) && 'edit_post' === $cap && ( 'denied' === $scenario ? 2 : 1 ) === $id ) ); }
	function wp_send_json_success( $data ) { $GLOBALS['reply'] = array( 'success' => true, 'data' => $data ); }
	function wp_send_json_error( $data ) { $GLOBALS['reply'] = array( 'success' => false, 'data' => $data ); }
	function get_option( $name, $default ) { return 'woocommerce_weight_unit' === $name ? 'g' : 'mm'; }
	function wc_format_decimal( $value ) { return str_replace( ',', '.', $value ); }
	function get_post_type( $id ) { return 2 === $id || 8 === $id ? 'product_variation' : ( 9 === $id ? 'post' : 'product' ); }
	class WC_Product {
		public $id;
		public $type;
		public $parent;
		public $status;
		public $virtual;
		public $values;
		public function __construct( $id, $type = 'simple', $parent = 0, $status = 'publish', $virtual = false ) {
			$this->id = $id; $this->type = $type; $this->parent = $parent; $this->status = $status; $this->virtual = $virtual;
			$this->values = array_fill_keys( array( 'weight', 'length', 'width', 'height' ), 'variation' === $type ? '' : '10' );
		}
		public function get_id() { return $this->id; }
		public function get_name() { return 'Product ' . $this->id; }
		public function get_parent_id() { return $this->parent; }
		public function get_status( $context ) { return $this->status; }
		public function get_virtual( $context ) { return $this->virtual; }
		public function is_type( $type ) { return in_array( $this->type, (array) $type, true ); }
		public function __call( $method, $args ) {
			$field = substr( $method, 4 );
			if ( 'get_' === substr( $method, 0, 4 ) ) {
				if ( 'edit' !== $args[0] ) { throw new \RuntimeException( 'Must use raw edit context' ); }
				return $this->values[ $field ];
			}
			$GLOBALS['setters'][] = array( $this->id, $field );
			$this->values[ $field ] = $args[0];
		}
		public function save() { $GLOBALS['saved'][] = $this->id; }
	}
	$products = array( 1 => new WC_Product( 1, 'variable' ), 2 => new WC_Product( 2, 'variation', 1 ), 3 => new WC_Product( 3 ), 4 => new WC_Product( 4, 'simple', 0, 'draft' ), 5 => new WC_Product( 5, 'simple', 0, 'trash' ), 6 => new WC_Product( 6, 'simple', 0, 'publish', true ), 7 => new WC_Product( 7, 'variable', 0, 'publish', true ), 8 => new WC_Product( 8, 'variation', 7 ), 9 => new WC_Product( 9 ), 10 => new WC_Product( 10, 'external' ) );
	function wc_get_product( $id ) { return $GLOBALS['products'][ $id ] ?? false; }
	function wc_get_products( $args ) {
		$GLOBALS['queries'][] = $args;
		$rows = array_filter( $GLOBALS['products'], static function ( $p ) use ( $args ) { return $p->parent === $args['parent'] && $p->is_type( $args['type'] ) && 'publish' === $p->status && ! $p->virtual && 'product' === ( $p->parent ? 'product' : get_post_type( $p->id ) ); } );
		return (object) array( 'products' => array_values( array_slice( $rows, ( $args['page'] - 1 ) * $args['limit'], $args['limit'] ) ), 'total' => count( $rows ), 'max_num_pages' => (int) ceil( count( $rows ) / $args['limit'] ) );
	}
	require dirname( __DIR__, 2 ) . '/inc/Utils/ServiceResponse.php';
	require dirname( __DIR__, 2 ) . '/inc/Services/OnboardingProductEditorService.php';
	require dirname( __DIR__, 2 ) . '/inc/Controllers/SettingController.php';
	$repo = new class implements \KiriminAjaOfficial\Contracts\TrackingPageRepositoryInterface {};
	$controller = new \KiriminAjaOfficial\Controllers\SettingController( $repo, new \KiriminAjaOfficial\Repositories\SettingRepository() );
	$data = array( 'nonce' => 'valid' );
	if ( 'variations' === $scenario ) { $data['parentId'] = '1'; }
	if ( 'page-two' === $scenario ) { $data['page'] = '2'; }
	if ( 'search' === $scenario ) { $data['search'] = '<b>shoe</b>'; }
	if ( 'nonce' === $scenario ) { $data['nonce'] = array( 'valid' ); }
	$rows = array( array( 'id' => 1, 'values' => array( 'weight' => '12,5' ) ), array( 'id' => 2, 'values' => array( 'length' => '', 'width' => '2.25' ) ) );
	if ( in_array( $scenario, array( '4', '5', '6', '8', '9', '10', '999' ), true ) ) { $rows[1]['id'] = (int) $scenario; }
	if ( str_starts_with( $scenario, 'value:' ) ) { $rows[1]['values']['width'] = json_decode( substr( $scenario, 6 ), true ); }
	if ( 'unknown-field' === $scenario ) { $rows[1]['values']['price'] = '10'; }
	if ( 'duplicate' === $scenario ) { $rows[1]['id'] = 1; }
	if ( 'too-many' === $scenario ) { $rows = array_fill( 0, 51, $rows[0] ); }
	$data['rows'] = addslashes( 'malformed' === $scenario ? '{bad' : ( 'object' === $scenario ? '{}' : json_encode( $rows ) ) );
	$_POST = array( 'data' => $data );
	if ( in_array( $scenario, array( 'list', 'variations', 'page-two', 'search' ), true ) ) { $controller->getOnboardingProducts(); } else { $controller->saveOnboardingProducts(); }
	echo json_encode( array( 'reply' => $reply, 'saved' => $saved, 'setters' => $setters, 'queries' => $queries, 'products' => array_map( static function ( $p ) { return $p->values; }, $products ) ), JSON_THROW_ON_ERROR );
}
