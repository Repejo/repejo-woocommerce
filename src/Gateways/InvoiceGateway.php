<?php
/**
 * The "repejo_invoice" gateway: invoice, offered only to a buyer who ticked
 * "Jag handlar som företag".
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Gateways;

use Repejo\WooCommerce\Company\CompanyFields;
use Repejo\WooCommerce\Gateway;
use Repejo\WooCommerce\Order\Meta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InvoiceGateway extends Gateway {

	public function __construct() {
		parent::__construct(
			'invoice',
			__( 'Repejo – faktura', 'repejo-woocommerce' ),
			__( 'Ta betalt med faktura genom Repejo. Visas bara när köparen kryssat i Jag handlar som företag.', 'repejo-woocommerce' )
		);
	}

	public function init_form_fields(): void {
		$this->form_fields = array_merge(
			$this->checkout_fields( __( 'Ta betalt med faktura genom Repejo', 'repejo-woocommerce' ), __( 'Faktura', 'repejo-woocommerce' ) ),
			SharedConnection::field()
		);
	}

	public function is_available(): bool {
		return parent::is_available() && self::buyer_is_company();
	}

	private static function buyer_is_company(): bool {
		if ( is_checkout_pay_page() ) {
			$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
			return $order instanceof \WC_Order && 'yes' === $order->get_meta( Meta::IS_COMPANY );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		return CompanyFields::buyer_is_company( wp_unslash( $_POST ) );
	}
}
