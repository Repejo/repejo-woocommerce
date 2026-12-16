<?php
/**
 * Loads an order into an OrderState and applies a Decision to it.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

use Repejo\WooCommerce\Webhook\Decision;
use Repejo\WooCommerce\Webhook\OrderState;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderUpdater {

	public static function state( \WC_Order $order ): OrderState {
		return new OrderState(
			(string) $order->get_status(),
			$order->is_paid(),
			Money::to_minor( $order->get_total() ),
			(string) $order->get_currency(),
			(string) $order->get_meta( Meta::RECEIVABLE_ID ),
			(string) $order->get_meta( Meta::SESSION_ID ),
			Meta::session_ids( $order )
		);
	}

	public static function apply( \WC_Order $order, Decision $decision ): void {
		if ( '' !== $decision->receivable_id ) {
			$order->update_meta_data( Meta::RECEIVABLE_ID, $decision->receivable_id );
		}
		if ( '' !== $decision->payment_method ) {
			$order->update_meta_data( Meta::PAYMENT_METHOD, $decision->payment_method );
		}

		switch ( $decision->action ) {
			case Decision::COMPLETE:
				$order->add_order_note( $decision->message );
				$order->payment_complete( $decision->transaction_id );
				if ( $decision->after_cancel ) {
					wc_maybe_reduce_stock_levels( $order->get_id() );
				}
				break;
			case Decision::ON_HOLD:
				$order->update_status( 'on-hold', $decision->message );
				break;
			case Decision::CANCEL:
				$fresh = wc_get_order( $order->get_id() );
				if ( $fresh instanceof \WC_Order && ! $fresh->is_paid() && in_array( $fresh->get_status(), array( 'pending', 'failed' ), true ) ) {
					$order->update_status( 'cancelled', $decision->message );
				}
				break;
			case Decision::REFUNDED:
				$order->update_status( 'refunded', $decision->message );
				break;
			case Decision::NOTE:
				$order->add_order_note( $decision->message );
				break;
			case Decision::IGNORE:
				break;
		}

		$order->save();
	}
}
