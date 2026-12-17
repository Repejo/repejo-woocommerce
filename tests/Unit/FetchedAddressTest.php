<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Address\FetchedAddress;
use Repejo\WooCommerce\Api\ApiException;

final class FetchedAddressTest extends TestCase {

	private const RESPONSE = array(
		'first_name'  => 'Anders',
		'last_name'   => 'Svensson',
		'street'      => 'Sveavägen 3 D lgh 1402',
		'postal_code' => '11153',
		'city'        => 'Stockholm',
	);

	private function fetched(): FetchedAddress {
		return FetchedAddress::from_response( '19900425-2392', self::RESPONSE );
	}

	/**
	 * @param array<string, string> $overrides
	 * @return array<string, string>
	 */
	private function posted( array $overrides = array() ): array {
		return array_merge(
			array(
				FetchedAddress::FIELD => '19900425-2392',
				'billing_first_name'  => '',
				'billing_last_name'   => '',
				'billing_address_1'   => '',
				'billing_address_2'   => 'c/o',
				'billing_postcode'    => '',
				'billing_city'        => '',
				'billing_country'     => 'NO',
				'billing_email'       => 'anders@example.se',
			),
			$overrides
		);
	}

	public function test_the_browser_gets_only_masked_values(): void {
		$this->assertSame(
			array(
				'first_name'  => 'A****s',
				'last_name'   => 'S******n',
				'street'      => 'Sv******************02',
				'postal_code' => '1***3',
				'city'        => 'St*****lm',
			),
			$this->fetched()->masked()
		);
	}

	public function test_a_response_without_a_field_is_refused(): void {
		$response = self::RESPONSE;
		unset( $response['city'] );

		$this->expectException( ApiException::class );
		FetchedAddress::from_response( '19900425-2392', $response );
	}

	public function test_survives_the_session_round_trip(): void {
		$stored = FetchedAddress::from_array( $this->fetched()->to_array() );

		$this->assertNotNull( $stored );
		$this->assertSame( $this->fetched()->masked(), $stored->masked() );
	}

	public function test_reads_nothing_from_an_empty_or_broken_session_value(): void {
		$this->assertNull( FetchedAddress::from_array( null ) );
		$this->assertNull( FetchedAddress::from_array( array( 'personal_number' => '199004252392' ) ) );
	}

	public function test_fills_the_billing_fields_with_the_real_values_and_drops_the_personnummer(): void {
		$result = FetchedAddress::apply_to_posted( $this->fetched(), $this->posted() );

		$this->assertTrue( $result['keep'] );
		$this->assertSame(
			array(
				'billing_first_name' => 'Anders',
				'billing_last_name'  => 'Svensson',
				'billing_address_1'  => 'Sveavägen 3 D lgh 1402',
				'billing_address_2'  => '',
				'billing_postcode'   => '11153',
				'billing_city'       => 'Stockholm',
				'billing_country'    => 'SE',
				'billing_email'      => 'anders@example.se',
			),
			$result['data']
		);
	}

	public function test_the_same_number_with_other_separators_still_fills(): void {
		$result = FetchedAddress::apply_to_posted( $this->fetched(), $this->posted( array( FetchedAddress::FIELD => ' 19900425 2392 ' ) ) );

		$this->assertTrue( $result['keep'] );
		$this->assertSame( 'Anders', $result['data']['billing_first_name'] );
	}

	public function test_a_changed_personnummer_drops_the_fetched_address(): void {
		$posted = $this->posted(
			array(
				FetchedAddress::FIELD => '19900425-2393',
				'billing_first_name'  => 'Eva',
			)
		);

		$result = FetchedAddress::apply_to_posted( $this->fetched(), $posted );

		$this->assertFalse( $result['keep'] );
		$this->assertSame( 'Eva', $result['data']['billing_first_name'] );
		$this->assertSame( 'NO', $result['data']['billing_country'] );
		$this->assertArrayNotHasKey( FetchedAddress::FIELD, $result['data'] );
	}

	public function test_an_emptied_personnummer_drops_the_fetched_address(): void {
		$result = FetchedAddress::apply_to_posted( $this->fetched(), $this->posted( array( FetchedAddress::FIELD => '' ) ) );

		$this->assertFalse( $result['keep'] );
		$this->assertSame( '', $result['data']['billing_first_name'] );
	}

	public function test_a_company_buyer_keeps_the_typed_address(): void {
		$result = FetchedAddress::apply_to_posted( $this->fetched(), $this->posted( array( 'repejo_is_company' => '1' ) ) );

		$this->assertFalse( $result['keep'] );
		$this->assertSame( '', $result['data']['billing_first_name'] );
	}

	public function test_without_a_fetched_address_only_the_personnummer_is_dropped(): void {
		$result = FetchedAddress::apply_to_posted( null, $this->posted() );

		$this->assertFalse( $result['keep'] );
		$this->assertSame( array_diff_key( $this->posted(), array( FetchedAddress::FIELD => true ) ), $result['data'] );
	}
}
