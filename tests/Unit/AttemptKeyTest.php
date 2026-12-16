<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Order\AttemptKey;

final class AttemptKeyTest extends TestCase {

	private const BODY = array(
		'checkout_id'  => 'chk_1',
		'subscription' => array(
			'amount'   => 290,
			'currency' => 'SEK',
		),
		'payer'        => array( 'first_name' => 'Anna' ),
	);

	public function test_the_first_attempt_of_an_order_is_one(): void {
		$this->assertSame( 1, AttemptKey::attempt( 0, '', AttemptKey::fingerprint( self::BODY ) ) );
		$this->assertSame( 'wc_order_abc-1', AttemptKey::key( 'wc_order_abc', 1 ) );
	}

	public function test_a_retry_of_an_unanswered_request_with_the_same_body_reuses_the_attempt(): void {
		$body = AttemptKey::fingerprint( self::BODY );

		$this->assertSame( 1, AttemptKey::attempt( 1, $body, AttemptKey::fingerprint( self::BODY ) ) );
	}

	public function test_a_retry_with_another_amount_or_other_buyer_details_is_a_new_attempt(): void {
		$before  = AttemptKey::fingerprint( self::BODY );
		$amount  = self::BODY;
		$details = self::BODY;
		$amount['subscription']['amount'] = 315;
		$details['payer']['first_name']   = 'Anne';

		$this->assertSame( 2, AttemptKey::attempt( 1, $before, AttemptKey::fingerprint( $amount ) ) );
		$this->assertSame( 2, AttemptKey::attempt( 1, $before, AttemptKey::fingerprint( $details ) ) );
	}

	public function test_paying_again_after_a_session_was_created_is_a_new_attempt(): void {
		$this->assertSame( 2, AttemptKey::attempt( 1, '', AttemptKey::fingerprint( self::BODY ) ) );
	}
}
