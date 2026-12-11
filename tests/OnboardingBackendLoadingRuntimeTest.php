<?php

use PHPUnit\Framework\TestCase;

final class OnboardingBackendLoadingRuntimeTest extends TestCase {
	private function comparable_bootstrap( array $bootstrap ): array {
		foreach ( array( 'checkShipping', 'shippingChecked', 'stepProgress', 'welcomeTitle', 'welcomeDescription', 'setupLabel', 'dialogTitle', 'close', 'completeTitle', 'completeDescription', 'dashboard', 'optionalTitle', 'optionalDescription', 'optionalLabel' ) as $key ) {
			unset( $bootstrap['i18n'][ $key ] );
		}
		unset(
			$bootstrap['address']['i18n']['loading'],
			$bootstrap['address']['i18n']['actionError'],
			$bootstrap['address']['i18n']['retry'],
			$bootstrap['couriers']['i18n']['actionError']
		);

		unset( $bootstrap['products'] );
		$bootstrap['steps'] = array_values( array_filter( $bootstrap['steps'], static function ( $step ) { return 'products' !== $step['key']; } ) );
		foreach ( $bootstrap['steps'] as &$step ) {
			unset( $step['required'] );
			if ( 'shipping' === $step['key'] ) {
				// The modal now combines product and shipping readiness.
				$step['done'] = false;
			}
		}
		unset( $step );
		return $bootstrap;
	}

	private function run_fixture( string $version, string $scenario = 'complete', string $operation = 'page', bool $completed = false ): array {
		$output = array();
		$status = 0;
		exec(
			escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/onboarding-backend-runtime.php' ) . ' ' . escapeshellarg( $version ) . ' ' . escapeshellarg( $scenario ) . ' ' . escapeshellarg( $operation ) . ' ' . escapeshellarg( $completed ? 'completed' : '' ) . ' 2>&1',
			$output,
			$status
		);
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_production_onboarding_page_adds_products_without_tracking_reads(): void {
		$baseline = $this->run_fixture( 'baseline', 'missing-address' );
		$current  = $this->run_fixture( 'current', 'missing-address' );

		$this->assertSame( $this->comparable_bootstrap( $baseline['bootstrap'] ), $this->comparable_bootstrap( $current['bootstrap'] ) );
		$this->assertSame( 2, $baseline['product_queries'] );
		$this->assertSame( 8, $baseline['sql_queries'] );
		$this->assertSame( 8, $current['sql_queries'] );
		$this->assertGreaterThan( 0, $baseline['tracking_reads'] );
		$this->assertSame( 2, $current['product_queries'] );
		$this->assertSame( 0, $current['tracking_reads'] );
		$this->assertSame( $baseline['profile_reads'], $current['profile_reads'] );
	}

	public function test_required_state_is_complete_without_loading_optional_steps(): void {
		$result = $this->run_fixture( 'current', 'complete', 'required' );

		$this->assertSame( array( 'account', 'address', 'couriers', 'shipping' ), array_keys( $result['steps'] ) );
		$this->assertSame( $result['steps'], $result['repeated'] );
		$this->assertTrue( $result['complete'] );
		$this->assertSame( 'complete', $result['first'] );
		$this->assertSame( 0, $result['product_queries'] );
		$this->assertSame( 0, $result['tracking_reads'] );
	}

	public function test_optional_notices_keep_the_full_steps_contract_and_are_lazy(): void {
		$result = $this->run_fixture( 'current', 'complete', 'steps' );

		$this->assertSame( array( 'account', 'address', 'couriers', 'shipping', 'products', 'tracking' ), array_keys( $result['steps'] ) );
		$this->assertSame( $result['steps'], $result['repeated'] );
		$this->assertSame( 2, $result['product_queries'] );
		$this->assertSame( 1, $result['tracking_reads'] );
	}

	public function test_each_required_stage_and_profile_outcome_matches_the_baseline_payload(): void {
		$cases = array(
			'complete' => 'complete', 'missing-setup' => 'account', 'missing-api' => 'account',
			'missing-address' => 'address', 'empty-address' => 'address', 'no-couriers' => 'couriers',
			'deny-policy' => 'couriers', 'no-method' => 'shipping', 'disabled-locations' => 'shipping',
			'no-countries' => 'shipping', 'profile-error' => 'complete', 'empty-profile' => 'complete',
			'exception' => 'complete',
		);
		foreach ( $cases as $scenario => $first ) {
			$baseline = $this->run_fixture( 'baseline', $scenario );
			$current  = $this->run_fixture( 'current', $scenario );
			if ( 'complete' === $first ) {
				$this->assertSame( 'shipping', $current['bootstrap']['initialStep'], $scenario );
				$this->assertFalse( $current['bootstrap']['products']['ready'], $scenario );
				continue;
			}
			$this->assertSame( $this->comparable_bootstrap( $baseline['bootstrap'] ), $this->comparable_bootstrap( $current['bootstrap'] ), $scenario );
			$this->assertSame( $first, $current['bootstrap']['initialStep'], $scenario );
			$this->assertSame( 2, $current['product_queries'], $scenario );
			$this->assertSame( 0, $current['tracking_reads'], $scenario );
			$this->assertSame( in_array( $scenario, array( 'missing-api', 'missing-setup' ), true ) ? 0 : 1, $current['profile_reads'], $scenario );
			$this->assertStringNotContainsString( 'private-api', json_encode( $current['bootstrap'] ) );
			$this->assertStringNotContainsString( 'private-setup', json_encode( $current['bootstrap'] ) );
		}
	}

	public function test_optional_notice_payload_and_default_first_incomplete_behavior_match_baseline(): void {
		foreach ( array( 'complete' => 'products', 'products-ready' => 'tracking', 'optional-complete' => 'complete' ) as $scenario => $first ) {
			$baseline = $this->run_fixture( 'baseline', $scenario, 'steps' );
			$current  = $this->run_fixture( 'current', $scenario, 'steps' );
			$this->assertSame( $baseline, $current );
			$this->assertSame( $first, $current['first'] );
		}
	}

	public function test_only_legacy_onboarding_page_redirects_to_workspace(): void {
		foreach ( array( 'complete', 'missing-api', 'forbidden', 'onboarding-page', 'shipping-settings', 'plugins-page' ) as $scenario ) {
			$current = $this->run_fixture( 'current', $scenario, 'redirect' );
			$this->assertSame( 'onboarding-page' === $scenario ? 'https://fixture.test/shop/wp-admin/admin.php?page=kiriminaja-transaction' : null, $current['redirect'] ?? null, $scenario );
			$this->assertSame( array(), $current['deleted'] );
			$this->assertTrue( $current['options']['kiriof_onboarding_activation_redirect'] );
			$this->assertTrue( $current['options']['kiriof_onboarding_update_redirect'] );
			$this->assertSame( 0, $current['sql_queries'] );
			$this->assertSame( 0, $current['profile_reads'] );
		}
	}

	public function test_toolbar_attaches_full_modal_payload_only_for_incomplete_authorized_setup(): void {
		$incomplete = $this->run_fixture( 'current', 'missing-address', 'toolbar' );
		$this->assertSame( 'Workspace', $incomplete['toolbar']['title'] );
		$bootstrap = $incomplete['toolbar']['onboarding'];
		$this->assertSame( 'address', $bootstrap['initialStep'] );
		$this->assertSame( $this->run_fixture( 'current', 'missing-address' )['bootstrap'], $bootstrap );
		foreach ( array( 'welcomeTitle', 'welcomeDescription', 'setupLabel', 'dialogTitle', 'close', 'completeTitle', 'completeDescription', 'dashboard', 'finish' ) as $key ) {
			$this->assertNotEmpty( $bootstrap['i18n'][ $key ], $key );
		}
		$this->assertSame( 'Complete setup (%1$d/%2$d)', $bootstrap['i18n']['setupLabel'] );
		$this->assertSame( 2, $incomplete['product_queries'] );
		$this->assertSame( 0, $incomplete['tracking_reads'] );
		foreach ( array( 'products-ready', 'forbidden' ) as $scenario ) {
			$result = $this->run_fixture( 'current', $scenario, 'toolbar' );
			$this->assertSame( array( 'title' => 'Workspace' ), $result['toolbar'] );
			if ( 'forbidden' === $scenario ) {
				$this->assertSame( 0, $result['sql_queries'] );
			}
		}
	}

	public function test_product_readiness_is_cached_and_modal_has_exact_four_steps(): void {
		$result = $this->run_fixture( 'current', 'complete', 'onboarding' );
		$this->assertSame( array( 'account', 'address', 'couriers', 'shipping', 'products' ), array_keys( $result['steps'] ) );
		$this->assertSame( $result['steps'], $result['repeated'] );
		$this->assertSame( array( 'total' => 3, 'configured' => 1, 'ready' => false ), $result['readiness'] );
		$this->assertSame( 2, $result['product_queries'] );
		$this->assertSame( 0, $result['tracking_reads'] );
		$bootstrap = $this->run_fixture( 'current' )['bootstrap'];
		$this->assertCount( 4, $bootstrap['steps'] );
		$this->assertSame( array( 'account', 'address', 'couriers', 'shipping' ), array_column( $bootstrap['steps'], 'key' ) );
		$this->assertSame( array( true, true, true, false ), array_column( $bootstrap['steps'], 'required' ) );
		$this->assertFalse( $bootstrap['steps'][3]['done'] );
		$this->assertSame( 'shipping', $bootstrap['initialStep'] );
		$this->assertSame( "You're done", $bootstrap['i18n']['completeTitle'] );
		$this->assertSame( 'Additional configuration', $bootstrap['i18n']['optionalTitle'] );
		$this->assertSame( 'Optional', $bootstrap['i18n']['optionalLabel'] );
		$products = $bootstrap['products'];
		$this->assertSame( array( 'title', 'description', 'ready', 'total', 'incomplete', 'settingsUrl', 'editorI18n', 'i18n' ), array_keys( $products ) );
		$this->assertFalse( $products['ready'] );
		$this->assertSame( 3, $products['total'] );
		$this->assertSame( 2, $products['incomplete'] );
		$this->assertSame( 'https://fixture.test/shop/wp-admin/edit.php?post_type=product', $products['settingsUrl'] );
		$this->assertSame( array( 'openSettings', 'checkAgain', 'ready', 'pending', 'empty' ), array_keys( $products['i18n'] ) );
		$this->assertNull( $this->run_fixture( 'current', 'products-ready' )['bootstrap'] );
	}

	public function test_optional_completion_hides_modal_but_never_bypasses_core_readiness(): void {
		foreach ( array( 'complete', 'no-method', 'disabled-locations', 'no-countries' ) as $scenario ) {
			$this->assertSame( 'shipping', $this->run_fixture( 'current', $scenario )['bootstrap']['initialStep'] );
			$this->assertNull( $this->run_fixture( 'current', $scenario, 'page', true )['bootstrap'] );
		}
		foreach ( array( 'missing-api' => 'account', 'missing-address' => 'address', 'no-couriers' => 'couriers' ) as $scenario => $first ) {
			$bootstrap = $this->run_fixture( 'current', $scenario, 'page', true )['bootstrap'];
			$this->assertSame( $first, $bootstrap['initialStep'] );
			$this->assertTrue( $bootstrap['steps'][3]['done'] );
		}
		$required = $this->run_fixture( 'current', 'no-method', 'required', true );
		$this->assertFalse( $required['complete'] );
		$this->assertTrue( $required['steps']['shipping']['required'] );
		$completed = $this->run_fixture( 'current', 'product-error', 'page', true );
		$this->assertNull( $completed['bootstrap'] );
		$this->assertSame( 0, $completed['product_queries'] );
	}

	public function test_finish_onboarding_requires_authorization_nonce_and_actual_core_readiness(): void {
		foreach ( array( 'forbidden', 'invalid-nonce', 'array-nonce', 'missing-nonce', 'missing-setup', 'missing-api', 'missing-address', 'empty-address', 'no-couriers', 'deny-policy' ) as $scenario ) {
			$result = $this->run_fixture( 'current', $scenario, 'finish' );
			$this->assertFalse( $result['response']['success'], $scenario );
			$this->assertArrayNotHasKey( 'kiriof_onboarding_optional_completed', $result['options'], $scenario );
			$this->assertSame( 0, $result['product_queries'], $scenario );
			if ( in_array( $scenario, array( 'forbidden', 'invalid-nonce', 'array-nonce', 'missing-nonce' ), true ) ) {
				$this->assertSame( 403, $result['response']['data']['status'] );
				$this->assertSame( 0, $result['sql_queries'] );
			} else {
				$this->assertSame( 400, $result['response']['data']['status'] );
			}
		}
		foreach ( array( 'complete', 'no-method', 'disabled-locations', 'no-countries', 'product-error' ) as $scenario ) {
			$result = $this->run_fixture( 'current', $scenario, 'finish' );
			$this->assertSame( array( 'success' => true, 'data' => array( 'status' => 200, 'data' => array( 'completed' => true ) ) ), $result['response'], $scenario );
			$this->assertTrue( $result['options']['kiriof_onboarding_optional_completed'] );
			$this->assertSame( 0, $result['product_queries'] );
			$this->assertSame( 0, $result['profile_reads'] );
			$this->assertSame( 0, $result['tracking_reads'] );
		}
		$this->assertTrue( $this->run_fixture( 'current', 'complete', 'finish', true )['response']['success'] );
	}

	public function test_product_readiness_ajax_is_authorized_and_safely_enveloped(): void {
		foreach ( array( 'complete', 'products-ready', 'empty-products', 'forbidden', 'invalid-nonce', 'array-nonce', 'product-error' ) as $scenario ) {
			$result = $this->run_fixture( 'current', $scenario, 'ajax' );
			$response = $result['response'];
			if ( in_array( $scenario, array( 'forbidden', 'invalid-nonce', 'array-nonce' ), true ) ) {
				$this->assertFalse( $response['success'] );
				$this->assertSame( 403, $response['data']['status'] );
				$this->assertSame( 0, $result['product_queries'] );
			} elseif ( 'product-error' === $scenario ) {
				$this->assertFalse( $response['success'] );
				$this->assertSame( 'Could not check product readiness.', $response['data']['message'] );
			} else {
				$this->assertTrue( $response['success'] );
				$this->assertSame( 200, $response['data']['status'] );
				$this->assertSame( array( 'ready' => 'complete' !== $scenario, 'total' => 'empty-products' === $scenario ? 0 : 3, 'incomplete' => 'complete' === $scenario ? 2 : 0 ), $response['data']['data'] );
			}
			$this->assertSame( 0, $result['tracking_reads'] );
			$this->assertSame( 0, $result['profile_reads'] );
		}
	}

	public function test_legacy_callback_redirects_without_rendering_or_loading_state(): void {
		$result = $this->run_fixture( 'current', 'missing-api', 'legacy' );
		$this->assertSame( 'https://fixture.test/shop/wp-admin/admin.php?page=kiriminaja-transaction', $result['error'] );
		$this->assertSame( 0, $result['sql_queries'] );
		$this->assertSame( 0, $result['profile_reads'] );
		$this->assertArrayNotHasKey( 'bootstrap', $result );
	}

	public function test_workspace_modal_replaces_fullscreen_onboarding_hooks(): void {
		$source = file_get_contents( PLUGIN_DIR . '/inc/Pages/Onboarding.php' );
		$this->assertStringContainsString( "array( \$this, 'redirect_legacy_page' )", $source );
		$this->assertStringNotContainsString( 'redirect_incomplete_setup', $source );
		$this->assertStringNotContainsString( 'suppress_admin_notices', $source );
		$this->assertStringNotContainsString( 'admin_body_class', $source );
		$this->assertStringNotContainsString( 'templates/onboarding/index.php', $source );
	}

	public function test_unauthorized_render_does_not_read_state(): void {
		$result = $this->run_fixture( 'current', 'forbidden', 'legacy' );
		$this->assertArrayNotHasKey( 'bootstrap', $result );
		$this->assertSame( 'You do not have sufficient permissions to access this page.', $result['error'] );
		$this->assertSame( 0, $result['sql_queries'] );
		$this->assertSame( 0, $result['profile_reads'] );
	}
}
