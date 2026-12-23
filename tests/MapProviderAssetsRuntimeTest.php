<?php

use PHPUnit\Framework\TestCase;

final class MapProviderAssetsRuntimeTest extends TestCase {
	public function test_provider_selection_controls_actual_registrations_in_every_map_context(): void {
		$contexts = array(
			'blocks' => array( 'context' => 'blocks' ),
			'classic' => array( 'context' => 'classic' ),
			'account' => array( 'context' => 'account' ),
			'settings' => array( 'context' => 'admin', 'page' => 'kiriminaja-setting' ),
			'transactions' => array( 'context' => 'admin', 'page' => 'kiriminaja-transaction' ),
			'transaction detail' => array( 'context' => 'admin', 'page' => 'kiriminaja-transaction-detail' ),
			'onboarding' => array( 'context' => 'admin', 'page' => 'kiriminaja-onboarding' ),
			'general' => array( 'context' => 'admin', 'screen' => 'woocommerce_page_wc-settings', 'tab' => 'general' ),
		);
		$expected = $actual = array();
		foreach ( array( 'leaflet' => '', 'google' => 'AIza-browser_public123' ) as $provider => $key ) {
			foreach ( $contexts as $name => $context ) {
				$context['key'] = $key;
				$output = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/map-provider-assets-runtime.php' ) . ' ' . escapeshellarg( json_encode( $context, JSON_THROW_ON_ERROR ) ) );
				$result = json_decode( $output, true, 512, JSON_THROW_ON_ERROR );
				$leaflet = $forbiddenDependencies = array();
				foreach ( array( 'scripts', 'styles' ) as $type ) {
					foreach ( $result[$type] as $handle => $asset ) {
						if ( is_string( $asset['src'] ) && str_contains( $asset['src'], '/leaflet/' ) ) { $leaflet[] = $asset['src']; }
						if ( '' !== $key ) {
							$forbidden = array_values( array_intersect( $asset['deps'], array( 'kiriof-leaflet', 'kiriof-leaflet-script' ) ) );
							if ( $forbidden ) { $forbiddenDependencies[$type . '/' . $handle] = $forbidden; }
						}
					}
				}
				$case = $provider . '/' . $name;
				$expected[$case] = array( 'leaflet assets' => '' === $key ? 2 : 0, 'forbidden dependencies' => array() );
				$actual[$case] = array( 'leaflet assets' => count( $leaflet ), 'forbidden dependencies' => $forbiddenDependencies );
				foreach ( array( 'map', 'detailMap' ) as $config ) {
					$expected[$case][$config] = array( 'provider' => $provider, 'apiKey' => $key );
					$actual[$case][$config] = array( 'provider' => $result[$config]['provider'], 'apiKey' => $result[$config]['apiKey'] );
				}
				if ( 'blocks' === $context['context'] ) {
					$expected[$case]['blocks dependencies'] = array( 'kiriof-buyer-state', 'wp-element', 'wp-data', 'wp-plugins', 'wc-blocks-checkout', 'wc-settings', 'kiriof-map-provider' );
					$actual[$case]['blocks dependencies'] = $result['scripts']['kiriof-buyer-blocks']['deps'];
				}
			}
		}
		self::assertSame( $expected, $actual );
	}

	public function test_workspace_pages_defer_leaflet_and_legacy_screens_keep_it_ready(): void {
		$cases = array(
			'transactions'     => array( array( 'page' => 'kiriminaja-transaction' ), false ),
			'detail'           => array( array( 'page' => 'kiriminaja-transaction-detail' ), false ),
			'warehouse'        => array( array( 'page' => 'kiriminaja-setting', 'section' => 'warehouse' ), false ),
			'legacy settings'  => array( array( 'page' => 'kiriminaja-setting', 'section' => 'other' ), true ),
			'general settings' => array( array( 'screen' => 'woocommerce_page_wc-settings', 'tab' => 'general' ), true ),
		);
		foreach ( $cases as $name => list( $input, $eager ) ) {
			$context = json_encode( $input + array( 'context' => 'admin', 'key' => '' ), JSON_THROW_ON_ERROR );
			$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/map-provider-assets-runtime.php' ) . ' ' . escapeshellarg( $context ) );
			$result  = json_decode( (string) $output, true, 512, JSON_THROW_ON_ERROR );
			self::assertSame( $eager, in_array( 'kiriof-leaflet-script', $result['enqueued_scripts'], true ), $name );
			self::assertSame( $eager, in_array( 'kiriof-leaflet-script', $result['scripts']['kiriof-script']['deps'], true ), $name );
			self::assertSame( ! $eager, str_contains( implode( '', $result['inline'] ), 'window.kiriofLeafletUrl = "https:\/\/shop.example\/plugin\/assets\/lib\/leaflet\/leaflet.js' ), $name );
		}
	}

	public function test_onboarding_loads_leaflet_only_when_its_map_opens(): void {
		foreach ( array( '' => true, 'AIza-browser_public123' => false ) as $key => $leaflet ) {
			$context = json_encode( array( 'context' => 'admin', 'page' => 'kiriminaja-onboarding', 'key' => $key ), JSON_THROW_ON_ERROR );
			$output  = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/map-provider-assets-runtime.php' ) . ' ' . escapeshellarg( $context ) );
			$result  = json_decode( (string) $output, true, 512, JSON_THROW_ON_ERROR );
			$loaded  = $result['enqueued_scripts'];
			for ( $i = 0; $i < count( $loaded ); $i++ ) {
				array_push( $loaded, ...array_diff( $result['scripts'][ $loaded[ $i ] ]['deps'] ?? array(), $loaded ) );
			}
			self::assertContains( 'kiriof-onboarding-progress', $loaded );
			self::assertNotContains( 'kiriof-leaflet', $loaded );
			self::assertSame( $leaflet, in_array( 'kiriof-leaflet', $result['enqueued_styles'], true ) );
			self::assertSame( $leaflet, str_contains( implode( '', $result['inline'] ), 'window.kiriofLeafletUrl = "https:\/\/shop.example\/plugin\/assets\/lib\/leaflet\/leaflet.js' ) );
		}
	}
}
