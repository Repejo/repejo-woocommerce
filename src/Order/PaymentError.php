<?php
/**
 * A payment that could not start. The message is shown to the buyer.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Order;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PaymentError extends \RuntimeException {

	/** @var string The checkout field the message belongs to, empty if none. */
	private $field;

	public function __construct( string $message, string $field = '' ) {
		parent::__construct( $message );
		$this->field = $field;
	}

	public function field(): string {
		return $this->field;
	}
}
