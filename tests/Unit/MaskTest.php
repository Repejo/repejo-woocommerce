<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Address\Mask;

final class MaskTest extends TestCase {

	/**
	 * @dataProvider values
	 */
	public function test_masks_like_the_repejo_checkout( string $value, string $masked ): void {
		$this->assertSame( $masked, Mask::text( $value ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function values(): array {
		return array(
			'empty'                       => array( '', '' ),
			'four characters or fewer'    => array( 'Ola', '***' ),
			'exactly four'                => array( 'Anna', '****' ),
			'five to eight: one each end' => array( 'Anders', 'A****s' ),
			'exactly eight'               => array( 'Svensson', 'S******n' ),
			'longer: two each end'        => array( 'Sveavägen 3 D lgh 1402', 'Sv******************02' ),
			'counts å ä ö as one'         => array( 'Åsa Öberg', 'Ås*****rg' ),
			'postal code'                 => array( '11153', '1***3' ),
		);
	}
}
