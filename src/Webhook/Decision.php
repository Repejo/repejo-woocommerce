<?php
/**
 * What to do with an order for one webhook event.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Webhook;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Decision {

	public const IGNORE   = 'ignore';
	public const COMPLETE = 'complete';
	public const ON_HOLD  = 'on_hold';
	public const CANCEL   = 'cancel';
	public const REFUNDED = 'refunded';
	public const NOTE     = 'note';

	public const DOUBLE_PAYMENT = 'double_payment';

	/** @var string */
	public $action;

	/** @var string Order note, or why the event was ignored. */
	public $message;

	/** @var string The order's transaction id: Repejo's receivable id (rec_…). */
	public $transaction_id;

	/** @var string */
	public $receivable_id;

	/** @var string */
	public $payment_method;

	/** @var string[] The order statuses a CANCEL applies to. */
	public $cancel_from = array();

	/** @var string The session that paid, or that paid a second time. */
	public $session_id = '';

	/** @var bool The payment arrived after the order was cancelled or failed, so stock must be reduced again. */
	public $after_cancel = false;

	private function __construct( string $action, string $message, string $transaction_id = '', string $receivable_id = '', string $payment_method = '' ) {
		$this->action         = $action;
		$this->message        = $message;
		$this->transaction_id = $transaction_id;
		$this->receivable_id  = $receivable_id;
		$this->payment_method = $payment_method;
	}

	/**
	 * The webhook response's result.
	 */
	public function result(): string {
		return self::IGNORE === $this->action ? 'ignored' : $this->action;
	}

	public static function ignore( string $reason ): self {
		return new self( self::IGNORE, $reason );
	}

	public static function complete( string $note, string $transaction_id, string $receivable_id, string $payment_method, string $session_id = '' ): self {
		$decision             = new self( self::COMPLETE, $note, $transaction_id, $receivable_id, $payment_method );
		$decision->session_id = $session_id;

		return $decision;
	}

	public static function complete_after_cancel( string $note, string $transaction_id, string $receivable_id, string $payment_method, string $session_id ): self {
		$decision               = self::complete( $note, $transaction_id, $receivable_id, $payment_method, $session_id );
		$decision->after_cancel = true;

		return $decision;
	}

	/**
	 * Another session of an order already paid succeeded: the buyer paid twice.
	 */
	public static function double_payment( string $session_id ): self {
		$decision             = new self(
			self::DOUBLE_PAYMENT,
			sprintf( 'Dubbelbetalning: betalsession %s betalades också. Kreditera den i Repejo.', $session_id )
		);
		$decision->session_id = $session_id;

		return $decision;
	}

	public static function on_hold( string $note, string $receivable_id = '' ): self {
		return new self( self::ON_HOLD, $note, '', $receivable_id );
	}

	/**
	 * @param string[] $from The order statuses the cancel applies to when it is applied.
	 */
	public static function cancel( string $note, array $from = array( 'pending', 'failed' ) ): self {
		$decision              = new self( self::CANCEL, $note );
		$decision->cancel_from = $from;

		return $decision;
	}

	public static function refunded( string $note ): self {
		return new self( self::REFUNDED, $note );
	}

	public static function note( string $note ): self {
		return new self( self::NOTE, $note );
	}
}
