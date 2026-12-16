<?php
/**
 * Development only (mounted by docker-compose, never shipped): answers the
 * plugin's Repejo API calls locally while the option repejo_dev_mock_api is
 * "yes", so the checkout flow can run without a Repejo server.
 *
 *   wp option update repejo_dev_mock_api yes
 *   wp option update repejo_dev_mock_session_status succeeded
 *
 * @package Repejo\WooCommerce
 */

add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) {
		if ( 'yes' !== get_option( 'repejo_dev_mock_api' ) || ! preg_match( '#^https://(app|test)\.repejo\.se(/api/v1/.*)$#', $url, $m ) ) {
			return $response;
		}

		$path   = $m[2];
		$method = $args['method'] ?? 'GET';
		$reply  = static function ( int $status, array $body ) {
			return array(
				'headers'  => array( 'content-type' => 'application/json' ),
				'body'     => wp_json_encode( $body ),
				'response' => array( 'code' => $status, 'message' => '' ),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		if ( 'POST' === $method && '/api/v1/payment_session' === $path ) {
			$payload = json_decode( (string) $args['body'], true );
			update_option( 'repejo_dev_mock_last_payload', $payload, false );
			$id = 'pls_mock_' . substr( md5( (string) $args['headers']['Idempotency-Key'] ), 0, 8 );
			return $reply( 201, array( 'id' => $id, 'session_token' => 'tok_' . $id, 'short_code' => 'MOCK1', 'payment_url' => 'https://test.repejo.se/s/MOCK1' ) );
		}
		if ( 'GET' === $method && preg_match( '#^/api/v1/payment_session/([^/]+)$#', $path, $s ) ) {
			$payload = get_option( 'repejo_dev_mock_last_payload' );
			return $reply(
				200,
				array(
					'id'                  => $s[1],
					'status'              => get_option( 'repejo_dev_mock_session_status', 'created' ),
					'amount'              => $payload['subscription']['amount'] ?? null,
					'currency'            => $payload['subscription']['currency'] ?? null,
					'used_payment_method' => 'card',
					'receivable_id'       => 'rec_mock',
				)
			);
		}
		if ( 'POST' === $method && preg_match( '#/cancel$#', $path ) ) {
			return $reply( 200, array( 'status' => 'cancelled' ) );
		}
		if ( 'POST' === $method && '/api/v1/wallet_domains' === $path ) {
			return $reply( 201, array( 'domain' => json_decode( (string) $args['body'], true )['domain'] ?? '' ) );
		}

		return $reply( 404, array( 'error' => array( 'code' => 'not_found' ) ) );
	},
	10,
	3
);
