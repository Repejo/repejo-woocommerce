<?php
/**
 * Who may see and pay an order on the order-pay page: the request carries
 * the order's key, and a customer's order is paid only by that customer, as
 * WooCommerce's own order-pay page requires.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderPayAccess {

	public const ALLOWED   = 'allowed';
	public const WRONG_KEY = 'wrong_key';
	public const LOG_IN    = 'log_in';
	public const NOT_OWNER = 'not_owner';

	/**
	 * @param string $order_key    The order's key.
	 * @param string $request_key  The key the request carries.
	 * @param int    $customer_id  The order's customer, 0 for a guest order.
	 * @param int    $user_id      The logged-in user, 0 when logged out.
	 * @param bool   $user_can_pay current_user_can( 'pay_for_order', $order_id ).
	 */
	public static function check( string $order_key, string $request_key, int $customer_id, int $user_id, bool $user_can_pay ): string {
		if ( '' === $order_key || ! hash_equals( $order_key, $request_key ) ) {
			return self::WRONG_KEY;
		}
		if ( 0 === $user_id ) {
			return $customer_id > 0 ? self::LOG_IN : self::ALLOWED;
		}

		return $user_can_pay ? self::ALLOWED : self::NOT_OWNER;
	}

	public static function check_order( \WC_Order $order, string $request_key ): string {
		return self::check(
			(string) $order->get_order_key(),
			$request_key,
			(int) $order->get_customer_id(),
			get_current_user_id(),
			current_user_can( 'pay_for_order', $order->get_id() )
		);
	}

	/**
	 * The order's part of the order-pay script parameters: nothing unless
	 * the request may pay the order.
	 *
	 * @param array<string, mixed> $order_params
	 * @return array<string, mixed>
	 */
	public static function order_params( string $access, array $order_params ): array {
		return self::ALLOWED === $access ? $order_params : array();
	}
}
