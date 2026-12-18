<?php
/**
 * Order meta keys. Always read and written through WC_Order, so they work
 * with High-Performance Order Storage.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Meta {

	public const ATTEMPT             = '_repejo_attempt';
	public const UNANSWERED_ATTEMPT  = '_repejo_unanswered_attempt';
	public const SESSION_ID          = '_repejo_session_id';
	public const SESSION_TOKEN       = '_repejo_session_token';
	public const SHORT_CODE          = '_repejo_short_code';
	public const SESSION_IDS         = '_repejo_session_ids';
	public const PAID_SESSION_ID     = '_repejo_paid_session_id';
	public const DOUBLE_PAID_IDS     = '_repejo_double_paid_session_ids';
	public const RECEIVABLE_ID       = '_repejo_receivable_id';
	public const PAYMENT_METHOD      = '_repejo_payment_method';
	public const EVENT_IDS           = '_repejo_event_ids';
	public const IS_COMPANY          = '_repejo_is_company';
	public const ORGANISATION_NUMBER = '_repejo_organisation_number';
	public const CHOSEN_METHOD       = '_repejo_chosen_payment_method';
	public const LINE                = '_repejo_line';

	/**
	 * @return string[]
	 */
	public static function session_ids( \WC_Order $order ): array {
		return self::ids( $order, self::SESSION_IDS );
	}

	/**
	 * @return string[]
	 */
	public static function ids( \WC_Order $order, string $key ): array {
		$ids = $order->get_meta( $key );

		return is_array( $ids ) ? array_values( array_filter( $ids, 'is_string' ) ) : array();
	}
}
