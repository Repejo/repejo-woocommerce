<?php
/**
 * Read access to the gateway settings for the components that run outside
 * the gateway object (webhook, checkout assets, thank-you page).
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

use Repejo\WooCommerce\Api\Client;
use Repejo\WooCommerce\Api\WpTransport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	public const GATEWAY_ID = 'repejo';
	public const OPTION     = 'woocommerce_repejo_settings';

	/**
	 * The gateway id for each method the <repejo-payment> element can be
	 * locked to. Card keeps the plugin's first id, so its stored settings,
	 * which hold the connection for all three, stay valid.
	 */
	public const GATEWAYS = array(
		'card'    => self::GATEWAY_ID,
		'swish'   => 'repejo_swish',
		'invoice' => 'repejo_invoice',
	);

	public static function gateway_id( string $method ): string {
		if ( ! isset( self::GATEWAYS[ $method ] ) ) {
			throw new \InvalidArgumentException( 'Not a Repejo method: ' . $method );
		}

		return self::GATEWAYS[ $method ];
	}

	public static function is_gateway( string $gateway_id ): bool {
		return in_array( $gateway_id, self::GATEWAYS, true );
	}

	public static function method_of( string $gateway_id ): string {
		$method = array_search( $gateway_id, self::GATEWAYS, true );
		if ( false === $method ) {
			throw new \InvalidArgumentException( 'Not a Repejo gateway: ' . $gateway_id );
		}

		return $method;
	}

	/**
	 * @return array<string, string>
	 */
	public static function all(): array {
		$settings = get_option( self::OPTION, array() );

		return is_array( $settings ) ? $settings : array();
	}

	public static function get( string $key ): string {
		$settings = self::all();

		return isset( $settings[ $key ] ) && is_scalar( $settings[ $key ] ) ? trim( (string) $settings[ $key ] ) : '';
	}

	/**
	 * Whether any of the three gateways is turned on.
	 */
	public static function enabled(): bool {
		foreach ( self::GATEWAYS as $gateway_id ) {
			$settings = get_option( 'woocommerce_' . $gateway_id . '_settings', array() );
			if ( is_array( $settings ) && isset( $settings['enabled'] ) && 'yes' === $settings['enabled'] ) {
				return true;
			}
		}

		return false;
	}

	public static function host(): string {
		$environment = 'test' === self::get( 'environment' ) ? 'test' : 'production';

		/**
		 * The Repejo host the plugin talks to, e.g. "app.repejo.se". Filter it
		 * to point a development site at a local Repejo server.
		 *
		 * @param string $host        Host name, optionally with port.
		 * @param string $environment "production" or "test".
		 */
		return (string) apply_filters( 'repejo_wc_host', Client::HOSTS[ $environment ], $environment );
	}

	/**
	 * The Repejo URL the buyer's browser loads the element from.
	 */
	public static function base_url(): string {
		$host = self::host();

		return ( 0 === strpos( $host, 'localhost' ) ? 'http://' : 'https://' ) . $host;
	}

	/**
	 * The Repejo URL the shop's server calls the API on. The same as
	 * base_url() unless filtered, e.g. for a site in Docker that reaches a
	 * local Repejo server through host.docker.internal.
	 */
	public static function api_base_url(): string {
		return (string) apply_filters( 'repejo_wc_api_base_url', self::base_url() );
	}

	/**
	 * Names of the settings that must be filled in before the gateway can take
	 * payments. Empty when the gateway is fully configured.
	 *
	 * @return string[]
	 */
	public static function missing(): array {
		$labels  = array(
			'api_token'      => __( 'API-nyckel', 'repejo-woocommerce' ),
			'checkout_id'    => __( 'Checkout-id', 'repejo-woocommerce' ),
			'short_code'     => __( 'Checkoutens kortkod', 'repejo-woocommerce' ),
			'webhook_secret' => __( 'Webhook-hemlighet', 'repejo-woocommerce' ),
		);
		$missing = array();
		foreach ( $labels as $key => $label ) {
			if ( '' === self::get( $key ) ) {
				$missing[] = $label;
			}
		}

		return $missing;
	}

	public static function client(): Client {
		return new Client( new WpTransport(), self::api_base_url(), self::get( 'api_token' ) );
	}

	public static function webhook_url(): string {
		return rest_url( 'repejo/v1/webhook' );
	}
}
