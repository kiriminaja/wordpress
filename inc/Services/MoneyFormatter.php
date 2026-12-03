<?php

namespace KiriminAjaOfficial\Services;

/** Formats KiriminAja's IDR amounts using WooCommerce display settings. */
class MoneyFormatter {

	/**
	 * Return validated money display settings without caching store options.
	 *
	 * @return array{position: string, thousandSeparator: string, decimalSeparator: string, decimals: int}
	 */
	public static function settings(): array {
		$position = get_option( 'woocommerce_currency_pos', 'left' );
		if ( ! in_array( $position, array( 'left', 'right', 'left_space', 'right_space' ), true ) ) {
			$position = 'left';
		}

		$decimals = get_option( 'woocommerce_price_num_decimals', 0 );
		if ( ! is_numeric( $decimals ) || ! is_finite( (float) $decimals ) || floor( (float) $decimals ) !== (float) $decimals ) {
			$decimals = 0;
		}
		$decimals = (int) max( 0, min( 20, (float) $decimals ) );

		return array(
			'position'          => $position,
			'thousandSeparator' => self::separator( 'woocommerce_price_thousand_sep', '.' ),
			'decimalSeparator'  => self::separator( 'woocommerce_price_decimal_sep', ',' ),
			'decimals'          => $decimals,
		);
	}

	/**
	 * Format a finite numeric amount as plain text, always using IDR's symbol.
	 *
	 * @param mixed $amount Amount to format.
	 * @param bool  $with_currency Whether to include the fixed Rp symbol.
	 * @return string
	 */
	public static function format( $amount, bool $with_currency = true ): string {
		if ( ! is_numeric( $amount ) || ! is_finite( (float) $amount ) ) {
			return '—';
		}

		$settings = self::settings();
		$amount   = (float) $amount;
		$negative = $amount < 0 && round( abs( $amount ), $settings['decimals'], PHP_ROUND_HALF_UP ) > 0;
		$display  = number_format( abs( $amount ), $settings['decimals'], $settings['decimalSeparator'], $settings['thousandSeparator'] );

		if ( $with_currency ) {
			switch ( $settings['position'] ) {
				case 'right':
					$display .= 'Rp';
					break;
				case 'right_space':
					$display .= ' Rp';
					break;
				case 'left_space':
					$display = 'Rp ' . $display;
					break;
				default:
					$display = 'Rp' . $display;
			}
		}

		return ( $negative ? '-' : '' ) . $display;
	}

	/**
	 * Read a separator as plain text while preserving intentional whitespace.
	 *
	 * @param string $option Option name.
	 * @param string $default Default separator.
	 * @return string
	 */
	private static function separator( string $option, string $default ): string {
		$value = get_option( $option, $default );
		if ( ! is_string( $value ) ) {
			return $default;
		}

		return wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}
