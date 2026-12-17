<?php
/**
 * The "repejo" payment gateway for the classic (shortcode) checkout.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

use Repejo\WooCommerce\Checkout\Element;
use Repejo\WooCommerce\Order\PaymentError;
use Repejo\WooCommerce\Order\PaymentSessions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Gateway extends \WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = Settings::GATEWAY_ID;
		$this->has_fields         = true;
		$this->method_title       = __( 'Repejo', 'repejo-woocommerce' );
		$this->method_description = __( 'Ta betalt med kort, Swish, Apple Pay, Google Pay och faktura genom Repejo.', 'repejo-woocommerce' );
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title             = $this->get_option( 'title' );
		$this->description       = $this->get_option( 'description' );
		$this->order_button_text = $this->get_option( 'order_button_text' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'           => array(
				'title'   => __( 'Aktivera', 'repejo-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Ta betalt med Repejo', 'repejo-woocommerce' ),
				'default' => 'no',
			),
			'title'             => array(
				'title'   => __( 'Namn i kassan', 'repejo-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Kort, Swish eller faktura', 'repejo-woocommerce' ),
			),
			'description'       => array(
				'title'   => __( 'Beskrivning i kassan', 'repejo-woocommerce' ),
				'type'    => 'textarea',
				'default' => '',
			),
			'order_button_text' => array(
				'title'   => __( 'Text på köpknappen', 'repejo-woocommerce' ),
				'type'    => 'text',
				'default' => __( 'Betala', 'repejo-woocommerce' ),
			),
			'connection'        => array(
				'title'       => __( 'Koppling till Repejo', 'repejo-woocommerce' ),
				'type'        => 'title',
				'description' => sprintf(
					/* translators: %s: webhook URL */
					__( 'Lägg in den här adressen som webhook i Repejo (Inställningar → Webhooks) med händelserna payment_session.succeeded, payment_session.awaiting_payment, payment_session.expired, payment_session.cancelled, receivable.updated och receivable.deleted: %s', 'repejo-woocommerce' ),
					'<code>' . esc_html( Settings::webhook_url() ) . '</code>'
				),
			),
			'environment'       => array(
				'title'   => __( 'Miljö', 'repejo-woocommerce' ),
				'type'    => 'select',
				'default' => 'production',
				'options' => array(
					'production' => __( 'Produktion (app.repejo.se)', 'repejo-woocommerce' ),
					'test'       => __( 'Test (test.repejo.se)', 'repejo-woocommerce' ),
				),
			),
			'api_token'         => array(
				'title'       => __( 'API-nyckel', 'repejo-woocommerce' ),
				'type'        => 'repejo_secret',
				'description' => __( 'Skapa nyckeln i Repejo under Inställningar → API-nycklar.', 'repejo-woocommerce' ),
			),
			'checkout_id'       => array(
				'title'       => __( 'Checkout-id', 'repejo-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Id för den checkout i Repejo som tar emot betalningarna, till exempel chk_….', 'repejo-woocommerce' ),
			),
			'short_code'        => array(
				'title'       => __( 'Checkoutens kortkod', 'repejo-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Kortkoden i checkoutens länk, till exempel AbC12 i https://app.repejo.se/s/AbC12.', 'repejo-woocommerce' ),
			),
			'webhook_secret'    => array(
				'title'       => __( 'Webhook-hemlighet', 'repejo-woocommerce' ),
				'type'        => 'repejo_secret',
				'description' => __( 'Hemligheten som Repejo visar för webhooken (klicka på Visa vid Secret).', 'repejo-woocommerce' ),
			),
			'wallet_domain'     => array(
				'title' => __( 'Apple Pay', 'repejo-woocommerce' ),
				'type'  => 'repejo_wallet_domain',
			),
		);
	}

	/**
	 * A secret is never printed back into the page. A blank field keeps the
	 * stored value.
	 *
	 * @param string               $key  Field key.
	 * @param array<string, mixed> $data Field definition.
	 */
	public function generate_repejo_secret_html( $key, $data ): string {
		$field_key = $this->get_field_key( $key );
		$stored    = '' !== (string) $this->get_option( $key );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $data['title'] ); ?></label>
			</th>
			<td class="forminp">
				<input class="input-text regular-input" type="password" autocomplete="new-password"
					name="<?php echo esc_attr( $field_key ); ?>" id="<?php echo esc_attr( $field_key ); ?>" value=""
					placeholder="<?php echo esc_attr( $stored ? __( 'Lämna tomt för att behålla nuvarande', 'repejo-woocommerce' ) : '' ); ?>" />
				<?php echo $this->get_description_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 */
	public function validate_repejo_secret_field( $key, $value ): string {
		$value = is_string( $value ) ? trim( wp_unslash( $value ) ) : '';

		return '' === $value ? (string) $this->get_option( $key ) : $value;
	}

	/**
	 * @param string               $key  Field key.
	 * @param array<string, mixed> $data Field definition.
	 */
	public function generate_repejo_wallet_domain_html( $key, $data ): string {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . Admin::WALLET_ACTION ), Admin::WALLET_ACTION );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $data['title'] ); ?></th>
			<td class="forminp">
				<a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Registrera domän för Apple Pay', 'repejo-woocommerce' ); ?></a>
				<p class="description">
					<?php
					printf(
						/* translators: %s: the shop's domain */
						esc_html__( 'Registrerar %s hos Repejo så att Apple Pay visas i kassan. Spara API-nyckeln först.', 'repejo-woocommerce' ),
						'<code>' . esc_html( Admin::shop_domain() ) . '</code>'
					);
					?>
				</p>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * @param string $key   Field key.
	 * @param mixed  $value Posted value.
	 */
	public function validate_repejo_wallet_domain_field( $key, $value ): string {
		return '';
	}

	public function is_available(): bool {
		if ( ! parent::is_available() ) {
			return false;
		}

		return '' !== Settings::get( 'api_token' ) && '' !== Settings::get( 'checkout_id' ) && '' !== Settings::get( 'short_code' );
	}

	public function payment_fields(): void {
		$description = $this->get_description();
		if ( '' !== $description ) {
			echo wp_kses_post( wpautop( wptexturize( $description ) ) );
		}

		if ( is_checkout_pay_page() ) {
			$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
			if ( $order instanceof \WC_Order ) {
				echo '<div id="repejo-slot" class="repejo-slot">';
				Element::render( (string) $order->get_total(), (string) $order->get_currency() );
				echo '</div>';
			}
			return;
		}

		// The element itself is rendered once, outside #payment, and laid
		// over this slot: WooCommerce replaces #payment on every
		// update_order_review, which would destroy an element inside it.
		echo '<div id="repejo-slot" class="repejo-slot">' . Element::focus_guard( 'slot' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @param int $order_id Order id.
	 * @return array<string, mixed>
	 */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return array( 'result' => 'failure' );
		}

		if ( ! wp_doing_ajax() ) {
			wc_add_notice( __( 'Betalningen kräver JavaScript. Aktivera JavaScript och försök igen.', 'repejo-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		try {
			$pay = PaymentSessions::from_settings()->start( $order );
		} catch ( PaymentError $e ) {
			wc_add_notice( $e->getMessage(), 'error', '' === $e->field() ? array() : array( 'id' => $e->field() ) );
			return array( 'result' => 'failure' );
		}

		if ( null === $pay ) {
			return array(
				'result'   => 'success',
				'redirect' => $order->get_checkout_order_received_url(),
			);
		}

		// WooCommerce sets location to the redirect; a hash keeps the buyer on
		// the page while the checkout script calls pay() with the session.
		return array(
			'result'   => 'success',
			'redirect' => '#repejo-pay',
			'repejo'   => $pay,
		);
	}
}
