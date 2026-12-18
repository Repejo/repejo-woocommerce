<?php
/**
 * The Repejo element on the order-pay page, the cart total as a checkout
 * fragment for Repejo's checkout page, and the order-pay AJAX call.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

use Repejo\WooCommerce\Order\Meta;
use Repejo\WooCommerce\Order\OrderLock;
use Repejo\WooCommerce\Order\PaymentError;
use Repejo\WooCommerce\Order\PaymentSessions;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ClassicCheckout {

	public const ELEMENT_HANDLE = 'repejo-checkout-element';
	public const PAY_ORDER_AJAX = 'repejo_pay_order';

	private const KEPT    = 'kept';
	private const DROPPED = 'dropped';
	private const PAID    = 'paid';

	public function register(): void {
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'amount_fragment' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( $this, 'element_tag' ), 10, 2 );
		add_action( 'wc_ajax_' . self::PAY_ORDER_AJAX, array( $this, 'pay_order' ) );
	}

	/**
	 * The ids of the Repejo gateways the checkout offers now.
	 *
	 * @return string[]
	 */
	private function available(): array {
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();

		return array_values( array_filter( array_keys( $gateways ), array( Settings::class, 'is_gateway' ) ) );
	}

	private function active(): bool {
		return array() !== $this->available();
	}

	/**
	 * @param array<string, string> $fragments
	 * @return array<string, string>
	 */
	public function amount_fragment( $fragments ): array {
		$fragments = is_array( $fragments ) ? $fragments : array();
		if ( WC()->cart ) {
			$fragments['#repejo-amount'] = Element::amount_html( (string) WC()->cart->get_total( 'edit' ), get_woocommerce_currency() );
		}

		return $fragments;
	}

	public function enqueue(): void {
		if ( ! is_checkout_pay_page() || ! $this->active() ) {
			return;
		}

		wp_enqueue_script( self::ELEMENT_HANDLE, Settings::base_url() . '/assets/checkout.js', array(), null, array( 'strategy' => 'defer', 'in_footer' => false ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'repejo-wc', REPEJO_WC_URL . 'assets/css/checkout.css', array(), REPEJO_WC_VERSION );
		wp_enqueue_script( 'repejo-wc-element', REPEJO_WC_URL . 'assets/js/element.js', array(), REPEJO_WC_VERSION, true );
		wp_enqueue_script( 'repejo-wc-order-pay', REPEJO_WC_URL . 'assets/js/order-pay.js', array( 'jquery', 'jquery-blockui', 'repejo-wc-element' ), REPEJO_WC_VERSION, true );

		$params = array(
			'gateways' => array_flip( Settings::GATEWAYS ),
			'i18n'    => array(
				'notLoaded'  => __( 'Betalningen kunde inte laddas. Ladda om sidan och försök igen.', 'repejo-woocommerce' ),
				'payFailed'  => __( 'Betalningen genomfördes inte. Försök igen eller välj ett annat betalsätt.', 'repejo-woocommerce' ),
				'incomplete' => __( 'Fyll i betaluppgifterna.', 'repejo-woocommerce' ),
				'required'   => __( 'obligatoriskt', 'repejo-woocommerce' ),
			),
		);
		$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		if ( $order instanceof \WC_Order ) {
			$params = array_merge(
				$params,
				OrderPayAccess::order_params(
					OrderPayAccess::check_order( $order, $key, true ),
					array(
						'ajaxUrl' => \WC_AJAX::get_endpoint( self::PAY_ORDER_AJAX ),
						'nonce'   => wp_create_nonce( self::PAY_ORDER_AJAX ),
						'orderId' => $order->get_id(),
						'key'     => $order->get_order_key(),
						'company' => self::invoice_details( $order ),
					)
				)
			);
		}
		wp_localize_script( 'repejo-wc-order-pay', 'repejoWc', $params );
	}

	/**
	 * The element's invoiceDetails for a company order, null otherwise.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function invoice_details( \WC_Order $order ): ?array {
		if ( 'yes' !== $order->get_meta( Meta::IS_COMPANY ) ) {
			return null;
		}

		return array(
			'company_name'        => $order->get_billing_company(),
			'organisation_number' => (string) $order->get_meta( Meta::ORGANISATION_NUMBER ),
			'invoice_email'       => $order->get_billing_email(),
			'invoice_reference'   => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'invoice_address'     => array(
				'street'  => trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ),
				'zip'     => $order->get_billing_postcode(),
				'city'    => $order->get_billing_city(),
				'country' => $order->get_billing_country(),
			),
		);
	}

	/**
	 * Repejo's checkout.js is a classic script: it reads its own
	 * data-host through document.currentScript, which a module script lacks,
	 * and Repejo serves it without CORS headers, which a module script needs.
	 *
	 * @param string $tag    Script tag.
	 * @param string $handle Script handle.
	 */
	public function element_tag( $tag, $handle ): string {
		if ( self::ELEMENT_HANDLE !== $handle ) {
			return (string) $tag;
		}

		return (string) preg_replace( '/<script\b/', '<script data-host="' . esc_attr( Settings::base_url() ) . '"', (string) $tag, 1 );
	}

	/**
	 * Order-pay page: starts a payment session for an existing order.
	 */
	public function pay_order(): void {
		check_ajax_referer( self::PAY_ORDER_AJAX, 'nonce' );

		$order_id   = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$key        = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		$gateway_id = isset( $_POST['payment_method'] ) ? sanitize_key( wp_unslash( $_POST['payment_method'] ) ) : '';
		$order      = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order || ! Settings::is_gateway( $gateway_id ) ) {
			wp_send_json( array( 'result' => 'failure', 'message' => __( 'Ordern kan inte betalas.', 'repejo-woocommerce' ) ), 400 );
		}
		switch ( OrderPayAccess::check_order( $order, $key ) ) {
			case OrderPayAccess::WRONG_KEY:
			case OrderPayAccess::NOT_OWNER:
			case OrderPayAccess::VERIFY_EMAIL:
				wp_send_json( array( 'result' => 'failure', 'message' => __( 'Ordern kan inte betalas.', 'repejo-woocommerce' ) ), 403 );
				break;
			case OrderPayAccess::LOG_IN:
				wp_send_json( array( 'result' => 'failure', 'message' => __( 'Logga in för att betala ordern.', 'repejo-woocommerce' ) ), 403 );
				break;
			case OrderPayAccess::ALLOWED:
				break;
		}
		if ( ! $order->needs_payment() ) {
			wp_send_json( array( 'result' => 'failure', 'message' => __( 'Ordern kan inte betalas.', 'repejo-woocommerce' ) ), 400 );
		}

		$gateways = WC()->payment_gateways()->payment_gateways();
		$order->set_payment_method( $gateways[ $gateway_id ] ?? $gateway_id );
		$order->save();

		try {
			$dropped = OrderLock::run(
				$order->get_id(),
				static function ( \WC_Order $fresh ) use ( $gateway_id ): string {
					return self::drop_stale_cost( $fresh, $gateway_id );
				}
			);
			if ( self::PAID === $dropped ) {
				wp_send_json( array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() ) );
			}
			if ( self::DROPPED === $dropped ) {
				wc_add_notice( __( 'Transaktionskostnaden gällde ett annat betalsätt och är borttagen. Kontrollera beloppet och betala igen.', 'repejo-woocommerce' ), 'notice' );
				wp_send_json( array( 'result' => 'success', 'redirect' => $order->get_checkout_payment_url() ) );
			}

			$pay = PaymentSessions::from_settings()->start( $order );
		} catch ( PaymentError $e ) {
			wp_send_json( array( 'result' => 'failure', 'message' => $e->getMessage() ), 502 );
		}

		if ( null === $pay ) {
			wp_send_json( array( 'result' => 'success', 'redirect' => $order->get_checkout_order_received_url() ) );
		}

		wp_send_json( array( 'result' => 'success', 'repejo' => $pay ) );
	}

	/**
	 * Removes a covered transaction cost that was quoted for another method
	 * than the one the buyer pays with now. The previous payment session is
	 * ended first, so it cannot be paid at the old amount; when it is paid
	 * already the cost stays.
	 *
	 * @return string KEPT, DROPPED or PAID.
	 * @throws PaymentError When the previous session may still be paid.
	 */
	private static function drop_stale_cost( \WC_Order $order, string $gateway_id ): string {
		$cost_items = array();
		foreach ( $order->get_items( 'fee' ) as $item_id => $item ) {
			if ( 'transaction_cost' === $item->get_meta( Meta::LINE ) ) {
				$cost_items[] = $item_id;
			}
		}

		if ( ! CheckoutPageDecision::drop_cost_on_order_pay( array() !== $cost_items, (string) $order->get_meta( Meta::CHOSEN_METHOD ), $gateway_id ) ) {
			return self::KEPT;
		}
		if ( ! PaymentSessions::from_settings()->end_previous_attempt( $order ) ) {
			return self::PAID;
		}

		foreach ( $cost_items as $item_id ) {
			$order->remove_item( $item_id );
		}
		$order->delete_meta_data( Meta::CHOSEN_METHOD );
		$order->calculate_totals( false );
		$order->add_order_note( __( 'Transaktionskostnaden togs bort: köparen bytte betalsätt på sidan Betala för order.', 'repejo-woocommerce' ) );
		$order->save();

		return self::DROPPED;
	}
}
