<?php
/**
 * "Jag handlar som företag": a checkbox on the classic checkout that shows the
 * company name and organisationsnummer and makes Repejo treat the buyer as a
 * company (invoice).
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Company;

use Repejo\WooCommerce\Order\Meta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CompanyFields {

	public const CHECKBOX            = 'repejo_is_company';
	public const ORGANISATION_NUMBER = 'repejo_organisation_number';

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'fields' ), 20 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'admin_details' ) );
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $fields
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function fields( $fields ): array {
		$company_priority = isset( $fields['billing']['billing_company']['priority'] ) ? (int) $fields['billing']['billing_company']['priority'] : 30;

		$fields['billing'][ self::CHECKBOX ] = array(
			'type'     => 'checkbox',
			'label'    => __( 'Jag handlar som företag', 'repejo-woocommerce' ),
			'required' => false,
			'class'    => array( 'form-row-wide', 'repejo-company-toggle', 'update_totals_on_change' ),
			'priority' => $company_priority - 1,
		);

		$fields['billing']['billing_company'] = array_merge(
			$fields['billing']['billing_company'] ?? array(),
			array(
				'label'    => __( 'Företagsnamn', 'repejo-woocommerce' ),
				'required' => false,
				'class'    => array( 'form-row-wide', 'repejo-company-field' ),
				'priority' => $company_priority,
			)
		);

		$fields['billing'][ self::ORGANISATION_NUMBER ] = array(
			'type'        => 'text',
			'label'       => __( 'Organisationsnummer', 'repejo-woocommerce' ),
			'placeholder' => 'NNNNNN-NNNN',
			'required'    => false,
			'class'       => array( 'form-row-wide', 'repejo-company-field' ),
			'priority'    => $company_priority + 1,
		);

		return $fields;
	}

	/**
	 * Whether the posted checkout form has the company box ticked: the form
	 * itself when the order is placed, or the serialized form WooCommerce
	 * sends as post_data when it refreshes the order review.
	 *
	 * @param array<string, mixed> $post Request body.
	 */
	public static function buyer_is_company( array $post ): bool {
		if ( isset( $post['post_data'] ) && is_string( $post['post_data'] ) ) {
			parse_str( $post['post_data'], $form );
			return ! empty( $form[ self::CHECKBOX ] );
		}

		return ! empty( $post[ self::CHECKBOX ] );
	}

	/**
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Validation errors.
	 */
	public function validate( $data, $errors ): void {
		if ( empty( $data[ self::CHECKBOX ] ) ) {
			return;
		}

		if ( '' === trim( (string) ( $data['billing_company'] ?? '' ) ) ) {
			$errors->add( 'validation', __( 'Fyll i företagsnamn.', 'repejo-woocommerce' ), array( 'id' => 'billing_company' ) );
		}

		$number = (string) ( $data[ self::ORGANISATION_NUMBER ] ?? '' );
		if ( '' === trim( $number ) ) {
			$errors->add( 'validation', __( 'Fyll i organisationsnummer.', 'repejo-woocommerce' ), array( 'id' => self::ORGANISATION_NUMBER ) );
		} elseif ( OrganisationNumber::WRONG_FORMAT === OrganisationNumber::problem( $number ) ) {
			$errors->add( 'validation', __( 'Organisationsnumret är inte giltigt. Skriv det som NNNNNN-NNNN.', 'repejo-woocommerce' ), array( 'id' => self::ORGANISATION_NUMBER ) );
		} elseif ( OrganisationNumber::WRONG_CHECK_DIGIT === OrganisationNumber::problem( $number ) ) {
			$errors->add( 'validation', __( 'Organisationsnumret finns inte. Kontrollera att siffrorna stämmer.', 'repejo-woocommerce' ), array( 'id' => self::ORGANISATION_NUMBER ) );
		}
	}

	/**
	 * @param \WC_Order            $order Order being created.
	 * @param array<string, mixed> $data  Posted checkout data.
	 */
	public function save( $order, $data ): void {
		if ( empty( $data[ self::CHECKBOX ] ) ) {
			$order->set_billing_company( '' );
			$order->delete_meta_data( Meta::IS_COMPANY );
			$order->delete_meta_data( Meta::ORGANISATION_NUMBER );
			return;
		}

		$order->update_meta_data( Meta::IS_COMPANY, 'yes' );
		$order->update_meta_data( Meta::ORGANISATION_NUMBER, (string) OrganisationNumber::normalize( (string) ( $data[ self::ORGANISATION_NUMBER ] ?? '' ) ) );
	}

	/**
	 * @param \WC_Order $order Order shown in wp-admin.
	 */
	public function admin_details( $order ): void {
		if ( 'yes' !== $order->get_meta( Meta::IS_COMPANY ) ) {
			return;
		}

		printf(
			'<p><strong>%s</strong> %s</p>',
			esc_html__( 'Organisationsnummer:', 'repejo-woocommerce' ),
			esc_html( (string) $order->get_meta( Meta::ORGANISATION_NUMBER ) )
		);
	}
}
