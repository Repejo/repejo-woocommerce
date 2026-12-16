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
}
