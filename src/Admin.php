<?php
/**
 * wp-admin: the misconfiguration notice and the "Registrera domän för Apple
 * Pay" action.
 *
 * @package Repejo\WooCommerce
 */

declare(strict_types=1);

namespace Repejo\WooCommerce;

use Repejo\WooCommerce\Api\ApiException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {

	public const WALLET_ACTION = 'repejo_register_wallet_domain';
	public const NOTICE        = 'repejo_wc_wallet_notice';

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'notices' ) );
		add_action( 'admin_post_' . self::WALLET_ACTION, array( $this, 'register_wallet_domain' ) );
	}

	public static function shop_domain(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	public static function settings_url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . Settings::GATEWAY_ID );
	}

	public function notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$wallet = get_transient( self::NOTICE );
		if ( is_array( $wallet ) && isset( $wallet['type'], $wallet['message'] ) ) {
			delete_transient( self::NOTICE );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $wallet['type'] ), esc_html( $wallet['message'] ) );
		}

		if ( ! Settings::enabled() ) {
			return;
		}

		$missing = Settings::missing();
		if ( array() === $missing ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %s: list of missing settings */
					__( 'Repejo är aktiverat men saknar inställningar: %s.', 'repejo-woocommerce' ),
					implode( ', ', $missing )
				)
			),
			esc_url( self::settings_url() ),
			esc_html__( 'Öppna inställningarna', 'repejo-woocommerce' )
		);
	}

	public function register_wallet_domain(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Du har inte behörighet att göra detta.', 'repejo-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::WALLET_ACTION );

		$domain = self::shop_domain();
		if ( '' === Settings::get( 'api_token' ) ) {
			$notice = array(
				'type'    => 'error',
				'message' => __( 'Spara API-nyckeln innan du registrerar domänen.', 'repejo-woocommerce' ),
			);
		} else {
			try {
				Settings::client()->register_wallet_domain( $domain );
				Log::info( sprintf( 'Wallet domain %s registered.', $domain ) );
				$notice = array(
					'type'    => 'success',
					/* translators: %s: domain */
					'message' => sprintf( __( 'Domänen %s är registrerad för Apple Pay.', 'repejo-woocommerce' ), $domain ),
				);
			} catch ( ApiException $e ) {
				Log::error( sprintf( 'Registering wallet domain %s failed: %s', $domain, $e->getMessage() ) );
				$notice = array(
					'type'    => 'error',
					/* translators: %s: error code from Repejo */
					'message' => sprintf( __( 'Domänen kunde inte registreras (%s).', 'repejo-woocommerce' ), $e->error_code() ),
				);
			}
		}

		set_transient( self::NOTICE, $notice, 60 );
		wp_safe_redirect( self::settings_url() );
		exit;
	}
}
