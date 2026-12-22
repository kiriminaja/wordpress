<?php

use KiriminAjaOfficial\Controllers\TransactionProcessController;
use KiriminAjaOfficial\Repositories\TransactionRepository;
use KiriminAjaOfficial\Services\OrderCancellationGuard;
use PHPUnit\Framework\TestCase;

final class OrderCancellationGuardTest extends TestCase {
	public function test_guard_is_nested_and_released_after_failure(): void {
		$this->assertFalse( OrderCancellationGuard::isActive( 1 ) );
		$result = OrderCancellationGuard::run(
			1,
			function (): string {
				OrderCancellationGuard::run( 1, static fn() => null );
				$this->assertTrue( OrderCancellationGuard::isActive( 1 ) );
				return 'done';
			}
		);
		$this->assertSame( 'done', $result );

		try {
			OrderCancellationGuard::run( 1, static fn() => throw new RuntimeException( 'WooCommerce failed' ) );
			$this->fail( 'The status change failure must propagate.' );
		} catch ( RuntimeException $error ) {
			$this->assertSame( 'WooCommerce failed', $error->getMessage() );
		}
		$this->assertFalse( OrderCancellationGuard::isActive( 1 ) );
	}

	public function test_listener_skips_only_the_order_being_synced(): void {
		$looked_up  = array();
		$repository = $this->createStub( TransactionRepository::class );
		$repository->method( 'getTransactionByWCOrderId' )->willReturnCallback(
			static function ( $order_id ) use ( &$looked_up ) {
				$looked_up[] = $order_id;
				return null;
			}
		);
		$controller = ( new ReflectionClass( TransactionProcessController::class ) )->newInstanceWithoutConstructor();
		( new ReflectionProperty( $controller, 'transactionRepository' ) )->setValue( $controller, $repository );

		OrderCancellationGuard::run(
			1,
			static function () use ( $controller ): void {
				$controller->handleWcOrderCancelled( 1 );
				// Another extension cancels a related order from the same hook.
				$controller->handleWcOrderCancelled( 2 );
			}
		);
		$this->assertSame( array( 2 ), $looked_up );

		$controller->handleWcOrderCancelled( 1 );
		$this->assertSame( array( 2, 1 ), $looked_up, 'A later merchant cancellation must still reach the shipment.' );
	}
}
