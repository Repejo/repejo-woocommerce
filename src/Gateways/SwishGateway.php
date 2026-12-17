<?php
/**
 * The "repejo_swish" gateway: Swish, with the QR code on a computer and the
 * Swish app on a phone.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Gateways;

use Repejo\WooCommerce\Gateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SwishGateway extends Gateway {

	public function __construct() {
		parent::__construct(
			'swish',
			__( 'Repejo – Swish', 'repejo-woocommerce' ),
			__( 'Ta betalt med Swish genom Repejo.', 'repejo-woocommerce' )
		);
	}

	public function init_form_fields(): void {
		$this->form_fields = array_merge(
			$this->checkout_fields( __( 'Ta betalt med Swish genom Repejo', 'repejo-woocommerce' ), __( 'Swish', 'repejo-woocommerce' ) ),
			SharedConnection::field()
		);
	}
}
