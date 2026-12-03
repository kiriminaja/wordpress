<?php
/** Standalone money service and inline-config probe; never boots WordPress. */
declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
require ABSPATH . 'vendor/autoload.php';
require_once ABSPATH . 'inc/Services/MoneyFormatter.php';

function get_option( $name, $default = false ) {
	$options = $GLOBALS['money_options'] ?? array();
	return array_key_exists( $name, $options ) ? $options[ $name ] : $default;
}
function wp_strip_all_tags( $text ) {
	return strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text ) );
}
function wp_json_encode( $value, $flags = 0 ) {
	$GLOBALS['money_json_flags'] = $flags;
	return json_encode( $value, $flags | JSON_THROW_ON_ERROR );
}
function wp_scripts() {
	return $GLOBALS['money_scripts'];
}
function wp_add_inline_script( $handle, $script, $position = 'after' ) {
	$GLOBALS['money_inline'][] = compact( 'handle', 'script', 'position' );
	$GLOBALS['money_scripts']->before[ $handle ][] = $script;
	return true;
}

// Load just the real global helper, not the plugin's unrelated startup hooks.
$plugin = file_get_contents( ABSPATH . 'kiriminaja.php' );
$start  = strpos( $plugin, "if ( ! function_exists( 'kiriof_money_format' ) )" );
$end    = strpos( $plugin, "if ( ! function_exists( 'kiriof_helper' ) )", $start );
if ( false === $start || false === $end ) {
	throw new RuntimeException( 'Money helper boundary not found.' );
}
eval( substr( $plugin, $start, $end - $start ) );

$input   = json_decode( $argv[1] ?? stream_get_contents( STDIN ), true, 512, JSON_THROW_ON_ERROR );
$results = array();
foreach ( $input as $case ) {
	$GLOBALS['money_options'] = $case['options'] ?? array();
	$value = $case['value'] ?? null;
	if ( isset( $case['special'] ) ) {
		$value = array( 'nan' => NAN, 'infinity' => INF, 'negative_infinity' => -INF )[ $case['special'] ];
	}
	$result = array(
		'settings' => \KiriminAjaOfficial\Services\MoneyFormatter::settings(),
		'formatted' => \KiriminAjaOfficial\Services\MoneyFormatter::format( $value ),
		'number' => \KiriminAjaOfficial\Services\MoneyFormatter::format( $value, false ),
		'helper' => kiriof_money_format( $value ),
		'legacy' => isset( $case['special'] ) ? null : kiriof_money_format( $value, false ),
	);
	if ( ! empty( $case['enqueue'] ) ) {
		$GLOBALS['money_inline'] = array();
		$GLOBALS['money_scripts'] = new class {
			public array $before = array();
			public function get_data( $handle, $key ) { return $this->before[ $handle ] ?? false; }
		};
		$reflection = new ReflectionClass( \KiriminAjaOfficial\Base\Enqueue::class );
		$enqueue = $reflection->newInstanceWithoutConstructor();
		$method = $reflection->getMethod( 'enqueue_money_format_config' );
		foreach ( array( 'kiriof-admin-workspace', 'kiriof-script', 'kiriof-onboarding-progress' ) as $handle ) {
			$method->invoke( $enqueue, $handle );
			$method->invoke( $enqueue, $handle );
		}
		$result['inline'] = $GLOBALS['money_inline'];
		$result['flags'] = $GLOBALS['money_json_flags'];
	}
	$results[] = $result;
}
echo json_encode( $results, JSON_THROW_ON_ERROR );
