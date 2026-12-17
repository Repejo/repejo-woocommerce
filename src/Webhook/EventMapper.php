<?php
/**
 * Decides what a Repejo webhook event does to a WooCommerce order. Pure: the
 * caller loads the order into an OrderState and applies the Decision.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Webhook;

use Repejo\WooCommerce\Order\Money;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EventMapper {

	/**
	 * @param array<string, mixed> $data The event's `data` object.
	 */
	public static function decide( string $event_type, array $data, OrderState $order ): Decision {
		switch ( $event_type ) {
			case 'payment_session.succeeded':
				return self::succeeded( $data, $order );
			case 'payment_session.awaiting_payment':
				return self::awaiting_payment( $data, $order );
			case 'payment_session.expired':
			case 'payment_session.cancelled':
				return self::ended( $event_type, $data, $order );
			case 'receivable.updated':
				return self::receivable_updated( $data, $order );
			case 'receivable.deleted':
				return self::receivable_deleted( $data, $order );
			default:
				return Decision::ignore( 'unhandled event type' );
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function succeeded( array $data, OrderState $order ): Decision {
		$session_id = self::string( $data, 'id' );
		if ( ! in_array( $session_id, $order->session_ids, true ) ) {
			return Decision::ignore( 'session not created for this order' );
		}
		if ( $order->paid || 'refunded' === $order->status ) {
			$paid_by = '' !== $order->paid_session_id ? $order->paid_session_id : $order->current_session_id;

			return $session_id === $paid_by ? Decision::ignore( 'order already paid' ) : Decision::double_payment( $session_id );
		}

		$mismatch = self::amount_mismatch( $data, $order );
		if ( null !== $mismatch ) {
			return Decision::on_hold( $mismatch );
		}

		$method = self::used_payment_method( $data );

		if ( in_array( $order->status, array( 'cancelled', 'failed' ), true ) ) {
			return Decision::complete_after_cancel(
				sprintf( 'Betalning mottagen efter att ordern avbrutits (session %s, betalsätt %s). Kontrollera att varorna finns kvar.', $session_id, '' === $method ? 'okänt' : $method ),
				self::string( $data, 'receivable_id' ),
				self::string( $data, 'receivable_id' ),
				$method,
				$session_id
			);
		}

		return Decision::complete(
			sprintf( 'Betalningen är genomförd i Repejo (session %s, betalsätt %s).', $session_id, '' === $method ? 'okänt' : $method ),
			self::string( $data, 'receivable_id' ),
			self::string( $data, 'receivable_id' ),
			$method,
			$session_id
		);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function awaiting_payment( array $data, OrderState $order ): Decision {
		$session_id = self::string( $data, 'id' );
		if ( ! in_array( $session_id, $order->session_ids, true ) ) {
			return Decision::ignore( 'session not created for this order' );
		}
		if ( $order->paid || 'refunded' === $order->status ) {
			return Decision::ignore( 'order already paid' );
		}

		$mismatch = self::amount_mismatch( $data, $order );
		if ( null !== $mismatch ) {
			return Decision::on_hold( $mismatch );
		}

		$receivable_id = self::string( $data, 'receivable_id' );
		if ( 'on-hold' === $order->status && $receivable_id === $order->receivable_id ) {
			return Decision::ignore( 'order already awaiting payment' );
		}

		return Decision::on_hold(
			sprintf( 'Repejo har skapat en faktura (session %s). Ordern väntar på betalning.', $session_id ),
			$receivable_id
		);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function ended( string $event_type, array $data, OrderState $order ): Decision {
		$session_id = self::string( $data, 'id' );
		if ( '' === $session_id || $session_id !== $order->current_session_id ) {
			return Decision::ignore( 'not the latest session of the order' );
		}
		if ( $order->paid || ! in_array( $order->status, array( 'pending', 'failed' ), true ) ) {
			return Decision::ignore( 'order is not awaiting payment' );
		}

		$what = 'payment_session.expired' === $event_type ? 'gick ut' : 'avbröts';

		return Decision::cancel( sprintf( 'Betalsessionen %s %s i Repejo utan betalning.', $session_id, $what ) );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function receivable_updated( array $data, OrderState $order ): Decision {
		$receivable_id = self::string( $data, 'id' );
		if ( '' === $receivable_id || ( '' !== $order->receivable_id && $receivable_id !== $order->receivable_id ) ) {
			return Decision::ignore( 'receivable not linked to this order' );
		}

		$credited_at = self::string( $data, 'credited_at' );
		if ( '' !== $credited_at ) {
			if ( 'refunded' === $order->status ) {
				return Decision::ignore( 'order already refunded' );
			}

			return Decision::refunded(
				sprintf( 'Betalningen krediterades i Repejo %s. Pengarna återbetalades i Repejo, inte i WooCommerce.', $credited_at )
			);
		}

		$refund_failed_at = self::string( $data, 'refund_failed_at' );
		if ( '' !== $refund_failed_at ) {
			return Decision::note( sprintf( 'Återbetalningen misslyckades i Repejo %s. Kontrollera betalningen i Repejo.', $refund_failed_at ) );
		}

		if ( 'paid' !== self::string( $data, 'status' ) ) {
			return Decision::ignore( 'receivable not paid' );
		}
		if ( $order->paid ) {
			return Decision::ignore( 'order already paid' );
		}

		$mismatch = self::amount_mismatch( $data, $order );
		if ( null !== $mismatch ) {
			return Decision::note( $mismatch );
		}

		if ( ! in_array( $order->status, array( 'on-hold', 'pending' ), true ) ) {
			return Decision::note(
				sprintf( 'Repejo har tagit emot betalningen (%s), men ordern har status %s och ändrades inte.', $receivable_id, $order->status )
			);
		}

		$method = self::string( $data, 'payment_method' );

		return Decision::complete(
			sprintf( 'Betalningen har kommit in till Repejo (%s).', $receivable_id ),
			$receivable_id,
			$receivable_id,
			$method
		);
	}

	/**
	 * Staff deleted the invoice order in Repejo: the order will never be paid.
	 *
	 * @param array<string, mixed> $data
	 */
	private static function receivable_deleted( array $data, OrderState $order ): Decision {
		$receivable_id = self::string( $data, 'id' );
		if ( '' === $receivable_id || $receivable_id !== $order->receivable_id ) {
			return Decision::ignore( 'receivable not linked to this order' );
		}
		if ( $order->paid || ! in_array( $order->status, array( 'on-hold', 'pending', 'failed' ), true ) ) {
			return Decision::ignore( 'order is not awaiting payment' );
		}

		return Decision::cancel(
			sprintf( 'Fakturan (%s) togs bort i Repejo. Ordern avbröts.', $receivable_id ),
			array( 'on-hold', 'pending', 'failed' )
		);
	}

	/**
	 * A note when the event's amount or currency differs from the order, null
	 * when they match or the event carries no amount.
	 *
	 * @param array<string, mixed> $data
	 */
	private static function amount_mismatch( array $data, OrderState $order ): ?string {
		if ( ! array_key_exists( 'amount', $data ) || null === $data['amount'] ) {
			return null;
		}

		$amount   = Money::parse( $data['amount'] );
		$currency = strtoupper( self::string( $data, 'currency' ) );
		if ( $amount === $order->total_minor && $currency === strtoupper( $order->currency ) ) {
			return null;
		}

		return sprintf(
			'Repejo rapporterade %s %s men ordern är på %s %s. Kontrollera betalningen i Repejo innan ordern skickas.',
			is_scalar( $data['amount'] ) ? (string) $data['amount'] : '?',
			'' === $currency ? '?' : $currency,
			Money::format( $order->total_minor ),
			$order->currency
		);
	}

	/**
	 * The method as GET /payment_session returns it (swish_onetime, card,
	 * invoice), so the webhook and the thank-you sync record the same value.
	 *
	 * @param array<string, mixed> $data
	 */
	private static function used_payment_method( array $data ): string {
		$method = self::string( $data, 'used_payment_method' );

		return '' !== $method ? $method : self::string( $data, 'payment_method_type' );
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function string( array $data, string $key ): string {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
	}
}
