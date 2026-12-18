<?php
/**
 * Plugin orchestrator: wires every component to WordPress hooks.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	/**
	 * Boot all components. Called once on `plugins_loaded`.
	 */
	public function boot(): void {
		load_plugin_textdomain(
			'repejo-woocommerce',
			false,
			dirname( plugin_basename( REPEJO_WC_FILE ) ) . '/languages'
		);

		// Updates must keep working even if WooCommerce is missing, so a
		// customer can always update their way out of a broken state.
		( new Updater() )->register();

		$dependencies = new Dependencies();
		if ( ! $dependencies->woocommerce_active() ) {
			$dependencies->register_missing_notice();
			return;
		}

		add_filter( 'woocommerce_payment_gateways', array( $this, 'add_gateway' ) );
		( new Admin() )->register();
		( new Checkout\ClassicCheckout() )->register();
		( new Checkout\CheckoutPage() )->register();
		( new Company\CompanyFields() )->register();
		( new Address\AddressLookup() )->register();
		Checkout\Extras::create()->register();
		( new Webhook\WebhookController() )->register();
		( new ThankYou() )->register();
	}

	/**
	 * @param array<int, string|object> $gateways
	 * @return array<int, string|object>
	 */
	public function add_gateway( $gateways ): array {
		$gateways   = is_array( $gateways ) ? $gateways : array();
		$gateways[] = Gateways\CardGateway::class;
		$gateways[] = Gateways\SwishGateway::class;
		$gateways[] = Gateways\InvoiceGateway::class;

		return $gateways;
	}
}
