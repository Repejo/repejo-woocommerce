<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Settings;

final class GatewayRegistryTest extends TestCase {

	public function test_card_keeps_the_original_gateway_id_so_stored_settings_and_orders_stay_valid(): void {
		$this->assertSame( 'repejo', Settings::gateway_id( 'card' ) );
		$this->assertSame( 'repejo_swish', Settings::gateway_id( 'swish' ) );
		$this->assertSame( 'repejo_invoice', Settings::gateway_id( 'invoice' ) );
	}

	public function test_an_order_paid_through_any_of_the_three_gateways_is_a_repejo_order(): void {
		$this->assertTrue( Settings::is_gateway( 'repejo' ) );
		$this->assertTrue( Settings::is_gateway( 'repejo_swish' ) );
		$this->assertTrue( Settings::is_gateway( 'repejo_invoice' ) );
		$this->assertFalse( Settings::is_gateway( 'bacs' ) );
		$this->assertFalse( Settings::is_gateway( '' ) );
	}

	public function test_each_gateway_locks_the_element_to_its_method(): void {
		$this->assertSame( 'card', Settings::method_of( 'repejo' ) );
		$this->assertSame( 'swish', Settings::method_of( 'repejo_swish' ) );
		$this->assertSame( 'invoice', Settings::method_of( 'repejo_invoice' ) );
	}

	public function test_another_gateway_has_no_method(): void {
		$this->expectException( \InvalidArgumentException::class );
		Settings::method_of( 'bacs' );
	}
}
