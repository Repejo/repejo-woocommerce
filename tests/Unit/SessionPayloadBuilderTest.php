<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Order\OrderSnapshot;
use Repejo\WooCommerce\Order\SessionPayloadBuilder;

final class SessionPayloadBuilderTest extends TestCase {

	private const BILLING = array(
		'first_name' => 'Anna',
		'last_name'  => 'Andersson',
		'email'      => 'anna@example.com',
		'phone'      => '+46701234567',
		'address_1'  => 'Storgatan 1',
		'address_2'  => 'lgh 1101',
		'postcode'   => '11122',
		'city'       => 'Stockholm',
		'country'    => 'SE',
		'company'    => '',
	);

	private function order( array $overrides = array() ): OrderSnapshot {
		$values = array_merge(
			array(
				'billing'             => self::BILLING,
				'is_company'          => false,
				'organisation_number' => '',
				'lines'               => array(
					array( 'type' => 'product', 'name' => 'Gåvobevis Get', 'sku' => 'GET-1', 'quantity' => 1, 'subtotal_minor' => 29000, 'total_minor' => 29000 ),
					array( 'type' => 'product', 'name' => 'Tryckt kort', 'sku' => 'KORT', 'quantity' => 2, 'subtotal_minor' => 5000, 'total_minor' => 5000 ),
					array( 'type' => 'fee', 'name' => 'Expeditionsavgift', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => 2500, 'total_minor' => 2500 ),
				),
				'shipping'            => array(),
				'total'               => 36500,
				'payment_method'      => '',
			),
			$overrides
		);

		return new OrderSnapshot(
			42,
			'wc_order_abc123',
			'1042',
			'SEK',
			$values['total'],
			$values['billing'],
			$values['is_company'],
			$values['organisation_number'],
			$values['lines'],
			$values['shipping'],
			$values['payment_method']
		);
	}

	private function build( OrderSnapshot $order ): array {
		return SessionPayloadBuilder::build( $order, 'chk_123', 'https://shop.test/kassan/order-received/42/?key=wc_order_abc123', 'https://shop.test/kassan/order-pay/42/' );
	}

	public function test_maps_an_order_to_a_payment_session(): void {
		$payload = $this->build( $this->order() );

		$this->assertSame( 'chk_123', $payload['checkout_id'] );
		$this->assertSame( 'subscription', $payload['request_type'] );
		$this->assertSame( array( 'amount' => 365, 'currency' => 'SEK' ), $payload['subscription'] );
		$this->assertSame( 'https://shop.test/kassan/order-received/42/?key=wc_order_abc123', $payload['success_url'] );
		$this->assertSame( 'https://shop.test/kassan/order-pay/42/', $payload['cancel_url'] );
		$this->assertSame( array( 'wc_order_id' => '42', 'wc_order_key' => 'wc_order_abc123' ), $payload['metadata'] );
		$this->assertSame( '1042', $payload['merchant_reference'] );
		$this->assertSame( 3600, $payload['expires_in'] );
		$this->assertSame( '42', $payload['order']['external_id'] );
		$this->assertSame( '1042', $payload['order']['number'] );
		$this->assertArrayNotHasKey( 'shipping', $payload['order'] );
	}

	public function test_expiry_follows_the_shops_hold_stock_minutes(): void {
		$this->assertSame( 3600, SessionPayloadBuilder::expires_in( '' ) );
		$this->assertSame( 3600, SessionPayloadBuilder::expires_in( false ) );
		$this->assertSame( 600, SessionPayloadBuilder::expires_in( '10' ) );
		$this->assertSame( 60, SessionPayloadBuilder::expires_in( '0' ) );
		$this->assertSame( 7200, SessionPayloadBuilder::expires_in( 120 ) );
	}

	public function test_build_sends_the_given_expiry(): void {
		$payload = SessionPayloadBuilder::build( $this->order(), 'chk_123', 'https://s/ok', 'https://s/pay', 600 );

		$this->assertSame( 600, $payload['expires_in'] );
	}

	public function test_lines_carry_unit_price_and_total_fees_are_fee_lines_and_no_sku_is_left_out(): void {
		$lines = $this->build( $this->order() )['order']['lines'];

		$this->assertSame(
			array(
				array( 'type' => 'product', 'name' => 'Gåvobevis Get', 'sku' => 'GET-1', 'quantity' => 1, 'unit_price' => '290.00', 'total' => '290.00' ),
				array( 'type' => 'product', 'name' => 'Tryckt kort', 'sku' => 'KORT', 'quantity' => 2, 'unit_price' => '25.00', 'total' => '50.00' ),
				array( 'type' => 'fee', 'name' => 'Expeditionsavgift', 'quantity' => 1, 'unit_price' => '25.00', 'total' => '25.00' ),
			),
			$lines
		);
	}

	public function test_line_totals_add_up_to_the_session_amount(): void {
		$payload = $this->build( $this->order() );
		$sum     = array_sum(
			array_map(
				static function ( array $line ): int {
					return (int) round( (float) $line['total'] * 100 );
				},
				$payload['order']['lines']
			)
		);

		$this->assertSame( 36500, $sum );
	}

	public function test_a_donation_line_keeps_its_type(): void {
		$order = $this->order(
			array(
				'lines' => array( array( 'type' => 'donation', 'name' => 'Valfri gåva', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => 15000, 'total_minor' => 15000 ) ),
				'total' => 15000,
			)
		);

		$this->assertSame( 'donation', $this->build( $order )['order']['lines'][0]['type'] );
	}

	public function test_shipping_lines_are_summed_into_one_shipping(): void {
		$order = $this->order(
			array(
				'shipping' => array(
					array( 'name' => 'PostNord', 'total_minor' => 4900 ),
					array( 'name' => 'Expressfrakt', 'total_minor' => 1000 ),
				),
				'total'    => 42400,
			)
		);

		$this->assertSame( array( 'name' => 'PostNord, Expressfrakt', 'amount' => '59.00' ), $this->build( $order )['order']['shipping'] );
	}

	public function test_a_private_buyer_is_sent_from_the_billing_address(): void {
		$payer = $this->build( $this->order() )['payer'];

		$this->assertSame(
			array(
				'first_name'   => 'Anna',
				'last_name'    => 'Andersson',
				'email'        => 'anna@example.com',
				'phone_number'    => '+46701234567',
				'address_street'  => 'Storgatan 1 lgh 1101',
				'address_zip'     => '11122',
				'address_city'    => 'Stockholm',
				'address_country' => 'SE',
			),
			$payer
		);
	}

	public function test_an_empty_phone_is_left_out(): void {
		$order = $this->order( array( 'billing' => array_merge( self::BILLING, array( 'phone' => '' ) ) ) );

		$this->assertArrayNotHasKey( 'phone_number', $this->build( $order )['payer'] );
	}

	public function test_a_company_buyer_gets_invoice_details(): void {
		$order = $this->order(
			array(
				'billing'             => array_merge( self::BILLING, array( 'company' => 'Exempel AB' ) ),
				'is_company'          => true,
				'organisation_number' => '556016-0680',
			)
		);

		$payer = $this->build( $order )['payer'];

		$this->assertSame( 'company', $payer['payer_type'] );
		$this->assertSame( 'Exempel AB', $payer['company_name'] );
		$this->assertSame( '556016-0680', $payer['organisation_number'] );
		$this->assertSame( 'anna@example.com', $payer['invoice_email'] );
		$this->assertSame( 'Anna Andersson', $payer['invoice_reference'] );
		$this->assertSame(
			array(
				'street' => 'Storgatan 1 lgh 1101',
				'zip'    => '11122',
				'city'   => 'Stockholm',
			),
			$payer['invoice_address']
		);
	}

	public function test_a_private_buyer_has_no_company_fields(): void {
		$this->assertArrayNotHasKey( 'payer_type', $this->build( $this->order() )['payer'] );
	}

	private static function line_sum( array $payload ): int {
		$sum = array_sum(
			array_map(
				static function ( array $line ): int {
					return (int) round( (float) $line['total'] * 100 );
				},
				$payload['order']['lines']
			)
		);
		if ( isset( $payload['order']['shipping'] ) ) {
			$sum += (int) round( (float) $payload['order']['shipping']['amount'] * 100 );
		}

		return $sum;
	}

	public function test_a_quantity_line_with_a_fixed_cart_coupon_sends_the_list_price_and_the_discounted_total(): void {
		$order = $this->order(
			array(
				'lines' => array( array( 'type' => 'product', 'name' => 'Tryckt kort', 'sku' => 'KORT', 'quantity' => 3, 'subtotal_minor' => 15000, 'total_minor' => 14000 ) ),
				'total' => 14000,
			)
		);

		$payload = $this->build( $order );

		$this->assertSame(
			array( array( 'type' => 'product', 'name' => 'Tryckt kort', 'sku' => 'KORT', 'quantity' => 3, 'unit_price' => '50.00', 'total' => '140.00' ) ),
			$payload['order']['lines']
		);
		$this->assertSame( 14000, self::line_sum( $payload ) );
	}

	public function test_a_coupon_split_over_lines_with_shipping_adds_up_to_the_amount(): void {
		$order = $this->order(
			array(
				'lines'    => array(
					array( 'type' => 'product', 'name' => 'Gåvobevis', 'sku' => 'A', 'quantity' => 2, 'subtotal_minor' => 20000, 'total_minor' => 16001 ),
					array( 'type' => 'product', 'name' => 'Kort', 'sku' => 'B', 'quantity' => 1, 'subtotal_minor' => 5000, 'total_minor' => 4000 ),
				),
				'shipping' => array( array( 'name' => 'PostNord', 'total_minor' => 4900 ) ),
				'total'    => 24901,
			)
		);

		$payload = $this->build( $order );
		$lines   = $payload['order']['lines'];

		$this->assertSame( array( '100.00', '160.01' ), array( $lines[0]['unit_price'], $lines[0]['total'] ) );
		$this->assertSame( array( '50.00', '40.00' ), array( $lines[1]['unit_price'], $lines[1]['total'] ) );
		$this->assertSame( 24901, self::line_sum( $payload ) );
	}

	public function test_an_ore_of_tax_rounding_goes_on_the_largest_line(): void {
		$order = $this->order(
			array(
				'lines'    => array(
					array( 'type' => 'product', 'name' => 'Kort', 'sku' => 'B', 'quantity' => 1, 'subtotal_minor' => 3333, 'total_minor' => 3333 ),
					array( 'type' => 'product', 'name' => 'Gåvobevis', 'sku' => 'A', 'quantity' => 3, 'subtotal_minor' => 9999, 'total_minor' => 9999 ),
				),
				'shipping' => array( array( 'name' => 'PostNord', 'total_minor' => 4900 ) ),
				'total'    => 18233,
			)
		);

		$payload = $this->build( $order );

		$this->assertSame( '33.33', $payload['order']['lines'][0]['total'] );
		$this->assertSame( '100.00', $payload['order']['lines'][1]['total'] );
		$this->assertSame( '33.33', $payload['order']['lines'][1]['unit_price'] );
		$this->assertSame( 18233, self::line_sum( $payload ) );
	}

	public function test_a_gap_larger_than_rounding_is_not_hidden(): void {
		$order = $this->order(
			array(
				'lines' => array( array( 'type' => 'product', 'name' => 'Kort', 'sku' => 'B', 'quantity' => 1, 'subtotal_minor' => 5000, 'total_minor' => 5000 ) ),
				'total' => 4000,
			)
		);

		$this->assertSame( '50.00', $this->build( $order )['order']['lines'][0]['total'] );
	}

	public function test_a_negative_fee_is_a_discount_line(): void {
		$order = $this->order(
			array(
				'lines' => array(
					array( 'type' => 'product', 'name' => 'Gåvobevis', 'sku' => 'A', 'quantity' => 1, 'subtotal_minor' => 29000, 'total_minor' => 29000 ),
					array( 'type' => 'fee', 'name' => 'Medlemsrabatt', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => -2000, 'total_minor' => -2000 ),
				),
				'total' => 27000,
			)
		);

		$payload = $this->build( $order );

		$this->assertSame(
			array( 'type' => 'discount', 'name' => 'Medlemsrabatt', 'quantity' => 1, 'unit_price' => '20.00', 'total' => '-20.00' ),
			$payload['order']['lines'][1]
		);
		$this->assertSame( 27000, self::line_sum( $payload ) );
	}

	public function test_names_longer_than_255_characters_are_cut(): void {
		$long  = str_repeat( 'å', 300 );
		$order = $this->order(
			array(
				'lines'    => array( array( 'type' => 'product', 'name' => $long, 'sku' => 'A', 'quantity' => 1, 'subtotal_minor' => 5000, 'total_minor' => 5000 ) ),
				'shipping' => array( array( 'name' => $long, 'total_minor' => 0 ) ),
				'total'    => 5000,
			)
		);

		$payload = $this->build( $order );

		$this->assertSame( str_repeat( 'å', 255 ), $payload['order']['lines'][0]['name'] );
		$this->assertSame( str_repeat( 'å', 255 ), $payload['order']['shipping']['name'] );
	}

	private const EXTRAS = array(
		array( 'type' => 'product', 'name' => 'Gåvobevis Get', 'sku' => 'GET-1', 'quantity' => 1, 'subtotal_minor' => 29000, 'total_minor' => 29000 ),
		array( 'type' => 'donation', 'name' => 'Extra gåva', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => 5000, 'total_minor' => 5000 ),
		array( 'type' => 'transaction_cost', 'name' => 'Transaktionskostnad', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => 412, 'total_minor' => 412 ),
	);

	public function test_extras_are_sent_as_donation_and_transaction_cost_lines(): void {
		$payload = $this->build( $this->order( array( 'lines' => self::EXTRAS, 'total' => 34412, 'payment_method' => 'card' ) ) );

		$this->assertSame(
			array(
				array( 'type' => 'donation', 'name' => 'Extra gåva', 'quantity' => 1, 'unit_price' => '50.00', 'total' => '50.00' ),
				array( 'type' => 'transaction_cost', 'name' => 'Transaktionskostnad', 'quantity' => 1, 'unit_price' => '4.12', 'total' => '4.12' ),
			),
			array_slice( $payload['order']['lines'], 1 )
		);
		$this->assertSame( 34412, self::line_sum( $payload ) );
	}

	public function test_a_transaction_cost_line_sends_the_payment_method(): void {
		$payload = $this->build( $this->order( array( 'lines' => self::EXTRAS, 'total' => 34412, 'payment_method' => 'swish' ) ) );

		$this->assertSame( array( 'type' => 'swish' ), $payload['payment_method'] );
	}

	public function test_a_transaction_cost_line_locks_the_session_to_its_method(): void {
		$payload = $this->build( $this->order( array( 'lines' => self::EXTRAS, 'total' => 34412, 'payment_method' => 'swish_onetime' ) ) );

		$this->assertSame( array( 'swish_onetime' ), $payload['allowed_payment_methods'] );
	}

	public function test_without_a_transaction_cost_line_no_payment_method_is_sent(): void {
		$payload = $this->build( $this->order( array( 'lines' => array_slice( self::EXTRAS, 0, 2 ), 'total' => 34000, 'payment_method' => 'swish' ) ) );

		$this->assertArrayNotHasKey( 'payment_method', $payload );
		$this->assertArrayNotHasKey( 'allowed_payment_methods', $payload );
	}

	public function test_tax_rounding_never_lands_on_the_transaction_cost(): void {
		$order = $this->order(
			array(
				'lines'          => array(
					array( 'type' => 'product', 'name' => 'Kort', 'sku' => 'B', 'quantity' => 1, 'subtotal_minor' => 333, 'total_minor' => 333 ),
					array( 'type' => 'transaction_cost', 'name' => 'Transaktionskostnad', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => 400, 'total_minor' => 400 ),
				),
				'total'          => 734,
				'payment_method' => 'card',
			)
		);

		$lines = $this->build( $order )['order']['lines'];

		$this->assertSame( array( '3.34', '4.00' ), array( $lines[0]['total'], $lines[1]['total'] ) );
	}
}
