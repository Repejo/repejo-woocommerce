<?php
/**
 * "Hämta adress via personnummer" on the classic checkout: an optional
 * Personnummer field with a "Hämta adress" button. The plugin asks Repejo for
 * the address server-side, keeps the real values in the WooCommerce session
 * and shows the buyer only masked values. When the order is placed, the real
 * values go into the billing fields; the personnummer is never stored on the
 * order.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Address;

use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Log;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AddressLookup {

	public const SETTING     = 'address_lookup';
	public const AJAX_LOOKUP = 'repejo_address_lookup';
	public const AJAX_CLEAR  = 'repejo_address_clear';
	public const SESSION_KEY = 'repejo_fetched_address';

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'fields' ), 20 );
		add_filter( 'woocommerce_form_field', array( $this, 'controls' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wc_ajax_' . self::AJAX_LOOKUP, array( $this, 'lookup' ) );
		add_action( 'wc_ajax_' . self::AJAX_CLEAR, array( $this, 'clear' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'posted_data' ) );
		add_action( 'woocommerce_thankyou', array( self::class, 'forget' ) );
	}

	/**
	 * On when the shop turned it on, is in Sweden and can call Repejo.
	 */
	public static function active(): bool {
		return 'yes' === Settings::get( self::SETTING )
			&& Settings::enabled()
			&& '' !== Settings::get( 'api_token' )
			&& '' !== Settings::get( 'checkout_id' )
			&& 'SE' === WC()->countries->get_base_country();
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $fields
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public function fields( $fields ): array {
		$fields = is_array( $fields ) ? $fields : array();
		if ( ! self::active() ) {
			return $fields;
		}

		$fields['billing'][ FetchedAddress::FIELD ] = array(
			'type'         => 'text',
			'label'        => __( 'Personnummer', 'repejo-woocommerce' ),
			'placeholder'  => __( 'ÅÅÅÅMMDD-NNNN', 'repejo-woocommerce' ),
			'required'     => false,
			'autocomplete' => 'off',
			'class'        => array( 'form-row-wide', 'repejo-address-lookup' ),
			'priority'     => 1,
		);

		return $fields;
	}

	/**
	 * The "Hämta adress" button next to the Personnummer field, and the box
	 * that shows the masked address after it.
	 *
	 * @param string $field Field HTML.
	 * @param string $key   Field key.
	 */
	public function controls( $field, $key ): string {
		$field = (string) $field;
		if ( FetchedAddress::FIELD !== $key ) {
			return $field;
		}

		$controls = sprintf(
			'<button type="button" class="button repejo-address-fetch">%s</button><span class="repejo-address-status" role="status" aria-live="polite"></span><span class="repejo-address-box" hidden><span class="repejo-address-lines"></span><a href="#" class="repejo-address-change">%s</a></span>',
			esc_html__( 'Hämta adress', 'repejo-woocommerce' ),
			esc_html__( 'Ändra adress', 'repejo-woocommerce' )
		);

		$end = strrpos( $field, '</p>' );

		return false === $end ? $field . $controls : substr( $field, 0, $end ) . $controls . substr( $field, $end );
	}

	public function enqueue(): void {
		if ( ! is_checkout() || is_checkout_pay_page() || is_order_received_page() || ! self::active() ) {
			return;
		}

		wp_enqueue_style( 'repejo-wc-address', REPEJO_WC_URL . 'assets/css/address-lookup.css', array(), REPEJO_WC_VERSION );
		wp_enqueue_script( 'repejo-wc-address', REPEJO_WC_URL . 'assets/js/address-lookup.js', array( 'jquery' ), REPEJO_WC_VERSION, true );
		wp_localize_script(
			'repejo-wc-address',
			'repejoWcAddress',
			array(
				'lookupUrl'   => \WC_AJAX::get_endpoint( self::AJAX_LOOKUP ),
				'lookupNonce' => wp_create_nonce( self::AJAX_LOOKUP ),
				'clearUrl'    => \WC_AJAX::get_endpoint( self::AJAX_CLEAR ),
				'clearNonce'  => wp_create_nonce( self::AJAX_CLEAR ),
				'i18n'        => array(
					'empty'    => __( 'Skriv ditt personnummer först.', 'repejo-woocommerce' ),
					'fetching' => __( 'Hämtar adress …', 'repejo-woocommerce' ),
					'failed'   => LookupMessage::for_code( 'request_failed' ),
				),
			)
		);
	}

	public function lookup(): void {
		check_ajax_referer( self::AJAX_LOOKUP, 'nonce' );

		if ( ! self::active() || ! WC()->session ) {
			self::refuse( 'address_lookup_not_enabled', 400 );
		}

		self::forget();

		$typed = isset( $_POST['personal_identity_number'] ) ? sanitize_text_field( wp_unslash( $_POST['personal_identity_number'] ) ) : '';
		if ( '' === FetchedAddress::digits( $typed ) ) {
			self::refuse( 'invalid_personal_identity_number', 422 );
		}

		$limits = new LookupLimits( new SessionStore( WC()->session ), new TransientStore(), time() );
		if ( ! $limits->take( \WC_Geolocation::get_ip_address() ) ) {
			self::refuse( LookupMessage::TOO_MANY_LOOKUPS, 429 );
		}

		try {
			$fetched = FetchedAddress::from_response( $typed, Settings::client()->lookup_address( Settings::get( 'checkout_id' ), $typed ) );
		} catch ( ApiException $e ) {
			if ( ! in_array( $e->error_code(), array( 'person_not_found', 'invalid_personal_identity_number' ), true ) ) {
				Log::warning( 'Address lookup failed: ' . $e->getMessage() );
			}
			self::refuse( $e->error_code(), 0 === $e->status() ? 502 : $e->status() );
		}

		WC()->session->set( self::SESSION_KEY, $fetched->to_array() );
		wp_send_json( array( 'address' => $fetched->masked() ) );
	}

	public function clear(): void {
		check_ajax_referer( self::AJAX_CLEAR, 'nonce' );
		self::forget();
		wp_send_json( array( 'cleared' => true ) );
	}

	/**
	 * @param array<string, mixed> $data Posted checkout data.
	 * @return array<string, mixed>
	 */
	public function posted_data( $data ): array {
		$data    = is_array( $data ) ? $data : array();
		$fetched = WC()->session ? FetchedAddress::from_array( WC()->session->get( self::SESSION_KEY ) ) : null;
		$result  = FetchedAddress::apply_to_posted( $fetched, $data );

		if ( ! $result['keep'] ) {
			self::forget();
		}

		return $result['data'];
	}

	public static function forget(): void {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, null );
		}
	}

	/**
	 * @return never
	 */
	private static function refuse( string $code, int $status ): void {
		wp_send_json( array( 'message' => LookupMessage::for_code( $code ) ), $status );
	}
}
