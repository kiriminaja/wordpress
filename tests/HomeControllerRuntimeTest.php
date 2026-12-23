<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HomeControllerRuntimeTest extends TestCase {
	/** @return array<string, mixed> */
	private function request( array $post, bool $authorized = true ): array {
		$scenario = json_encode( array( 'authorized' => $authorized, 'post' => $post ), JSON_THROW_ON_ERROR );
		$output   = array();
		$status   = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/home-controller-runtime.php' ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $output, $status );
		self::assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_capability_and_nonce_are_both_required(): void {
		$denied = array( 'success' => false, 'status' => 403 );
		self::assertSame( $denied, $this->request( array( 'nonce' => 'valid', 'widget' => 'overview' ), false ) );
		self::assertSame( $denied, $this->request( array( 'nonce' => 'stale', 'widget' => 'overview' ) ) );
		self::assertSame( $denied, $this->request( array( 'widget' => 'overview' ) ) );
	}

	public function test_unknown_widgets_are_rejected(): void {
		self::assertFalse( $this->request( array( 'nonce' => 'valid', 'widget' => 'balance' ) )['success'] );
	}

	/** @return array<string, array{string, int, string}> */
	public static function widgets(): array {
		return array(
			'overview follows the chosen date type' => array( 'overview', 1, 'finished_at' ),
			'couriers always filter on shipped'     => array( 'couriers', 1, 'shipped_at' ),
		);
	}

	#[DataProvider( 'widgets' )]
	public function test_widgets_filter_on_their_date_column( string $widget, int $filtered, string $column ): void {
		$response = $this->request( array( 'nonce' => 'valid', 'widget' => $widget, 'date_from' => '2026-03-01', 'date_to' => '2026-03-02', 'date_type' => 'finished_at' ) );
		self::assertTrue( $response['success'] );
		self::assertSame( array( $filtered, $column ), array_slice( $response['queries'][0], 1, 2 ) );
	}
}
