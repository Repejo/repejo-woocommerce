<?php

declare(strict_types=1);

namespace Repejo\WooCommerce\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Api\Client;
use Repejo\WooCommerce\Api\Transport;

final class ClientTest extends TestCase {

	/**
	 * @param array{status: int, body: string} $response
	 */
	private function transport( array $response ): Transport {
		return new class( $response ) implements Transport {
			/** @var array{status: int, body: string} */
			private $response;

			/** @var array<int, array<string, mixed>> */
			public $requests = array();

			public function __construct( array $response ) {
				$this->response = $response;
			}

			public function request( string $method, string $url, array $headers, ?string $body ): array {
				$this->requests[] = compact( 'method', 'url', 'headers', 'body' );
				return $this->response;
			}
		};
	}

	public function test_create_session_posts_json_with_token_and_idempotency_key(): void {
		$transport = $this->transport(
			array(
				'status' => 201,
				'body'   => '{"id":"pls_1","session_token":"tok","short_code":"AbC12","payment_url":"https://test.repejo.se/s/AbC12"}',
			)
		);
		$client    = new Client( $transport, 'https://test.repejo.se/', 'secret-token' );

		$session = $client->create_session( array( 'checkout_id' => 'chk_1', 'metadata' => array( 'wc_order_id' => '42' ) ), 'wc_order_abc-1' );

		$this->assertSame( array( 'id' => 'pls_1', 'session_token' => 'tok', 'short_code' => 'AbC12', 'payment_url' => 'https://test.repejo.se/s/AbC12' ), $session );
		$request = $transport->requests[0];
		$this->assertSame( 'POST', $request['method'] );
		$this->assertSame( 'https://test.repejo.se/api/v1/payment_session', $request['url'] );
		$this->assertSame( 'Bearer secret-token', $request['headers']['Authorization'] );
		$this->assertSame( 'wc_order_abc-1', $request['headers']['Idempotency-Key'] );
		$this->assertSame( 'application/json', $request['headers']['Content-Type'] );
		$this->assertSame( '{"checkout_id":"chk_1","metadata":{"wc_order_id":"42"}}', $request['body'] );
	}

	public function test_a_422_raises_the_api_error_code(): void {
		$client = new Client( $this->transport( array( 'status' => 422, 'body' => '{"error":"order_total_mismatch"}' ) ), 'https://app.repejo.se', 'secret-token' );

		try {
			$client->create_session( array(), 'k' );
			$this->fail( 'expected ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 422, $e->status() );
			$this->assertSame( 'order_total_mismatch', $e->error_code() );
			$this->assertStringNotContainsString( 'secret-token', $e->getMessage() );
		}
	}

	public function test_a_409_on_cancel_raises_payment_session_not_cancellable(): void {
		$client = new Client( $this->transport( array( 'status' => 409, 'body' => '{"error":"payment_session_not_cancellable"}' ) ), 'https://app.repejo.se', 't' );

		try {
			$client->cancel_session( 'pls_1' );
			$this->fail( 'expected ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 'payment_session_not_cancellable', $e->error_code() );
		}
	}

	public function test_a_201_without_a_session_token_is_an_error(): void {
		$client = new Client( $this->transport( array( 'status' => 201, 'body' => '{"id":"pls_1"}' ) ), 'https://app.repejo.se', 't' );

		$this->expectException( ApiException::class );
		$client->create_session( array(), 'k' );
	}

	public function test_get_and_cancel_address_the_session(): void {
		$transport = $this->transport( array( 'status' => 200, 'body' => '{"id":"pls_1","status":"succeeded"}' ) );
		$client    = new Client( $transport, 'https://app.repejo.se', 't' );

		$this->assertSame( 'succeeded', $client->get_session( 'pls_1' )['status'] );
		$client->cancel_session( 'pls_1' );

		$this->assertSame( array( 'GET', 'https://app.repejo.se/api/v1/payment_session/pls_1', null ), array( $transport->requests[0]['method'], $transport->requests[0]['url'], $transport->requests[0]['body'] ) );
		$this->assertSame( array( 'POST', 'https://app.repejo.se/api/v1/payment_session/pls_1/cancel' ), array( $transport->requests[1]['method'], $transport->requests[1]['url'] ) );
	}

	public function test_register_wallet_domain_sends_the_domain(): void {
		$transport = $this->transport( array( 'status' => 201, 'body' => '{}' ) );

		( new Client( $transport, 'https://app.repejo.se', 't' ) )->register_wallet_domain( 'example.se' );

		$this->assertSame( 'https://app.repejo.se/api/v1/wallet_domains', $transport->requests[0]['url'] );
		$this->assertSame( '{"domain":"example.se"}', $transport->requests[0]['body'] );
	}

	public function test_lookup_address_posts_the_checkout_and_the_personnummer(): void {
		$transport = $this->transport(
			array(
				'status' => 200,
				'body'   => '{"first_name":"Anders","last_name":"Svensson","street":"Sveavägen 3 D lgh 1402","postal_code":"11153","city":"Stockholm"}',
			)
		);

		$address = ( new Client( $transport, 'https://test.repejo.se', 'secret-token' ) )->lookup_address( 'chk_1', '19900425-2392' );

		$this->assertSame( 'Anders', $address['first_name'] );
		$this->assertSame( array( 'POST', 'https://test.repejo.se/api/v1/address_lookup' ), array( $transport->requests[0]['method'], $transport->requests[0]['url'] ) );
		$this->assertSame( '{"checkout_id":"chk_1","personal_identity_number":"19900425-2392"}', $transport->requests[0]['body'] );
	}

	public function test_lookup_address_raises_the_api_error_code_without_the_number(): void {
		$client = new Client( $this->transport( array( 'status' => 404, 'body' => '{"error":"person_not_found"}' ) ), 'https://app.repejo.se', 't' );

		try {
			$client->lookup_address( 'chk_1', '19990909-9997' );
			$this->fail( 'expected ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 404, $e->status() );
			$this->assertSame( 'person_not_found', $e->error_code() );
			$this->assertStringNotContainsString( '19990909', $e->getMessage() );
		}
	}

	public function test_quote_transaction_cost_posts_the_base_and_returns_the_cost_in_minor_units(): void {
		$transport = $this->transport( array( 'status' => 200, 'body' => '{"transaction_cost":4.5}' ) );

		$cost = ( new Client( $transport, 'https://test.repejo.se', 'secret-token' ) )->quote_transaction_cost( 'chk_1', 34000, 'SEK', 'card', 'private' );

		$this->assertSame( 450, $cost );
		$this->assertSame( array( 'POST', 'https://test.repejo.se/api/v1/transaction_cost_quote' ), array( $transport->requests[0]['method'], $transport->requests[0]['url'] ) );
		$this->assertSame( 'Bearer secret-token', $transport->requests[0]['headers']['Authorization'] );
		$this->assertSame( '{"checkout_id":"chk_1","amount":340,"currency":"SEK","payment_method":"card","payer_type":"private"}', $transport->requests[0]['body'] );
	}

	public function test_quote_transaction_cost_reads_a_whole_or_decimal_string_cost(): void {
		$whole   = new Client( $this->transport( array( 'status' => 200, 'body' => '{"transaction_cost":4}' ) ), 'https://app.repejo.se', 't' );
		$decimal = new Client( $this->transport( array( 'status' => 200, 'body' => '{"transaction_cost":"3.25"}' ) ), 'https://app.repejo.se', 't' );

		$this->assertSame( 400, $whole->quote_transaction_cost( 'chk_1', 29050, 'SEK', 'swish', 'company' ) );
		$this->assertSame( 325, $decimal->quote_transaction_cost( 'chk_1', 29050, 'SEK', 'swish', 'company' ) );
	}

	public function test_quote_transaction_cost_without_a_cost_is_an_error(): void {
		$client = new Client( $this->transport( array( 'status' => 200, 'body' => '{}' ) ), 'https://app.repejo.se', 't' );

		$this->expectException( ApiException::class );
		$client->quote_transaction_cost( 'chk_1', 29000, 'SEK', 'card', 'private' );
	}

	public function test_quote_transaction_cost_raises_the_api_error_code(): void {
		$client = new Client( $this->transport( array( 'status' => 422, 'body' => '{"error":"transaction_cost_not_allowed"}' ) ), 'https://app.repejo.se', 't' );

		try {
			$client->quote_transaction_cost( 'chk_1', 29000, 'SEK', 'card', 'private' );
			$this->fail( 'expected ApiException' );
		} catch ( ApiException $e ) {
			$this->assertSame( 422, $e->status() );
			$this->assertSame( 'transaction_cost_not_allowed', $e->error_code() );
		}
	}
}
