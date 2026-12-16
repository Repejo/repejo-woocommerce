<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Checkout\OrderPayAccess;

final class OrderPayAccessTest extends TestCase {

	private const KEY = 'wc_order_abc123';

	public function test_a_guest_with_the_orders_key_may_pay(): void {
		$this->assertSame( OrderPayAccess::ALLOWED, OrderPayAccess::check( self::KEY, self::KEY, 0, 0, false ) );
	}

	public function test_a_missing_key_is_refused(): void {
		$this->assertSame( OrderPayAccess::WRONG_KEY, OrderPayAccess::check( self::KEY, '', 0, 0, false ) );
	}

	public function test_a_wrong_key_is_refused(): void {
		$this->assertSame( OrderPayAccess::WRONG_KEY, OrderPayAccess::check( self::KEY, 'wc_order_other', 0, 0, false ) );
	}

	public function test_an_order_without_a_key_is_refused(): void {
		$this->assertSame( OrderPayAccess::WRONG_KEY, OrderPayAccess::check( '', '', 0, 0, false ) );
	}

	public function test_a_logged_out_visitor_cannot_pay_a_customers_order_even_with_the_key(): void {
		$this->assertSame( OrderPayAccess::LOG_IN, OrderPayAccess::check( self::KEY, self::KEY, 7, 0, false ) );
	}

	public function test_a_logged_in_user_who_does_not_own_the_order_is_refused(): void {
		$this->assertSame( OrderPayAccess::NOT_OWNER, OrderPayAccess::check( self::KEY, self::KEY, 7, 9, false ) );
	}

	public function test_the_logged_in_owner_with_the_key_may_pay(): void {
		$this->assertSame( OrderPayAccess::ALLOWED, OrderPayAccess::check( self::KEY, self::KEY, 7, 7, true ) );
	}

	public function test_the_owner_still_needs_the_key(): void {
		$this->assertSame( OrderPayAccess::WRONG_KEY, OrderPayAccess::check( self::KEY, '', 7, 7, true ) );
	}

	public function test_a_guest_whom_woocommerce_asks_to_verify_the_email_gets_no_order_data(): void {
		$this->assertSame( OrderPayAccess::VERIFY_EMAIL, OrderPayAccess::check( self::KEY, self::KEY, 0, 0, false, true ) );
		$this->assertSame( array(), OrderPayAccess::order_params( OrderPayAccess::VERIFY_EMAIL, array( 'key' => self::KEY ) ) );
	}

	public function test_the_email_check_does_not_hide_a_wrong_key(): void {
		$this->assertSame( OrderPayAccess::WRONG_KEY, OrderPayAccess::check( self::KEY, '', 0, 0, false, true ) );
	}

	public function test_order_pay_params_carry_the_order_only_when_allowed(): void {
		$order = array( 'orderId' => 42, 'key' => self::KEY, 'company' => array( 'company_name' => 'Exempel AB' ) );

		$this->assertSame( array(), OrderPayAccess::order_params( OrderPayAccess::WRONG_KEY, $order ) );
		$this->assertSame( array(), OrderPayAccess::order_params( OrderPayAccess::LOG_IN, $order ) );
		$this->assertSame( array(), OrderPayAccess::order_params( OrderPayAccess::NOT_OWNER, $order ) );
		$this->assertSame( $order, OrderPayAccess::order_params( OrderPayAccess::ALLOWED, $order ) );
	}
}
