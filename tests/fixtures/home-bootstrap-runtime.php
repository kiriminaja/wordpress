<?php
/** Print the production Home translations without loading WordPress. */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );

require ABSPATH . 'vendor/autoload.php';

function __( $text ) {
	return $text;
}

$class  = new ReflectionClass( KiriminAjaOfficial\Services\HomePageData::class );
$method = $class->getMethod( 'translations' );

echo json_encode( $method->invoke( $class->newInstanceWithoutConstructor() ), JSON_THROW_ON_ERROR );
