<?php
/**
 * The checkout's extras: the buyer can cover Repejo's transaction cost and
 * add an extra gift. Both become non-taxable fee lines in the cart, so the
 * order total is what the buyer pays. The choice lives in the WooCommerce
 * session; the cost is quoted by Repejo server-side and kept until the base,
 * the method or the payer type changes.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Checkout;

use Repejo\WooCommerce\Api\ApiException;
use Repejo\WooCommerce\Company\CompanyFields;
use Repejo\WooCommerce\Log;
use Repejo\WooCommerce\Order\Meta;
use Repejo\WooCommerce\Order\Money;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Extras {

	public const AJAX          = 'repejo_extras';
	public const CHOICE_KEY    = 'repejo_extras';
	public const QUOTE_KEY     = 'repejo_transaction_cost_quote';
	public const POSTED_METHOD = 'repejo_payment_method';
	public const POSTED_COVER  = 'repejo_cover_transaction_cost';
	public const POSTED_GIFT   = 'repejo_extra_gift';
	public const CALLS_KEY     = 'repejo_extras_calls';
	public const PER_SESSION   = 100;

	/** @var ExtrasStore */
	private $store;

	/** @var callable(int, ExtrasChoice): int */
	private $quote;

	/** @var callable(): int */
	private $recalculate;

	/** @var callable(): int */
	private $now;

	/** @var callable(): bool */
	private $applies;

	/** @var int|null The cost quoted in the last fees() call. */
	private $cost;

	/** @var ApiException|null Why the last fees() call has no cost. */
	private $error;

	/** @var bool Whether this request is a repejo_extras call. */
	private $answering = false;

	/**
	 * @param callable(int, ExtrasChoice): int $quote       Repejo's transaction cost for a base in minor units.
	 * @param callable(): int                  $recalculate Recalculates the cart and returns its total in minor units.
	 * @param callable(): int                  $now         The time in seconds.
	 * @param callable(): bool                 $applies     Whether the cart is paid on Repejo's checkout page.
	 */
	public function __construct( ExtrasStore $store, callable $quote, callable $recalculate, callable $now, callable $applies ) {
		$this->store       = $store;
		$this->quote       = $quote;
		$this->recalculate = $recalculate;
		$this->now         = $now;
		$this->applies     = $applies;
	}

	public static function create(): self {
		return new self(
			new WcSessionExtrasStore(),
			static function ( int $base, ExtrasChoice $choice ): int {
				return Settings::client()->quote_transaction_cost( Settings::get( 'checkout_id' ), $base, get_woocommerce_currency(), $choice->payment_method, $choice->payer_type );
			},
			static function (): int {
				WC()->cart->calculate_totals();
				return Money::to_minor( WC()->cart->get_total( 'edit' ) );
			},
			'time',
			array( CheckoutPage::class, 'cart_qualifies' )
		);
	}

	public function register(): void {
		add_action( 'wc_ajax_' . self::AJAX, array( $this, 'ajax' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'checkout_process' ) );
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fees' ), PHP_INT_MAX );
		add_action( 'woocommerce_checkout_create_order_fee_item', array( $this, 'mark_fee_item' ), 10, 3 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_method' ) );
		add_action( 'woocommerce_cart_emptied', array( $this, 'forget' ) );
	}

	public static function active(): bool {
		return Settings::enabled() && '' !== Settings::get( 'api_token' ) && '' !== Settings::get( 'checkout_id' );
	}

	/**
	 * The fee lines for the stored choice.
	 *
	 * @param int[] $cart_minor Items, shipping and every other fee, including tax.
	 * @return array<int, array{id: string, name: string, amount_minor: int, line: string}>
	 */
	public function fees( array $cart_minor, string $currency ): array {
		$this->cost  = null;
		$this->error = null;
		if ( ! ( $this->applies )() ) {
			$this->forget();
			return array();
		}

		$choice = ExtrasChoice::from_session( $this->store->get( self::CHOICE_KEY ) );
		$base   = ExtrasDecision::base( $cart_minor, $choice );
		$key    = ExtrasDecision::quote_key( $base, $choice, $currency );

		if ( null !== $key ) {
			$cached = ExtrasDecision::cached( $this->store->get( self::QUOTE_KEY ), $key, ( $this->now )() );
			if ( null !== $cached['error'] ) {
				$this->error = new ApiException( $cached['error']['status'], $cached['error']['code'] );
			}
			$this->cost = $cached['hit'] ? $cached['cost'] : $this->quote( $key, $base, $choice );
		}

		return ExtrasDecision::fees( $choice, $this->cost );
	}

	private function quote( string $key, int $base, ExtrasChoice $choice ): ?int {
		try {
			$cost = ( $this->quote )( $base, $choice );
		} catch ( ApiException $e ) {
			if ( 'transaction_cost_not_allowed' !== $e->error_code() ) {
				$this->error = $e;
				$this->store->set( self::QUOTE_KEY, ExtrasDecision::failure_entry( $key, $e->status(), $e->error_code(), ( $this->now )() ) );
				return null;
			}
			$cost = null;
		}
		$this->store->set( self::QUOTE_KEY, ExtrasDecision::cache_entry( $key, $cost, ( $this->now )() ) );

		return $cost;
	}

	/**
	 * The repejo_extras answer: stores the choice, recalculates the cart and
	 * returns its new total and the cost for the chosen method.
	 *
	 * @param array<string, mixed> $post Unslashed request body.
	 * @return array{status: int, body: array<string, mixed>}
	 */
	public function answer( array $post, bool $nonce_ok ): array {
		if ( ! $nonce_ok ) {
			return self::refusal( 403, 'invalid_nonce' );
		}

		$calls = (int) $this->store->get( self::CALLS_KEY );
		if ( $calls >= self::PER_SESSION ) {
			return self::refusal( 429, 'too_many_requests' );
		}
		$this->store->set( self::CALLS_KEY, $calls + 1 );

		$choice = ExtrasChoice::from_post( $post );
		if ( null === $choice ) {
			return self::refusal( 400, 'invalid_extras' );
		}

		$this->store->set( self::CHOICE_KEY, $choice->to_array() );
		$total = ( $this->recalculate )();

		if ( null !== $this->error ) {
			return self::refusal( 0 === $this->error->status() ? 502 : $this->error->status(), $this->error->error_code() );
		}

		return array(
			'status' => 200,
			'body'   => array(
				'amount'           => Money::format( $total ),
				'transaction_cost' => null === $this->cost ? null : Money::format( $this->cost ),
			),
		);
	}

	/**
	 * Takes the extras posted with the checkout form from Repejo's checkout
	 * page as the buyer's choice, so the order has what the buyer submitted
	 * even when an older repejo_extras call was saved last.
	 *
	 * A covered cost was quoted for one method and payer type, and Repejo
	 * accepts it only for those: when the posted ones differ the answer is
	 * "changed" with the field that changed, and the next quote is for the
	 * posted choice.
	 *
	 * @param array<string, mixed> $post Unslashed checkout form.
	 * @return array{status: string, field: string} Status "ok", "changed" or "malformed".
	 */
	public function take_posted( array $post ): array {
		$choice = ExtrasChoice::from_post(
			array(
				'cover_transaction_cost' => $post[ self::POSTED_COVER ] ?? null,
				'extra_gift'             => $post[ self::POSTED_GIFT ] ?? null,
				'payment_method'         => $post[ self::POSTED_METHOD ] ?? null,
				'payer_type'             => CompanyFields::buyer_is_company( $post ) ? 'company' : 'private',
			)
		);
		if ( null === $choice ) {
			return array(
				'status' => 'malformed',
				'field'  => '',
			);
		}

		$quoted = ExtrasChoice::from_session( $this->store->get( self::CHOICE_KEY ) );
		$quote  = $this->store->get( self::QUOTE_KEY );
		$priced = $choice->cover && is_array( $quote ) && is_int( $quote['cost'] ?? null ) && $quote['cost'] > 0;
		$this->store->set( self::CHOICE_KEY, $choice->to_array() );

		$field = '';
		if ( $priced && $quoted->payment_method !== $choice->payment_method ) {
			$field = self::POSTED_METHOD;
		} elseif ( $priced && $quoted->payer_type !== $choice->payer_type ) {
			$field = CompanyFields::CHECKBOX;
		}

		return array(
			'status' => '' === $field ? 'ok' : 'changed',
			'field'  => $field,
		);
	}

	public function checkout_process(): void {
		if ( ! self::active() || ! CheckoutPage::posted_from_page() ) {
			return;
		}

		$taken = $this->take_posted( wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		if ( 'malformed' === $taken['status'] ) {
			wc_add_notice( __( 'Vi kunde inte läsa extra gåva och transaktionskostnad. Ladda om sidan och försök igen.', 'repejo-woocommerce' ), 'error' );
		}
		if ( 'changed' === $taken['status'] ) {
			wc_add_notice( __( 'Transaktionskostnaden räknades fram för ett annat betalsätt eller en annan köpartyp. Kontrollera beloppet och betala igen.', 'repejo-woocommerce' ), 'error', array( 'id' => $taken['field'] ) );
			WC()->session->set( 'refresh_totals', true );
		}
	}

	public function ajax(): void {
		$nonce_ok = false !== check_ajax_referer( self::AJAX, 'nonce', false );
		if ( $nonce_ok && ( ! self::active() || ! WC()->session || ! WC()->cart ) ) {
			wp_send_json( array( 'error' => 'extras_not_enabled' ), 400 );
		}

		$this->answering = true;
		$answer          = $this->answer( wp_unslash( $_POST ), $nonce_ok ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( null !== $this->error ) {
			Log::warning( 'Transaction cost quote failed: ' . $this->error->getMessage() );
		}

		wp_send_json( $answer['body'], $answer['status'] );
	}

	/**
	 * @param \WC_Cart $cart Cart whose fees are being calculated.
	 */
	public function add_fees( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || $cart->is_empty() || ! self::active() || ! ( $this->answering || is_checkout() ) ) {
			return;
		}

		$cart_minor = array(
			Money::to_minor( $cart->get_cart_contents_total() ) + Money::to_minor( $cart->get_cart_contents_tax() ),
			Money::to_minor( $cart->get_shipping_total() ) + Money::to_minor( $cart->get_shipping_tax() ),
		);
		foreach ( $cart->get_fees() as $fee ) {
			if ( null === ExtrasDecision::line_type( (string) $fee->id ) ) {
				$cart_minor[] = Money::to_minor( $fee->amount ) + self::fee_tax_minor( $cart, $fee );
			}
		}

		foreach ( $this->fees( $cart_minor, get_woocommerce_currency() ) as $fee ) {
			$cart->fees_api()->add_fee(
				array(
					'id'      => $fee['id'],
					'name'    => $fee['name'],
					'amount'  => Money::format( $fee['amount_minor'] ),
					'taxable' => false,
				)
			);
		}
	}

	/**
	 * The tax WooCommerce will add to another plugin's fee: fees are
	 * taxed after woocommerce_cart_calculate_fees, so it is not on the fee yet.
	 *
	 * @param \WC_Cart $cart Cart whose fees are being calculated.
	 * @param object   $fee  A fee from WC_Cart::get_fees().
	 */
	private static function fee_tax_minor( \WC_Cart $cart, $fee ): int {
		if ( empty( $fee->taxable ) || ! wc_tax_enabled() || $cart->get_customer()->get_is_vat_exempt() ) {
			return 0;
		}

		$rates = \WC_Tax::get_rates( (string) ( $fee->tax_class ?? '' ), $cart->get_customer() );

		return Money::to_minor( array_sum( \WC_Tax::calc_tax( (float) $fee->amount, $rates, false ) ) );
	}

	/**
	 * @param \WC_Order_Item_Fee $item    Order item being created.
	 * @param string             $fee_key Cart fee key.
	 * @param object             $fee     Cart fee.
	 */
	public function mark_fee_item( $item, $fee_key, $fee ): void {
		$line = ExtrasDecision::line_type( (string) ( $fee->id ?? '' ) );
		if ( null !== $line ) {
			$item->add_meta_data( Meta::LINE, $line, true );
		}
	}

	/**
	 * @param \WC_Order $order Order being created.
	 */
	public function save_method( $order ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		$method = isset( $_POST[ self::POSTED_METHOD ] ) ? sanitize_key( wp_unslash( $_POST[ self::POSTED_METHOD ] ) ) : '';
		if ( ExtrasChoice::valid_method( $method ) ) {
			$order->update_meta_data( Meta::CHOSEN_METHOD, $method );
		} else {
			$order->delete_meta_data( Meta::CHOSEN_METHOD );
		}
	}

	public function forget(): void {
		foreach ( array( self::CHOICE_KEY, self::QUOTE_KEY ) as $key ) {
			if ( null !== $this->store->get( $key ) ) {
				$this->store->set( $key, null );
			}
		}
	}

	/**
	 * @return array{status: int, body: array<string, string>}
	 */
	private static function refusal( int $status, string $code ): array {
		return array(
			'status' => $status,
			'body'   => array(
				'error'   => $code,
				'message' => __( 'Vi kunde inte räkna om beloppet. Ladda om sidan och försök igen.', 'repejo-woocommerce' ),
			),
		);
	}
}
