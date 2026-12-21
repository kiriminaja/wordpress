<?php
/** Isolated hook-order fixture; executes the real controller registration methods. */
namespace Automattic\WooCommerce\StoreApi\Schemas\V1 {
	class CheckoutSchema { public const IDENTIFIER = 'checkout'; }
	class CartSchema { public const IDENTIFIER = 'cart'; }
}

namespace {
	$wp_root = sys_get_temp_dir() . '/kiriof-blocks-lifecycle-' . uniqid( '', true );
	mkdir( $wp_root . '/wp-admin/includes', 0777, true );
	file_put_contents( $wp_root . '/wp-admin/includes/plugin.php', '<?php // Plugin activation is supplied by the fixture.' );
	register_shutdown_function( static function () use ( $wp_root ) {
		unlink( $wp_root . '/wp-admin/includes/plugin.php' );
		rmdir( $wp_root . '/wp-admin/includes' );
		rmdir( $wp_root . '/wp-admin' );
		rmdir( $wp_root );
	} );
	define( 'ABSPATH', $wp_root . '/' );
	define( 'ARRAY_A', 'ARRAY_A' );
	$GLOBALS['hooks'] = array();
	$GLOBALS['actions'] = array();
	$GLOBALS['registrations'] = array( 'fields' => array(), 'schemas' => array(), 'updates' => array() );

	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$key = is_array( $callback ) ? spl_object_id( $callback[0] ) . ':' . $callback[1] : $callback;
		$GLOBALS['hooks'][ $hook ][ $priority ][ $key ] = $callback;
	}
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		add_action( $hook, $callback, $priority, $accepted_args );
	}
	function did_action( $hook ) { return $GLOBALS['actions'][ $hook ] ?? 0; }
	function do_action( $hook ) {
		$GLOBALS['actions'][ $hook ] = did_action( $hook ) + 1;
		$callbacks = $GLOBALS['hooks'][ $hook ] ?? array();
		ksort( $callbacks );
		foreach ( $callbacks as $priority ) {
			foreach ( $priority as $callback ) { $callback(); }
		}
	}
	function is_plugin_active( $plugin ) { return 'woocommerce/woocommerce.php' === $plugin; }
	function __( $text, $domain = '' ) { return $text; }
	function WC() { return $GLOBALS['wc']; }
	function woocommerce_register_additional_checkout_field( $options ) {
		if ( ! did_action( 'woocommerce_init' ) ) {
			throw new \RuntimeException( 'Additional field registered before woocommerce_init.' );
		}
		$GLOBALS['registrations']['fields'][] = $options;
	}
	function woocommerce_store_api_register_endpoint_data( $options ) {
		if ( ! did_action( 'woocommerce_blocks_loaded' ) ) { throw new \RuntimeException( 'Blocks not ready.' ); }
		$GLOBALS['registrations']['schemas'][] = array( $options['endpoint'], $options['namespace'] );
	}
	function woocommerce_store_api_register_update_callback( $options ) {
		if ( ! did_action( 'woocommerce_blocks_loaded' ) ) { throw new \RuntimeException( 'Blocks not ready.' ); }
		$GLOBALS['registrations']['updates'][] = $options['namespace'];
	}

	$GLOBALS['wc'] = (object) array( 'session' => null );
	require dirname( __DIR__, 2 ) . '/inc/Controllers/CheckoutController.php';
	$controller = ( new \ReflectionClass( \KiriminAjaOfficial\Controllers\CheckoutController::class ) )->newInstanceWithoutConstructor();
	$mode = $argv[1];
	if ( 'upcoming' !== $mode ) { do_action( 'woocommerce_blocks_loaded' ); }
	if ( 'late' === $mode ) {
		do_action( 'woocommerce_init' );
		do_action( 'init' );
		do_action( 'wp_loaded' );
	}
	$controller->register();
	$controller->register();
	$result = array( 'after_register' => $GLOBALS['registrations'] );
	if ( 'upcoming' === $mode ) { do_action( 'woocommerce_blocks_loaded' ); }
	$result['after_blocks'] = $GLOBALS['registrations'];
	if ( 'late' !== $mode ) { do_action( 'woocommerce_init' ); }
	$result['after_wc_init'] = $GLOBALS['registrations'];
	// Repeated lifecycle entry and later fallbacks must not overwrite registrations.
	do_action( 'woocommerce_blocks_loaded' );
	do_action( 'woocommerce_init' );
	do_action( 'init' );
	do_action( 'wp_loaded' );
	$controller->kiriof_initialize_blocks();
	$controller->kiriof_register_block_checkout_fields();
	$result['final'] = $GLOBALS['registrations'];
	echo json_encode( $result, JSON_THROW_ON_ERROR );
}
