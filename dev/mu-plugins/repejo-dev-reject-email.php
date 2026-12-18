<?php
/**
 * Plugin Name: Repejo dev — reject an e-mail address
 * Description: The E2E suite's stand-in for a shop rule that refuses an order: WooCommerce rejects any billing e-mail at rejected.example.org with a notice on the billing_email field.
 */

add_action(
	'woocommerce_after_checkout_validation',
	function ( $data, $errors ) {
		if ( isset( $data['billing_email'] ) && str_ends_with( (string) $data['billing_email'], '@rejected.example.org' ) ) {
			$errors->add( 'validation', 'Butiken tar inte emot den här e-postadressen.', array( 'id' => 'billing_email' ) );
		}
	},
	10,
	2
);
