<?php
/** Isolated runtime doubles for the real classic template includes. */
namespace KiriminAjaOfficial\Services {
	class ShippingDiscountCouponService {
		public function getCurrentShippingDiscountTotal() { return 12; }
		public function isShippingCoupon( $coupon ) { return 'shipping' === $coupon; }
	}
}
namespace {
	define( 'ABSPATH', __DIR__ );
	$mode = $argv[1];
	$template = $argv[2];
	$GLOBALS['calls'] = array();
	class WC_Product {
		public function __construct( public bool $visible = true, public bool $present = true, public string $identity = 'original' ) {}
		public function exists() { return $this->present; }
		public function get_name() { return 'Stored name'; }
		public function is_visible() { return $this->visible; }
		public function get_permalink( $item ) { return '/product'; }
		public function get_sku() { return 'sku'; }
		public function get_image() { return '<img src="product.png">'; }
		public function backorders_require_notification() { return true; }
		public function is_on_backorder( $quantity ) { return true; }
		public function is_sold_individually() { return false; }
		public function get_max_purchase_quantity() { return 10; }
	}
	class LegacyCart {
		public function get_cart() { return $GLOBALS['items']; }
		public function get_product_price( $product ) { return '20'; }
		public function get_product_subtotal( $product, $quantity ) { return '40'; }
		public function needs_shipping() { return false; }
		public function get_coupons() { return array( 'ship' => 'shipping', 'sale' => 'regular' ); }
		public function get_fees() { return array(); }
	}
	class ModernCart extends LegacyCart {
		public function get_item_product_name( $item, $product = null ) {
			$GLOBALS['calls']['names'][] = array( $item, $product );
			return 'Selected blue';
		}
	}
	function WC() { return $GLOBALS['wc']; }
	function apply_filters( $hook, $value, ...$args ) {
		$GLOBALS['calls']['filters'][] = array( $hook, $value, $args );
		if ( 'woocommerce_cart_item_product' === $hook && 'filtered-invalid' === $args[1] ) { return new \stdClass(); }
		if ( 'woocommerce_cart_item_product' === $hook && 'linked' === $args[1] ) { return $GLOBALS['replacement']; }
		return 'woocommerce_cart_item_name' === $hook ? 'Filtered ' . $value : $value;
	}
	function do_action( $hook, ...$args ) {
		$GLOBALS['calls']['actions'][] = array( $hook, $args );
		if ( 'woocommerce_checkout_after_cart_item_meta' === $hook ) { echo '<span>After metadata</span>'; }
	}
	function record_metadata( $args ) { $GLOBALS['calls']['metadata'][] = $args; return '<dl>Metadata</dl>'; }
	if ( 'legacy' === $mode ) {
		// The old userland signature accepts the third argument on supported PHP.
		function wc_get_formatted_cart_item_data( $item, $flat = false ) { return record_metadata( func_get_args() ); }
	} else {
		function wc_get_formatted_cart_item_data( $item, $flat = false, $product_name = null ) { return record_metadata( func_get_args() ); }
	}
	function esc_url( $value ) { return htmlspecialchars( $value, ENT_QUOTES ); }
	function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES ); }
	function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES ); }
	function esc_html__( $value, $domain ) { return esc_html( $value ); }
	function __( $value, $domain ) { return $value; }
	function esc_html_e( $value, $domain ) { echo esc_html( $value ); }
	function esc_attr_e( $value, $domain ) { echo esc_attr( $value ); }
	function wp_kses_post( $value ) { return $value; }
	function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
	function wc_get_cart_url() { return '/cart'; }
	function wc_get_cart_remove_url( $key ) { return '/remove/' . $key; }
	function woocommerce_quantity_input( $args, $product, $echo ) { $GLOBALS['calls']['quantities'][] = $args; return '<input name="quantity">'; }
	function wc_coupons_enabled() { return false; }
	function wc_wp_theme_get_element_class_name( $element ) { return ''; }
	function wp_nonce_field( $action, $name ) {}
	function wc_cart_totals_subtotal_html() { echo '40'; }
	function wc_cart_totals_order_total_html() { echo '28'; }
	function wc_tax_enabled() { return false; }
	function wc_price( $value ) { return '$' . $value; }
	function sanitize_title( $value ) { return $value; }
	function wc_cart_totals_coupon_label( $coupon ) { echo $coupon; }
	function wc_cart_totals_coupon_html( $coupon ) { echo 'Regular discount'; }
	$GLOBALS['replacement'] = new WC_Product( true, true, 'filtered replacement' );
	$GLOBALS['items'] = array();
	foreach ( array( 'false' => false, 'null' => null, 'object' => new \stdClass(), 'filtered-invalid' => new WC_Product(), 'missing' => new WC_Product( true, false ), 'zero' => new WC_Product(), 'linked' => new WC_Product(), 'plain' => new WC_Product( false ) ) as $key => $product ) {
		$GLOBALS['items'][ $key ] = array( 'data' => $product, 'product_id' => 91, 'quantity' => 'zero' === $key ? 0 : 2, 'variation' => array( 'color' => 'blue' ) );
	}
	$GLOBALS['wc'] = (object) array( 'cart' => 'legacy' === $mode ? new LegacyCart() : new ModernCart() );
	ob_start();
	include dirname( __DIR__, 2 ) . '/templates/woocommerce/' . $template . '.php';
	$html = ob_get_clean();
	echo json_encode( array( 'html' => $html, 'calls' => $GLOBALS['calls'], 'items' => $GLOBALS['items'], 'replacement' => $GLOBALS['replacement'] ), JSON_THROW_ON_ERROR );
}
