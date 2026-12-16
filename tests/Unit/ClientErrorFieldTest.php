<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Api\Client;
use Repejo\WooCommerce\Api\Transport;

final class ClientErrorFieldTest extends TestCase {

	public function test_an_unknown_field_error_names_the_field(): void {
		$transport = new class() implements Transport {
			public function request( string $method, string $url, array $headers, ?string $body ): array {
				return array( 'status' => 422, 'body' => '{"error":"unknown_field","field":"order.lines.1.tax"}' );
			}
		};

		try {
			( new Client( $transport, 'https://test.repejo.se', 't' ) )->create_session( array(), 'k' );
			$this->fail( 'expected an ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 'unknown_field', $e->error_code() );
			$this->assertSame( 'order.lines.1.tax', $e->field() );
			$this->assertStringContainsString( 'order.lines.1.tax', $e->getMessage() );
		}
	}
}
