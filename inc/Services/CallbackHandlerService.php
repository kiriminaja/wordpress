<?php
namespace KiriminAjaOfficial\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use KiriminAjaOfficial\Base\BaseService;
use KiriminAjaOfficial\Enums\PaymentStatus;
use KiriminAjaOfficial\Enums\ShipmentStatus;

class CallbackHandlerService extends BaseService {
    public $header;
    public $body;
    public array $packages = array();
    public $processing;

    private $transactions = array();
    private $transactionsByOrderId = array();
    private $transactionRepository;
    private $paymentRepository;
    private $apiToken;
    private readonly ?InstantWebhookService $instantWebhookService;

    public function __construct( $transactionRepository, $paymentRepository, $apiToken, ?InstantWebhookService $instantWebhookService = null ) {
        $this->transactionRepository = $transactionRepository;
        $this->paymentRepository     = $paymentRepository;
        $this->apiToken              = $apiToken;
        $this->instantWebhookService = $instantWebhookService;
    }

    public function header( $header ) {
        $this->header = $header;
        return $this;
    }

    public function body( $body ) {
        $this->body = $body;
        return $this;
    }

    public function call() {
        $this->packages = array();
        $this->transactions = array();
        $this->transactionsByOrderId = array();
        $this->processing = null;
        if ( ! $this->headerValidation() ) {
            $this->logWebhookEvent( 'warning', 'KiriminAja webhook authorization failed because the bearer token did not match the saved API key.' );
            return self::error( array(), 'Authorization failed', 401 );
        }

        // Validate routing identities while they are still raw, before any lookup or mutation.
        if ( ! $this->validateRoutingPayload() ) {
            $this->logWebhookEvent( 'warning', 'KiriminAja webhook request was rejected because routing identities or the callback envelope were invalid.' );
            return self::error( array(), 'Invalid callback payload', 400 );
        }
        $this->packages = ! empty( $this->body->data )
            ? $this->body->data
            : ( $this->body->packages ?? array() );

        $orderIds = $this->getPackageOrderIds();
        if ( empty( $orderIds ) ) {
            $this->logWebhookEvent( 'warning', 'KiriminAja webhook request was ignored because no order identifiers were present in the payload.' );
            return self::error( array(), 'No Order ID Found' );
        }

        $this->transactions = $this->transactionRepository->getTransactionByOrderIds( $orderIds );
        if ( false === $this->transactions ) {
            $this->logWebhookEvent( 'error', 'KiriminAja webhook could not read local transaction state.', array( 'order_ids' => $orderIds ) );
            return self::error( array(), 'Transaction lookup failed', 503 );
        }

        foreach ( $this->transactions as $transaction ) {
            $this->transactionsByOrderId[ (string) $transaction->order_id ] = $transaction;
        }

        $unmatchedOrderIds = array_values( array_diff( $orderIds, array_keys( $this->transactionsByOrderId ) ) );
        if ( ! empty( $unmatchedOrderIds ) ) {
            $this->logWebhookEvent(
                'error',
                'KiriminAja webhook was deferred because one or more packages had no matching local transaction.',
                array(
                    'order_ids'           => $orderIds,
                    'matched_order_ids'   => array_keys( $this->transactionsByOrderId ),
                    'unmatched_order_ids' => $unmatchedOrderIds,
                )
            );
            return self::error( array( 'unmatched_order_ids' => $unmatchedOrderIds ), 'Not all transactions were found', 503 );
        }

        $deliveryTypes = array();
        foreach ( $this->transactions as $transaction ) {
            $deliveryTypes[ TransactionDeliveryType::resolve( $transaction ) ] = true;
        }
        if ( count( $deliveryTypes ) > 1 ) {
            $this->logWebhookEvent( 'warning', 'KiriminAja webhook request was rejected because it mixed Express and Instant transactions.', array( 'order_ids' => $orderIds ) );
            return self::error( array(), 'Mixed Express and Instant callbacks are not supported', 400 );
        }
        if ( isset( $deliveryTypes['instant'] ) ) {
            $handler = $this->instantWebhookService ?? new InstantWebhookService( new InstantShipmentState( $this->transactionRepository ) );
            $this->processing = $handler->handle( $this->body, $this->transactions );
            if ( ! $this->processing['status'] ) {
                $context = array( 'order_ids' => $orderIds, 'failed_order_ids' => $this->processing['failed_order_ids'] );
                $this->logWebhookEvent( 'warning', 'KiriminAja Instant webhook could not be processed.', $context );
                return self::error( $context, $this->processing['message'], $this->processing['http_status'] ?? 503 );
            }
            return self::success( array(), 'Success' );
        }

        // Instant consumes the original decoded payload. Only legacy Express values
        // receive the request sanitizer, after authentication and exact routing.
        if ( function_exists( 'kiriof_sanitize_recursive' ) ) {
            $this->body = kiriof_sanitize_recursive( $this->body );
            $this->packages = ! empty( $this->body->data )
                ? $this->body->data
                : ( $this->body->packages ?? array() );
        }

        switch ( $this->body->method ) {
            case 'return_finished_packages':
                $this->processing = $this->returnFinishedPackages();
                break;
            case 'processed_packages':
                $this->processing = $this->processedPackages();
                break;
            case 'shipped_packages':
                $this->processing = $this->shippedPackages();
                break;
            case 'finished_packages':
                $this->processing = $this->finishedPackages();
                break;
            case 'returned_packages':
                $this->processing = $this->returnedPackages();
                break;
            case 'validated_packages':
                $this->processing = $this->validatedPackages();
                break;
            case 'rejected_packages':
                $this->processing = $this->rejectedPackages();
                break;
            case 'canceled_packages':
                $this->processing = $this->canceledPackages();
                break;
            default:
                $this->logWebhookEvent( 'warning', 'KiriminAja webhook request used an unsupported callback method.', array( 'order_ids' => $orderIds ) );
                return self::error( array(), 'Unsupported callback method' );
        }

        if ( ! $this->processing['status'] ) {
            $context = array(
                'order_ids'        => $orderIds,
                'failed_order_ids' => $this->processing['failed_order_ids'] ?? array(),
                'pickup_numbers'   => $this->processing['pickup_numbers'] ?? array(),
                'message'          => $this->processing['message'],
            );
            $this->logWebhookEvent( 'error', 'KiriminAja webhook processing failed while updating local state and should be retried.', array_diff_key( $context, array( 'message' => true ) ) );
            return self::error( $context, $this->processing['message'], 503 );
        }

        return self::success( array(), 'Success' );
    }

    private function validateRoutingPayload(): bool {
        if ( ! is_object( $this->body ) || ! isset( $this->body->method ) || ! is_string( $this->body->method ) ) {
            return false;
        }
        $hasPackages = false;
        foreach ( array( 'data', 'packages' ) as $field ) {
            if ( ! property_exists( $this->body, $field ) ) {
                continue;
            }
            $hasPackages = true;
            $packages = $this->body->{$field};
            if ( ! is_array( $packages ) || count( $packages ) > 200 ) {
                return false;
            }
            $seen = array();
            foreach ( $packages as $package ) {
                if ( ! is_object( $package ) && ! is_array( $package ) ) {
                    return false;
                }
                $orderId = $this->packageValue( $package, 'order_id' );
                if ( ! is_string( $orderId ) || strlen( $orderId ) > 100
                    || 1 !== preg_match( '/\A[A-Za-z0-9_-]+\z/', $orderId ) || isset( $seen[ $orderId ] ) ) {
                    return false;
                }
                $seen[ $orderId ] = true;
            }
        }
        return $hasPackages;
    }

    private function headerValidation() {
        $authorization = '';
        foreach ( (array) $this->header as $key => $value ) {
            if ( 'authorization' === strtolower( (string) $key ) ) {
                if ( ! is_string( $value ) ) {
                    return false;
                }
                $authorization = trim( $value );
                break;
            }
        }

        if ( 0 === stripos( $authorization, 'Bearer ' ) ) {
            $authorization = trim( substr( $authorization, 7 ) );
        }

        $token = trim( (string) $this->apiToken );

        return '' !== $authorization && '' !== $token && hash_equals( $token, $authorization );
    }

    public function returnFinishedPackages() {
        return $this->updatePackages(
            function ( $package ) {
                return array(
                    'return_finished_at' => kiriof_helper()->dateConvertGMT( $this->packageValue( $package, 'date' ) ),
                    'status'             => ShipmentStatus::Returned->value,
                );
            },
            'KiriminAja webhook marked packages as return finished.',
            'cancelled'
        );
    }

    public function processedPackages() {
        $failedOrderIds = array();
        $pickupNumbers  = array();

        foreach ( $this->packages as $package ) {
            $orderId     = (string) $this->packageValue( $package, 'order_id' );
            $transaction = $this->transactionsByOrderId[ $orderId ];
            $updated     = $this->transactionRepository->updateTransactionByCallbackVerified(
                array(
                    'changes'   => array( 'awb' => $this->packageValue( $package, 'awb' ) ),
                    'condition' => array( 'order_id' => $orderId ),
                )
            );

            if ( ! $updated ) {
                $failedOrderIds[] = $orderId;
                continue;
            }

            $pickupNumber = trim( (string) ( $transaction->pickup_number ?? '' ) );
            if ( '' === $pickupNumber ) {
                $failedOrderIds[] = $orderId;
                continue;
            }
            $pickupNumbers[ $pickupNumber ] = true;
        }

        if ( ! empty( $failedOrderIds ) ) {
            return $this->processingError( 'One or more package updates could not be verified', $failedOrderIds, array_keys( $pickupNumbers ) );
        }

        $paymentStatuses = array();
        foreach ( array_keys( $pickupNumbers ) as $pickupNumber ) {
            $paymentRecord = $this->paymentRepository->getPaymentByPaymentId( $pickupNumber );
            if ( ! $paymentRecord ) {
                return $this->processingError( 'A matching payment record was not found', array(), array( $pickupNumber ) );
            }

            $paymentMethod = strtolower( (string) ( $paymentRecord->method ?? '' ) );
            $paymentStatus = strtolower( (string) ( $paymentRecord->status ?? '' ) );
            if ( PaymentStatus::Cancelled->value === $paymentStatus ) {
                continue;
            }
            if ( $paymentMethod !== 'qris' || PaymentStatus::Paid->value === $paymentStatus || $this->callbackPaymentIsPaid( $pickupNumber ) ) {
                $paymentUpdated = $this->paymentRepository->updatePaymentByCallbackVerified(
                    array(
                        'changes'   => array( 'status' => PaymentStatus::Paid->value ),
                        'condition' => array( 'pickup_number' => $pickupNumber, 'status' => $paymentStatus ),
                    )
                );
                if ( ! $paymentUpdated ) {
                    return $this->processingError( 'A payment update could not be verified', array(), array( $pickupNumber ) );
                }
                $paymentStatus = PaymentStatus::Paid->value;
            }
            $paymentStatuses[ $pickupNumber ] = array( 'method' => $paymentMethod, 'status' => $paymentStatus );
        }

        return array( 'status' => true, 'message' => '' );
    }

    private function callbackPaymentIsPaid( $pickup_number ): bool {
        $payment = $this->body->payment ?? null;
        $payment_id = trim( (string) $this->packageValue( $payment, 'payment_id' ) );
        if ( '' === $payment_id || (string) $pickup_number !== $payment_id ) {
            return false;
        }

        $status_code = trim( (string) $this->packageValue( $payment, 'status_code' ) );
        $paid_at = trim( (string) $this->packageValue( $payment, 'paid_at' ) );
        $status = $this->packageValue( $payment, 'payment_status' ) ?: $this->packageValue( $payment, 'status' );
        $status = strtolower( trim( (string) $status ) );

        return '0' === $status_code || '' !== $paid_at || in_array( $status, array( 'paid', 'settlement', 'settled', 'success' ), true );
    }

    public function shippedPackages() {
        return $this->updatePackages(
            function ( $package ) {
                return array(
                    'shipped_at' => kiriof_helper()->dateConvertGMT( $this->packageValue( $package, 'shipped_at' ) ),
                    'status'     => ShipmentStatus::Shipped->value,
                );
            },
            'KiriminAja webhook marked packages as shipped.'
        );
    }

    public function finishedPackages() {
        return $this->updatePackages(
            function ( $package ) {
                return array(
                    'finished_at' => kiriof_helper()->dateConvertGMT( $this->packageValue( $package, 'finished_at' ) ),
                    'status'      => ShipmentStatus::Finished->value,
                );
            },
            'KiriminAja webhook marked packages as finished and completed matching WooCommerce orders.',
            'completed'
        );
    }

    public function returnedPackages() {
        return $this->updatePackages(
            function ( $package ) {
                return array(
                    'returned_at' => kiriof_helper()->dateConvertGMT( $this->packageValue( $package, 'returned_at' ) ),
                    'status'      => ShipmentStatus::Return->value,
                );
            },
            'KiriminAja webhook marked packages as returned.'
        );
    }

    public function validatedPackages() {
        return $this->updatePackages(
            function ( $package ) {
                return array( 'shipping_cost' => $this->packageValue( $package, 'shipping_cost' ) );
            },
            'KiriminAja webhook updated validated package shipping costs.'
        );
    }

    public function rejectedPackages() {
        return $this->updatePackages(
            function ( $package ) {
                return array(
                    'rejected_at'     => kiriof_helper()->dateConvertGMT( $this->packageValue( $package, 'rejected_at' ) ),
                    'rejected_reason' => $this->packageValue( $package, 'reason' ),
                    'status'          => ShipmentStatus::Rejected->value,
                );
            },
            'KiriminAja webhook marked packages as rejected.'
        );
    }

    public function canceledPackages() {
        $result = $this->updatePackages(
            function ( $package ) {
                $canceledAt = $this->packageValue( $package, 'canceled_at' ) ?: gmdate( 'Y-m-d H:i:s' );
                return array(
                    'canceled_at' => kiriof_helper()->dateConvertGMT( $canceledAt ),
                    'status'      => ShipmentStatus::Canceled->value,
                );
            },
            'KiriminAja webhook marked packages as canceled and synced matching WooCommerce orders.',
            'cancelled',
            true
        );

        if ( $result['status'] ) {
            foreach ( $this->transactions as $transaction ) {
                $pickup_number = (string) ( $transaction->pickup_number ?? '' );
                if ( '' !== $pickup_number && ! $this->paymentRepository->reconcileCancelledPayments( $pickup_number ) ) {
                    return $this->processingError( 'Payment cancellation could not be verified', array(), array( $pickup_number ) );
                }
            }
        }

        return $result;
    }

    private function updatePackages( $changesCallback, $message, $wcStatus = '', $guardCancelHook = false ) {
        try {
            $failedOrderIds = array();
            foreach ( $this->packages as $package ) {
                $orderId     = (string) $this->packageValue( $package, 'order_id' );
                $transaction = $this->transactionsByOrderId[ $orderId ];
                $updated     = $this->transactionRepository->updateTransactionByCallbackVerified(
                    array(
                        'changes'   => $changesCallback( $package ),
                        'condition' => array( 'order_id' => $orderId ),
                    )
                );

                if ( ! $updated ) {
                    $failedOrderIds[] = $orderId;
                    continue;
                }

                if ( '' !== $wcStatus ) {
                    $order = wc_get_order( $transaction->wp_wc_order_stat_order_id );
                    if ( ! $order ) {
                        $failedOrderIds[] = $orderId;
                        continue;
                    }

                    $needsStatusUpdate = $guardCancelHook
                        ? $order->get_status() !== 'cancelled'
                        : $order->get_status() !== $wcStatus;
                    if ( $needsStatusUpdate ) {
                        if ( $guardCancelHook ) {
                            OrderCancellationGuard::run(
                                (int) $transaction->wp_wc_order_stat_order_id,
                                static fn() => $order->update_status( $wcStatus )
                            );
                        } else {
                            $order->update_status( $wcStatus );
                        }
                    }
                }
            }

            if ( ! empty( $failedOrderIds ) ) {
                return $this->processingError( 'One or more package updates could not be verified', $failedOrderIds );
            }

            return array( 'status' => true, 'message' => '' );
        } catch ( \Throwable $th ) {
            return $this->processingError( $th->getMessage(), $this->getPackageOrderIds() );
        }
    }

    private function processingError( $message, $failedOrderIds = array(), $pickupNumbers = array() ) {
        return array(
            'status'           => false,
            'message'          => $message,
            'failed_order_ids' => array_values( array_unique( $failedOrderIds ) ),
            'pickup_numbers'   => array_values( array_unique( $pickupNumbers ) ),
        );
    }

    private function packageValue( $package, $key ) {
        if ( is_object( $package ) ) {
            return $package->{$key} ?? '';
        }
        return is_array( $package ) ? ( $package[ $key ] ?? '' ) : '';
    }

    private function getPackageOrderIds(): array {
        $orderIds = array();
        foreach ( (array) $this->packages as $package ) {
            $orderId = (string) $this->packageValue( $package, 'order_id' );
            if ( '' !== $orderId ) {
                $orderIds[] = $orderId;
            }
        }
        return array_values( array_unique( $orderIds ) );
    }

    private function logWebhookEvent( string $level, string $message, array $context = array() ): void {
        kiriof_log(
            $level,
            $message,
            array_merge(
                array(
                    'source'          => 'kiriminaja_webhook',
                    'callback_method' => is_object( $this->body ) && isset( $this->body->method ) && is_string( $this->body->method ) && in_array( $this->body->method, array( 'return_finished_packages', 'processed_packages', 'shipped_packages', 'finished_packages', 'returned_packages', 'validated_packages', 'rejected_packages', 'canceled_packages' ), true ) ? $this->body->method : '',
                    'package_count'   => count( (array) $this->packages ),
                ),
                $context
            )
        );
    }
}
