<?php
/**
 * Arranque do plugin.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		Install::maybe_upgrade();
		load_plugin_textdomain( 'condu', false, dirname( plugin_basename( CONDU_FILE ) ) . '/languages' );

		Actions::init();
		Stripe::init();
		Quotas::init();
		Billing::init();
		Documentos::init();
		Assembleias::init();
		Frontend::init();
		Emails::init();
		Perfil::init();
		Entrada::init();
		Sitemap::init();
		Google::init();
		Dois_Passos::init();
		App::init();
		Push::init();

		if ( is_admin() ) {
			Admin::init();
		}

		add_filter( 'show_admin_bar', array( $this, 'admin_bar' ) );
		add_action( 'admin_init', array( $this, 'block_wp_admin' ) );
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
	}

	/**
	 * Gestores e condóminos usam a área privada, não o wp-admin. Nas páginas do
	 * CONDU (área, registo, simulador) a barra de administração não aparece a
	 * ninguém: a aplicação tem a sua própria barra, com ligação ao wp-admin.
	 */
	public function admin_bar( $show ): bool {
		if ( Frontend::e_pagina_app() ) {
			return false;
		}
		return current_user_can( 'edit_posts' ) ? (bool) $show : false;
	}

	public function block_wp_admin(): void {
		if ( wp_doing_ajax() || current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( isset( $_SERVER['SCRIPT_NAME'] ) && false !== strpos( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ), 'admin-post.php' ) ) {
			return;
		}
		if ( current_user_can( 'condu_gerir' ) || current_user_can( 'condu_condomino' ) ) {
			wp_safe_redirect( condu_url() );
			exit;
		}
	}

	public function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof \WP_User && ! $user->has_cap( 'edit_posts' ) && ( $user->has_cap( 'condu_gerir' ) || $user->has_cap( 'condu_condomino' ) ) ) {
			// Uma página da área pedida antes de entrar (por exemplo, a ligação de
			// um email) mantém-se; qualquer outro destino passa à entrada da área.
			return Entrada::destino_seguro( (string) $requested );
		}
		return $redirect_to;
	}
}
