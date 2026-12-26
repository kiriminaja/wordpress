<?php

use PHPUnit\Framework\TestCase;

/** Runs the release scripts against a local bare repository instead of GitHub. */
final class ReleaseTagRuntimeTest extends TestCase {
	private string $base;
	private string $root;

	protected function setUp(): void {
		$this->base = sys_get_temp_dir() . '/kiriof-release-' . bin2hex( random_bytes( 8 ) );
		$this->root = $this->base . '/work';
		mkdir( $this->root . '/scripts', 0777, true );
		mkdir( $this->root . '/lang' );
		foreach ( array( 'release.php', 'release-notes.php', 'push-release-commit.sh' ) as $script ) {
			copy( PLUGIN_DIR . '/scripts/' . $script, $this->root . '/scripts/' . $script );
		}
		copy( PLUGIN_DIR . '/Makefile', $this->root . '/Makefile' );
		$this->write_release_files( '2.4.2' );
		$this->run_command( 'git init -q --bare -b main ../origin.git && git init -q -b main && git remote add origin ../origin.git' );
		$this->run_command( 'git config user.name Test && git config user.email test@example.com && git config commit.gpgsign false && git config tag.gpgsign false' );
		$this->run_command( 'git add -A && git commit -qm "chore: release v2.4.2" && git tag -a v2.4.2 -m v2.4.2 && git push -q origin main v2.4.2' );
	}

	protected function tearDown(): void {
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $files as $file ) {
			$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
		}
		rmdir( $this->base );
	}

	private function write_release_files( string $version ): void {
		$older = '2.4.2' === $version ? '' : "= {$version} =\n- New entry\n\n";
		file_put_contents( $this->root . '/readme.txt', "Stable tag: {$version}\n\n== Changelog ==\n{$older}= 2.4.2 =\n- Previous\n" );
		file_put_contents( $this->root . '/kiriminaja.php', "<?php\ndefine( 'KIRIOF_VERSION', '{$version}' );\n" );
		foreach ( array( 'po', 'pot' ) as $type ) {
			file_put_contents( $this->root . '/lang/plugin.' . $type, "Version {$version}\n" );
		}
	}

	private function run_command( string $command, int $expected = 0 ): string {
		$output = array();
		$status = 0;
		exec( 'cd ' . escapeshellarg( $this->root ) . ' && (' . $command . ') 2>&1', $output, $status );
		$output = implode( "\n", $output );
		$this->assertSame( $expected, $status, $output );
		return $output;
	}

	private function release( string $arguments = '', int $expected = 0 ): string {
		return $this->run_command( escapeshellarg( PHP_BINARY ) . ' scripts/release.php ' . $arguments, $expected );
	}

	/** Merge a change to the remote main without updating the local branch. */
	private function merge_remote_change( string $file ): void {
		$this->run_command( "git fetch -q origin && git checkout -q --detach origin/main && echo change > {$file} && git add {$file} && git commit -qm 'feat: {$file}' && git push -q origin HEAD:main && git checkout -q main" );
	}

	public function test_release_tags_remote_main_without_touching_the_working_tree(): void {
		$this->merge_remote_change( 'feature.txt' );
		$this->run_command( 'git checkout -q -b other && echo draft > draft.txt' );
		$head = $this->run_command( 'git rev-parse HEAD' );

		$this->assertStringContainsString( 'Pushed v2.4.3', $this->run_command( 'make release' ) );
		$this->assertSame( $this->run_command( 'git --git-dir=../origin.git rev-parse main' ), $this->run_command( 'git --git-dir=../origin.git rev-parse "v2.4.3^{commit}"' ) );
		$this->assertSame( 'tag', $this->run_command( 'git --git-dir=../origin.git cat-file -t v2.4.3' ) );
		$this->assertSame( $head, $this->run_command( 'git rev-parse HEAD' ) );
		$this->assertSame( '?? draft.txt', $this->run_command( 'git status --short' ) );

		// The Publish workflow has not added its commit yet.
		$this->assertStringContainsString( 'v2.4.3 is already tagged', $this->release( '"" minor', 1 ) );
	}

	public function test_dry_run_and_explicit_versions(): void {
		$this->merge_remote_change( 'feature.txt' );
		$this->assertStringContainsString( 'Release v2.5.0 ', $this->run_command( 'make release BUMP=minor DRY_RUN=1' ) );
		$this->assertStringContainsString( 'Release v3.0.0-beta.1 ', $this->run_command( 'make release v3.0.0-beta.1 DRY_RUN=1' ) );
		$this->assertSame( 'v2.4.2', $this->run_command( 'git tag && git --git-dir=../origin.git tag | grep -v v2.4.2 || true' ) );
	}

	public function test_unsafe_releases_are_refused_without_a_tag(): void {
		$this->assertStringContainsString( 'Nothing to release', $this->release( '', 1 ) );
		$this->merge_remote_change( 'feature.txt' );
		foreach ( array( '2.4.2', '2.4.1', '2.5', '2.4.3x', '"2.4.3;id"' ) as $version ) {
			$this->assertStringContainsString( 'Error:', $this->release( $version, 1 ) );
		}
		$this->assertStringContainsString( 'Invalid BUMP', $this->release( '"" huge', 1 ) );
		$this->assertSame( 'v2.4.2', $this->run_command( 'git tag' ) );
	}

	public function test_failed_push_removes_the_local_tag(): void {
		$this->merge_remote_change( 'feature.txt' );
		$this->run_command( 'git remote set-url --push origin ../missing.git' );
		$this->assertStringContainsString( 'git push failed', $this->release( '', 1 ) );
		$this->assertSame( 'v2.4.2', $this->run_command( 'git tag' ) );
	}

	public function test_release_commit_lands_on_a_newer_main_once(): void {
		$this->merge_remote_change( 'feature.txt' );
		$this->release();
		$this->merge_remote_change( 'later.txt' );

		$prepare = function (): string {
			$this->run_command( 'git checkout -q --detach v2.4.3' );
			$this->write_release_files( '2.4.3' );
			return $this->run_command( 'bash scripts/push-release-commit.sh 2.4.3' );
		};
		$this->assertStringContainsString( 'Committed v2.4.3 to main', $prepare() );
		$this->assertSame( "chore: release v2.4.3\nfeat: later.txt\nfeat: feature.txt\nchore: release v2.4.2", $this->run_command( 'git --git-dir=../origin.git log --format=%s main' ) );
		$this->assertStringContainsString( "'2.4.3'", $this->run_command( 'git --git-dir=../origin.git show main:kiriminaja.php' ) );
		// The build and deploy keep using the tagged code.
		$this->assertFileDoesNotExist( $this->root . '/later.txt' );

		$main = $this->run_command( 'git --git-dir=../origin.git rev-parse main' );
		$this->assertStringContainsString( 'main already contains v2.4.3', $prepare() );
		$this->assertSame( $main, $this->run_command( 'git --git-dir=../origin.git rev-parse main' ) );
	}

	public function test_rejected_commit_fails_with_setup_help(): void {
		$this->merge_remote_change( 'feature.txt' );
		$this->release();
		file_put_contents( $this->base . '/origin.git/hooks/pre-receive', "#!/bin/sh\nexit 1\n" );
		chmod( $this->base . '/origin.git/hooks/pre-receive', 0755 );
		$this->run_command( 'git checkout -q --detach v2.4.3' );
		$this->write_release_files( '2.4.3' );
		$this->assertStringContainsString( 'RELEASE_DEPLOY_KEY', $this->run_command( 'bash scripts/push-release-commit.sh 2.4.3', 1 ) );
	}
}
