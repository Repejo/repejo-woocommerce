<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Order\Money;

final class MoneyTest extends TestCase {

	public function test_converts_major_units_to_minor_units_without_float_drift(): void {
		$this->assertSame( 29000, Money::to_minor( '290' ) );
		$this->assertSame( 1999, Money::to_minor( 19.99 ) );
		$this->assertSame( 3650, Money::to_minor( '36.5' ) );
	}

	public function test_minor_units_as_a_json_number_for_the_session_amount(): void {
		$this->assertSame( 365, Money::to_number( 36500 ) );
		$this->assertSame( 290.5, Money::to_number( 29050 ) );
	}

	public function test_formats_minor_units_as_api_decimal(): void {
		$this->assertSame( '365.00', Money::format( 36500 ) );
		$this->assertSame( '0.05', Money::format( 5 ) );
		$this->assertSame( '-25.50', Money::format( -2550 ) );
	}

	public function test_parses_api_decimals(): void {
		$this->assertSame( 36500, Money::parse( '365.00' ) );
		$this->assertSame( 36550, Money::parse( '365.5' ) );
		$this->assertSame( 36500, Money::parse( '365' ) );
		$this->assertSame( 36500, Money::parse( 365 ) );
		$this->assertNull( Money::parse( '365,00' ) );
		$this->assertNull( Money::parse( null ) );
	}
}
