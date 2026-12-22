<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExternalShippingCompatibilityRuntimeTest extends TestCase {
	public static function selectionCases(): iterable {
		yield 'other courier' => array( array( 'flat_rate:1' ), true );
		yield 'Express' => array( array( 'kiriminaja-official_jne_REG' ), false );
		yield 'Instant' => array( array( 'kiriminaja-instant:7:gosend:instant' ), false );
		yield 'mixed packages' => array( array( 'flat_rate:1', 'kiriminaja-official_jne_REG' ), false );
		yield 'nothing selected' => array( array(), false );
		yield 'empty selection' => array( array( '' ), false );
	}

	#[DataProvider( 'selectionCases' )]
	public function test_district_requirement_follows_rate_ownership( array $methods, bool $external ): void {
		$result = $this->runFixture( array( 'methods' => $methods ) );
		$this->assertSame( $external, $result['external'] );
		if ( $external ) {
			$this->assertSame( array(), $result['notices'] );
		}
	}

	public function test_other_courier_order_never_reuses_a_session_expedition(): void {
		$result = $this->runFixture( array( 'lines' => array( 'flat_rate' ) ) );
		$this->assertSame( 0, $result['bookings'] );
		$this->assertNull( $result['session']['kiriof_expedition'] );
	}

	public function test_express_order_still_books_the_session_expedition(): void {
		// Control for the test above: the same fixture must reach the booking service.
		$result = $this->runFixture( array( 'lines' => array( 'kiriminaja-official' ) ) );
		$this->assertSame( 1, $result['bookings'] );
	}

	public static function codCases(): iterable {
		yield 'already covers every method' => array( 'yes', array(), array() );
		yield 'gateway was off' => array( 'no', array(), array( 'kiriminaja-official' ) );
		yield 'restricted list is extended' => array( 'yes', array( 'flat_rate' ), array( 'flat_rate', 'kiriminaja-official' ) );
	}

	#[DataProvider( 'codCases' )]
	public function test_enabling_cod_does_not_narrow_other_couriers( string $enabled, array $methods, array $expected ): void {
		$result = $this->runFixture( array( 'cod' => array( 'enabled' => $enabled, 'enable_for_methods' => $methods ) ) );
		$this->assertSame( $expected, $result['cod']['enable_for_methods'] );
		$this->assertSame( 'yes', $result['cod']['enabled'] );
	}

	private function runFixture( array $scenario ): array {
		// A standalone process keeps WordPress stubs out of the rest of the suite.
		$fixture = <<<'PHP'
<?php
namespace KiriminAjaOfficial\Repositories {
	class SettingRepository { public function storeConfigData( $data ) {} }
	class KiriminajaApiRepository {}
}
namespace {
	define( 'ABSPATH', __DIR__ );
	require $argv[1] . '/vendor/autoload.php';
	$scenario = json_decode( $argv[2], true );
	$notices  = array();
	$options  = array( 'woocommerce_cod_settings' => $scenario['cod'] ?? array() );
	function WC() { return $GLOBALS['wc']; }
	function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
	function update_option( $key, $value ) { $GLOBALS['options'][ $key ] = $value; }
	function sanitize_text_field( $value ) { return $value; }
	function wp_unslash( $value ) { return $value; }
	function __( $text ) { return $text; }
	function esc_html__( $text ) { return $text; }
	function wc_add_notice( $message ) { $GLOBALS['notices'][] = $message; }
	function kiriof_log() {}
	class WC_Order {
		public function __construct( private array $lines ) {}
		public function get_items( $type = 'line_item' ) {
			if ( 'shipping' !== $type ) {
				return array( new class {
					public function get_product() { return new class { public function needs_shipping() { return true; } }; }
				} );
			}
			return array_map( static fn( $id ) => new class( $id ) {
				public function __construct( private string $id ) {}
				public function get_method_id() { return $this->id; }
			}, $this->lines );
		}
		public function get_meta() { return ''; }
		public function get_payment_method() { return 'bacs'; }
	}
	$session = new class {
		public array $data = array( 'kiriof_expedition' => 'jne_REG' );
		public function get( $key, $default = null ) { return $this->data[ $key ] ?? $default; }
		public function set( $key, $value ) { $this->data[ $key ] = $value; }
	};
	$wc = (object) array( 'session' => $session, 'cart' => null );
	$session->data['chosen_shipping_methods'] = $scenario['methods'] ?? array();

	$class      = new \ReflectionClass( \KiriminAjaOfficial\Controllers\CheckoutController::class );
	$controller = $class->newInstanceWithoutConstructor();
	$result     = array();
	$factory    = new class extends \KiriminAjaOfficial\Services\CheckoutServiceFactory {
		public int $bookings = 0;
		public function __construct() {}
		public function createTransaction( array $payload ): \KiriminAjaOfficial\Services\CheckoutServices\CreateTransactionService {
			++$this->bookings;
			return new class extends \KiriminAjaOfficial\Services\CheckoutServices\CreateTransactionService {
				public function __construct() {}
				public function call() { return (object) array( 'status' => 500 ); }
			};
		}
	};
	$class->getProperty( 'checkout_service_factory' )->setValue( $controller, $factory );
	if ( isset( $scenario['cod'] ) ) {
		( new \KiriminAjaOfficial\Services\SettingService( new \KiriminAjaOfficial\Repositories\SettingRepository(), new \KiriminAjaOfficial\Repositories\KiriminajaApiRepository() ) )->storeConfigData( array( 'enable_cod' => 'yes' ) );
	} elseif ( isset( $scenario['lines'] ) ) {
		$wc->cart = (object) array( 'cart_contents' => array() );
		$session->data['kiriof_destination_area'] = '7';
		$session->data['kiriof_destination_area_name'] = 'Gambir';
		$controller->afterCheckoutAfterCreated( 1, array(), new WC_Order( $scenario['lines'] ) );
	} else {
		$external = $class->getMethod( 'kiriof_is_external_shipping_selected' );
		$result['external'] = $external->invoke( $controller );
		if ( $result['external'] ) {
			$controller->kiriof_checkout_field_validation();
		}
	}
	$result += array( 'bookings' => $factory->bookings, 'notices' => $notices, 'session' => $session->data, 'cod' => $options['woocommerce_cod_settings'] );
	echo json_encode( $result );
}
PHP;
		$file = tempnam( sys_get_temp_dir(), 'kiriof' );
		file_put_contents( $file, $fixture );
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' ' . escapeshellarg( dirname( __DIR__ ) ) . ' ' . escapeshellarg( json_encode( $scenario ) ) . ' 2>&1', $output, $status );
		unlink( $file );
		$this->assertSame( 0, $status, implode( "\n", $output ) );

		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}
}
