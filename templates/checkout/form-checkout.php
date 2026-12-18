<?php
/**
 * Repejo's checkout page, in place of WooCommerce's checkout/form-checkout.php.
 * WooCommerce's form stays: its billing fields and payment methods are hidden
 * and filled in by checkout-form.js, and its order review is the summary
 * beside <repejo-checkout-form>.
 *
 * @package Repejo\WooCommerce
 * @var WC_Checkout $checkout
 */

use Repejo\WooCommerce\Checkout\CheckoutPage;
use Repejo\WooCommerce\Checkout\Element;
use Repejo\WooCommerce\Checkout\Extras;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_before_checkout_form', $checkout );

if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) );
	return;
}

$repejo_element = CheckoutPage::element_attributes();
?>

<div class="repejo-checkout-page">
	<div class="repejo-checkout-page__form">
		<repejo-checkout-form
			checkout="<?php echo esc_attr( $repejo_element['checkout'] ); ?>"
			host="<?php echo esc_attr( $repejo_element['host'] ); ?>"
			locale="<?php echo esc_attr( $repejo_element['locale'] ); ?>"
			amount="<?php echo esc_attr( $repejo_element['amount'] ); ?>"
			currency="<?php echo esc_attr( $repejo_element['currency'] ); ?>"
		></repejo-checkout-form>
	</div>

	<form name="checkout" method="post" class="checkout woocommerce-checkout repejo-checkout-page__summary" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php echo esc_attr__( 'Ordersammanställning', 'repejo-woocommerce' ); ?>">
		<input type="hidden" name="<?php echo esc_attr( CheckoutPage::POSTED_MARKER ); ?>" value="1" />
		<input type="hidden" name="<?php echo esc_attr( Extras::POSTED_METHOD ); ?>" value="" />

		<?php if ( $checkout->get_checkout_fields() ) : ?>
			<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>
			<div class="col2-set" id="customer_details" hidden>
				<div class="col-1">
					<?php do_action( 'woocommerce_checkout_billing' ); ?>
				</div>
				<div class="col-2">
					<?php do_action( 'woocommerce_checkout_shipping' ); ?>
				</div>
			</div>
			<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>
		<h3 id="order_review_heading"><?php esc_html_e( 'Din beställning', 'repejo-woocommerce' ); ?></h3>
		<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
		<div id="order_review" class="woocommerce-checkout-review-order">
			<?php do_action( 'woocommerce_checkout_order_review' ); ?>
		</div>
		<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
		<?php echo Element::amount_html( (string) WC()->cart->get_total( 'edit' ), get_woocommerce_currency() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</form>
</div>

<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>
