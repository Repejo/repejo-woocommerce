<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Webhook\Decision;
use Repejo\WooCommerce\Webhook\EventMapper;
use Repejo\WooCommerce\Webhook\OrderState;

final class EventMapperTest extends TestCase {

	private function order( string $status = 'pending', array $overrides = array() ): OrderState {
		$values = array_merge(
			array(
				'paid'          => in_array( $status, array( 'processing', 'completed' ), true ),
				'receivable_id' => '',
				'current'       => 'pls_2',
				'sessions'      => array( 'pls_1', 'pls_2' ),
				'paid_session'  => '',
			),
			$overrides
		);

		return new OrderState( $status, $values['paid'], 36500, 'SEK', $values['receivable_id'], $values['current'], $values['sessions'], $values['paid_session'] );
	}

	private function succeeded( array $overrides = array() ): array {
		return array_merge(
			array(
				'id'                  => 'pls_2',
				'status'              => 'succeeded',
				'amount'              => '365.00',
				'currency'            => 'SEK',
				'metadata'            => array( 'wc_order_id' => '42', 'wc_order_key' => 'wc_order_abc' ),
				'payment_method_type' => 'swish',
				'used_payment_method' => 'swish_onetime',
				'receivable_id'       => 'rec_1',
				'transaction_id'      => 'trx_1',
			),
			$overrides
		);
	}

	public function test_succeeded_completes_a_pending_order_with_transaction_and_receivable(): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order() );

		$this->assertSame( Decision::COMPLETE, $decision->action );
		$this->assertSame( 'rec_1', $decision->transaction_id );
		$this->assertSame( 'rec_1', $decision->receivable_id );
		$this->assertSame( 'swish_onetime', $decision->payment_method );
	}

	public function test_the_thank_you_sync_completes_with_the_same_method_and_transaction_as_the_webhook(): void {
		$webhook = EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order() );
		$sync    = EventMapper::decide(
			'payment_session.succeeded',
			array( 'id' => 'pls_2', 'amount' => '365.00', 'currency' => 'SEK', 'receivable_id' => 'rec_1', 'used_payment_method' => 'swish_onetime' ),
			$this->order()
		);

		$this->assertSame( array( $webhook->payment_method, $webhook->transaction_id, $webhook->message ), array( $sync->payment_method, $sync->transaction_id, $sync->message ) );
		$this->assertStringContainsString( 'betalsätt swish_onetime', $sync->message );
	}

	public function test_an_ignored_event_answers_ignored(): void {
		$this->assertSame( 'ignored', EventMapper::decide( 'unknown.event', array(), $this->order() )->result() );
		$this->assertSame( 'complete', EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order() )->result() );
	}

	public function test_succeeded_from_an_earlier_attempt_still_completes(): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_1' ) ), $this->order() );

		$this->assertSame( Decision::COMPLETE, $decision->action );
	}

	public function test_succeeded_for_a_session_the_order_never_had_is_ignored(): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_other' ) ), $this->order() );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_succeeded_twice_is_ignored_the_second_time(): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order( 'processing' ) );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_succeeded_records_the_session_that_paid(): void {
		$this->assertSame( 'pls_2', EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order() )->session_id );
	}

	public function test_succeeded_again_for_the_session_that_paid_is_ignored(): void {
		$order    = $this->order( 'processing', array( 'paid_session' => 'pls_1' ) );
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_1' ) ), $order );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_another_session_succeeding_on_a_paid_order_is_a_double_payment(): void {
		$order    = $this->order( 'processing', array( 'paid_session' => 'pls_2' ) );
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_1' ) ), $order );

		$this->assertSame( Decision::DOUBLE_PAYMENT, $decision->action );
		$this->assertSame( 'pls_1', $decision->session_id );
		$this->assertSame( 'Dubbelbetalning: betalsession pls_1 betalades också. Kreditera den i Repejo.', $decision->message );
	}

	public function test_without_a_recorded_paying_session_the_latest_session_paid(): void {
		$order = $this->order( 'processing' );

		$this->assertSame( Decision::DOUBLE_PAYMENT, EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_1' ) ), $order )->action );
		$this->assertSame( Decision::IGNORE, EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_2' ) ), $order )->action );
	}

	public function test_a_session_succeeding_on_a_refunded_order_is_a_double_payment(): void {
		$order = $this->order( 'refunded', array( 'paid_session' => 'pls_2' ) );

		$this->assertSame( Decision::DOUBLE_PAYMENT, EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'id' => 'pls_1' ) ), $order )->action );
	}

	/**
	 * @dataProvider ended_order_statuses
	 */
	public function test_succeeded_after_the_order_was_cancelled_still_records_the_payment_and_restocks( string $status ): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order( $status ) );

		$this->assertSame( Decision::COMPLETE, $decision->action );
		$this->assertTrue( $decision->after_cancel );
		$this->assertSame( 'rec_1', $decision->transaction_id );
		$this->assertStringContainsString( 'Betalning mottagen efter att ordern avbrutits', $decision->message );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function ended_order_statuses(): array {
		return array(
			'cancelled' => array( 'cancelled' ),
			'failed'    => array( 'failed' ),
		);
	}

	public function test_succeeded_on_a_pending_order_does_not_restock(): void {
		$this->assertFalse( EventMapper::decide( 'payment_session.succeeded', $this->succeeded(), $this->order() )->after_cancel );
	}

	public function test_succeeded_with_another_amount_puts_the_order_on_hold(): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'amount' => '290.00' ) ), $this->order() );

		$this->assertSame( Decision::ON_HOLD, $decision->action );
		$this->assertStringContainsString( '290.00 SEK', $decision->message );
		$this->assertStringContainsString( '365.00 SEK', $decision->message );
	}

	public function test_succeeded_in_another_currency_puts_the_order_on_hold(): void {
		$decision = EventMapper::decide( 'payment_session.succeeded', $this->succeeded( array( 'currency' => 'EUR' ) ), $this->order() );

		$this->assertSame( Decision::ON_HOLD, $decision->action );
	}

	public function test_awaiting_payment_puts_an_invoice_order_on_hold_and_links_the_receivable(): void {
		$decision = EventMapper::decide( 'payment_session.awaiting_payment', $this->succeeded( array( 'status' => 'awaiting_payment' ) ), $this->order() );

		$this->assertSame( Decision::ON_HOLD, $decision->action );
		$this->assertSame( 'rec_1', $decision->receivable_id );
	}

	public function test_awaiting_payment_again_is_ignored(): void {
		$decision = EventMapper::decide(
			'payment_session.awaiting_payment',
			$this->succeeded( array( 'status' => 'awaiting_payment' ) ),
			$this->order( 'on-hold', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_a_paid_receivable_completes_an_on_hold_invoice_order(): void {
		$decision = EventMapper::decide(
			'receivable.updated',
			array( 'id' => 'rec_1', 'status' => 'paid', 'amount' => '365.00', 'currency' => 'SEK', 'payment_method' => 'invoice', 'external_transaction_id' => 'bg_1' ),
			$this->order( 'on-hold', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::COMPLETE, $decision->action );
		$this->assertSame( 'rec_1', $decision->transaction_id );
	}

	public function test_an_unpaid_receivable_changes_nothing(): void {
		$decision = EventMapper::decide(
			'receivable.updated',
			array( 'id' => 'rec_1', 'status' => 'unpaid', 'amount' => '365.00', 'currency' => 'SEK' ),
			$this->order( 'on-hold', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_a_receivable_of_another_order_is_ignored(): void {
		$decision = EventMapper::decide(
			'receivable.updated',
			array( 'id' => 'rec_9', 'status' => 'paid', 'amount' => '365.00', 'currency' => 'SEK' ),
			$this->order( 'on-hold', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_a_credited_receivable_marks_the_order_refunded(): void {
		$decision = EventMapper::decide(
			'receivable.updated',
			array( 'id' => 'rec_1', 'status' => 'paid', 'amount' => '365.00', 'currency' => 'SEK', 'credited_at' => '2026-12-20T10:00:00Z' ),
			$this->order( 'processing', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::REFUNDED, $decision->action );
		$this->assertStringContainsString( '2026-12-20T10:00:00Z', $decision->message );
	}

	public function test_a_credited_receivable_on_a_refunded_order_is_ignored(): void {
		$decision = EventMapper::decide(
			'receivable.updated',
			array( 'id' => 'rec_1', 'status' => 'paid', 'credited_at' => '2026-12-20T10:00:00Z' ),
			$this->order( 'refunded', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_a_failed_refund_only_adds_a_note(): void {
		$decision = EventMapper::decide(
			'receivable.updated',
			array( 'id' => 'rec_1', 'status' => 'paid', 'refund_failed_at' => '2026-12-20T10:00:00Z' ),
			$this->order( 'processing', array( 'receivable_id' => 'rec_1' ) )
		);

		$this->assertSame( Decision::NOTE, $decision->action );
	}

	/**
	 * @dataProvider ended_events
	 */
	public function test_an_ended_latest_session_cancels_a_pending_order( string $event ): void {
		$decision = EventMapper::decide( $event, array( 'id' => 'pls_2', 'status' => 'expired' ), $this->order() );

		$this->assertSame( Decision::CANCEL, $decision->action );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function ended_events(): array {
		return array(
			'expired'   => array( 'payment_session.expired' ),
			'cancelled' => array( 'payment_session.cancelled' ),
		);
	}

	public function test_cancelling_an_earlier_attempt_keeps_the_order(): void {
		$decision = EventMapper::decide( 'payment_session.cancelled', array( 'id' => 'pls_1', 'status' => 'cancelled' ), $this->order() );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_an_expired_session_of_a_cancelled_order_is_ignored(): void {
		$decision = EventMapper::decide( 'payment_session.expired', array( 'id' => 'pls_2' ), $this->order( 'cancelled' ) );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_an_expired_session_of_a_paid_order_is_ignored(): void {
		$decision = EventMapper::decide( 'payment_session.expired', array( 'id' => 'pls_2' ), $this->order( 'processing' ) );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_an_expired_session_of_an_on_hold_invoice_order_is_ignored(): void {
		$decision = EventMapper::decide( 'payment_session.expired', array( 'id' => 'pls_2' ), $this->order( 'on-hold' ) );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}

	public function test_a_deleted_invoice_cancels_its_on_hold_order(): void {
		$order    = $this->order( 'on-hold', array( 'receivable_id' => 'rec_1' ) );
		$decision = EventMapper::decide( 'receivable.deleted', array( 'id' => 'rec_1', 'status' => 'pending' ), $order );

		$this->assertSame( Decision::CANCEL, $decision->action );
		$this->assertSame( array( 'on-hold', 'pending', 'failed' ), $decision->cancel_from );
		$this->assertStringContainsString( 'rec_1', $decision->message );
		$this->assertStringContainsString( 'togs bort i Repejo', $decision->message );
	}

	public function test_a_deleted_receivable_of_another_order_is_ignored(): void {
		$this->assertSame( Decision::IGNORE, EventMapper::decide( 'receivable.deleted', array( 'id' => 'rec_2' ), $this->order( 'on-hold', array( 'receivable_id' => 'rec_1' ) ) )->action );
		$this->assertSame( Decision::IGNORE, EventMapper::decide( 'receivable.deleted', array( 'id' => 'rec_2' ), $this->order( 'on-hold' ) )->action );
		$this->assertSame( Decision::IGNORE, EventMapper::decide( 'receivable.deleted', array(), $this->order( 'on-hold' ) )->action );
	}

	public function test_a_deleted_receivable_of_a_paid_or_cancelled_order_is_ignored(): void {
		$this->assertSame( Decision::IGNORE, EventMapper::decide( 'receivable.deleted', array( 'id' => 'rec_1' ), $this->order( 'processing', array( 'receivable_id' => 'rec_1' ) ) )->action );
		$this->assertSame( Decision::IGNORE, EventMapper::decide( 'receivable.deleted', array( 'id' => 'rec_1' ), $this->order( 'cancelled', array( 'receivable_id' => 'rec_1' ) ) )->action );
	}

	public function test_an_ended_session_cancels_only_an_order_awaiting_payment(): void {
		$decision = EventMapper::decide( 'payment_session.expired', $this->succeeded( array( 'status' => 'expired' ) ), $this->order() );

		$this->assertSame( array( 'pending', 'failed' ), $decision->cancel_from );
	}

	public function test_an_unknown_event_is_ignored(): void {
		$decision = EventMapper::decide( 'payer.created', array( 'id' => 'pay_1' ), $this->order() );

		$this->assertSame( Decision::IGNORE, $decision->action );
	}
}
