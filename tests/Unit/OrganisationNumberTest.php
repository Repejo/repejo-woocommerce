<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Company\OrganisationNumber;

final class OrganisationNumberTest extends TestCase {

	/**
	 * @dataProvider valid_numbers
	 */
	public function test_accepts_a_valid_number_and_writes_it_with_a_dash( string $input, string $expected ): void {
		$this->assertSame( $expected, OrganisationNumber::normalize( $input ) );
		$this->assertTrue( OrganisationNumber::is_valid( $input ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function valid_numbers(): array {
		return array(
			'with dash'       => array( '556016-0680', '556016-0680' ),
			'without dash'    => array( '8020024280', '802002-4280' ),
			'with spaces'     => array( ' 556036 0793 ', '556036-0793' ),
			'another company' => array( '556547-5489', '556547-5489' ),
		);
	}

	public function test_tells_a_wrong_check_digit_from_a_wrong_format(): void {
		$this->assertSame( OrganisationNumber::WRONG_CHECK_DIGIT, OrganisationNumber::problem( '556016-0681' ) );
		$this->assertSame( OrganisationNumber::WRONG_FORMAT, OrganisationNumber::problem( '556016-068' ) );
		$this->assertSame( OrganisationNumber::WRONG_FORMAT, OrganisationNumber::problem( '55601A-0680' ) );
		$this->assertNull( OrganisationNumber::problem( '556016-0680' ) );
	}

	/**
	 * @dataProvider invalid_numbers
	 */
	public function test_rejects_an_invalid_number( string $input ): void {
		$this->assertNull( OrganisationNumber::normalize( $input ) );
		$this->assertFalse( OrganisationNumber::is_valid( $input ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public function invalid_numbers(): array {
		return array(
			'wrong check digit' => array( '556016-0681' ),
			'too short'         => array( '55601-0680' ),
			'twelve digits'     => array( '16556016-0680' ),
			'letters'           => array( '55601A-0680' ),
			'empty'             => array( '' ),
			'dash in wrong place' => array( '5560-160680' ),
		);
	}
}
