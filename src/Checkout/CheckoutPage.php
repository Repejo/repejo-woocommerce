<?php
/**
 * Repejo's checkout page: when only Repejo's gateways are available,
 * <repejo-checkout-form> replaces WooCommerce's checkout form. WooCommerce's
 * form stays on the page, hidden, and checkout-form.js fills it in and posts
 * it when the buyer pays; the order review stays visible beside the element.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

use Repejo\WooCommerce\Address\AddressLookup;
use Repejo\WooCommerce\Address\FetchedAddress;
use Repejo\WooCommerce\Company\CompanyFields;
use Repejo\WooCommerce\Order\Money;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CheckoutPage {

	public const SETTING       = 'checkout_page';
	public const TEMPLATE      = 'checkout/form-checkout.php';
	public const POSTED_MARKER = 'repejo_checkout_page';
	public const SCRIPT        = 'repejo-wc-checkout-form';

	/** @var bool|null */
	private static $takeover = null;

	public function register(): void {
		add_filter( 'woocommerce_locate_template', array( $this, 'locate_template' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'template_redirect', array( $this, 'start_fresh' ) );
	}

	/**
	 * <repejo-checkout-form> starts without extras, so a newly rendered
	 * checkout page forgets the extras chosen on an earlier one.
	 */
	public function start_fresh(): void {
		if ( is_checkout() && ! is_wc_endpoint_url() && self::takeover() ) {
			Extras::create()->forget();
		}
	}

	public static function setting_on(): bool {
		return 'no' !== Settings::get( self::SETTING );
	}

	/**
	 * Whether this request shows Repejo's checkout page.
	 */
	public static function takeover(): bool {
		if ( null === self::$takeover ) {
			self::$takeover = CheckoutPageDecision::takeover(
				self::setting_on(),
				self::page(),
				self::available_gateways(),
				WC()->cart ? WC()->cart->needs_shipping_address() : false
			);
		}

		return self::$takeover;
	}

	/**
	 * Whether this cart is paid on Repejo's checkout page, whatever page the
	 * request is for: only then does it carry the extras' fees.
	 */
	public static function cart_qualifies(): bool {
		return CheckoutPageDecision::takeover(
			self::setting_on(),
			CheckoutPageDecision::CHECKOUT,
			self::available_gateways(),
			WC()->cart ? WC()->cart->needs_shipping_address() : false
		);
	}

	/**
	 * Whether the posted checkout came from Repejo's checkout page.
	 */
	public static function posted_from_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		return isset( $_POST[ self::POSTED_MARKER ] ) && '1' === $_POST[ self::POSTED_MARKER ];
	}

	private static function page(): string {
		if ( is_checkout_pay_page() ) {
			return CheckoutPageDecision::ORDER_PAY;
		}
		if ( is_order_received_page() ) {
			return CheckoutPageDecision::ORDER_RECEIVED;
		}

		return is_checkout() ? CheckoutPageDecision::CHECKOUT : CheckoutPageDecision::OTHER;
	}

	/**
	 * @return string[]
	 */
	private static function available_gateways(): array {
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();

		return array_map( 'strval', array_keys( $gateways ) );
	}

	/**
	 * @param string $template      Located template path.
	 * @param string $template_name Template name relative to the templates folder.
	 */
	public function locate_template( $template, $template_name ): string {
		if ( self::TEMPLATE !== $template_name || ! self::takeover() ) {
			return (string) $template;
		}

		return REPEJO_WC_DIR . 'templates/' . self::TEMPLATE;
	}

	/**
	 * The element's attributes, for the template.
	 *
	 * @return array{checkout: string, host: string, locale: string, amount: string, currency: string}
	 */
	public static function element_attributes(): array {
		return array(
			'checkout' => Settings::get( 'short_code' ),
			'host'     => Settings::base_url(),
			'locale'   => Element::locale(),
			'amount'   => Money::format( Money::to_minor( (string) WC()->cart->get_total( 'edit' ) ) ),
			'currency' => get_woocommerce_currency(),
		);
	}

	public function enqueue(): void {
		if ( ! self::takeover() || has_block( 'woocommerce/checkout', wc_get_page_id( 'checkout' ) ) ) {
			return;
		}

		wp_enqueue_script( ClassicCheckout::ELEMENT_HANDLE, Settings::base_url() . '/assets/checkout.js', array(), null, array( 'strategy' => 'defer', 'in_footer' => false ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_enqueue_style( 'repejo-wc-checkout-page', REPEJO_WC_URL . 'assets/css/checkout-page.css', array(), REPEJO_WC_VERSION );
		wp_enqueue_script( self::SCRIPT, REPEJO_WC_URL . 'assets/js/checkout-form.js', array( 'jquery', 'wc-checkout' ), REPEJO_WC_VERSION, true );
		wp_localize_script(
			self::SCRIPT,
			'repejoWcCheckoutForm',
			array(
				'gatewayOfMethod' => CheckoutPageDecision::GATEWAY_OF_METHOD,
				'extras'          => Extras::active() ? array(
					'url'   => \WC_AJAX::get_endpoint( Extras::AJAX ),
					'nonce' => wp_create_nonce( Extras::AJAX ),
				) : null,
				'address'         => AddressLookup::active() ? AddressLookup::params() : null,
				'fields'          => array(
					'addressFetched'     => FetchedAddress::FIELD,
					'company'            => CompanyFields::CHECKBOX,
					'organisationNumber' => CompanyFields::ORGANISATION_NUMBER,
					'paymentMethod'      => Extras::POSTED_METHOD,
					'cover'              => Extras::POSTED_COVER,
					'gift'               => Extras::POSTED_GIFT,
				),
				'i18n'            => array(
					'orderFailed'       => __( 'Ordern kunde inte skickas. Försök igen.', 'repejo-woocommerce' ),
					'methodUnavailable' => __( 'Betalsättet går inte att använda här. Välj ett annat.', 'repejo-woocommerce' ),
					'cartEmpty'         => __( 'Varukorgen är tom. Ladda om sidan.', 'repejo-woocommerce' ),
				),
			)
		);
	}
}
