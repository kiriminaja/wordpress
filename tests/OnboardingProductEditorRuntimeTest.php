<?php

use PHPUnit\Framework\TestCase;

final class OnboardingProductEditorRuntimeTest extends TestCase {
	private function run_fixture( string $scenario ): array {
		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/onboarding-product-editor-runtime.php' ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_parent_list_includes_variable_parents_and_units_with_bounded_queries(): void {
		$result = $this->run_fixture( 'list' );
		$this->assertTrue( $result['reply']['success'] );
		$data = $result['reply']['data']['data'];
		$this->assertSame( array( 1, 3 ), array_column( $data['rows'], 'id' ) );
		$this->assertTrue( $data['rows'][0]['hasVariations'] );
		$this->assertSame( array( 'weight' => 'g', 'dimension' => 'mm' ), $data['units'] );
		$this->assertSame( array( 'decimal' => '.', 'thousand' => ',' ), $data['format'] );
		$this->assertSame( 10, $result['queries'][0]['limit'] );
		$this->assertSame( 0, $result['queries'][0]['parent'] );
		$this->assertSame( array(), $result['saved'] );
	}

	public function test_variations_keep_raw_blanks_and_separate_parent_inheritance(): void {
		$result = $this->run_fixture( 'variations' );
		$row = $result['reply']['data']['data']['rows'][0];
		$this->assertSame( 2, $row['id'] );
		$this->assertSame( 1, $row['parentId'] );
		$this->assertTrue( $row['variation'] );
		$this->assertFalse( $row['hasVariations'] );
		$this->assertSame( array_fill_keys( array( 'weight', 'length', 'width', 'height' ), '' ), $row['values'] );
		$this->assertSame( array_fill_keys( array( 'weight', 'length', 'width', 'height' ), '10' ), $row['inherited'] );
		$this->assertSame( 1, $result['queries'][0]['parent'] );
		$this->assertSame( 'variation', $result['queries'][0]['type'] );
	}

	public function test_paging_and_search_are_forwarded_to_bounded_woo_query(): void {
		$page = $this->run_fixture( 'page-two' );
		$this->assertSame( array(), $page['reply']['data']['data']['rows'] );
		$this->assertSame( 2, $page['reply']['data']['data']['page'] );
		$search = $this->run_fixture( 'search' );
		$this->assertSame( 'shoe', $search['queries'][0]['s'] );
	}

	public function test_valid_batch_persists_only_changed_fields_and_optional_blanks(): void {
		$result = $this->run_fixture( 'save' );
		$this->assertSame( array( 1, 2 ), $result['reply']['data']['data']['saved'] );
		$this->assertSame( array( 1, 2 ), $result['saved'] );
		$this->assertSame( '12.5', $result['products'][1]['weight'] );
		$this->assertSame( '10', $result['products'][1]['height'] );
		$this->assertSame( '', $result['products'][2]['weight'] );
		$this->assertSame( '', $result['products'][2]['length'] );
		$this->assertSame( '2.25', $result['products'][2]['width'] );
	}

	public function test_authentication_and_entire_batch_validation_precede_all_mutations(): void {
		$scenarios = array( 'forbidden', 'nonce', 'denied', 'parent-denied', 'malformed', 'object', 'unknown-field', 'duplicate', 'too-many', '4', '5', '6', '8', '9', '10', '999', 'value:-1', 'value:0', 'value:[]', 'value:null', 'value:true', 'value:"NaN"', 'value:"1e3"', 'value:"12kg"', 'value:"<b>2</b>"', 'value:"1.2.3"' );
		foreach ( $scenarios as $scenario ) {
			$result = $this->run_fixture( $scenario );
			$this->assertFalse( $result['reply']['success'], $scenario );
			$this->assertSame( array(), $result['saved'], $scenario );
			$this->assertSame( array(), $result['setters'], $scenario );
			$this->assertSame( '10', $result['products'][1]['weight'], $scenario );
		}
	}
}
