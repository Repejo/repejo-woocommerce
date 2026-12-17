<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Webhook\SignatureVerifier;

final class SignatureVerifierTest extends TestCase {

	private const SECRET = 'whsec_test';
	private const BODY   = '{"data":{"id":"pls_1"},"event_type":"payment_session.succeeded","sent_at":"2026-12-16T10:00:00Z"}';

	public function test_accepts_the_hmac_of_the_raw_body(): void {
		$header = 'sha256=' . hash_hmac( 'sha256', self::BODY, self::SECRET );

		$this->assertTrue( SignatureVerifier::verify( self::BODY, $header, self::SECRET ) );
	}

	public function test_matches_a_signature_computed_outside_php(): void {
		$this->assertTrue(
			SignatureVerifier::verify(
				'{"event_type":"payment_session.succeeded"}',
				'sha256=371d20ffc006130d1db0f30551e1397d614ca33bcd859d873fa7189cc6829c17',
				self::SECRET
			)
		);
	}

	public function test_rejects_a_body_changed_after_signing(): void {
		$header = SignatureVerifier::sign( self::BODY, self::SECRET );

		$this->assertFalse( SignatureVerifier::verify( str_replace( 'pls_1', 'pls_2', self::BODY ), $header, self::SECRET ) );
	}

	public function test_rejects_another_secret(): void {
		$header = SignatureVerifier::sign( self::BODY, 'other' );

		$this->assertFalse( SignatureVerifier::verify( self::BODY, $header, self::SECRET ) );
	}

	public function test_rejects_a_missing_or_malformed_header(): void {
		$hex = hash_hmac( 'sha256', self::BODY, self::SECRET );

		$this->assertFalse( SignatureVerifier::verify( self::BODY, null, self::SECRET ) );
		$this->assertFalse( SignatureVerifier::verify( self::BODY, $hex, self::SECRET ) );
		$this->assertFalse( SignatureVerifier::verify( self::BODY, 'sha256=' . strtoupper( $hex ), self::SECRET ) );
	}

	public function test_rejects_everything_when_no_secret_is_configured(): void {
		$this->assertFalse( SignatureVerifier::verify( self::BODY, SignatureVerifier::sign( self::BODY, '' ), '' ) );
	}
}
