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
 * Segundo fator por email: as contas de empresa e de condómino que entram com
 * palavra-passe confirmam a entrada com um código de 6 algarismos enviado por
 * email (ver segundo_fator()). Os administradores do sítio não recebem o
 * código (ficam com a verificação do wp-admin) e a entrada com o Google não o
 * pede.
 *
 * Com a verificação em dois passos do Wordfence ativa (Condu\Dois_Passos), o
 * código da app de autenticação substitui o do email e é pedido também na
 * entrada com o Google e depois das ligações do email (entrar()). Os
 * administradores com a verificação ativa que entram pelo formulário do CONDU
 * também confirmam o código da app na vista do CONDU, validado pelo Wordfence.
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
	public const VISTAS = array( 'recuperar', 'definir-palavra-passe', 'confirmar-registo', 'codigo' );

	/** Validade de cada código enviado, em segundos. */
	public const CODIGO_VALIDADE = 10 * MINUTE_IN_SECONDS;

	/** Tentativas por pedido de entrada; depois, é preciso entrar de novo. */
	public const CODIGO_TENTATIVAS = 5;

	/** Tempo mínimo entre dois envios do código, em segundos. */
	public const CODIGO_INTERVALO = 60;

	/** Envios por pedido de entrada. */
	private const CODIGO_ENVIOS = 5;

	/** Duração máxima de um pedido de entrada, com os reenvios. */
	private const CODIGO_PEDIDO = 30 * MINUTE_IN_SECONDS;

	/** Pedidos de código por hora para a mesma conta. */
	private const CODIGO_POR_HORA = 10;

	/** Cookie com o identificador do pedido de entrada (nunca no endereço). */
	private const COOKIE_CODIGO = 'condu_codigo';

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
		// Depois de todos os outros filtros: só com a palavra-passe já aceite.
		add_filter( 'authenticate', array( __CLASS__, 'segundo_fator' ), PHP_INT_MAX - 1, 3 );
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
	public static function pedido_do_condu(): bool {
		return did_action( 'login_init' ) && ! empty( $_POST['condu_login'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Gancho wp_login_failed: credenciais erradas no formulário do CONDU.
	 *
	 * @param string $username Identificador escrito.
	 * @param mixed  $error    WP_Error do WordPress (só se mostra quando a recusa vem de um plugin).
	 */
	public static function login_falhou( $username, $error = null ): void {
		if ( ! self::pedido_do_condu() ) {
			return;
		}
		$recusa = self::recusa_de_plugin( $error );
		if ( '' !== $recusa ) {
			Actions::back( $recusa, 'erro', self::destino_seguro( self::destino_enviado() ) );
		}
		self::voltar( '' === trim( (string) $username ) ? 'log' : 'pwd' );
	}

	/**
	 * Mensagem de um plugin que recusou a entrada por outra razão que não as
	 * credenciais (verificação anti-robô, bloqueio por tentativas), ou vazio
	 * quando o erro é do email ou da palavra-passe. Assim a pessoa não fica a
	 * pensar que errou a palavra-passe.
	 *
	 * @param mixed $error WP_Error do wp_login_failed.
	 */
	private static function recusa_de_plugin( $error ): string {
		if ( ! is_wp_error( $error ) ) {
			return '';
		}
		$credenciais = array( 'invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed', 'empty_username', 'empty_password' );
		if ( ! array_diff( $error->get_error_codes(), $credenciais ) ) {
			return '';
		}
		// Recusas do Wordfence, que vêm em inglês.
		$wordfence = array(
			'wfls_twofactor_required'     => 'Falta o código da verificação em dois passos. Tente de novo.',
			'wfls_twofactor_failed'       => 'O código da verificação em dois passos está errado ou expirou.',
			'wfls_additionalauth_blocked' => 'A verificação em dois passos é obrigatória para esta conta e ainda não foi ativada. Peça ajuda ao administrador da plataforma.',
		);
		foreach ( $error->get_error_codes() as $cod ) {
			if ( isset( $wordfence[ $cod ] ) ) {
				return 'A entrada não foi confirmada. ' . $wordfence[ $cod ];
			}
		}
		$msg = trim( html_entity_decode( wp_strip_all_tags( $error->get_error_message() ), ENT_QUOTES, 'UTF-8' ) );
		$msg = (string) preg_replace( '/^(erro|error)\s*:\s*/iu', '', $msg );
		$msg = '' !== $msg ? $msg : 'Tente de novo.';
		return 'A entrada não foi confirmada. ' . $msg;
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
	public static function destino_enviado(): string {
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
	/* ------------------------------------------------------------------
	 * Sessão
	 * ------------------------------------------------------------------ */

	/**
	 * Inicia a sessão sem palavra-passe, depois de confirmada a identidade (código
	 * por email, conta Google ou ligação do email). Corre o gancho wp_login,
	 * como uma entrada normal.
	 */
	public static function iniciar_sessao( \WP_User $u, bool $lembrar = false ): void {
		wp_set_current_user( (int) $u->ID );
		wp_set_auth_cookie( (int) $u->ID, $lembrar, is_ssl() );
		do_action( 'wp_login', $u->user_login, $u ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	}

	/**
	 * Anula a chave de get_password_reset_key() de um utilizador, para a ligação
	 * do convite ou da recuperação deixar de valer.
	 */
	public static function anular_chave( int $user_id ): void {
		global $wpdb;
		$wpdb->update( $wpdb->users, array( 'user_activation_key' => '' ), array( 'ID' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( $user_id );
	}

	/* ------------------------------------------------------------------
	 * Segundo fator: código por email
	 * ------------------------------------------------------------------ */

	/** O código por email está ligado em CONDU › Definições. */
	public static function codigo_ativo(): bool {
		return ! empty( condu_settings()['codigo_email'] );
	}

	/** Endereço da vista onde se escreve o código. */
	public static function url_codigo(): string {
		return condu_url( array( 'vista' => 'codigo' ) );
	}

	/**
	 * Filtro authenticate: com a palavra-passe certa, as contas de empresa e de
	 * condómino não ficam logo com sessão. Guarda o pedido de entrada, envia o
	 * código por email e abre a vista do código.
	 *
	 * Só para entradas interativas com palavra-passe (o formulário do CONDU, o
	 * wp-login.php e os formulários que usam wp_signon()). Ficam de fora o
	 * XML-RPC, a REST API, as palavras-passe de aplicação, o WP-CLI e os
	 * administradores do sítio.
	 *
	 * @param mixed  $user     Resultado dos filtros anteriores.
	 * @param string $username Identificador.
	 * @param string $password Palavra-passe.
	 * @return mixed
	 */
	public static function segundo_fator( $user, $username = '', $password = '' ) {
		unset( $username );
		if ( '' === (string) $password || ! self::entrada_interativa() ) {
			return $user;
		}
		// Verificação em dois passos do Wordfence: a palavra-passe está certa, mas
		// falta o código da app. O formulário do CONDU não tem a janela do
		// Wordfence, por isso o código pede-se na vista própria. As contas de
		// administração e as de fora do CONDU só passam por aqui quando entram
		// pelo formulário do CONDU; no wp-login.php fica a janela do Wordfence.
		if ( is_wp_error( $user ) && array( 'wfls_twofactor_required' ) === $user->get_error_codes() ) {
			$c = Dois_Passos::candidato();
			$do_condu = $c && Google::do_condu( $c ) && ! Google::excluido( $c );
			if ( $c && ! wp_doing_ajax() && ( $do_condu || self::pedido_do_condu() ) ) {
				self::pedir_app( $c, ! empty( $_POST['rememberme'] ), self::destino_seguro( self::pedido_do_condu() ? self::destino_enviado() : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
			return $user;
		}
		if ( ! $user instanceof \WP_User ) {
			return $user;
		}
		if ( ! Google::do_condu( $user ) || Google::excluido( $user ) ) {
			return $user;
		}
		// A pessoa conhece a palavra-passe: a conta deixa de contar como sem ela.
		if ( ! Google::password_definida( (int) $user->ID ) ) {
			Google::marcar_password( (int) $user->ID, true );
		}
		// Com a verificação em dois passos ativa, o código da app substitui o
		// código por email. Num navegador lembrado depois de um código certo, a
		// entrada segue sem código. Noutros casos em que o Wordfence não pediu o
		// código (endereço na lista branca, por exemplo), o CONDU pede-o na mesma.
		if ( Dois_Passos::lembrado( $user ) ) {
			return $user;
		}
		if ( Dois_Passos::ativo( $user ) ) {
			if ( wp_doing_ajax() ) {
				return new \WP_Error( 'condu_codigo', 'Para entrar com esta conta, use a página de entrada do CONDU: a entrada é confirmada com o código da app de autenticação.' );
			}
			self::pedir_app( $user, ! empty( $_POST['rememberme'] ), self::destino_seguro( self::pedido_do_condu() ? self::destino_enviado() : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! self::codigo_ativo() ) {
			return $user;
		}
		// Janelas de entrada por AJAX (por exemplo, a do tema): não há onde pedir
		// o código, por isso a entrada faz-se na página do CONDU.
		if ( wp_doing_ajax() ) {
			return new \WP_Error( 'condu_codigo', 'Para entrar com esta conta, use a página de entrada do CONDU: a entrada é confirmada com um código enviado por email.' );
		}
		$destino = self::destino_seguro( self::pedido_do_condu() ? self::destino_enviado() : '' );
		if ( ! self::pode_pedir_codigo( (int) $user->ID ) ) {
			Actions::back( 'Pediu demasiados códigos de entrada na última hora. Espere um pouco e tente de novo.', 'erro', $destino );
		}
		$id     = wp_generate_password( 32, false, false );
		$codigo = self::novo_codigo();
		$agora  = time();
		$pedido = array(
			'user'       => (int) $user->ID,
			'hash'       => self::hash_codigo( $id, $codigo ),
			'expira'     => $agora + self::CODIGO_VALIDADE,
			'enviado'    => $agora,
			'envios'     => 1,
			'tentativas' => 0,
			'criado'     => $agora,
			'lembrar'    => ! empty( $_POST['rememberme'] ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'destino'    => $destino,
		);
		if ( ! Emails::codigo_entrada( $user, $codigo ) ) {
			Db::log( 0, 'codigo_email_falhou', 'O servidor não enviou o código de entrada ao utilizador #' . (int) $user->ID . '.' );
			Actions::back( 'Não foi possível enviar o código de entrada para o seu email. Tente de novo daqui a pouco. Se persistir, contacte a empresa que administra o condomínio ou o administrador da plataforma.', 'erro', $destino );
		}
		set_transient( 'condu_cod_' . $id, $pedido, self::CODIGO_PEDIDO );
		self::cookie_codigo( $id, $agora + self::CODIGO_PEDIDO );
		wp_safe_redirect( self::url_codigo() );
		exit;
	}

	/**
	 * Entrada feita por uma pessoa num formulário. Ficam de fora o XML-RPC, a
	 * REST API, as palavras-passe de aplicação, o WP-CLI e o cron.
	 */
	private static function entrada_interativa(): bool {
		return ! ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI )
			|| did_action( 'application_password_did_authenticate' ) || wp_doing_cron() );
	}

	/**
	 * Abre a vista do código para a pessoa escrever o código da app de
	 * autenticação (verificação em dois passos do Wordfence). Não envia email.
	 * Termina o pedido.
	 *
	 * @param string $aviso Mensagem a mostrar na vista do código (opcional).
	 */
	public static function pedir_app( \WP_User $u, bool $lembrar, string $destino, string $aviso = '' ): void {
		if ( ! self::pode_pedir_codigo( (int) $u->ID ) ) {
			Actions::back( 'Tentou entrar demasiadas vezes na última hora. Espere um pouco e tente de novo.', 'erro', $destino );
		}
		$id    = wp_generate_password( 32, false, false );
		$agora = time();
		set_transient(
			'condu_cod_' . $id,
			array(
				'tipo'       => 'app',
				'user'       => (int) $u->ID,
				'hash'       => '',
				'expira'     => $agora + self::CODIGO_VALIDADE,
				'enviado'    => $agora,
				'envios'     => 0,
				'tentativas' => 0,
				'criado'     => $agora,
				'lembrar'    => $lembrar,
				'destino'    => $destino,
			),
			self::CODIGO_VALIDADE
		);
		self::cookie_codigo( $id, $agora + self::CODIGO_VALIDADE );
		if ( '' !== $aviso ) {
			Actions::back( $aviso, 'info', self::url_codigo() );
		}
		wp_safe_redirect( self::url_codigo() );
		exit;
	}

	/**
	 * Inicia a sessão depois de confirmada a identidade sem palavra-passe
	 * (Google, ligação do email). Com a verificação em dois passos ativa, pede
	 * antes o código da app e termina o pedido, salvo num navegador lembrado.
	 *
	 * @param string $aviso Mensagem para a vista do código, quando a pede.
	 */
	public static function entrar( \WP_User $u, bool $lembrar, string $destino, string $aviso = '' ): void {
		if ( Dois_Passos::ativo( $u ) && ! Dois_Passos::lembrado( $u ) ) {
			self::pedir_app( $u, $lembrar, self::destino_seguro( $destino ), $aviso );
		}
		self::iniciar_sessao( $u, $lembrar );
	}

	/** O pedido de entrada espera o código da app de autenticação, e não o do email. */
	public static function pedido_app( ?array $p ): bool {
		return $p && 'app' === ( $p['tipo'] ?? '' );
	}

	/** Código aleatório de 6 algarismos. */
	private static function novo_codigo(): string {
		return str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
	}

	/** Do código guarda-se só o HMAC, ligado ao pedido. */
	private static function hash_codigo( string $id, string $codigo ): string {
		return hash_hmac( 'sha256', $id . '|' . $codigo, wp_salt( 'auth' ) );
	}

	/** Limite de códigos por hora para a mesma conta (contra o envio em massa). */
	private static function pode_pedir_codigo( int $user_id ): bool {
		$quem = 'codigo|u' . $user_id;
		if ( Actions::excede_limite( 'codigo', self::CODIGO_POR_HORA, $quem ) ) {
			return false;
		}
		Actions::contar_limite( 'codigo', $quem );
		return true;
	}

	private static function cookie_codigo( string $valor, int $expira ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE_CODIGO,
			$valor,
			array(
				'expires'  => $expira,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Pedido de entrada à espera do código, deste navegador (cookie), ou null.
	 *
	 * @return array|null Com a chave id.
	 */
	public static function pedido_codigo(): ?array {
		$id = isset( $_COOKIE[ self::COOKIE_CODIGO ] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_COOKIE[ self::COOKIE_CODIGO ] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( 32 !== strlen( (string) $id ) ) {
			return null;
		}
		$p = get_transient( 'condu_cod_' . $id );
		if ( ! is_array( $p ) || empty( $p['user'] ) || (int) $p['criado'] + self::CODIGO_PEDIDO <= time() ) {
			return null;
		}
		$p['id'] = $id;
		return $p;
	}

	/** Termina o pedido de entrada: o código deixa de valer. */
	private static function fechar_pedido( string $id ): void {
		delete_transient( 'condu_cod_' . $id );
		self::cookie_codigo( '', time() - HOUR_IN_SECONDS );
	}

	/** Guarda o pedido alterado, sem prolongar a duração máxima. */
	private static function guardar_pedido( array $p ): void {
		$id = (string) $p['id'];
		unset( $p['id'] );
		set_transient( 'condu_cod_' . $id, $p, max( 1, (int) $p['criado'] + self::CODIGO_PEDIDO - time() ) );
	}

	/**
	 * Confirma o código escrito na vista.
	 *
	 * @return array|\WP_Error array( WP_User, lembrar, destino ). Códigos de erro:
	 *                         condu_codigo_fim (é preciso entrar de novo) e
	 *                         condu_codigo (código errado ou expirado, com
	 *                         array( 'campo' => 'codigo' ) nos dados).
	 */
	public static function confirmar_codigo( string $codigo ) {
		$p = self::pedido_codigo();
		if ( ! $p ) {
			return new \WP_Error( 'condu_codigo_fim', 'O pedido de entrada expirou. Entre de novo com o email e a palavra-passe.' );
		}
		$user = get_userdata( (int) $p['user'] );
		if ( ! $user ) {
			self::fechar_pedido( (string) $p['id'] );
			return new \WP_Error( 'condu_codigo_fim', 'O pedido de entrada expirou. Entre de novo com o email e a palavra-passe.' );
		}
		$app = self::pedido_app( $p );
		if ( (int) $p['expira'] <= time() ) {
			if ( $app ) {
				self::fechar_pedido( (string) $p['id'] );
				return new \WP_Error( 'condu_codigo_fim', 'O pedido de entrada expirou. Entre de novo.' );
			}
			return new \WP_Error( 'condu_codigo', 'O código expirou. Peça um novo código.', array( 'campo' => 'codigo' ) );
		}
		if ( $app ) {
			$certo = Dois_Passos::validar( $user, $codigo );
		} else {
			$codigo = (string) preg_replace( '/\D/', '', $codigo );
			$certo  = preg_match( '/^\d{6}$/', $codigo ) && hash_equals( (string) $p['hash'], self::hash_codigo( (string) $p['id'], $codigo ) );
		}
		if ( ! $certo ) {
			$p['tentativas'] = (int) $p['tentativas'] + 1;
			if ( $p['tentativas'] >= self::CODIGO_TENTATIVAS ) {
				self::fechar_pedido( (string) $p['id'] );
				Db::log( 0, 'codigo_esgotado', sprintf( 'Utilizador #%d: %d tentativas falhadas; o código deixou de valer.', (int) $user->ID, self::CODIGO_TENTATIVAS ) );
				return new \WP_Error( 'condu_codigo_fim', sprintf( 'Errou o código %d vezes. Por segurança, o código deixou de valer. Entre de novo com o email e a palavra-passe.', self::CODIGO_TENTATIVAS ) );
			}
			self::guardar_pedido( $p );
			Db::log( 0, 'codigo_falhado', sprintf( 'Utilizador #%d: tentativa %d de %d.', (int) $user->ID, (int) $p['tentativas'], self::CODIGO_TENTATIVAS ) );
			$resta = self::CODIGO_TENTATIVAS - (int) $p['tentativas'];
			return new \WP_Error( 'condu_codigo', 1 === $resta ? 'Código incorreto. Resta 1 tentativa.' : sprintf( 'Código incorreto. Restam %d tentativas.', $resta ), array( 'campo' => 'codigo' ) );
		}
		self::fechar_pedido( (string) $p['id'] );
		return array( $user, ! empty( $p['lembrar'] ), self::destino_seguro( (string) $p['destino'] ) );
	}

	/**
	 * Envia um código novo, no mínimo 60 segundos depois do anterior. As
	 * tentativas falhadas continuam a contar.
	 *
	 * @return true|\WP_Error Códigos condu_codigo_fim e condu_codigo_espera.
	 */
	public static function reenviar_codigo() {
		$p = self::pedido_codigo();
		$u = $p ? get_userdata( (int) $p['user'] ) : false;
		if ( ! $p || ! $u ) {
			return new \WP_Error( 'condu_codigo_fim', 'O pedido de entrada expirou. Entre de novo com o email e a palavra-passe.' );
		}
		if ( self::pedido_app( $p ) ) {
			return new \WP_Error( 'condu_codigo_espera', 'Esta entrada pede o código da app de autenticação, que não é enviado por email.' );
		}
		$falta = (int) $p['enviado'] + self::CODIGO_INTERVALO - time();
		if ( $falta > 0 ) {
			return new \WP_Error( 'condu_codigo_espera', 1 === $falta ? 'Pode pedir um código novo daqui a 1 segundo.' : sprintf( 'Pode pedir um código novo daqui a %d segundos.', $falta ) );
		}
		if ( (int) $p['envios'] >= self::CODIGO_ENVIOS ) {
			self::fechar_pedido( (string) $p['id'] );
			return new \WP_Error( 'condu_codigo_fim', 'Já pediu vários códigos para esta entrada. Entre de novo com o email e a palavra-passe.' );
		}
		$codigo = self::novo_codigo();
		if ( ! Emails::codigo_entrada( $u, $codigo ) ) {
			Db::log( 0, 'codigo_email_falhou', 'O servidor não enviou o código de entrada ao utilizador #' . (int) $u->ID . '.' );
			return new \WP_Error( 'condu_codigo_espera', 'Não foi possível enviar o código. Tente de novo daqui a pouco.' );
		}
		$p['hash']    = self::hash_codigo( (string) $p['id'], $codigo );
		$p['expira']  = time() + self::CODIGO_VALIDADE;
		$p['enviado'] = time();
		$p['envios']  = (int) $p['envios'] + 1;
		self::guardar_pedido( $p );
		return true;
	}

	/**
	 * Email mascarado para a vista do código: a***@dominio.pt.
	 */
	public static function email_mascarado( string $email ): string {
		$p = explode( '@', $email, 2 );
		if ( 2 !== count( $p ) || '' === $p[0] ) {
			return '';
		}
		return mb_substr( $p[0], 0, 1 ) . '***@' . $p[1];
	}
}
