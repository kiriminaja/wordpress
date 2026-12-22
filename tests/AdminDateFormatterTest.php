<?php
/** Admin date formatting uses WordPress settings and each source's real timezone. */
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminDateFormatterTest extends TestCase {
	private function format( string $value, string $source = 'UTC', array $options = array() ): array {
		$runtime = <<<'PHP'
require $argv[1] . '/tests/fixtures/admin-date-stubs.php';
require $argv[1] . '/inc/Services/AdminDateFormatter.php';
$GLOBALS['admin_date_options'] = json_decode($argv[4], true, 512, JSON_THROW_ON_ERROR);
date_default_timezone_set('Pacific/Honolulu');
echo json_encode(array(
    \KiriminAjaOfficial\Services\AdminDateFormatter::timestamp($argv[2], $argv[3]),
    \KiriminAjaOfficial\Services\AdminDateFormatter::format($argv[2], $argv[3]),
), JSON_THROW_ON_ERROR);
PHP;
		$output = shell_exec( kiriof_test_fixture_php_shell( array( '-r', $runtime, PLUGIN_DIR, $value, $source, json_encode( $options, JSON_THROW_ON_ERROR ) ) ) );
		return json_decode( $output, true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_custom_wordpress_formats_and_site_timezone_are_used(): void {
		$this->assertSame(
			array( 1767315600, '02/01/2026 08:00 AM' ),
			$this->format( '2026-01-02 01:00:00', 'UTC', array( 'date_format' => 'd/m/Y', 'time_format' => 'h:i A', 'timezone_string' => 'Asia/Jakarta' ) )
		);
		$this->assertSame( 'Jan 01, 2026 18:00', $this->format( '2026-01-02 01:00:00', 'Asia/Bangkok' )[1] );
		$this->assertSame( 'Jan 02, 2026 06:30', $this->format( '2026-01-02 01:00:00', 'UTC', array( 'timezone_string' => '', 'gmt_offset' => 5.5 ) )[1] );
	}

	public function test_new_york_dst_uses_real_instants_in_both_directions(): void {
		$options = array( 'timezone_string' => 'America/New_York', 'date_format' => 'Y-m-d', 'time_format' => 'H:i T' );
		$this->assertSame( '2026-03-08 01:30 EST', $this->format( '2026-03-08 06:30:00', 'UTC', $options )[1] );
		$this->assertSame( '2026-03-08 03:30 EDT', $this->format( '2026-03-08 07:30:00', 'UTC', $options )[1] );
		$this->assertSame( 'Jul 02, 2026 16:00', $this->format( '2026-07-02 12:00:00', 'America/New_York' )[1] );
		$this->assertSame( 'Jan 02, 2026 17:00', $this->format( '2026-01-02 12:00:00', 'America/New_York' )[1] );
	}

	public function test_explicit_offsets_override_the_assumed_source_zone(): void {
		foreach ( array( '2026-01-02T08:00:00+07:00', '2026-01-01T20:00:00-05:00', '2026-01-02 01:00:00 UTC' ) as $value ) {
			$this->assertSame( array( 1767315600, 'Jan 02, 2026 01:00' ), $this->format( $value, 'Asia/Bangkok' ) );
		}
	}

	public function test_invalid_or_incomplete_dates_never_render_as_epoch(): void {
		foreach ( array( '', ' ', 'invalid', '0000-00-00 00:00:00', '2026-02-30 12:00:00', '12:30:00', 'tomorrow' ) as $value ) {
			$this->assertSame( array( null, '' ), $this->format( $value ), $value );
		}
		$this->assertSame( array( null, '' ), $this->format( '2026-01-02', 'Invalid/Timezone' ) );
		$this->assertSame( array( 0, 'Jan 01, 1970 00:00' ), $this->format( '1970-01-01 00:00:00' ) );
	}
}
