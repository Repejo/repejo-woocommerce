<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Address\LookupMessage;

final class LookupMessageTest extends TestCase {

	public function test_tells_the_buyer_what_went_wrong_and_to_type_the_address(): void {
		$this->assertSame( 'Personnumret är inte giltigt. Skriv det som ÅÅÅÅMMDD-NNNN.', LookupMessage::for_code( 'invalid_personal_identity_number' ) );
		$this->assertSame( 'Vi hittade ingen adress för personnumret. Fyll i adressen själv.', LookupMessage::for_code( 'person_not_found' ) );
		$this->assertSame( 'Du har hämtat adresser för många gånger. Fyll i adressen själv.', LookupMessage::for_code( LookupMessage::TOO_MANY_LOOKUPS ) );
		$this->assertSame( 'Det går inte att hämta fler adresser just nu. Fyll i adressen själv.', LookupMessage::for_code( 'address_lookup_rate_limited' ) );
	}

	/**
	 * @dataProvider unavailable
	 */
	public function test_anything_else_says_the_lookup_is_not_available( string $code ): void {
		$this->assertSame( 'Adressen kunde inte hämtas just nu. Fyll i adressen själv.', LookupMessage::for_code( $code ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function unavailable(): array {
		return array(
			'register down'      => array( 'address_lookup_unavailable' ),
			'turned off'         => array( 'address_lookup_not_enabled' ),
			'no response'        => array( 'request_failed' ),
			'unexpected answer'  => array( 'invalid_response' ),
			'unknown error code' => array( 'http_error' ),
		);
	}
}
