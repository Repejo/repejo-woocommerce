<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Checkout\CheckoutPageDecision;

final class CheckoutPageDecisionTest extends TestCase {

	private const REPEJO = array( 'repejo', 'repejo_swish' );

	public function test_takes_over_the_checkout_when_only_repejo_gateways_are_available(): void {
		$this->assertTrue( CheckoutPageDecision::takeover( true, CheckoutPageDecision::CHECKOUT, self::REPEJO, false ) );
	}

	public function test_the_setting_off_keeps_the_woocommerce_form(): void {
		$this->assertFalse( CheckoutPageDecision::takeover( false, CheckoutPageDecision::CHECKOUT, self::REPEJO, false ) );
	}

	public function test_another_gateway_keeps_the_woocommerce_form(): void {
		$this->assertFalse( CheckoutPageDecision::takeover( true, CheckoutPageDecision::CHECKOUT, array( 'repejo', 'bacs' ), false ) );
	}

	public function test_no_available_gateway_keeps_the_woocommerce_form(): void {
		$this->assertFalse( CheckoutPageDecision::takeover( true, CheckoutPageDecision::CHECKOUT, array(), false ) );
	}

	public function test_a_separate_shipping_address_keeps_the_woocommerce_form(): void {
		$this->assertFalse( CheckoutPageDecision::takeover( true, CheckoutPageDecision::CHECKOUT, self::REPEJO, true ) );
	}

	public function test_the_order_pay_and_order_received_pages_are_never_taken_over(): void {
		$this->assertFalse( CheckoutPageDecision::takeover( true, CheckoutPageDecision::ORDER_PAY, self::REPEJO, false ) );
		$this->assertFalse( CheckoutPageDecision::takeover( true, CheckoutPageDecision::ORDER_RECEIVED, self::REPEJO, false ) );
		$this->assertFalse( CheckoutPageDecision::takeover( true, CheckoutPageDecision::OTHER, self::REPEJO, false ) );
	}

	public function test_an_order_placed_from_repejos_checkout_page_starts_the_session_there(): void {
		$this->assertSame( CheckoutPageDecision::PAY_HERE, CheckoutPageDecision::payment_route( true, true ) );
	}

	public function test_an_order_from_the_woocommerce_form_is_paid_on_the_order_pay_page(): void {
		$this->assertSame( CheckoutPageDecision::PAY_ON_ORDER_PAY, CheckoutPageDecision::payment_route( false, true ) );
		$this->assertSame( CheckoutPageDecision::PAY_ON_ORDER_PAY, CheckoutPageDecision::payment_route( false, false ) );
	}

	public function test_repejos_checkout_page_without_ajax_is_paid_on_the_order_pay_page(): void {
		$this->assertSame( CheckoutPageDecision::PAY_ON_ORDER_PAY, CheckoutPageDecision::payment_route( true, false ) );
	}

	public function test_each_element_method_has_its_gateway(): void {
		$this->assertSame(
			array(
				'card'          => 'repejo',
				'apple_pay'     => 'repejo',
				'google_pay'    => 'repejo',
				'swish_onetime' => 'repejo_swish',
				'invoice'       => 'repejo_invoice',
			),
			CheckoutPageDecision::GATEWAY_OF_METHOD
		);
	}

	public function test_a_covered_cost_for_another_method_is_dropped_on_the_order_pay_page(): void {
		$this->assertTrue( CheckoutPageDecision::drop_cost_on_order_pay( true, 'card', 'repejo_swish' ) );
		$this->assertTrue( CheckoutPageDecision::drop_cost_on_order_pay( true, 'apple_pay', 'repejo' ) );
		$this->assertTrue( CheckoutPageDecision::drop_cost_on_order_pay( true, '', 'repejo' ) );
	}

	public function test_a_covered_cost_for_the_same_method_is_kept_on_the_order_pay_page(): void {
		$this->assertFalse( CheckoutPageDecision::drop_cost_on_order_pay( true, 'card', 'repejo' ) );
		$this->assertFalse( CheckoutPageDecision::drop_cost_on_order_pay( true, 'swish_onetime', 'repejo_swish' ) );
		$this->assertFalse( CheckoutPageDecision::drop_cost_on_order_pay( true, 'invoice', 'repejo_invoice' ) );
	}

	public function test_an_order_without_a_covered_cost_has_nothing_to_drop(): void {
		$this->assertFalse( CheckoutPageDecision::drop_cost_on_order_pay( false, 'card', 'repejo_swish' ) );
	}

	public function test_the_order_pay_method_of_each_gateway(): void {
		$this->assertSame( 'card', CheckoutPageDecision::order_pay_method( 'repejo' ) );
		$this->assertSame( 'swish_onetime', CheckoutPageDecision::order_pay_method( 'repejo_swish' ) );
		$this->assertSame( 'invoice', CheckoutPageDecision::order_pay_method( 'repejo_invoice' ) );
	}
}
