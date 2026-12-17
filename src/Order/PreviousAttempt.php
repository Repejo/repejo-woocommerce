<?php
/**
 * What a new payment attempt does when Repejo did not cancel the previous
 * session (409 payment_session_not_cancellable or any other error), given
 * that session's status.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PreviousAttempt {

	/** The previous session paid or made an invoice: show the order-received page. */
	public const PAID = 'paid';

	/** The previous session may still be paid: tell the buyer to wait, start nothing. */
	public const WAIT = 'wait';

	/** The previous session ended meanwhile: start a new one. */
	public const NEW_ATTEMPT = 'new_attempt';

	public static function after_refused_cancel( string $status ): string {
		if ( in_array( $status, array( 'succeeded', 'awaiting_payment' ), true ) ) {
			return self::PAID;
		}
		if ( in_array( $status, array( 'cancelled', 'expired' ), true ) ) {
			return self::NEW_ATTEMPT;
		}

		return self::WAIT;
	}
}
