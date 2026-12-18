<?php
/**
 * When Repejo's checkout page replaces WooCommerce's checkout form, where an
 * order is paid, and what a covered transaction cost does on the order-pay
 * page. Pure: CheckoutPage and the gateways feed it WooCommerce's state.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CheckoutPageDecision {

	public const CHECKOUT       = 'checkout';
	public const ORDER_PAY      = 'order_pay';
	public const ORDER_RECEIVED = 'order_received';
	public const OTHER          = 'other';

	public const PAY_HERE         = 'pay_here';
	public const PAY_ON_ORDER_PAY = 'pay_on_order_pay';

	/**
	 * The WooCommerce gateway for each payment method <repejo-checkout-form>
	 * can choose.
	 */
	public const GATEWAY_OF_METHOD = array(
		'card'          => 'repejo',
		'apple_pay'     => 'repejo',
		'google_pay'    => 'repejo',
		'swish_onetime' => 'repejo_swish',
		'invoice'       => 'repejo_invoice',
	);

	/**
	 * The Repejo payment method of the element each gateway shows on the
	 * order-pay page.
	 */
	private const ORDER_PAY_METHOD = array(
		'repejo'         => 'card',
		'repejo_swish'   => 'swish_onetime',
		'repejo_invoice' => 'invoice',
	);

	/**
	 * @param string   $page               One of CHECKOUT, ORDER_PAY, ORDER_RECEIVED, OTHER.
	 * @param string[] $available_gateways Ids of the gateways the checkout offers now.
	 */
	public static function takeover( bool $setting_on, string $page, array $available_gateways, bool $needs_shipping_address ): bool {
		if ( ! $setting_on || self::CHECKOUT !== $page || $needs_shipping_address || array() === $available_gateways ) {
			return false;
		}

		return array() === array_diff( $available_gateways, array_unique( array_values( self::GATEWAY_OF_METHOD ) ) );
	}

	/**
	 * Where a placed order is paid: on Repejo's checkout page, which posts
	 * the order by AJAX and pays it in place, or on the order-pay page.
	 */
	public static function payment_route( bool $from_checkout_page, bool $ajax ): string {
		return $from_checkout_page && $ajax ? self::PAY_HERE : self::PAY_ON_ORDER_PAY;
	}

	public static function order_pay_method( string $gateway_id ): string {
		if ( ! isset( self::ORDER_PAY_METHOD[ $gateway_id ] ) ) {
			throw new \InvalidArgumentException( 'Not a Repejo gateway: ' . $gateway_id );
		}

		return self::ORDER_PAY_METHOD[ $gateway_id ];
	}

	/**
	 * Whether the order-pay page removes the order's covered transaction
	 * cost: it was quoted for the method chosen on the checkout page, and
	 * Repejo refuses it with any other method.
	 */
	public static function drop_cost_on_order_pay( bool $has_cost_line, string $chosen_method, string $gateway_id ): bool {
		return $has_cost_line && self::order_pay_method( $gateway_id ) !== $chosen_method;
	}
}
