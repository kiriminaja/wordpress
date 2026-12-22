<?php

use PHPUnit\Framework\TestCase;

final class PhpBaselineTest extends TestCase {
	public function test_plugin_dependency_and_tooling_baselines_are_php_83(): void {
		$manifest = json_decode( file_get_contents( PLUGIN_DIR . '/composer.json' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertSame( '>=8.3.0', $manifest['require']['php'] );
		$this->assertSame( '8.3.0', $manifest['config']['platform']['php'] );
		$this->assertFalse( $manifest['config']['platform-check'] );
		$this->assertFileExists( PLUGIN_DIR . '/composer.lock' );
		$lock = json_decode( file_get_contents( PLUGIN_DIR . '/composer.lock' ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertIsArray( $lock );
		$this->assertArrayHasKey( 'packages', $lock );
		$this->assertSame( $manifest['require']['php'], $lock['platform']['php'] );
		$this->assertSame( $manifest['config']['platform']['php'], $lock['platform-overrides']['php'] );
		foreach ( array( 'kiriminaja.php', 'readme.txt' ) as $file ) {
			$this->assertMatchesRegularExpression( '/^\s*(?:\*\s*)?Requires PHP:\s*8\.3\.0\s*$/m', file_get_contents( PLUGIN_DIR . '/' . $file ), $file );
		}
		$this->assertSame( '8.3.0', trim( file_get_contents( PLUGIN_DIR . '/.php-version' ) ) );
		$this->assertSame( '8.3', json_decode( file_get_contents( PLUGIN_DIR . '/.vscode/settings.json' ), true, 512, JSON_THROW_ON_ERROR )['php.version'] );
		$this->assertStringContainsString( 'phpVersion: 80300', file_get_contents( PLUGIN_DIR . '/phpstan.neon' ) );
	}

	public function test_ci_covers_the_minimum_and_a_current_php_runtime(): void {
		$setups = 0;
		foreach ( glob( PLUGIN_DIR . '/.github/workflows/*.yml' ) as $path ) {
			$workflow = file_get_contents( $path );
			$count = preg_match_all( '/php-version:\s*["\x27]?(\$\{\{ matrix\.php \}\}|[^"\x27\s]+)["\x27]?/', $workflow, $versions );
			$this->assertSame( substr_count( $workflow, 'shivammathur/setup-php@' ), $count, basename( $path ) );
			foreach ( $versions[1] as $version ) {
				++$setups;
				$this->assertContains( $version, array( '8.3.0', '${{ matrix.php }}' ), basename( $path ) );
			}
		}
		$this->assertGreaterThan( 0, $setups, 'Discover and check every PHP setup in the remaining workflows.' );
		$tests = file_get_contents( PLUGIN_DIR . '/.github/workflows/test.yml' );
		$this->assertStringContainsString( 'php: ["8.3.0", "8.5"]', $tests );
		$this->assertMatchesRegularExpression( '/wp: "7\.0"\s+wc: "11\.0\.x"\s+php: "8\.3\.0"/', $tests, 'Declared minimum versions must be exercised together.' );
		$this->assertStringContainsString( 'run: composer run phpstan', $tests );
	}
}
