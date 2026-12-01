<?php
/**
 * Entrada, recuperação e definição da palavra-passe dentro do CONDU, sem os
 * ecrãs do wp-login.php.
 *
 * O formulário de entrada continua a enviar para o wp-login.php (é aí que o
 * WordPress inicia a sessão), mas leva o campo oculto condu_login: quando a
 * entrada falha, o utilizador volta à área CONDU com o aviso e o identificador
 * preenchido. O wp-login.php aberto diretamente e o wp-admin não mudam.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Entrada {

	/** Comprimento mínimo da palavra-passe, igual ao do registo e do perfil. */
	public const MIN_PASSWORD = 10;

	/**
	 * Vistas públicas da área: mostram-se com ou sem sessão iniciada. A
	 * confirmar-registo é a ligação do email do registo de empresa (Registos).
	 */
	public const VISTAS = array( 'recuperar', 'definir-palavra-passe', 'confirmar-registo' );

	/** Mensagem única para credenciais erradas ou vazias. */
	private const MSG_FALHOU = 'Email ou palavra-passe incorretos.';

	/** Verdadeiro durante um pedido de recuperação feito no formulário do CONDU. */
	private static bool $pedido_condu = false;

	public static function init(): void {
		// Prioridade máxima: redireciona e termina o pedido, por isso deixa correr
		// primeiro os outros ganchos (limitadores de tentativas, registos).
		add_action( 'wp_login_failed', array( __CLASS__, 'login_falhou' ), PHP_INT_MAX, 2 );
		// Depois dos filtros do núcleo (20 e 99): só trata os campos vazios, que
		// o WordPress não comunica pelo wp_login_failed.
		add_filter( 'authenticate', array( __CLASS__, 'autenticar' ), 100, 3 );
		// Depois do WooCommerce (10).
		add_filter( 'lostpassword_url', array( __CLASS__, 'lostpassword_url' ), 20, 2 );
		add_filter( 'retrieve_password_notification_email', array( __CLASS__, 'email_recuperacao' ), 10, 4 );
	}

	/* ------------------------------------------------------------------ */

	/** Endereço da vista de recuperação da palavra-passe. */
	public static function url_recuperar(): string {
		return condu_url( array( 'vista' => 'recuperar' ) );
	}

	/**
	 * Endereço da vista que define a palavra-passe a partir de uma chave de
	 * get_password_reset_key(). Os valores vão codificados: o add_query_arg()
	 * de condu_url() não os codifica.
	 */
	public static function url_definir( string $chave, string $login ): string {
		return condu_url(
			array(
				'vista'  => 'definir-palavra-passe',
				'chave'  => rawurlencode( $chave ),
				'conta'  => rawurlencode( $login ),
			)
		);
	}

	/**
	 * Chave e conta recebidas no endereço da vista definir-palavra-passe.
	 *
	 * @return array{0:string,1:string}
	 */
	public static function chave_do_pedido(): array {
		$chave = isset( $_GET['chave'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chave'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$login = isset( $_GET['conta'] ) ? sanitize_text_field( wp_unslash( $_GET['conta'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return array( $chave, $login );
	}

	/**
	 * Utilizador da chave, ou WP_Error quando a chave expirou, já foi usada ou
	 * não existe.
	 *
	 * @return \WP_User|\WP_Error
	 */
	public static function utilizador_da_chave( string $chave, string $login ) {
		if ( '' === $chave || '' === $login ) {
			return new \WP_Error( 'condu_chave', 'Ligação incompleta.' );
		}
		return check_password_reset_key( $chave, $login );
	}

	/* ------------------------------------------------------------------
	 * Entrada
	 * ------------------------------------------------------------------ */

	/**
	 * Diz se o pedido atual é o envio do formulário de entrada do CONDU para o
	 * wp-login.php. Fora do wp-login.php (XML-RPC, REST, wp-admin) nunca é.
	 */
	private static function pedido_do_condu(): bool {
		return did_action( 'login_init' ) && ! empty( $_POST['condu_login'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Gancho wp_login_failed: credenciais erradas no formulário do CONDU.
	 *
	 * @param string $username Identificador escrito.
	 * @param mixed  $error    WP_Error do WordPress (não é mostrado).
	 */
	public static function login_falhou( $username, $error = null ): void {
		unset( $error );
		if ( self::pedido_do_condu() ) {
			self::voltar( '' === trim( (string) $username ) ? 'log' : 'pwd' );
		}
	}

	/**
	 * Filtro authenticate: identificador ou palavra-passe vazios no formulário
	 * do CONDU. Os outros casos seguem para o wp_login_failed.
	 *
	 * @param mixed  $user     Resultado dos filtros anteriores.
	 * @param string $username Identificador.
	 * @param string $password Palavra-passe.
	 * @return mixed
	 */
	public static function autenticar( $user, $username = '', $password = '' ) {
		if ( is_wp_error( $user ) && self::pedido_do_condu() && array_intersect( $user->get_error_codes(), array( 'empty_username', 'empty_password' ) ) ) {
			self::voltar( '' === trim( (string) $username ) ? 'log' : 'pwd' );
		}
		unset( $password );
		return $user;
	}

	/**
	 * Regressa à área com o aviso. Actions::back() guarda o identificador (a
	 * palavra-passe nunca) para o formulário voltar preenchido, com o foco no
	 * campo indicado.
	 */
	private static function voltar( string $campo ): void {
		Actions::back( self::MSG_FALHOU, 'erro', self::destino_seguro( self::destino_enviado() ), $campo );
	}

	/** O redirect_to enviado pelo formulário de entrada. */
	private static function destino_enviado(): string {
		return isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Um endereço da área CONDU (a mesma página, com quaisquer parâmetros), ou
	 * a entrada da área. Nunca outro sítio nem o wp-admin.
	 */
	public static function destino_seguro( string $url ): string {
		$base = condu_url();
		$url  = wp_validate_redirect( $url, $base );
		return self::e_da_area( $url ) ? $url : $base;
	}

	/**
	 * Diz se um endereço é a página da área CONDU, com ou sem mais parâmetros
	 * (com ligações simples, "?page_id=15" não pode aceitar "?page_id=150").
	 */
	private static function e_da_area( string $url ): bool {
		$base = condu_url();
		if ( 0 !== strpos( $url, $base ) ) {
			return false;
		}
		$resto = (string) substr( $url, strlen( $base ) );
		$sep   = false !== strpos( $base, '?' ) ? '&' : '?';
		return '' === $resto || in_array( $resto[0], array( $sep, '#' ), true );
	}

	/* ------------------------------------------------------------------
	 * Recuperação da palavra-passe
	 * ------------------------------------------------------------------ */

	/**
	 * Filtro lostpassword_url: nas páginas do CONDU, a ligação "Esqueceu-se da
	 * palavra-passe?" abre a vista própria. No wp-login.php e no wp-admin fica
	 * a do WordPress.
	 *
	 * @param string $url      Endereço calculado.
	 * @param string $redirect Endereço de regresso pedido.
	 */
	public static function lostpassword_url( $url, $redirect = '' ) {
		if ( is_admin() || did_action( 'login_init' ) ) {
			return $url;
		}
		if ( Frontend::e_pagina_app() || ( '' !== (string) $redirect && self::e_da_area( (string) $redirect ) ) ) {
			return self::url_recuperar();
		}
		return $url;
	}

	/**
	 * Pede o email de recuperação. Não diz se a conta existe: quem chama mostra
	 * sempre a mesma mensagem.
	 *
	 * @param string $login Email ou nome de utilizador.
	 */
	public static function recuperar( string $login ): void {
		self::$pedido_condu = true;
		$r                  = retrieve_password( $login );
		self::$pedido_condu = false;
		if ( is_wp_error( $r ) && in_array( 'retrieve_password_email_failure', $r->get_error_codes(), true ) ) {
			// O envio falhou (por exemplo, o mail() do servidor). Fica no registo,
			// sem identificar a conta.
			Db::log( 0, 'recuperacao_falhou', 'O servidor não enviou o email de recuperação.' );
		}
	}

	/**
	 * Filtro retrieve_password_notification_email: email com a identidade do
	 * CONDU e ligação para a vista definir-palavra-passe, quando o pedido veio do
	 * CONDU ou a conta é de um gestor ou condómino sem acesso ao wp-admin.
	 *
	 * @param array    $email      to, subject, message e headers.
	 * @param string   $chave      Chave de recuperação.
	 * @param string   $user_login Nome de utilizador.
	 * @param \WP_User $user       Utilizador.
	 */
	public static function email_recuperacao( $email, $chave, $user_login, $user ) {
		if ( ! is_array( $email ) || ! $user instanceof \WP_User ) {
			return $email;
		}
		$do_condu = $user->has_cap( 'condu_gerir' ) || $user->has_cap( 'condu_condomino' );
		if ( ! self::$pedido_condu && ( ! $do_condu || $user->has_cap( 'edit_posts' ) ) ) {
			return $email;
		}
		$email['subject'] = '[CONDU] Definir uma nova palavra-passe';
		$email['message'] = condu_template(
			'partials/email',
			array(
				'titulo' => 'Definir uma nova palavra-passe',
				'corpo'  => '<p>' . esc_html( 'Recebemos um pedido para definir uma nova palavra-passe na conta ' . $user->user_email . '.' ) . '</p>'
					. '<p>' . esc_html( 'A ligação abaixo é válida durante 24 horas e só pode ser usada uma vez. Se não fez este pedido, ignore esta mensagem: a palavra-passe atual continua a funcionar.' ) . '</p>',
				'botao'  => 'Definir palavra-passe',
				'url'    => self::url_definir( (string) $chave, (string) $user_login ),
			)
		);
		$email['headers'] = array( 'Content-Type: text/html; charset=UTF-8' );
		return $email;
	}

	/**
	 * Define a palavra-passe com uma chave válida. Termina as outras sessões da
	 * conta.
	 *
	 * @return \WP_User|\WP_Error Erro com array( 'campo' => … ) nos dados.
	 */
	public static function definir( string $chave, string $login, string $pass, string $confirmar ) {
		$user = self::utilizador_da_chave( $chave, $login );
		if ( is_wp_error( $user ) ) {
			return new \WP_Error( 'condu_chave', 'A ligação para definir a palavra-passe expirou ou já foi usada. Peça uma nova.' );
		}
		if ( strlen( $pass ) < self::MIN_PASSWORD ) {
			return new \WP_Error( 'condu', sprintf( 'A palavra-passe tem de ter pelo menos %d caracteres.', self::MIN_PASSWORD ), array( 'campo' => 'password' ) );
		}
		if ( $pass !== $confirmar ) {
			return new \WP_Error( 'condu', 'As duas palavras-passe não coincidem.', array( 'campo' => 'password_confirmar' ) );
		}
		// Os plugins que validam a força da palavra-passe usam este gancho, como
		// no wp-login.php.
		$erros = new \WP_Error();
		do_action( 'validate_password_reset', $erros, $user );
		if ( $erros->has_errors() ) {
			return new \WP_Error( 'condu', wp_strip_all_tags( $erros->get_error_message() ), array( 'campo' => 'password' ) );
		}
		reset_password( $user, $pass );
		\WP_Session_Tokens::get_instance( (int) $user->ID )->destroy_all();
		return $user;
	}
}
