<?php
/** Central money settings, legacy buyer compatibility, and server bootstrap contract. */
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class MoneyFormatterTest extends TestCase {
	private function probe( array $cases ): array {
		$output = array();
		$status = 0;
		exec( kiriof_test_fixture_php_shell( array( PLUGIN_DIR . '/tests/fixtures/money-format-runtime.php', json_encode( $cases, JSON_THROW_ON_ERROR ) ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_positions_separators_precision_and_fixed_rupiah(): void {
		$cases = array();
		foreach ( array( 'left', 'right', 'left_space', 'right_space' ) as $position ) {
			$cases[] = array( 'value' => -1234.5, 'options' => array( 'woocommerce_currency_pos' => $position, 'woocommerce_price_num_decimals' => 2, 'woocommerce_currency' => 'USD' ) );
		}
		$this->assertSame( array( '-Rp1.234,50', '-1.234,50Rp', '-Rp 1.234,50', '-1.234,50 Rp' ), array_column( $this->probe( $cases ), 'formatted' ) );
		$results = $this->probe( array(
			array( 'value' => 4000000000 ),
			array( 'value' => '4000000000.125', 'options' => array( 'woocommerce_price_num_decimals' => 2, 'woocommerce_price_thousand_sep' => ' ', 'woocommerce_price_decimal_sep' => ':' ) ),
			array( 'value' => 1234.5, 'options' => array( 'woocommerce_price_num_decimals' => 2, 'woocommerce_price_thousand_sep' => '', 'woocommerce_price_decimal_sep' => '' ) ),
		) );
		$this->assertSame( array( 'Rp4.000.000.000', 'Rp4 000 000 000:13', 'Rp123450' ), array_column( $results, 'formatted' ) );
	}

	public function test_half_up_rounding_and_negative_zero(): void {
		$cases = array();
		foreach ( array( 1.005, 2.675, -1.005, -2.675, -0.001, -0.0 ) as $value ) {
			$cases[] = array( 'value' => $value, 'options' => array( 'woocommerce_price_num_decimals' => 2 ) );
		}
		$this->assertSame( array( 'Rp1,01', 'Rp2,68', '-Rp1,01', '-Rp2,68', 'Rp0,00', 'Rp0,00' ), array_column( $this->probe( $cases ), 'formatted' ) );
	}

	public function test_invalid_values_are_not_silently_coerced_to_zero(): void {
		$cases = array();
		foreach ( array( null, '', ' ', 'invalid', '0x10', '1,000', '1e999', true, false, array() ) as $value ) {
			$cases[] = array( 'value' => $value );
		}
		foreach ( array( 'nan', 'infinity', 'negative_infinity' ) as $special ) {
			$cases[] = array( 'special' => $special );
		}
		foreach ( $this->probe( $cases ) as $result ) {
			$this->assertSame( '—', $result['formatted'] );
			$this->assertSame( '—', $result['number'] );
			$this->assertSame( '—', $result['helper'] );
		}
	}

	public function test_validated_settings_are_plain_text_and_are_not_cached(): void {
		$results = $this->probe( array(
			array( 'value' => ' 1234.50 ', 'options' => array( 'woocommerce_currency_pos' => 'invalid', 'woocommerce_price_num_decimals' => '2', 'woocommerce_price_thousand_sep' => '<b>&nbsp;</b>', 'woocommerce_price_decimal_sep' => '&lt;i&gt;:&lt;/i&gt;' ) ),
			array( 'value' => 1234 ),
			array( 'value' => 1, 'options' => array( 'woocommerce_price_num_decimals' => 99, 'woocommerce_price_thousand_sep' => null, 'woocommerce_price_decimal_sep' => array() ) ),
		) );
		$this->assertSame( array( 'position' => 'left', 'thousandSeparator' => "\u{00a0}", 'decimalSeparator' => ':', 'decimals' => 2 ), $results[0]['settings'] );
		$this->assertSame( 'Rp1.234', $results[1]['formatted'] );
		$this->assertSame( array( 'position' => 'left', 'thousandSeparator' => '.', 'decimalSeparator' => ',', 'decimals' => 20 ), $results[2]['settings'] );
		foreach ( array( -1, 1.5, 'bad', null, 'INF' ) as $precision ) {
			$result = $this->probe( array( array( 'value' => 1, 'options' => array( 'woocommerce_price_num_decimals' => $precision ) ) ) )[0];
			$this->assertSame( 0, $result['settings']['decimals'] );
		}
	}

	public function test_global_helper_preserves_legacy_number_only_buyer_labels(): void {
		$result = $this->probe( array( array( 'value' => 1234.5, 'options' => array( 'woocommerce_currency_pos' => 'right_space', 'woocommerce_price_num_decimals' => 2, 'woocommerce_price_thousand_sep' => ',', 'woocommerce_price_decimal_sep' => '.' ) ) ) )[0];
		$this->assertSame( '1,234.50 Rp', $result['helper'] );
		$this->assertSame( '1,234.50', $result['number'] );
		$this->assertSame( '1.235', $result['legacy'] );
	}

	public function test_inline_config_is_display_only_hex_encoded_before_each_entry_and_deduplicated(): void {
		$result = $this->probe( array( array( 'value' => 1234, 'enqueue' => true, 'options' => array( 'woocommerce_price_thousand_sep' => "&'\"", 'woocommerce_price_decimal_sep' => ':' ) ) ) )[0];
		$this->assertSame( JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT, $result['flags'] );
		$this->assertCount( 3, $result['inline'] );
		$this->assertSame( array( 'kiriof-admin-workspace', 'kiriof-script', 'kiriof-onboarding-progress' ), array_column( $result['inline'], 'handle' ) );
		foreach ( $result['inline'] as $inline ) {
			$this->assertSame( 'before', $inline['position'] );
			$this->assertStringStartsWith( 'window.kiriofMoneyFormat = ', $inline['script'] );
			$json = substr( $inline['script'], strlen( 'window.kiriofMoneyFormat = ' ), -1 );
			$this->assertSame( $result['settings'], json_decode( $json, true, 512, JSON_THROW_ON_ERROR ) );
			$this->assertStringContainsString( '\\u0026', $json );
			$this->assertSame( array( 'position', 'thousandSeparator', 'decimalSeparator', 'decimals' ), array_keys( $result['settings'] ) );
		}
	}
}
