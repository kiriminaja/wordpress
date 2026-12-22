<?php
namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use InvalidArgumentException;
use KiriminAjaOfficial\Utils\ServiceResponse;
use WC_Product;

/** Bounded, CRUD-only access to the optional onboarding product measurements. */
class OnboardingProductEditorService {
	private const array FIELDS = array( 'weight', 'length', 'width', 'height' );
	private const int PAGE_SIZE = 10;

	/** List parents by default, or one variable parent's separately paginated variations. */
	public function get_products( array $data ): ServiceResponse {
		$page      = $this->positive_integer( $data['page'] ?? 1 );
		$parent_id = isset( $data['parentId'] ) && '' !== $data['parentId'] ? $this->positive_integer( $data['parentId'] ) : 0;
		$search    = $data['search'] ?? '';
		if ( ! is_string( $search ) ) {
			throw new InvalidArgumentException( esc_html__( 'Invalid product search.', 'kiriminaja-official' ) );
		}
		if ( $parent_id ) {
			$parent = $this->editable_product( $parent_id );
			if ( ! $parent->is_type( 'variable' ) ) {
				throw new InvalidArgumentException( esc_html__( 'Invalid variable product.', 'kiriminaja-official' ) );
			}
		}

		$result = wc_get_products(
			array(
				'status'   => 'publish',
				'type'     => $parent_id ? 'variation' : array( 'simple', 'variable' ),
				'parent'   => $parent_id,
				'virtual'  => false,
				'limit'    => self::PAGE_SIZE,
				'page'     => $page,
				'paginate' => true,
				'orderby'  => 'ID',
				'order'    => 'ASC',
				's'        => sanitize_text_field( $search ),
			)
		);
		$rows = array();
		foreach ( $result->products as $product ) {
			try {
				$product = $this->editable_product( $product->get_id() );
			} catch ( InvalidArgumentException $error ) {
				continue;
			}
			$variation = $product->is_type( 'variation' );
			$rows[]    = array(
				'id'            => (int) $product->get_id(),
				'name'          => (string) $product->get_name(),
				'parentId'      => (int) $product->get_parent_id(),
				'variation'     => $variation,
				'hasVariations' => $product->is_type( 'variable' ),
				'values'        => $this->measurements( $product ),
				'inherited'     => $variation ? $this->measurements( wc_get_product( $product->get_parent_id() ) ) : array_fill_keys( self::FIELDS, '' ),
			);
		}
		return new ServiceResponse(
			array(
				'rows'  => $rows,
				'page'  => $page,
				'pages' => (int) $result->max_num_pages,
				'total' => (int) $result->total,
				'units' => array(
					'weight'    => (string) get_option( 'woocommerce_weight_unit', 'kg' ),
					'dimension' => (string) get_option( 'woocommerce_dimension_unit', 'cm' ),
				),
				'format' => array(
					'decimal'  => function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.',
					'thousand' => function_exists( 'wc_get_price_thousand_separator' ) ? wc_get_price_thousand_separator() : ',',
				),
			),
			'',
			200
		);
	}

	/** Validate the entire batch before invoking any setters or writes. */
	public function save_products( $json ): ServiceResponse {
		if ( ! is_string( $json ) || strlen( $json ) > 65536 ) {
			throw new InvalidArgumentException( esc_html__( 'Invalid product updates.', 'kiriminaja-official' ) );
		}
		$rows = json_decode( $json );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $rows ) || count( $rows ) > 50 || empty( $rows ) ) {
			throw new InvalidArgumentException( esc_html__( 'Provide between 1 and 50 product updates.', 'kiriminaja-official' ) );
		}
		$updates = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->id, $row->values ) || ! is_object( $row->values ) || array_diff( array_keys( get_object_vars( $row ) ), array( 'id', 'values' ) ) ) {
				throw new InvalidArgumentException( esc_html__( 'Invalid product update.', 'kiriminaja-official' ) );
			}
			$id = $this->positive_integer( $row->id );
			if ( isset( $updates[ $id ] ) ) {
				throw new InvalidArgumentException( esc_html__( 'Duplicate product update.', 'kiriminaja-official' ) );
			}
			$product = $this->editable_product( $id );
			$values  = get_object_vars( $row->values );
			if ( empty( $values ) || array_diff( array_keys( $values ), self::FIELDS ) ) {
				throw new InvalidArgumentException( esc_html__( 'Invalid measurement fields.', 'kiriminaja-official' ) );
			}
			foreach ( $values as $field => $value ) {
				$values[ $field ] = $this->decimal( $value );
			}
			$updates[ $id ] = array( 'product' => $product, 'values' => $values );
		}
		foreach ( $updates as $update ) {
			foreach ( $update['values'] as $field => $value ) {
				$update['product']->{ 'set_' . $field }( $value );
			}
			$update['product']->save();
		}
		return new ServiceResponse( array( 'saved' => array_keys( $updates ) ), '', 200 );
	}

	/** Reject arbitrary posts, unsupported types, unpublished and virtual families. */
	private function editable_product( int $id ): WC_Product {
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product || 'publish' !== $product->get_status( 'edit' ) || $product->get_virtual( 'edit' ) || ! $product->is_type( array( 'simple', 'variable', 'variation' ) ) || get_post_type( $id ) !== ( $product->is_type( 'variation' ) ? 'product_variation' : 'product' ) ) {
			throw new InvalidArgumentException( esc_html__( 'Product is not available for shipping setup.', 'kiriminaja-official' ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			throw new InvalidArgumentException( esc_html__( 'Insufficient product permissions.', 'kiriminaja-official' ), 403 );
		}
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent instanceof WC_Product || ! $parent->is_type( 'variable' ) ) {
				throw new InvalidArgumentException( esc_html__( 'Invalid variation parent.', 'kiriminaja-official' ) );
			}
			$this->editable_product( (int) $parent->get_id() );
		}
		return $product;
	}

	private function measurements( WC_Product $product ): array {
		$values = array();
		foreach ( self::FIELDS as $field ) {
			$values[ $field ] = (string) $product->{ 'get_' . $field }( 'edit' );
		}
		return $values;
	}

	private function positive_integer( $value ): int {
		if ( ( ! is_int( $value ) && ! is_string( $value ) ) || ! preg_match( '/^[1-9][0-9]*$/D', (string) $value ) || false === filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) ) {
			throw new InvalidArgumentException( esc_html__( 'Invalid product or page ID.', 'kiriminaja-official' ) );
		}
		return (int) $value;
	}

	private function decimal( $value ): string {
		if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
			throw new InvalidArgumentException( esc_html__( 'Invalid product measurement.', 'kiriminaja-official' ) );
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		// Validate before WooCommerce's formatter, which otherwise strips nonnumeric characters.
		if ( ! preg_match( '/^(?:[0-9]+(?:[.,][0-9]*)?|[.,][0-9]+)$/D', $value ) ) {
			throw new InvalidArgumentException( esc_html__( 'Measurements must be positive decimal numbers or blank.', 'kiriminaja-official' ) );
		}
		$value = (string) wc_format_decimal( str_replace( ',', '.', sanitize_text_field( $value ) ) );
		if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || (float) $value <= 0 ) {
			throw new InvalidArgumentException( esc_html__( 'Measurements must be positive decimal numbers or blank.', 'kiriminaja-official' ) );
		}
		return $value;
	}
}
