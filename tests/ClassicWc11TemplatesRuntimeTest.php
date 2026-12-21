<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClassicWc11TemplatesRuntimeTest extends TestCase {
	public static function templates(): array {
		return array(
			'11.0 cart' => array( 'legacy', 'cart/cart' ),
			'11.2+ cart' => array( 'modern', 'cart/cart' ),
			'11.0 checkout' => array( 'legacy', 'checkout/review-order' ),
			'11.2+ checkout' => array( 'modern', 'checkout/review-order' ),
		);
	}

	#[DataProvider( 'templates' )]
	public function test_real_templates_skip_invalid_products_and_keep_display_contracts( string $mode, string $template ): void {
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/classic-wc11-templates-runtime.php', $mode, $template ) ) . ' 2>&1', $output, $status );
		$text = implode( "\n", $output );
		$this->assertSame( 0, $status, $text );
		$result = json_decode( $text, true, 512, JSON_THROW_ON_ERROR );
		$html = $result['html'];
		$calls = $result['calls'];
		$name = 'modern' === $mode ? 'Selected blue' : 'Stored name';
		$this->assertCount( 2, $calls['metadata'], 'Only the two valid, positive-quantity products render.' );
		foreach ( $calls['metadata'] as $index => $args ) {
			$key = 0 === $index ? 'linked' : 'plain';
			$this->assertSame( array( $result['items'][ $key ], false, $name ), $args );
		}
		$this->assertStringContainsString( 'Filtered ' . $name, $html );
		if ( 'modern' === $mode ) {
			$this->assertSame( array(
				array( $result['items']['linked'], $result['replacement'] ),
				array( $result['items']['plain'], $result['items']['plain']['data'] ),
			), $calls['names'], 'Use the filtered product as the name source.' );
		} else {
			$this->assertArrayNotHasKey( 'names', $calls );
		}
		$name_filters = array_values( array_filter( $calls['filters'], static fn( $call ) => 'woocommerce_cart_item_name' === $call[0] ) );
		$this->assertCount( 'cart/cart' === $template ? 3 : 2, $name_filters );
		if ( 'cart/cart' === $template ) {
			$this->assertStringContainsString( '<a href="/product">' . $name . '</a>', $html );
			$this->assertStringContainsString( 'aria-label="Remove Filtered ' . $name . ' from cart"', $html );
			$this->assertSame( array( 'Filtered ' . $name, 'Filtered ' . $name ), array_column( $calls['quantities'], 'product_name' ) );
			$backorders = array_values( array_filter( $calls['filters'], static fn( $call ) => 'woocommerce_cart_item_backorder_notification' === $call[0] ) );
			$this->assertCount( 2, $backorders );
			foreach ( $backorders as $index => $call ) {
				$key = 0 === $index ? 'linked' : 'plain';
				$this->assertSame( array( 91, $result['items'][ $key ], $key ), $call[2] );
			}
			$this->assertStringContainsString( 'kj-cart-main', $html );
			$this->assertStringContainsString( 'kj-cart-sidebar', $html );
		} else {
			$hooks = array_values( array_filter( $calls['actions'], static fn( $call ) => 'woocommerce_checkout_after_cart_item_meta' === $call[0] ) );
			$this->assertSame( array(
				array( 'woocommerce_checkout_after_cart_item_meta', array( $result['items']['linked'], 'linked' ) ),
				array( 'woocommerce_checkout_after_cart_item_meta', array( $result['items']['plain'], 'plain' ) ),
			), $hooks );
			$this->assertSame( 2, preg_match_all( '~<dl>Metadata</dl>\s*<span>After metadata</span>\s*</td>~', $html ) );
			$this->assertStringContainsString( 'kiriof-classic-order-review', $html );
			$this->assertStringContainsString( 'kiriof-shipping-discount-total', $html );
			$this->assertStringContainsString( '-$12', $html );
			$this->assertStringContainsString( 'Applied to shipping', $html );
			$this->assertStringContainsString( 'Regular discount', $html );
		}
	}
}
