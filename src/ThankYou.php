<?php
/**
 * Order-received page: when the order is not paid yet, asks Repejo how the
 * payment went and tells the buyer.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

use Repejo\WooCommerce\Order\PaymentSessions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ThankYou {

	public function register(): void {
		add_action( 'woocommerce_before_thankyou', array( $this, 'render' ) );
	}

	/**
	 * @param int $order_id Order id.
	 */
	public function render( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || ! Settings::is_gateway( (string) $order->get_payment_method() ) || $order->is_paid() ) {
			return;
		}

		$status = 'on-hold' === $order->get_status() ? 'awaiting_payment' : PaymentSessions::from_settings()->sync( $order );
		$order  = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || $order->is_paid() ) {
			return;
		}

		if ( 'on-hold' === $order->get_status() ) {
			$this->notice( 'message', __( 'Tack! Vi skickar fakturan till din e-postadress.', 'repejo-woocommerce' ) );
			return;
		}

		if ( 'processing' === $status || ( 'created' === $status && ! $this->returned_with_failure() ) ) {
			$this->notice( 'info', __( 'Betalningen behandlas. Du får en bekräftelse via e-post när den är klar.', 'repejo-woocommerce' ) );
			return;
		}

		if ( '' === $status ) {
			$this->notice( 'info', __( 'Vi kunde inte kontrollera betalningen just nu. Du får en bekräftelse via e-post när den är klar.', 'repejo-woocommerce' ) );
			return;
		}

		$this->notice(
			'error',
			__( 'Betalningen genomfördes inte.', 'repejo-woocommerce' ),
			$order->needs_payment() ? $order->get_checkout_payment_url() : ''
		);
	}

	/**
	 * Card 3-D Secure and wallet redirects come back with redirect_status;
	 * Repejo's own return may add repejo_status.
	 */
	private function returned_with_failure(): bool {
		foreach ( array( 'redirect_status', 'repejo_status' ) as $param ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$value = isset( $_GET[ $param ] ) ? sanitize_key( wp_unslash( $_GET[ $param ] ) ) : '';
			if ( in_array( $value, array( 'failed', 'canceled', 'cancelled' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	private function notice( string $type, string $message, string $retry_url = '' ): void {
		echo '<div class="woocommerce-' . esc_attr( 'error' === $type ? 'error' : 'info' ) . ' repejo-thankyou-notice" role="alert">';
		echo esc_html( $message );
		if ( '' !== $retry_url ) {
			printf( ' <a class="button" href="%s">%s</a>', esc_url( $retry_url ), esc_html__( 'Försök betala igen', 'repejo-woocommerce' ) );
		}
		echo '</div>';
	}
}
