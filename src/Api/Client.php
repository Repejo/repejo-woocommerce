<?php
/**
 * Client for the Repejo Payment Sessions API.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Api;

use Repejo\WooCommerce\Order\Money;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Client {

	public const HOSTS = array(
		'production' => 'app.repejo.se',
		'test'       => 'test.repejo.se',
	);

	/** @var Transport */
	private $transport;

	/** @var string */
	private $base_url;

	/** @var string */
	private $token;

	public function __construct( Transport $transport, string $base_url, string $token ) {
		$this->transport = $transport;
		$this->base_url  = rtrim( $base_url, '/' );
		$this->token     = $token;
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return array{id: string, session_token: string, short_code: string, payment_url: string}
	 */
	public function create_session( array $payload, string $idempotency_key ): array {
		$body = $this->call( 'POST', '/api/v1/payment_session', $payload, array( 'Idempotency-Key' => $idempotency_key ) );
		foreach ( array( 'id', 'session_token', 'short_code' ) as $key ) {
			if ( ! isset( $body[ $key ] ) || ! is_string( $body[ $key ] ) || '' === $body[ $key ] ) {
				throw new ApiException( 201, 'invalid_response', 'missing ' . $key );
			}
		}

		return array(
			'id'            => $body['id'],
			'session_token' => $body['session_token'],
			'short_code'    => $body['short_code'],
			'payment_url'   => isset( $body['payment_url'] ) && is_string( $body['payment_url'] ) ? $body['payment_url'] : '',
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_session( string $id ): array {
		return $this->call( 'GET', '/api/v1/payment_session/' . rawurlencode( $id ), null );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function cancel_session( string $id ): array {
		return $this->call( 'POST', '/api/v1/payment_session/' . rawurlencode( $id ) . '/cancel', array() );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function register_wallet_domain( string $domain ): array {
		return $this->call( 'POST', '/api/v1/wallet_domains', array( 'domain' => $domain ) );
	}

	/**
	 * The real name and address for a personnummer. Server-side only: never
	 * send the answer to the browser.
	 *
	 * @return array<string, mixed>
	 */
	public function lookup_address( string $checkout_id, string $personal_identity_number ): array {
		return $this->call(
			'POST',
			'/api/v1/address_lookup',
			array(
				'checkout_id'              => $checkout_id,
				'personal_identity_number' => $personal_identity_number,
			)
		);
	}

	/**
	 * Repejo's transaction cost, in minor units, for paying $amount_minor with
	 * the method: the fee the buyer can choose to cover.
	 */
	public function quote_transaction_cost( string $checkout_id, int $amount_minor, string $currency, string $payment_method, string $payer_type ): int {
		$body = $this->call(
			'POST',
			'/api/v1/transaction_cost_quote',
			array(
				'checkout_id'    => $checkout_id,
				'amount'         => Money::to_number( $amount_minor ),
				'currency'       => $currency,
				'payment_method' => $payment_method,
				'payer_type'     => $payer_type,
			)
		);

		$cost = $body['transaction_cost'] ?? null;
		if ( is_float( $cost ) ) {
			return (int) round( $cost * 100 );
		}
		$minor = Money::parse( $cost );
		if ( null === $minor ) {
			throw new ApiException( 200, 'invalid_response', 'missing transaction_cost' );
		}

		return $minor;
	}

	/**
	 * @param array<string, mixed>|null $payload
	 * @param array<string, string>     $extra_headers
	 * @return array<string, mixed>
	 */
	private function call( string $method, string $path, ?array $payload, array $extra_headers = array() ): array {
		$headers = array_merge(
			array(
				'Authorization' => 'Bearer ' . $this->token,
				'Accept'        => 'application/json',
			),
			$extra_headers
		);

		$body = null;
		if ( null !== $payload ) {
			$headers['Content-Type'] = 'application/json';
			$body                    = (string) json_encode( (object) $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		$response = $this->transport->request( $method, $this->base_url . $path, $headers, $body );
		$decoded  = json_decode( $response['body'], true );
		$status   = $response['status'];

		if ( $status >= 200 && $status < 300 ) {
			return is_array( $decoded ) ? $decoded : array();
		}

		$code  = 'http_error';
		$field = '';
		if ( is_array( $decoded ) && isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
			$code = $decoded['error'];
		}
		if ( is_array( $decoded ) && isset( $decoded['field'] ) && is_string( $decoded['field'] ) ) {
			$field = $decoded['field'];
		}

		throw new ApiException( $status, $code, '', $field );
	}
}
