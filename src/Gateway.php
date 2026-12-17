<?php
/**
 * What the three Repejo payment gateways share. Each one locks the
 * <repejo-payment> element to its method; creating the payment session,
 * the webhook and the order handling are the same for all three.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

use Repejo\WooCommerce\Checkout\Element;
use Repejo\WooCommerce\Order\PaymentError;
use Repejo\WooCommerce\Order\PaymentSessions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

abstract class Gateway extends \WC_Payment_Gateway {

	/**
	 * The method the element is locked to: card, swish or invoice.
	 *
	 * @var string
	 */
	protected $repejo_method;

	public function __construct( string $method, string $method_title, string $method_description ) {
		$this->repejo_method      = $method;
		$this->id                 = Settings::gateway_id( $method );
		$this->has_fields         = true;
		$this->method_title       = $method_title;
		$this->method_description = $method_description;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title             = $this->get_option( 'title' );
		$this->description       = $this->get_option( 'description' );
		$this->order_button_text = Settings::get( 'order_button_text' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	/**
	 * The settings every gateway has: on or off, and what the buyer sees.
	 *
	 * @param string $enable_label Label of the enable checkbox.
	 * @param string $title        Default name in the checkout.
	 * @return array<string, array<string, mixed>>
	 */
	protected function checkout_fields( string $enable_label, string $title ): array {
		return array(
			'enabled'     => array(
				'title'   => __( 'Aktivera', 'repejo-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => $enable_label,
				'default' => 'no',
			),
			'title'       => array(
				'title'   => __( 'Namn i kassan', 'repejo-woocommerce' ),
				'type'    => 'text',
				'default' => $title,
			),
			'description' => array(
				'title'   => __( 'Beskrivning i kassan', 'repejo-woocommerce' ),
				'type'    => 'textarea',
				'default' => '',
			),
		);
	}

	public function is_available(): bool {
		if ( ! parent::is_available() ) {
			return false;
		}

		return '' !== Settings::get( 'api_token' ) && '' !== Settings::get( 'checkout_id' ) && '' !== Settings::get( 'short_code' );
	}

	public function payment_fields(): void {
		$description = $this->get_description();
		if ( '' !== $description ) {
			echo wp_kses_post( wpautop( wptexturize( $description ) ) );
		}

		$slot = sprintf( '<div class="repejo-slot" data-repejo-gateway="%s">', esc_attr( $this->id ) );

		if ( is_checkout_pay_page() ) {
			$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
			if ( $order instanceof \WC_Order ) {
				echo $slot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				Element::render( (string) $order->get_total(), (string) $order->get_currency(), $this->repejo_method );
				echo '</div>';
			}
			return;
		}

		// The element itself is rendered once, outside #payment, and laid
		// over the chosen gateway's slot: WooCommerce replaces #payment on
		// every update_order_review, which would destroy an element inside it.
		echo $slot . Element::focus_guard( 'slot' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @param int $order_id Order id.
	 * @return array<string, mixed>
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return array( 'result' => 'failure' );
		}

		if ( ! wp_doing_ajax() ) {
			wc_add_notice( __( 'Betalningen kräver JavaScript. Aktivera JavaScript och försök igen.', 'repejo-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		try {
			$pay = PaymentSessions::from_settings()->start( $order );
		} catch ( PaymentError $e ) {
			wc_add_notice( $e->getMessage(), 'error', '' === $e->field() ? array() : array( 'id' => $e->field() ) );
			return array( 'result' => 'failure' );
		}

		if ( null === $pay ) {
			return array(
				'result'   => 'success',
				'redirect' => $order->get_checkout_order_received_url(),
			);
		}

		// WooCommerce sets location to the redirect; a hash keeps the buyer on
		// the page while the checkout script calls pay() with the session.
		return array(
			'result'   => 'success',
			'redirect' => '#repejo-pay',
			'repejo'   => $pay,
		);
	}
}
