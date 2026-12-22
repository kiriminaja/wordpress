<?php
/**
 * Shipping Methods Display
 *
 * In 2.1 we show methods per package. This allows for multiple methods per order if so desired.
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/cart/cart-shipping.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 10.8.0
 *
 * @var string $kiriof_formatted_destination
 * @var bool $kiriof_has_calculated_shipping
 * @var bool $kiriof_show_shipping_calculator
 * @var string $kiriof_calculator_text
 * @var string $package_name
 * @var string $package_details
 * @var array $available_methods
 * @var string $chosen_method
 * @var int $index
 * @var bool $show_package_details
 * @var mixed $formatted_destination
 * @var mixed $has_calculated_shipping
 * @var mixed $package
 */

defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce template variables
$kiriof_formatted_destination    = isset( $formatted_destination ) ? $formatted_destination : WC()->countries->get_formatted_address( $package['destination'], ', ' );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce template variables
$kiriof_has_calculated_shipping  = ! empty( $has_calculated_shipping );
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce template variables
$kiriof_show_shipping_calculator = ! empty( $show_shipping_calculator );
$kiriof_calculator_text          = '';
$kiriof_is_cart_totals_shipping  = is_cart() || ! empty( $GLOBALS['kiriof_rendering_cart_totals_shipping'] );
$kiriof_package_title            = $kiriof_is_cart_totals_shipping ? esc_html__( 'Ship To', 'kiriminaja-official' ) : $package_name;
$kiriof_shipment_title           = $kiriof_is_cart_totals_shipping ? esc_html__( 'Shipment', 'kiriminaja-official' ) : $package_name;
$kiriof_cart_has_destination     = ! $kiriof_is_cart_totals_shipping || ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session && WC()->session->get( 'destination_id' ) );
if ( $kiriof_is_cart_totals_shipping ) {
	$kiriof_cart_presentation = array();
	$kiriof_cart_rate_meta = ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session )
		? (array) WC()->session->get( 'kiriof_shipping_coupon_rate_meta', array() ) : array();
	if ( $kiriof_cart_has_destination ) {
		foreach ( (array) $available_methods as $kiriof_cart_rate ) {
			if ( $kiriof_cart_rate->id === $chosen_method ) {
				$kiriof_cart_presentation = \KiriminAjaOfficial\Services\RateChoicePresentation::forRate( $kiriof_cart_rate, $kiriof_cart_rate_meta );
				break;
			}
		}
	}
	?>
<tr class="woocommerce-shipping-totals shipping kiriof-cart-shipment-row">
	<th scope="row"><?php esc_html_e( 'Shipment', 'kiriminaja-official' ); ?></th>
	<td data-title="<?php esc_attr_e( 'Shipment', 'kiriminaja-official' ); ?>">
		<?php if ( $kiriof_cart_presentation ) : ?>
			<span class="kiriof-cart-shipment-label"><?php echo esc_html( $kiriof_cart_presentation['label'] ); ?></span>
			<span class="kiriof-cart-shipment-price"><?php echo esc_html( $kiriof_cart_presentation['price'] ); ?></span>
		<?php else : ?>
			<?php esc_html_e( 'Choose shipping at checkout.', 'kiriminaja-official' ); ?>
		<?php endif; ?>
	</td>
</tr>
	<?php
	return;
}
?>
<tr data-kiriof-package-index="<?php echo esc_attr( $index ); ?>" class="woocommerce-shipping-totals shipping">
	<th><?php echo wp_kses_post( $kiriof_package_title ); ?></th>
	<td data-title="<?php echo esc_attr( $kiriof_package_title ); ?>">
		<?php
        if ( ! $kiriof_has_calculated_shipping || ! $kiriof_formatted_destination ){
			if ( is_cart() && 'no' === get_option( 'woocommerce_enable_shipping_calc' ) ) {
				echo wp_kses_post( apply_filters( 'woocommerce_shipping_not_enabled_on_cart_html', __( 'Shipping costs are calculated during checkout.', 'kiriminaja-official' ) ) );
			} else {
				echo wp_kses_post( apply_filters( 'woocommerce_shipping_may_be_available_html', '' ) );
			}
		}else {
			$kiriof_calculator_text = esc_html__( 'Enter a different address', 'kiriminaja-official' );
		}
		?>

		<?php if ( $show_package_details ) : ?>
			<?php echo '<p class="woocommerce-shipping-contents"><small>' . esc_html( $package_details ) . '</small></p>'; ?>
		<?php endif; ?>

		<?php if ( $kiriof_show_shipping_calculator ) : ?>
			<?php woocommerce_shipping_calculator( $kiriof_calculator_text ); ?>
		<?php endif; ?>

        <?php 
		if ( $kiriof_cart_has_destination && ! empty( $available_methods ) && is_array( $available_methods ) ) :
			$kiriof_explicit_chosen_methods = ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session )
				? (array) WC()->session->get( 'kiriof_chosen_shipping_methods', array() )
				: array();
			$kiriof_display_chosen_method  = ( $kiriof_is_cart_totals_shipping && empty( $kiriof_explicit_chosen_methods[ $index ] ) ) ? '' : $chosen_method;
			if ( $kiriof_is_cart_totals_shipping ) :
				?>
	</td>
</tr>
<tr class="woocommerce-shipping-totals shipping kiriof-cart-shipment-row">
	<th><?php echo wp_kses_post( $kiriof_shipment_title ); ?></th>
	<td data-title="<?php echo esc_attr( $kiriof_shipment_title ); ?>">
				<?php
			endif;
			// Coupon pricing meta is stored in session (not on WC_Shipping_Rate) to avoid
			// block checkout themes rendering raw meta values in the Order Summary.
			$kiriof_session_rate_meta = ( function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session )
				? (array) WC()->session->get( 'kiriof_shipping_coupon_rate_meta', array() )
				: array();
			$kiriof_get_shipping_method_label_html = static function ( $kiriof_method ) use ( $kiriof_session_rate_meta ) {
				$kiriof_method_label_html = wp_kses_post( wc_cart_totals_shipping_method_label( $kiriof_method ) );
				$kiriof_rate_meta         = $kiriof_session_rate_meta[ $kiriof_method->id ] ?? array();
				$kiriof_original_cost     = (float) ( $kiriof_rate_meta['original_cost'] ?? 0.0 );
				$kiriof_discount_amount   = (float) ( $kiriof_rate_meta['discount_amount'] ?? 0.0 );
				$kiriof_badge             = (string) ( $kiriof_rate_meta['badge'] ?? '' );
				$kiriof_notice            = (string) ( $kiriof_rate_meta['notice'] ?? '' );
				$kiriof_current_cost      = isset( $kiriof_method->cost ) ? (float) $kiriof_method->cost : 0.0;

				if ( method_exists( $kiriof_method, 'get_meta' ) ) {
					if ( 0.0 === $kiriof_original_cost ) {
						$kiriof_original_cost = (float) $kiriof_method->get_meta( 'kiriof_shipping_coupon_original_cost', true );
					}
					if ( 0.0 === $kiriof_discount_amount ) {
						$kiriof_discount_amount = max( 0.0, (float) $kiriof_method->get_meta( 'kiriof_shipping_coupon_discount_amount', true ) );
					}
					if ( '' === $kiriof_badge ) {
						$kiriof_badge = (string) $kiriof_method->get_meta( 'kiriof_shipping_coupon_badge', true );
					}
					if ( '' === $kiriof_notice ) {
						$kiriof_notice = (string) $kiriof_method->get_meta( 'kiriof_shipping_coupon_notice', true );
					}
				}

				if ( $kiriof_discount_amount > 0 && $kiriof_original_cost > $kiriof_current_cost ) {
					$kiriof_method_label_html = esc_html( (string) $kiriof_method->get_label() );
					if ( '' !== $kiriof_badge ) {
						$kiriof_method_label_html .= ' <span class="kiriof-shipping-rate-badge">' . esc_html( $kiriof_badge ) . '</span>';
					}

					$kiriof_method_label_html .= '<span class="kiriof-shipping-rate-pricing">';
					$kiriof_method_label_html .= '<del class="kiriof-shipping-rate-original">' . wp_kses_post( wc_price( $kiriof_original_cost ) ) . '</del>';
					$kiriof_method_label_html .= '<ins class="kiriof-shipping-rate-discounted">' . wp_kses_post( wc_price( $kiriof_current_cost ) ) . '</ins>';
					$kiriof_method_label_html .= '</span>';
					$kiriof_method_label_html .= '<span class="kiriof-shipping-rate-savings">';
					$kiriof_method_label_html .= sprintf(
						/* translators: %s discount amount. */
						esc_html__( 'Save %s', 'kiriminaja-official' ),
						wp_strip_all_tags( wc_price( $kiriof_discount_amount ) )
					);
					$kiriof_method_label_html .= '</span>';
				} elseif ( '' !== $kiriof_notice ) {
					$kiriof_method_label_html = esc_html( (string) $kiriof_method->get_label() );
					$kiriof_method_label_html .= '<span class="kiriof-shipping-rate-pricing"><span class="amount">' . wp_kses_post( wc_price( $kiriof_current_cost ) ) . '</span></span>';
					$kiriof_method_label_html .= '<span class="kiriof-shipping-rate-note">' . esc_html( $kiriof_notice ) . '</span>';
				}

				return wp_kses_post( $kiriof_method_label_html );
			};
			// The dropdown replaces the native list, so use it only for our own rates: other
			// providers add markup after their rates that would appear a second time.
			$kiriof_use_classic_shipping_select = ! empty( $available_methods );
			foreach ( $available_methods as $kiriof_owned_check ) {
				if ( 1 !== preg_match( '/^kiriminaja-(official|instant)/', (string) $kiriof_owned_check->id ) ) {
					$kiriof_use_classic_shipping_select = false;
					break;
				}
			}
		?>
			<?php if ( $kiriof_use_classic_shipping_select ) : ?>
				<div class="kiriof-classic-shipping-method-select-wrap">
					<select
						id="kiriof_shipping_method_select_<?php echo esc_attr( $index ); ?>"
						class="wc-enhanced-select kiriof-classic-shipping-method-select"
						data-index="<?php echo esc_attr( $index ); ?>"
						aria-label="<?php echo esc_attr( $kiriof_shipment_title ); ?>"
					>
						<?php if ( empty( $kiriof_display_chosen_method ) ) : ?>
							<option value="" selected="selected" disabled="disabled"><?php esc_html_e( 'Select Option', 'kiriminaja-official' ); ?></option>
						<?php endif; ?>
							<?php foreach ( $available_methods as $kiriof_shipping_method ) : ?>
								<?php
								$kiriof_option_label = html_entity_decode( wp_strip_all_tags( $kiriof_get_shipping_method_label_html( $kiriof_shipping_method ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );
								$kiriof_option_courier = class_exists( \KiriminAjaOfficial\Services\CourierLogoAssets::class )
									? \KiriminAjaOfficial\Services\CourierLogoAssets::forRate( $kiriof_shipping_method )
									: '';
								$kiriof_option_presentation = class_exists( \KiriminAjaOfficial\Services\RateChoicePresentation::class )
									? \KiriminAjaOfficial\Services\RateChoicePresentation::forRate( $kiriof_shipping_method, $kiriof_session_rate_meta )
									: array();
								?>
								<option value="<?php echo esc_attr( $kiriof_shipping_method->id ); ?>" data-courier="<?php echo esc_attr( $kiriof_option_courier ); ?>"
									<?php foreach ( $kiriof_option_presentation as $kiriof_attribute => $kiriof_attribute_value ) : ?>
										data-<?php echo esc_attr( $kiriof_attribute ); ?>="<?php echo esc_attr( $kiriof_attribute_value ); ?>"
									<?php endforeach; ?>
									<?php selected( $kiriof_shipping_method->id, $kiriof_display_chosen_method ); ?>>
									<?php echo esc_html( trim( preg_replace( '/\s+/', ' ', $kiriof_option_label ) ) ); ?>
								</option>
							<?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>

			<ul id="shipping_method" class="woocommerce-shipping-methods kiriof-shipping-methods-list<?php echo $kiriof_use_classic_shipping_select ? ' kiriof-shipping-methods-list--enhanced' : ''; ?>">
				<?php foreach ( $available_methods as $kiriof_method ) : ?>
					<li class="kiriof-shipping-method-item">
						<?php
						$kiriof_method_label_html = $kiriof_get_shipping_method_label_html( $kiriof_method );

						if ( 1 < count( $available_methods ) ) {
							printf( '<input type="radio" name="shipping_method[%1$d]" data-index="%1$d" id="shipping_method_%1$d_%2$s" value="%3$s" class="shipping_method kiriof-shipping-method-input" %4$s />', absint( $index ), esc_attr( sanitize_title( $kiriof_method->id ) ), esc_attr( $kiriof_method->id ), checked( $kiriof_method->id, $kiriof_display_chosen_method, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							// WPCS: XSS ok.
						} else {
							printf( '<input type="radio" name="shipping_method[%1$d]" data-index="%1$d" id="shipping_method_%1$d_%2$s" value="%3$s" class="shipping_method kiriof-shipping-method-input" %4$s />', absint( $index ), esc_attr( sanitize_title( $kiriof_method->id ) ), esc_attr( $kiriof_method->id ), checked( $kiriof_method->id, $kiriof_display_chosen_method, false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							// WPCS: XSS ok.
						}
						printf( '<label class="kiriof-shipping-method-label" for="shipping_method_%1$s_%2$s">%3$s</label>', absint( $index ), esc_attr( sanitize_title( $kiriof_method->id ) ), $kiriof_method_label_html ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above via wp_kses_post.
						echo '<div class="kiriof-shipping-method-extensions">';
						do_action( 'woocommerce_after_shipping_rate', $kiriof_method, $index );
						echo '</div>';
						?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( is_cart() ) : ?>
				<p class="woocommerce-shipping-destination" style="display:none;">
					<?php
					if ( $kiriof_formatted_destination ) {
						// Translators: $s shipping destination.
						printf( esc_html__( 'Shipping to %s.', 'kiriminaja-official' ) . ' ', '<strong>' . esc_html( $kiriof_formatted_destination ) . '</strong>' );
						$kiriof_calculator_text = esc_html__( 'Change address', 'kiriminaja-official' );
					} else {
						echo wp_kses_post( apply_filters( 'woocommerce_shipping_estimate_html', __( 'Shipping options will be updated during checkout.', 'kiriminaja-official' ) ) );
					}
					?>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	</td>
</tr>
<?php
// Read-only checkout totals stay with Woo's refreshed fragment, not the relocated controls.
if ( ! $kiriof_is_cart_totals_shipping && ! empty( $available_methods ) ) :
	$kiriof_summary_presentation = array();
	foreach ( $available_methods as $kiriof_summary_rate ) {
		if ( $kiriof_summary_rate->id === $chosen_method ) {
			$kiriof_summary_presentation = \KiriminAjaOfficial\Services\RateChoicePresentation::forRate( $kiriof_summary_rate, $kiriof_session_rate_meta ?? array() );
			break;
		}
	}
	if ( ! empty( $kiriof_summary_presentation ) ) :
		?>
<tr class="kiriof-classic-shipping-summary kiriof-classic-shipping-summary-options" data-kiriof-summary-package="<?php echo esc_attr( $index ); ?>" hidden>
	<th scope="row"><?php esc_html_e( 'Shipping Options', 'kiriminaja-official' ); ?></th>
	<td data-title="<?php echo esc_attr( __( 'Shipping Options', 'kiriminaja-official' ) ); ?>"><?php echo esc_html( $kiriof_summary_presentation['label'] ); ?></td>
</tr>
<tr class="kiriof-classic-shipping-summary kiriof-classic-shipping-summary-cost" data-kiriof-summary-package="<?php echo esc_attr( $index ); ?>" hidden>
	<th scope="row"><?php esc_html_e( 'Shipping Cost', 'kiriminaja-official' ); ?></th>
	<td data-title="<?php echo esc_attr( __( 'Shipping Cost', 'kiriminaja-official' ) ); ?>"><?php echo esc_html( $kiriof_summary_presentation['price'] ); ?></td>
</tr>
		<?php
	endif;
endif;
?>
