<?php
/**
 * What the webhook decision needs to know about an order, as plain values.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Webhook;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderState {

	/** @var string WooCommerce status without the "wc-" prefix. */
	public $status;

	/** @var bool */
	public $paid;

	/** @var int */
	public $total_minor;

	/** @var string */
	public $currency;

	/** @var string The receivable the order is linked to, empty if none. */
	public $receivable_id;

	/** @var string The session of the latest payment attempt, empty if none. */
	public $current_session_id;

	/** @var string[] Every session created for the order. */
	public $session_ids;

	/** @var string The session that paid the order, empty if not recorded. */
	public $paid_session_id;

	/**
	 * @param string[] $session_ids     Every session created for the order.
	 * @param string   $paid_session_id The session that paid the order, empty if not recorded.
	 */
	public function __construct(
		string $status,
		bool $paid,
		int $total_minor,
		string $currency,
		string $receivable_id,
		string $current_session_id,
		array $session_ids,
		string $paid_session_id = ''
	) {
		$this->status             = $status;
		$this->paid               = $paid;
		$this->total_minor        = $total_minor;
		$this->currency           = $currency;
		$this->receivable_id      = $receivable_id;
		$this->current_session_id = $current_session_id;
		$this->session_ids        = $session_ids;
		$this->paid_session_id    = $paid_session_id;
	}
}
