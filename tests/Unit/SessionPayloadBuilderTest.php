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
					array( 'type' => 'product', 'name' => 'Gåvobevis Get', 'sku' => 'GET-1', 'quantity' => 1, 'total_minor' => 29000 ),
					array( 'type' => 'product', 'name' => 'Tryckt kort', 'sku' => 'KORT', 'quantity' => 2, 'total_minor' => 5000 ),
					array( 'type' => 'fee', 'name' => 'Expeditionsavgift', 'sku' => '', 'quantity' => 1, 'total_minor' => 2500 ),
				),
				'shipping'            => array(),
				'total'               => 36500,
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
			$values['shipping']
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
				'lines' => array( array( 'type' => 'donation', 'name' => 'Valfri gåva', 'sku' => '', 'quantity' => 1, 'total_minor' => 15000 ) ),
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
				'street'  => 'Storgatan 1 lgh 1101',
				'zip'     => '11122',
				'city'    => 'Stockholm',
				'country' => 'SE',
			),
			$payer['invoice_address']
		);
	}

	public function test_a_private_buyer_has_no_company_fields(): void {
		$this->assertArrayNotHasKey( 'payer_type', $this->build( $this->order() )['payer'] );
	}
}
