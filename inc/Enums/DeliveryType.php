<?php

namespace KiriminAjaOfficial\Enums;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Delivery partition stored in kiriminaja_transactions.delivery_type. */
enum DeliveryType: string {
	case Express = 'express';
	case Instant = 'instant';
}
