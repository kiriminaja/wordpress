<?php
/** Configurable WordPress date functions for isolated admin runtime fixtures. */
function get_option( $name, $default = false ) {
	$options = $GLOBALS['admin_date_options'] ?? array();
	$defaults = array( 'date_format' => 'M d, Y', 'time_format' => 'H:i', 'timezone_string' => 'UTC', 'gmt_offset' => 0 );
	return $options[ $name ] ?? $defaults[ $name ] ?? $default;
}

function wp_timezone_string(): string {
	$timezone = get_option( 'timezone_string' );
	if ( $timezone ) {
		return $timezone;
	}
	$offset = (float) get_option( 'gmt_offset' );
	$hours = (int) $offset;
	$minutes = (int) round( abs( $offset - $hours ) * 60 );
	return sprintf( '%s%02d:%02d', $offset < 0 ? '-' : '+', abs( $hours ), $minutes );
}

function wp_timezone(): DateTimeZone {
	return new DateTimeZone( wp_timezone_string() );
}

function wp_date( $format, $timestamp = null, $timezone = null ): string {
	return ( new DateTimeImmutable( '@' . ( $timestamp ?? time() ) ) )->setTimezone( $timezone ?? wp_timezone() )->format( $format );
}
