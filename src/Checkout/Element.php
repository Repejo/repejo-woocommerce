<?php
/**
 * Renders the <repejo-payment> element.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

use Repejo\WooCommerce\Order\Money;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Element {

	/**
	 * @param string $total    Amount in major units as WooCommerce stores it.
	 * @param string $currency ISO currency code.
	 * @param string $method   The method the element is locked to: card, swish or invoice.
	 */
	public static function render( string $total, string $currency, string $method ): void {
		echo self::html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			Settings::get( 'short_code' ),
			Settings::base_url(),
			Money::format( Money::to_minor( $total ) ),
			$currency,
			self::locale(),
			$method
		);
	}

	public static function html( string $short_code, string $host, string $amount, string $currency, string $locale, string $method ): string {
		return sprintf(
			'<repejo-payment checkout="%s" host="%s" amount="%s" currency="%s" locale="%s" method="%s"></repejo-payment>',
			esc_attr( $short_code ),
			esc_attr( $host ),
			esc_attr( $amount ),
			esc_attr( $currency ),
			esc_attr( $locale ),
			esc_attr( $method )
		);
	}

	/**
	 * The hidden carrier of the cart total, refreshed as a checkout fragment.
	 */
	public static function amount_html( string $total, string $currency ): string {
		return sprintf(
			'<span id="repejo-amount" hidden data-amount="%s" data-currency="%s"></span>',
			esc_attr( Money::format( Money::to_minor( $total ) ) ),
			esc_attr( $currency )
		);
	}

	/**
	 * A focus stop that checkout.js turns into a jump, so that Tab reaches
	 * the element where it is shown rather than where it sits in the DOM.
	 *
	 * @param string $name "slot", "start" or "end".
	 */
	public static function focus_guard( string $name ): string {
		return sprintf( '<span class="repejo-focus-guard" data-repejo-guard="%s" tabindex="0"></span>', esc_attr( $name ) );
	}

	private static function locale(): string {
		return substr( determine_locale(), 0, 2 );
	}
}
