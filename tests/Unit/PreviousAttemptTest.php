<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Order\PreviousAttempt;

final class PreviousAttemptTest extends TestCase {

	/**
	 * @dataProvider statuses
	 */
	public function test_what_follows_a_refused_cancel( string $status, string $next ): void {
		$this->assertSame( $next, PreviousAttempt::after_refused_cancel( $status ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function statuses(): array {
		return array(
			'succeeded goes to the order-received page' => array( 'succeeded', PreviousAttempt::PAID ),
			'an invoice goes to the order-received page' => array( 'awaiting_payment', PreviousAttempt::PAID ),
			'a card being confirmed makes the buyer wait' => array( 'processing', PreviousAttempt::WAIT ),
			'a session Repejo could not be asked about makes the buyer wait' => array( '', PreviousAttempt::WAIT ),
			'an unknown status makes the buyer wait' => array( 'created', PreviousAttempt::WAIT ),
			'a cancelled session allows a new attempt' => array( 'cancelled', PreviousAttempt::NEW_ATTEMPT ),
			'an expired session allows a new attempt' => array( 'expired', PreviousAttempt::NEW_ATTEMPT ),
		);
	}
}
