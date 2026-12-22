<?php
/** Loads domain enums for isolated fixtures that require production files by hand. */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'KiriminAjaOfficial\\Enums\\';
		if ( str_starts_with( $class_name, $prefix ) ) {
			require_once dirname( __DIR__, 2 ) . '/inc/Enums/' . substr( $class_name, strlen( $prefix ) ) . '.php';
		}
	}
);
