<?php
/**
 * Registos de empresa por confirmar (RN01): o registo só cria a conta depois
 * de o email ser confirmado pela ligação enviada para esse endereço.
 *
 * - O formulário de registo valida os dados e guarda um registo pendente, sem
 *   criar utilizador nem empresa. A resposta no ecrã é sempre a mesma, exista
 *   ou não conta com o email: quando existe, não se cria pendente e envia-se a
 *   esse endereço um aviso com as ligações para entrar e recuperar a
 *   palavra-passe.
 * - A palavra-passe escolhe-se na confirmação, por quem abriu a ligação do
 *   email, e não no formulário de registo. Assim, quem envia um registo com o
 *   email de outra pessoa não fica a saber a palavra-passe da conta que ela
 *   vier a confirmar. Do token da ligação
 *   guarda-se só o HMAC (hash_token()).
 * - A ligação vale 24 horas e uma única vez. Abri-la (GET) não cria a conta,
 *   porque os filtros de correio abrem as ligações sozinhos: a vista
 *   confirmar-registo pede a palavra-passe e envia a ação registo_confirmar.
 * - Um novo registo com o mesmo email substitui o pendente (o token antigo
 *   deixa de valer). A página de confirmação mostra os dados guardados (nome,
 *   NIF e responsável), para quem confirma reconhecer o registo. A tarefa
 *   diária apaga os expirados.
 * - Registo com o Google (origem google): o email já vem confirmado pelo
 *   Google, por isso não há email de confirmação. O pendente guarda o nome, o
 *   email e o sub; o token fica só num cookie HttpOnly deste navegador, nunca
 *   no endereço nem num email. A página do registo mostra logo o formulário
 *   dos dados da empresa e a conta é criada ao enviá-lo (concluir_google()).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Registos {

	/** Comprimento do token da ligação (letras e algarismos). */
	public const TAMANHO_CHAVE = 40;

	/** Validade da ligação de confirmação, em segundos. */
	public const VALIDADE = DAY_IN_SECONDS;

	/** Validade do ecrã "Confirme o seu email", em segundos. */
	private const VALIDADE_ECRA = 30 * MINUTE_IN_SECONDS;

	/** Origens de um registo pendente. */
	public const ORIGENS = array(
		'email'  => 'Email',
		'google' => 'Google',
	);

	/** Cookie com o token do registo com o Google. */
	private const COOKIE_GOOGLE = 'condu_registo_google';

	/* ------------------------------------------------------------------
	 * Pedido de registo
	 * ------------------------------------------------------------------ */

	/**
	 * Trata um registo já validado (Empresas::validar()). Não devolve nada: quem
	 * chama mostra sempre a mesma mensagem. Os dois caminhos enviam um email,
	 * para demorarem o mesmo tempo.
	 *
	 * @param array $d Dados normalizados de Empresas::validar().
	 */
	public static function pedir( array $d ): void {
		$email = (string) $d['email'];
		if ( email_exists( $email ) ) {
			if ( ! Emails::registo_conta_existente( $email ) ) {
				self::falha_email();
			}
			return;
		}
		$token  = self::novo_token();
		$agora  = condu_now();
		$campos = array(
			'email'      => $email,
			'token_hash' => self::hash_token( $token ),
			'dados'      => (string) wp_json_encode(
				array(
					'nome'        => (string) $d['nome'],
					'nif'         => (string) $d['nif'],
					'telefone'    => (string) $d['telefone'],
					'responsavel' => (string) $d['responsavel'],
					'plano'       => (string) $d['plano'],
				)
			),
			'ip_hash'    => hash_hmac( 'sha256', Actions::ip(), wp_salt( 'auth' ) ),
			'expira_em'  => self::expira(),
			'enviado_em' => $agora,
			'origem'     => 'email',
		);
		$antigo = Db::first( 'registos_pendentes', array( 'email' => $email ) );
		if ( $antigo ) {
			// Substitui o pendente anterior: o token antigo deixa de valer.
			$campos['envios'] = (int) $antigo->envios + 1;
			Db::update( 'registos_pendentes', (int) $antigo->id, $campos );
		} else {
			$campos['criado_em'] = $agora;
			$campos['envios']    = 1;
			if ( ! Db::insert( 'registos_pendentes', $campos ) ) {
				// Por exemplo, dois envios simultâneos do mesmo email: o primeiro vale.
				Db::last_error();
				return;
			}
		}
		if ( ! Emails::confirmar_registo( $email, (string) $d['nome'], self::url_confirmar( $token ) ) ) {
			self::falha_email();
		}
	}

	/** O servidor não enviou o email do registo. Fica no registo, sem identificar o endereço. */
	private static function falha_email(): void {
		Db::log( 0, 'registo_email_falhou', 'O servidor não enviou o email do registo de empresa.' );
	}

	/* ------------------------------------------------------------------
	 * Ligação de confirmação
	 * ------------------------------------------------------------------ */

	/** Token aleatório da ligação: só segue no email, nunca fica guardado. */
	private static function novo_token(): string {
		return wp_generate_password( self::TAMANHO_CHAVE, false, false );
	}

	/** HMAC do token, com o sal do WordPress: é o que fica na base de dados. */
	public static function hash_token( string $token ): string {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Data de expiração de uma ligação enviada agora, no fuso do sítio, como
	 * condu_now(). current_time( 'timestamp' ) já vem deslocado para esse fuso,
	 * por isso formata-se com gmdate().
	 */
	private static function expira(): string {
		return gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + self::VALIDADE );
	}

	/**
	 * Endereço da vista que confirma o registo. Parte de condu_url(): o sítio
	 * está numa subpasta e usa ligações permanentes simples.
	 */
	public static function url_confirmar( string $chave ): string {
		return condu_url(
			array(
				'vista' => 'confirmar-registo',
				'chave' => rawurlencode( $chave ),
			)
		);
	}

	/** Chave recebida no endereço da vista confirmar-registo. */
	public static function chave_do_pedido(): string {
		$chave = isset( $_GET['chave'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['chave'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return substr( (string) $chave, 0, 64 );
	}

	/**
	 * Registo pendente de uma chave ainda válida, ou null quando a chave expirou,
	 * já foi usada, foi substituída ou não existe.
	 */
	public static function por_chave( string $chave, string $origem = 'email' ): ?object {
		global $wpdb;
		$chave = (string) preg_replace( '/[^A-Za-z0-9]/', '', $chave );
		if ( self::TAMANHO_CHAVE !== strlen( $chave ) ) {
			return null;
		}
		$h = self::hash_token( $chave );
		$t = condu_table( 'registos_pendentes' );
		$p = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE token_hash = %s AND expira_em > %s AND origem = %s LIMIT 1", $h, condu_now(), $origem ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $p && hash_equals( (string) $p->token_hash, $h ) ? $p : null;
	}

	/**
	 * Dados da empresa guardados no registo pendente (nome, nif, telefone,
	 * responsavel, plano), com o email.
	 */
	public static function dados( object $p ): array {
		$d = json_decode( (string) $p->dados, true );
		$d = is_array( $d ) ? $d : array();
		return array(
			'nome'        => (string) ( $d['nome'] ?? '' ),
			'nif'         => (string) ( $d['nif'] ?? '' ),
			'telefone'    => (string) ( $d['telefone'] ?? '' ),
			'responsavel' => (string) ( $d['responsavel'] ?? '' ),
			'plano'       => (string) ( $d['plano'] ?? 'mensal' ),
			'email'       => (string) $p->email,
			'google_sub'  => (string) ( $d['google_sub'] ?? '' ),
			'origem'      => (string) ( $p->origem ?? 'email' ),
		);
	}

	/**
	 * Confirma o registo com a chave da ligação e a palavra-passe escolhida por
	 * quem a abriu: cria a conta e a empresa e apaga o pendente (RN01).
	 *
	 * @param string $chave     Chave da ligação do email.
	 * @param string $pass      Palavra-passe escolhida na confirmação.
	 * @param string $confirmar Repetição da palavra-passe.
	 * @return int|\WP_Error Id da empresa. Códigos: condu_chave (ligação
	 *                       inválida), condu_conta (o email entretanto passou a
	 *                       ter conta) e condu (palavra-passe recusada, com
	 *                       array( 'campo' => … ) nos dados, ou falha ao criar).
	 */
	public static function confirmar( string $chave, string $pass, string $confirmar ) {
		$p = self::por_chave( $chave );
		if ( ! $p ) {
			return new \WP_Error( 'condu_chave', 'A ligação de confirmação expirou ou já foi usada. Se ainda não tem conta, registe a empresa de novo.' );
		}
		if ( strlen( $pass ) < Entrada::MIN_PASSWORD ) {
			return new \WP_Error( 'condu', sprintf( 'A palavra-passe tem de ter pelo menos %d caracteres.', Entrada::MIN_PASSWORD ), array( 'campo' => 'password' ) );
		}
		if ( $pass !== $confirmar ) {
			return new \WP_Error( 'condu', 'As duas palavras-passe não coincidem.', array( 'campo' => 'password_confirmar' ) );
		}
		return self::concluir( $p, wp_hash_password( $pass ) );
	}

	/**
	 * Cria a conta a partir do pendente, com o hash da palavra-passe. O pendente
	 * é apagado antes de criar a conta, só se ainda tiver o mesmo token: de dois
	 * pedidos simultâneos com a mesma ligação, só um cria a conta.
	 *
	 * @return int|\WP_Error
	 */
	private static function concluir( object $p, string $pass_hash ) {
		global $wpdb;
		if ( email_exists( (string) $p->email ) ) {
			Db::delete( 'registos_pendentes', (int) $p->id );
			return new \WP_Error( 'condu_conta', 'Não foi possível criar a conta com esta ligação. Se já tem conta no CONDU, entre ou recupere a palavra-passe.' );
		}
		$t = condu_table( 'registos_pendentes' );
		$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id = %d AND token_hash = %s", (int) $p->id, (string) $p->token_hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $n ) {
			return new \WP_Error( 'condu_chave', 'A ligação de confirmação expirou ou já foi usada. Se ainda não tem conta, registe a empresa de novo.' );
		}
		$r = Empresas::criar( self::dados( $p ), $pass_hash );
		if ( is_wp_error( $r ) ) {
			Db::log( 0, 'registo_falhou', 'A confirmação do registo de empresa não criou a conta.' );
			return $r;
		}
		Db::log( 0, 'registo_confirmado', 'Empresa #' . (int) $r . ' criada depois de confirmado o email.' );
		return $r;
	}

	/* ------------------------------------------------------------------
	 * Administração da plataforma (CONDU › Empresas)
	 * ------------------------------------------------------------------ */

	/**
	 * Registos por confirmar, os mais recentes primeiro (também os expirados que
	 * a tarefa diária ainda não apagou).
	 *
	 * @return object[]
	 */
	public static function pendentes( int $limite = 200 ): array {
		return Db::where( 'registos_pendentes', array(), 'criado_em DESC', $limite );
	}

	/**
	 * Gera um token novo (o anterior deixa de valer), renova o prazo de 24 horas
	 * e envia de novo o email. Não conta para o limite por email.
	 *
	 * @return bool|\WP_Error Verdadeiro quando o email saiu.
	 */
	public static function reenviar( int $id ) {
		$p = Db::get( 'registos_pendentes', $id );
		if ( ! $p ) {
			return new \WP_Error( 'condu_chave', 'Este registo já não existe.' );
		}
		if ( self::e_google( $p ) ) {
			return new \WP_Error( 'condu_google', self::MSG_GOOGLE_ADMIN );
		}
		if ( email_exists( (string) $p->email ) ) {
			Db::delete( 'registos_pendentes', $id );
			return new \WP_Error( 'condu_conta', 'Este email já tem conta no CONDU. O registo por confirmar foi apagado.' );
		}
		$token = self::novo_token();
		Db::update(
			'registos_pendentes',
			$id,
			array(
				'token_hash' => self::hash_token( $token ),
				'expira_em'  => self::expira(),
				'enviado_em' => condu_now(),
				'envios'     => (int) $p->envios + 1,
			)
		);
		$d = self::dados( $p );
		if ( ! Emails::confirmar_registo( $d['email'], $d['nome'], self::url_confirmar( $token ) ) ) {
			self::falha_email();
			return new \WP_Error( 'condu_email', 'O servidor não enviou o email. A ligação anterior deixou de valer. Pode ativar o registo sem email.' );
		}
		return true;
	}

	/**
	 * Cria a conta sem confirmação do email, por decisão do administrador (por
	 * exemplo, quando o servidor não envia correio).
	 *
	 * A conta fica com uma palavra-passe aleatória que ninguém conhece: o
	 * registo pode ter sido enviado por outra pessoa, por isso nunca se ativa
	 * uma palavra-passe escolhida por quem preencheu o formulário. Quem chama
	 * envia a ligação para definir a palavra-passe (Emails::acesso_empresa()).
	 *
	 * @return int|\WP_Error Id da empresa.
	 */
	public static function ativar( int $id ) {
		$p = Db::get( 'registos_pendentes', $id );
		if ( ! $p ) {
			return new \WP_Error( 'condu_chave', 'Este registo já não existe.' );
		}
		if ( self::e_google( $p ) ) {
			return new \WP_Error( 'condu_google', self::MSG_GOOGLE_ADMIN );
		}
		return self::concluir( $p, wp_hash_password( wp_generate_password( 32, true, true ) ) );
	}

	public static function apagar( int $id ): bool {
		return Db::delete( 'registos_pendentes', $id );
	}

	/** Operações do administrador sobre um registo por confirmar. */
	public const OPERACOES = array( 'reenviar', 'ativar', 'apagar' );

	/**
	 * Operação do administrador da plataforma sobre um registo por confirmar
	 * (RN01): reenviar o email com uma ligação nova, ativar sem email (quando o
	 * servidor não envia correio) ou apagar. Comum ao wp-admin (Admin::registo())
	 * e ao painel da plataforma na área CONDU. Fica no registo de auditoria.
	 *
	 * Quem chama verifica a capacidade condu_admin e o nonce.
	 *
	 * @return array array( tipo, mensagem ), com o tipo sucesso, aviso ou erro.
	 */
	public static function operar( int $id, string $op ): array {
		if ( 'reenviar' === $op ) {
			$r = self::reenviar( $id );
			if ( is_wp_error( $r ) ) {
				return array( 'erro', $r->get_error_message() );
			}
			Db::log( 0, 'registo_reenviado', 'Registo por confirmar #' . $id );
			return array( 'sucesso', 'Email de confirmação reenviado com uma ligação nova, válida durante 24 horas. A ligação anterior deixou de valer.' );
		}
		if ( 'ativar' === $op ) {
			$r = self::ativar( $id );
			if ( is_wp_error( $r ) ) {
				return array( 'erro', 'condu_conta' === $r->get_error_code() ? 'Este email já tem conta no CONDU. O registo por confirmar foi apagado.' : $r->get_error_message() );
			}
			Db::log( 0, 'registo_ativado', 'Registo por confirmar #' . $id . ': empresa #' . (int) $r . ' criada sem confirmação do email' );
			// A conta fica com uma palavra-passe aleatória (ativar()): só quem
			// recebe o email da empresa a define (RN01).
			$e    = Db::get( 'empresas', (int) $r );
			$nome = $e ? $e->nome . ' (' . $e->email . ')' : 'empresa #' . (int) $r;
			if ( $e && Emails::acesso_empresa( (int) $e->owner_user_id ) ) {
				return array( 'sucesso', 'Conta criada sem confirmação do email: ' . $nome . ', em experiência. Enviámos para o email da empresa uma ligação para definir a palavra-passe.' );
			}
			return array( 'aviso', 'Conta criada sem confirmação do email: ' . $nome . ', em experiência, mas o servidor não enviou a ligação para definir a palavra-passe. O responsável pode pedi-la mais tarde em «Recuperar a palavra-passe», ou pode defini-la no wp-admin, em Utilizadores, e comunicá-la por outra via.' );
		}
		if ( 'apagar' === $op ) {
			if ( ! Db::get( 'registos_pendentes', $id ) ) {
				return array( 'erro', 'Este registo já não existe.' );
			}
			if ( ! self::apagar( $id ) ) {
				return array( 'erro', 'Não foi possível apagar o registo.' );
			}
			Db::log( 0, 'registo_apagado', 'Registo por confirmar #' . $id );
			return array( 'sucesso', 'Registo por confirmar apagado. A ligação enviada deixou de valer.' );
		}
		return array( 'erro', 'Operação desconhecida.' );
	}

	/* ------------------------------------------------------------------
	 * Registo com o Google
	 * ------------------------------------------------------------------ */

	/** Os registos com o Google não têm email de confirmação nem se ativam no wp-admin. */
	private const MSG_GOOGLE_ADMIN = 'Este registo foi começado com o Google e conclui-se no próprio registo, com os dados da empresa. Só pode ser apagado.';

	/** Diz se o registo pendente foi começado com o Google. */
	public static function e_google( object $p ): bool {
		return 'google' === (string) ( $p->origem ?? 'email' );
	}

	/**
	 * Guarda o pré-registo com o Google (RN01): nome, email confirmado pelo
	 * Google e sub, sem criar conta. Substitui um pendente do mesmo email. Não
	 * verifica se o email já tem conta: isso fica para a conclusão, que responde
	 * como o registo normal.
	 *
	 * @param array $c Dados de Google::do_pedido().
	 * @return string|\WP_Error Token, para o cookie deste navegador.
	 */
	public static function pedir_google( array $c ) {
		$email  = (string) $c['email'];
		$token  = self::novo_token();
		$agora  = condu_now();
		$campos = array(
			'email'      => $email,
			'token_hash' => self::hash_token( $token ),
			'dados'      => (string) wp_json_encode(
				array(
					'nome'        => '',
					'nif'         => '',
					'telefone'    => '',
					'responsavel' => (string) $c['nome'],
					'plano'       => 'mensal',
					'google_sub'  => (string) $c['sub'],
				)
			),
			'ip_hash'    => hash_hmac( 'sha256', Actions::ip(), wp_salt( 'auth' ) ),
			'expira_em'  => self::expira(),
			'enviado_em' => $agora,
			'origem'     => 'google',
		);
		$antigo = Db::first( 'registos_pendentes', array( 'email' => $email ) );
		if ( $antigo ) {
			$campos['envios'] = (int) $antigo->envios + 1;
			$ok               = Db::update( 'registos_pendentes', (int) $antigo->id, $campos );
		} else {
			$campos['criado_em'] = $agora;
			$campos['envios']    = 1;
			$ok                  = (bool) Db::insert( 'registos_pendentes', $campos );
		}
		if ( ! $ok ) {
			Db::last_error();
			return new \WP_Error( 'condu', 'Não foi possível começar o registo. Tente de novo daqui a pouco.' );
		}
		return $token;
	}

	/**
	 * Escreve o cookie com o token do registo com o Google (vazio para o apagar).
	 * HttpOnly, só para este sítio, válido enquanto o pendente for.
	 */
	public static function cookie_google( string $token ): void {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::COOKIE_GOOGLE,
			$token,
			array(
				'expires'  => '' === $token ? time() - HOUR_IN_SECONDS : time() + self::VALIDADE,
				'path'     => COOKIEPATH,
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/** Registo com o Google em curso neste navegador (cookie), ainda válido, ou null. */
	public static function google_do_pedido(): ?object {
		$token = isset( $_COOKIE[ self::COOKIE_GOOGLE ] ) ? (string) wp_unslash( $_COOKIE[ self::COOKIE_GOOGLE ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return '' !== $token ? self::por_chave( $token, 'google' ) : null;
	}

	/**
	 * Cria a conta a partir do pré-registo com o Google (RN01, RN02): apaga o
	 * pendente de forma atómica (de dois envios simultâneos, só um cria a conta),
	 * cria a empresa em experiência com uma palavra-passe aleatória, guarda a
	 * morada e o email de contacto e liga o sub do Google.
	 *
	 * @param object $p Pendente de google_do_pedido().
	 * @param array  $d Dados de Empresas::validar(), com morada e email_contacto.
	 * @return int|\WP_Error Id da empresa. Códigos condu_conta (o email já tem
	 *                       conta) e condu_chave (o pendente já foi usado).
	 */
	public static function concluir_google( object $p, array $d ) {
		global $wpdb;
		$g = self::dados( $p );
		if ( email_exists( (string) $p->email ) ) {
			self::apagar_google( $p );
			return new \WP_Error( 'condu_conta', 'Já existe uma conta com este email.' );
		}
		$t = condu_table( 'registos_pendentes' );
		$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id = %d AND token_hash = %s AND origem = 'google'", (int) $p->id, (string) $p->token_hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $n ) {
			return new \WP_Error( 'condu_chave', 'O registo com o Google expirou ou já foi concluído. Comece de novo com o botão do Google.' );
		}
		$r = Empresas::criar( $d, wp_hash_password( wp_generate_password( 32, true, true ) ) );
		if ( is_wp_error( $r ) ) {
			Db::log( 0, 'registo_falhou', 'O registo de empresa com o Google não criou a conta.' );
			return $r;
		}
		Db::update(
			'empresas',
			(int) $r,
			array(
				'morada' => (string) ( $d['morada'] ?? '' ),
				'email'  => (string) ( $d['email_contacto'] ?? $p->email ),
			)
		);
		$e = Db::get( 'empresas', (int) $r );
		if ( $e && '' !== $g['google_sub'] ) {
			Google::ligar(
				(int) $e->owner_user_id,
				array(
					'sub'   => $g['google_sub'],
					'email' => (string) $p->email,
				)
			);
		}
		Db::log( 0, 'registo_google', 'Empresa #' . (int) $r . ' criada com a conta Google.' );
		return $r;
	}

	/** Apaga o pré-registo com o Google, só se ainda tiver o mesmo token. */
	public static function apagar_google( object $p ): void {
		global $wpdb;
		$t = condu_table( 'registos_pendentes' );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE id = %d AND token_hash = %s", (int) $p->id, (string) $p->token_hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Apaga os registos com a ligação expirada. Corre na tarefa diária. */
	public static function limpar_expirados(): int {
		global $wpdb;
		$t = condu_table( 'registos_pendentes' );
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE expira_em <= %s", condu_now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ------------------------------------------------------------------
	 * Ecrã "Confirme o seu email" depois do envio do formulário
	 * ------------------------------------------------------------------ */

	/**
	 * Endereço do ecrã de confirmação na página do registo. O email mostrado
	 * fica num transiente de 30 minutos ligado a quem enviou o formulário (como
	 * condu_flash_url()); o URL leva só um identificador aleatório.
	 *
	 * @param string $base  Página do formulário de registo.
	 * @param string $email Email indicado no registo.
	 */
	public static function url_enviado( string $base, string $email ): string {
		$id = wp_generate_password( 20, false );
		set_transient(
			'condu_regenv_' . $id,
			array(
				'email' => $email,
				'quem'  => condu_form_quem(),
			),
			self::VALIDADE_ECRA
		);
		$base = remove_query_arg( array( 'condu_old', 'condu_flash', 'condu_msg', 'condu_tipo', 'condu_enviado' ), $base );
		return add_query_arg( 'condu_enviado', $id, preg_replace( '/#.*$/', '', $base ) );
	}

	/**
	 * Email do ecrã de confirmação pedido no URL (parâmetro condu_enviado), só
	 * para quem enviou o formulário. Null quando não há ecrã a mostrar.
	 */
	public static function enviado_do_pedido(): ?string {
		$id = isset( $_GET['condu_enviado'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['condu_enviado'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $id || strlen( $id ) > 40 ) {
			return null;
		}
		$d = get_transient( 'condu_regenv_' . $id );
		if ( ! is_array( $d ) || ( $d['quem'] ?? '' ) !== condu_form_quem() ) {
			return null;
		}
		return (string) ( $d['email'] ?? '' );
	}
}
