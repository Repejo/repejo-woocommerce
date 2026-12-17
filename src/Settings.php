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

	public static function enabled(): bool {
		return 'yes' === self::get( 'enabled' );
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
