<?php
/**
 * Creates the Repejo payment session for an order, and reads it back.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Api\Client;
use Repejo\WooCommerce\Log;
use Repejo\WooCommerce\Settings;
use Repejo\WooCommerce\Webhook\EventMapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PaymentSessions {

	/** @var Client */
	private $client;

	public function __construct( Client $client ) {
		$this->client = $client;
	}

	public static function from_settings(): self {
		return new self( Settings::client() );
	}

	/**
	 * Starts a new payment attempt for the order. Returns what the browser
	 * needs to call pay(), or null when an earlier attempt already paid, so
	 * the buyer goes straight to the order-received page.
	 *
	 * @return array{sessionToken: string, shortCode: string, returnUrl: string}|null
	 * @throws PaymentError With a message for the buyer.
	 */
	public function start( \WC_Order $order ): ?array {
		if ( ! $this->end_previous_attempt( $order ) ) {
			return null;
		}

		$return_url = $order->get_checkout_order_received_url();
		$payload    = SessionPayloadBuilder::build(
			OrderSnapshotFactory::from_order( $order ),
			Settings::get( 'checkout_id' ),
			$return_url,
			$order->get_checkout_payment_url(),
			SessionPayloadBuilder::expires_in( get_option( 'woocommerce_hold_stock_minutes', '' ) )
		);

		$fingerprint = AttemptKey::fingerprint( $payload );
		$attempt     = AttemptKey::attempt(
			(int) $order->get_meta( Meta::ATTEMPT ),
			(string) $order->get_meta( Meta::UNANSWERED_ATTEMPT ),
			$fingerprint
		);
		$order->update_meta_data( Meta::ATTEMPT, $attempt );
		$order->update_meta_data( Meta::UNANSWERED_ATTEMPT, $fingerprint );
		$order->save();

		try {
			$session = $this->client->create_session( $payload, AttemptKey::key( $order->get_order_key(), $attempt ) );
		} catch ( ApiException $e ) {
			Log::error( sprintf( 'Order %d: creating a payment session failed: %s', $order->get_id(), $e->getMessage() ) );
			throw new PaymentError( self::buyer_message( $e ) );
		}

		$ids   = Meta::session_ids( $order );
		$ids[] = $session['id'];
		$order->update_meta_data( Meta::SESSION_IDS, array_values( array_unique( $ids ) ) );
		$order->update_meta_data( Meta::SESSION_ID, $session['id'] );
		$order->update_meta_data( Meta::UNANSWERED_ATTEMPT, '' );
		$order->update_meta_data( Meta::SESSION_TOKEN, $session['session_token'] );
		$order->update_meta_data( Meta::SHORT_CODE, $session['short_code'] );
		$order->add_order_note( sprintf( 'Repejo-betalsession %s skapad (försök %d).', $session['id'], $attempt ) );
		$order->save();

		Log::info( sprintf( 'Order %d: payment session %s created (attempt %d).', $order->get_id(), $session['id'], $attempt ) );

		return array(
			'sessionToken' => $session['session_token'],
			'shortCode'    => $session['short_code'],
			'returnUrl'    => $return_url,
		);
	}

	/**
	 * Reads the latest session of the order and updates the order if Repejo
	 * already settled it. Returns the session status, or "" when the order has
	 * no session or Repejo could not be reached.
	 */
	public function sync( \WC_Order $order ): string {
		$session_id = (string) $order->get_meta( Meta::SESSION_ID );
		if ( '' === $session_id ) {
			return '';
		}

		try {
			$session = $this->client->get_session( $session_id );
		} catch ( ApiException $e ) {
			Log::warning( sprintf( 'Order %d: reading payment session %s failed: %s', $order->get_id(), $session_id, $e->getMessage() ) );
			return '';
		}

		$status = isset( $session['status'] ) && is_string( $session['status'] ) ? $session['status'] : '';
		$event  = array(
			'succeeded'        => 'payment_session.succeeded',
			'awaiting_payment' => 'payment_session.awaiting_payment',
		);
		if ( isset( $event[ $status ] ) ) {
			$data = array(
				'id'                  => $session_id,
				'amount'              => $session['amount'] ?? null,
				'currency'            => $session['currency'] ?? null,
				'receivable_id'       => $session['receivable_id'] ?? '',
				'payment_method_type' => $session['used_payment_method'] ?? '',
			);
			OrderLock::run(
				$order->get_id(),
				static function ( \WC_Order $fresh ) use ( $event, $status, $data ): void {
					OrderUpdater::apply( $fresh, EventMapper::decide( $event[ $status ], $data, OrderUpdater::state( $fresh ) ) );
				}
			);
		}

		return $status;
	}

	/**
	 * Cancels the session of the previous attempt so the buyer cannot pay
	 * twice. Returns false when that session is already paid.
	 *
	 * @throws PaymentError When that session may still be paid.
	 */
	private function end_previous_attempt( \WC_Order $order ): bool {
		$previous = (string) $order->get_meta( Meta::SESSION_ID );
		if ( '' === $previous ) {
			return true;
		}

		// Repejo answers the cancel with a payment_session.cancelled webhook,
		// which can arrive before the new session is saved. Without a current
		// session the webhook does not cancel the order.
		$order->update_meta_data( Meta::SESSION_ID, '' );
		$order->save();

		try {
			$this->client->cancel_session( $previous );
			return true;
		} catch ( ApiException $e ) {
			if ( 'payment_session_not_cancellable' !== $e->error_code() ) {
				Log::warning( sprintf( 'Order %d: cancelling payment session %s failed: %s', $order->get_id(), $previous, $e->getMessage() ) );
				return true;
			}
		}

		$order->update_meta_data( Meta::SESSION_ID, $previous );
		$order->save();

		switch ( PreviousAttempt::after_refused_cancel( $this->sync( $order ) ) ) {
			case PreviousAttempt::PAID:
				return false;
			case PreviousAttempt::NEW_ATTEMPT:
				$order->update_meta_data( Meta::SESSION_ID, '' );
				$order->save();
				return true;
			case PreviousAttempt::WAIT:
				Log::info( sprintf( 'Order %d: payment session %s is being paid; no new session started.', $order->get_id(), $previous ) );
				throw new PaymentError( __( 'Din betalning behandlas. Vänta en stund. Du får en bekräftelse via e-post när den är klar.', 'repejo-woocommerce' ) );
		}

		return false;
	}

	private static function buyer_message( ApiException $e ): string {
		if ( 'order_total_mismatch' === $e->error_code() ) {
			return __( 'Beloppet kunde inte stämmas av. Ladda om sidan och försök igen.', 'repejo-woocommerce' );
		}

		return __( 'Betalningen kunde inte startas. Försök igen om en stund.', 'repejo-woocommerce' );
	}
}
