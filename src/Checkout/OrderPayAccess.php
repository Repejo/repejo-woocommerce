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

	/** WooCommerce shows the page only after the guest confirms the order's email. */
	public const VERIFY_EMAIL = 'verify_email';

	/**
	 * @param string $order_key    The order's key.
	 * @param string $request_key  The key the request carries.
	 * @param int    $customer_id  The order's customer, 0 for a guest order.
	 * @param int    $user_id      The logged-in user, 0 when logged out.
	 * @param bool   $user_can_pay current_user_can( 'pay_for_order', $order_id ).
	 * @param bool   $must_verify_email WooCommerce asks this visitor to confirm the order's email first.
	 */
	public static function check( string $order_key, string $request_key, int $customer_id, int $user_id, bool $user_can_pay, bool $must_verify_email = false ): string {
		if ( '' === $order_key || ! hash_equals( $order_key, $request_key ) ) {
			return self::WRONG_KEY;
		}
		if ( 0 === $user_id ) {
			if ( $customer_id > 0 ) {
				return self::LOG_IN;
			}

			return $must_verify_email ? self::VERIFY_EMAIL : self::ALLOWED;
		}

		return $user_can_pay ? self::ALLOWED : self::NOT_OWNER;
	}

	/**
	 * @param bool $page_view The order-pay page itself, where WooCommerce may
	 *                        ask a guest to confirm the order's email before
	 *                        it shows the order. Paying follows WooCommerce's
	 *                        pay rule, which checks only the key and the owner.
	 */
	public static function check_order( \WC_Order $order, string $request_key, bool $page_view = false ): string {
		return self::check(
			(string) $order->get_order_key(),
			$request_key,
			(int) $order->get_customer_id(),
			get_current_user_id(),
			current_user_can( 'pay_for_order', $order->get_id() ),
			$page_view && self::guest_must_verify_email( $order )
		);
	}

	private static function guest_must_verify_email( \WC_Order $order ): bool {
		$users = \Automattic\WooCommerce\Internal\Utilities\Users::class;
		if ( ! method_exists( $users, 'should_user_verify_order_email' ) ) {
			return false;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked as WooCommerce does.
		$nonce = isset( $_POST['check_submission'] ) && is_string( $_POST['check_submission'] ) ? sanitize_text_field( wp_unslash( $_POST['check_submission'] ) ) : '';
		$email = null;
		if ( wp_verify_nonce( $nonce, 'wc_verify_email' ) && isset( $_POST['email'] ) && is_string( $_POST['email'] ) ) {
			$email = sanitize_email( wp_unslash( $_POST['email'] ) );
		}
		// phpcs:enable

		return (bool) $users::should_user_verify_order_email( $order->get_id(), $email, 'order-pay' );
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
