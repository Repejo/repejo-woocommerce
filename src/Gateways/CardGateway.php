<?php
/**
 * The "repejo" gateway: card, with Apple Pay and Google Pay when the browser
 * offers them. Its settings also hold the connection to Repejo that the
 * Swish and invoice gateways use.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce\Gateways;

use Repejo\WooCommerce\Admin;
use Repejo\WooCommerce\Gateway;
use Repejo\WooCommerce\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CardGateway extends Gateway {

	public function __construct() {
		parent::__construct(
			'card',
			__( 'Repejo – kort', 'repejo-woocommerce' ),
			__( 'Ta betalt med kort, Apple Pay och Google Pay genom Repejo. Här ligger också kopplingen till Repejo som Repejo – Swish och Repejo – faktura använder.', 'repejo-woocommerce' )
		);
	}

	public function init_form_fields(): void {
		$this->form_fields = array_merge(
			$this->checkout_fields( __( 'Ta betalt med kort genom Repejo', 'repejo-woocommerce' ), __( 'Kort', 'repejo-woocommerce' ) ),
			array(
				'order_button_text' => array(
					'title'       => __( 'Text på köpknappen', 'repejo-woocommerce' ),
					'type'        => 'text',
					'default'     => __( 'Betala', 'repejo-woocommerce' ),
					'description' => __( 'Gäller för alla Repejos betalsätt.', 'repejo-woocommerce' ),
				),
				'connection'        => array(
					'title'       => __( 'Koppling till Repejo', 'repejo-woocommerce' ),
					'type'        => 'title',
					'description' => sprintf(
						/* translators: %s: webhook URL */
						__( 'Gäller för alla Repejos betalsätt. Lägg in den här adressen som webhook i Repejo (Inställningar → Webhooks) med händelserna payment_session.succeeded, payment_session.awaiting_payment, payment_session.expired, payment_session.cancelled, receivable.updated och receivable.deleted: %s', 'repejo-woocommerce' ),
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
				'checkout_page'     => array(
					'title'       => __( 'Repejos kassasida', 'repejo-woocommerce' ),
					'type'        => 'checkbox',
					'label'       => __( 'Visa Repejos kassa i stället för WooCommerce kassaformulär', 'repejo-woocommerce' ),
					'description' => __( 'Köparen fyller i sina uppgifter och betalar i Repejos kassa, med WooCommerce ordersammanställning bredvid. Gäller bara när Repejos betalsätt är de enda aktiva och köpet inte behöver en separat leveransadress. Annars visas WooCommerce vanliga kassa, och köparen betalar på sidan Betala för order.', 'repejo-woocommerce' ),
					'default'     => 'yes',
				),
				'address_lookup'    => array(
					'title'       => __( 'Hämta adress via personnummer', 'repejo-woocommerce' ),
					'type'        => 'checkbox',
					'label'       => __( 'Låt köparen hämta sin adress med personnummer', 'repejo-woocommerce' ),
					'description' => __( 'Visar knappen Hämta adress i Repejos kassasida när butiken ligger i Sverige. Slå också på Adresshämtning från SPAR för checkouten i Repejo.', 'repejo-woocommerce' ),
					'default'     => 'no',
				),
			)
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
}
