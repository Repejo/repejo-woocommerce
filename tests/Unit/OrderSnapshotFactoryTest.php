<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Order\OrderSnapshotFactory;

final class OrderSnapshotFactoryTest extends TestCase {

	public function test_a_fee_marked_transaction_cost_is_a_transaction_cost_line(): void {
		$this->assertSame(
			array( 'type' => 'transaction_cost', 'name' => 'Transaktionskostnad', 'sku' => '', 'quantity' => 1, 'subtotal_minor' => 412, 'total_minor' => 412 ),
			OrderSnapshotFactory::fee_line( 'Transaktionskostnad', 412, 'transaction_cost' )
		);
	}

	public function test_a_fee_marked_donation_is_a_donation_line(): void {
		$this->assertSame( 'donation', OrderSnapshotFactory::fee_line( 'Extra gåva', 5000, 'donation' )['type'] );
	}

	public function test_any_other_fee_stays_a_fee(): void {
		$this->assertSame( 'fee', OrderSnapshotFactory::fee_line( 'Expeditionsavgift', 2500, '' )['type'] );
		$this->assertSame( 'fee', OrderSnapshotFactory::fee_line( 'Expeditionsavgift', 2500, 'product' )['type'] );
	}
}
