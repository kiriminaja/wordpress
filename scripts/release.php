#!/usr/bin/env php
<?php
/**
 * Tag the latest commit on origin/main and push the tag.
 *
 * The Publish workflow does the rest: changelog, version bump, commit to main,
 * GitHub release and WordPress.org deploy. Local files and branches are not touched.
 *
 * Usage: php scripts/release.php [version] [patch|minor|major] [dry-run: 1]
 */

if ( php_sapi_name() !== 'cli' ) {
	exit( 'This script must be run from the command line.' );
}

require_once __DIR__ . '/release-notes.php';

/** Run git in the repository and return its output. */
function kiriof_release_git( string ...$arguments ): string {
	$output = array();
	$status = 0;
	exec( 'git -C ' . escapeshellarg( dirname( __DIR__ ) ) . ' ' . implode( ' ', array_map( 'escapeshellarg', $arguments ) ), $output, $status );
	if ( 0 !== $status ) {
		throw new RuntimeException( 'git ' . $arguments[0] . ' failed.' );
	}
	return trim( implode( "\n", $output ) );
}

try {
	$version = ltrim( $argv[1] ?? '', 'vV' );
	$bump    = '' === ( $argv[2] ?? '' ) ? 'patch' : $argv[2];
	$dry_run = ! in_array( $argv[3] ?? '', array( '', '0' ), true );

	if ( '' !== $version && ! kiriof_is_release_version( $version ) ) {
		throw new RuntimeException( "Invalid version '{$version}'. Use X.Y.Z or X.Y.Z-beta.1." );
	}
	if ( ! in_array( $bump, array( 'patch', 'minor', 'major' ), true ) ) {
		throw new RuntimeException( "Invalid BUMP '{$bump}'. Use patch, minor or major." );
	}

	kiriof_release_git( 'fetch', '--quiet', '--tags', 'origin', '+refs/heads/main:refs/remotes/origin/main' );
	$commit = kiriof_release_git( 'rev-parse', 'refs/remotes/origin/main' );
	if ( ! preg_match( "/define\(\s*'KIRIOF_VERSION',\s*'([^']+)'/", kiriof_release_git( 'show', $commit . ':kiriminaja.php' ), $match ) ) {
		throw new RuntimeException( 'Could not read KIRIOF_VERSION from origin/main.' );
	}
	$current = $match[1];
	$version = '' === $version ? kiriof_next_version( $current, $bump ) : $version;
	if ( version_compare( $version, $current, '<=' ) ) {
		throw new RuntimeException( "Version {$version} must be newer than {$current}, the version on origin/main." );
	}

	$tags = explode( "\n", kiriof_release_git( 'tag', '--list', 'v*' ) );
	foreach ( $tags as $tag ) {
		if ( version_compare( ltrim( $tag, 'v' ), $current, '>' ) ) {
			throw new RuntimeException( "{$tag} is already tagged, but its release commit is not on main. Wait for its Publish workflow, or rerun it if it failed." );
		}
	}
	if ( in_array( 'v' . $current, $tags, true ) ) {
		$subjects = array_filter( explode( "\n", kiriof_release_git( 'log', '--format=%s', "v{$current}..{$commit}" ) ) );
		if ( array() === preg_grep( '/^chore: release v/', $subjects, PREG_GREP_INVERT ) ) {
			throw new RuntimeException( "Nothing to release: main has no changes since v{$current}." );
		}
	}

	echo "Release v{$version} (current: v{$current})\n";
	echo 'Commit: ' . kiriof_release_git( 'log', '-1', '--format=%h %s', $commit ) . "\n";
	if ( $dry_run ) {
		echo "Dry run: no tag was created.\n";
		exit( 0 );
	}

	kiriof_release_git( 'tag', '-a', 'v' . $version, '-m', 'Release v' . $version, $commit );
	try {
		kiriof_release_git( 'push', '--quiet', 'origin', 'refs/tags/v' . $version );
	} catch ( RuntimeException $error ) {
		// A leftover local tag would block the next attempt.
		kiriof_release_git( 'tag', '-d', 'v' . $version );
		throw $error;
	}
	echo "Pushed v{$version}. GitHub Actions now commits the release to main and publishes it:\n";
	echo "https://github.com/kiriminaja/wordpress/actions/workflows/release.yml\n";
} catch ( Throwable $error ) {
	fwrite( STDERR, 'Error: ' . $error->getMessage() . "\n" );
	exit( 1 );
}
