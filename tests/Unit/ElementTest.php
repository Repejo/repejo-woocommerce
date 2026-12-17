<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Checkout\Element;

final class ElementTest extends TestCase {

	public function test_the_element_is_locked_to_the_gateway_method(): void {
		$html = Element::html( 'AbC12', 'https://app.repejo.se', '365.00', 'SEK', 'sv', 'swish' );

		$this->assertSame(
			'<repejo-payment checkout="AbC12" host="https://app.repejo.se" amount="365.00" currency="SEK" locale="sv" method="swish"></repejo-payment>',
			$html
		);
	}

	public function test_attribute_values_are_escaped(): void {
		$html = Element::html( 'a"b', 'https://app.repejo.se', '1.00', 'SEK', 'sv', 'card' );

		$this->assertStringContainsString( 'checkout="a&quot;b"', $html );
	}
}
