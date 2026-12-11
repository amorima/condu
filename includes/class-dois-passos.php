<?php
/**
 * Verificação em dois passos com uma app de autenticação (TOTP), guardada e
 * validada pelo Wordfence Login Security.
 *
 * O CONDU não guarda segredos próprios: usa a API pública das classes do
 * Wordfence (Controller_Users, Controller_TOTP e Controller_Settings), a mesma
 * que o ecrã do Wordfence no wp-admin usa. Sem o Wordfence, com a verificação
 * em dois passos desligada nele ou com o papel da conta fora dos papéis
 * escolhidos em Wordfence › Login Security › Settings, nada disto aparece.
 *
 * Na entrada com palavra-passe, o Wordfence recusa com wfls_twofactor_required
 * quando falta o código; Entrada::segundo_fator() apanha essa recusa e abre a
 * vista do código, que valida o código da app (ou um código de recuperação).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Dois_Passos {

	/** Prefixo do transiente com o segredo ainda por confirmar (um por utilizador). */
	private const PENDENTE = 'condu_2p_';

	/** Prefixo do transiente com os códigos de recuperação acabados de criar. */
	private const CODIGOS = 'condu_2p_cod_';

	/** Tempo para ler o código QR e confirmar o primeiro código. */
	private const VALIDADE = 15 * MINUTE_IN_SECONDS;

	/** Nome que aparece na app de autenticação. */
	private const EMISSOR = 'CONDU';

	/** Utilizador com a palavra-passe certa no pedido de entrada atual. */
	private static ?\WP_User $candidato = null;

	public static function init(): void {
		// Entre o Turnstile (21) e o Wordfence (25): aqui a palavra-passe e o
		// desafio anti-robô já foram aceites. O Wordfence troca depois o
		// utilizador por um erro quando falta o código.
		add_filter( 'authenticate', array( __CLASS__, 'guardar_candidato' ), 24, 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'registar_script' ), 5 );
	}

	/* ------------------------------------------------------------------
	 * Estado
	 * ------------------------------------------------------------------ */

	/** O Wordfence está ativo, com a verificação em dois passos ligada. */
	public static function disponivel(): bool {
		if ( ! class_exists( 'WordfenceLS\Controller_Users' ) || ! class_exists( 'WordfenceLS\Controller_TOTP' ) || ! class_exists( 'WordfenceLS\Controller_Settings' ) ) {
			return false;
		}
		foreach ( array(
			array( 'WordfenceLS\Controller_Settings', 'is_2fa_enabled' ),
			array( 'WordfenceLS\Controller_Users', 'can_activate_2fa' ),
			array( 'WordfenceLS\Controller_Users', 'has_2fa_active' ),
			array( 'WordfenceLS\Controller_Users', 'deactivate_2fa' ),
			array( 'WordfenceLS\Controller_TOTP', 'validate_2fa' ),
			array( 'WordfenceLS\Controller_TOTP', 'check_code' ),
			array( 'WordfenceLS\Controller_TOTP', 'activate_2fa' ),
		) as $m ) {
			if ( ! method_exists( $m[0], $m[1] ) ) {
				return false;
			}
		}
		return (bool) \WordfenceLS\Controller_Settings::shared()->is_2fa_enabled();
	}

	/**
	 * A conta pode ativar a verificação em dois passos no CONDU: é de empresa ou
	 * de condómino e o Wordfence aceita o papel dela. As contas de administração
	 * tratam disto no wp-admin.
	 */
	public static function pode_ativar( \WP_User $u ): bool {
		if ( ! $u->exists() || ! self::disponivel() || ! Google::do_condu( $u ) || Google::excluido( $u ) ) {
			return false;
		}
		return (bool) \WordfenceLS\Controller_Users::shared()->can_activate_2fa( $u );
	}

	/**
	 * O papel aceita a verificação em dois passos no Wordfence. Serve para o
	 * registo, antes de a conta existir.
	 */
	public static function papel_aceita( string $papel ): bool {
		if ( ! self::disponivel() || ! defined( 'WordfenceLS\Controller_Permissions::CAP_ACTIVATE_2FA_SELF' ) ) {
			return false;
		}
		$r = get_role( $papel );
		return $r && $r->has_cap( \WordfenceLS\Controller_Permissions::CAP_ACTIVATE_2FA_SELF );
	}

	/** A conta tem a verificação em dois passos ativa. */
	public static function ativo( \WP_User $u ): bool {
		return $u->exists() && self::disponivel() && (bool) \WordfenceLS\Controller_Users::shared()->has_2fa_active( $u );
	}

	/**
	 * Dias durante os quais o navegador fica lembrado depois do código certo, ou
	 * 0 se a opção «Allow remembering device» estiver desligada no Wordfence.
	 */
	public static function dias_lembrar(): int {
		if ( ! self::disponivel()
			|| ! method_exists( 'WordfenceLS\Controller_Users', 'remember_2fa' )
			|| ! method_exists( 'WordfenceLS\Controller_Users', 'has_remembered_2fa' )
			|| ! method_exists( 'WordfenceLS\Controller_Settings', 'get_bool' )
			|| ! defined( 'WordfenceLS\Controller_Settings::OPTION_REMEMBER_DEVICE_ENABLED' ) ) {
			return 0;
		}
		$s = \WordfenceLS\Controller_Settings::shared();
		if ( ! $s->get_bool( \WordfenceLS\Controller_Settings::OPTION_REMEMBER_DEVICE_ENABLED ) ) {
			return 0;
		}
		$segundos = 30 * DAY_IN_SECONDS;
		if ( method_exists( $s, 'get_int' ) && defined( 'WordfenceLS\Controller_Settings::OPTION_REMEMBER_DEVICE_DURATION' ) ) {
			$segundos = (int) $s->get_int( \WordfenceLS\Controller_Settings::OPTION_REMEMBER_DEVICE_DURATION );
		}
		return max( 1, (int) round( $segundos / DAY_IN_SECONDS ) );
	}

	/**
	 * Este navegador já confirmou o código da conta e ficou lembrado (cookie do
	 * Wordfence, ligado à ativação atual da verificação).
	 */
	public static function lembrado( \WP_User $u ): bool {
		return self::dias_lembrar() > 0 && self::ativo( $u ) && (bool) \WordfenceLS\Controller_Users::shared()->has_remembered_2fa( $u );
	}

	/** Lembra este navegador, com o mesmo cookie da entrada do Wordfence. */
	public static function lembrar( \WP_User $u ): void {
		if ( self::dias_lembrar() > 0 && self::ativo( $u ) && ! headers_sent() ) {
			\WordfenceLS\Controller_Users::shared()->remember_2fa( $u );
		}
	}

	/**
	 * Diz se o Wordfence obriga a conta a ter a verificação em dois passos e,
	 * no período de adaptação, a partir de quando.
	 *
	 * @return array{obrigatoria:bool,prazo:int} prazo é 0 fora do período de adaptação.
	 */
	public static function obrigacao( \WP_User $u ): array {
		$r = array(
			'obrigatoria' => false,
			'prazo'       => 0,
		);
		if ( ! self::disponivel() || ! method_exists( 'WordfenceLS\Controller_Users', 'requires_2fa' ) ) {
			return $r;
		}
		$adaptacao = false;
		$quando    = null;
		$r['obrigatoria'] = (bool) \WordfenceLS\Controller_Users::shared()->requires_2fa( $u, $adaptacao, $quando );
		if ( $adaptacao && $quando ) {
			$r['prazo'] = (int) $quando;
		}
		return $r;
	}

	/**
	 * Valida o código da app ou um código de recuperação. O Wordfence marca o
	 * código como usado: o mesmo código não serve duas vezes.
	 */
	public static function validar( \WP_User $u, string $codigo ): bool {
		$codigo = self::normalizar( $codigo );
		if ( '' === $codigo || ! self::ativo( $u ) ) {
			return false;
		}
		return true === \WordfenceLS\Controller_TOTP::shared()->validate_2fa( $u, $codigo );
	}

	/** Deixa só algarismos e letras de a a f (os códigos de recuperação são hexadecimais). */
	public static function normalizar( string $codigo ): string {
		$c = (string) preg_replace( '/[^0-9a-f]/', '', strtolower( $codigo ) );
		return ( 6 === strlen( $c ) && ctype_digit( $c ) ) || 16 === strlen( $c ) ? $c : '';
	}

	/* ------------------------------------------------------------------
	 * Entrada
	 * ------------------------------------------------------------------ */

	/**
	 * Filtro authenticate (24): guarda o utilizador com a palavra-passe certa,
	 * para a vista do código saber de quem é a entrada quando o Wordfence a
	 * recusa por falta do código.
	 *
	 * @param mixed $user Resultado dos filtros anteriores.
	 * @return mixed
	 */
	public static function guardar_candidato( $user ) {
		self::$candidato = $user instanceof \WP_User ? $user : null;
		return $user;
	}

	/** Utilizador com a palavra-passe certa neste pedido, ou null. */
	public static function candidato(): ?\WP_User {
		return self::$candidato;
	}

	/* ------------------------------------------------------------------
	 * Ativação no perfil
	 * ------------------------------------------------------------------ */

	/**
	 * Cria um segredo novo e os códigos de recuperação, por confirmar. Só ficam
	 * no Wordfence depois de a pessoa escrever um código certo da app.
	 */
	public static function iniciar( \WP_User $u ): void {
		$recuperacao = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$recuperacao[] = bin2hex( random_bytes( 8 ) );
		}
		set_transient(
			self::PENDENTE . (int) $u->ID,
			array(
				'segredo'     => bin2hex( random_bytes( 20 ) ),
				'recuperacao' => $recuperacao,
			),
			self::VALIDADE
		);
	}

	/**
	 * Ativação à espera do primeiro código.
	 *
	 * @return array{segredo:string,recuperacao:string[]}|null
	 */
	public static function pendente( int $user_id ): ?array {
		$p = get_transient( self::PENDENTE . $user_id );
		return is_array( $p ) && ! empty( $p['segredo'] ) && ! empty( $p['recuperacao'] ) ? $p : null;
	}

	public static function cancelar( int $user_id ): void {
		delete_transient( self::PENDENTE . $user_id );
	}

	/**
	 * Confirma o primeiro código e ativa a verificação em dois passos.
	 *
	 * @return true|\WP_Error
	 */
	public static function ativar( \WP_User $u, string $codigo ) {
		if ( ! self::pode_ativar( $u ) ) {
			return new \WP_Error( 'condu_2p', 'A verificação em dois passos não está disponível para esta conta.' );
		}
		if ( self::ativo( $u ) ) {
			self::cancelar( (int) $u->ID );
			return new \WP_Error( 'condu_2p', 'A verificação em dois passos já está ativa.' );
		}
		$p = self::pendente( (int) $u->ID );
		if ( ! $p ) {
			return new \WP_Error( 'condu_2p', 'O código QR expirou. Comece de novo.' );
		}
		$codigo = (string) preg_replace( '/\D/', '', $codigo );
		$janela = 6 === strlen( $codigo ) ? \WordfenceLS\Controller_TOTP::shared()->check_code( $p['segredo'], $codigo ) : false;
		if ( false === $janela ) {
			return new \WP_Error( 'condu_2p', 'O código não está certo. Confirme que a hora do telemóvel está certa e escreva o código que a app mostra agora.', array( 'campo' => 'codigo' ) );
		}
		\WordfenceLS\Controller_TOTP::shared()->activate_2fa( $u, $p['segredo'], $p['recuperacao'], $janela );
		self::cancelar( (int) $u->ID );
		if ( ! self::ativo( $u ) ) {
			return new \WP_Error( 'condu_2p', 'Não foi possível ativar a verificação em dois passos. Tente de novo daqui a pouco.' );
		}
		self::mostrar_codigos( (int) $u->ID, $p['recuperacao'] );
		return true;
	}

	/**
	 * Desativa, com um código da app ou de recuperação. Recusa quando o
	 * Wordfence a torna obrigatória para a conta.
	 *
	 * @return true|\WP_Error
	 */
	public static function desativar( \WP_User $u, string $codigo ) {
		if ( ! self::ativo( $u ) ) {
			return new \WP_Error( 'condu_2p', 'A verificação em dois passos não está ativa.' );
		}
		$o = self::obrigacao( $u );
		if ( $o['obrigatoria'] || $o['prazo'] ) {
			return new \WP_Error( 'condu_2p', 'A verificação em dois passos é obrigatória para esta conta e não pode ser desativada.' );
		}
		if ( ! self::validar( $u, $codigo ) ) {
			return new \WP_Error( 'condu_2p', 'O código não está certo.', array( 'campo' => 'codigo' ) );
		}
		\WordfenceLS\Controller_Users::shared()->deactivate_2fa( $u );
		return true;
	}

	/**
	 * Cria códigos de recuperação novos, com um código da app. Os anteriores
	 * deixam de valer.
	 *
	 * @return true|\WP_Error
	 */
	public static function novos_codigos( \WP_User $u, string $codigo ) {
		if ( ! self::ativo( $u ) || ! method_exists( 'WordfenceLS\Controller_Users', 'regenerate_recovery_codes' ) ) {
			return new \WP_Error( 'condu_2p', 'A verificação em dois passos não está ativa.' );
		}
		if ( ! self::validar( $u, $codigo ) ) {
			return new \WP_Error( 'condu_2p', 'O código não está certo.', array( 'campo' => 'codigo' ) );
		}
		$codigos = array();
		foreach ( (array) \WordfenceLS\Controller_Users::shared()->regenerate_recovery_codes( $u ) as $c ) {
			$codigos[] = bin2hex( (string) $c );
		}
		self::mostrar_codigos( (int) $u->ID, $codigos );
		return true;
	}

	/** Códigos de recuperação que ainda não foram usados. */
	public static function codigos_restantes( \WP_User $u ): int {
		if ( ! self::ativo( $u ) || ! method_exists( 'WordfenceLS\Controller_Users', 'recovery_code_count' ) ) {
			return 0;
		}
		return (int) \WordfenceLS\Controller_Users::shared()->recovery_code_count( $u );
	}

	/** Guarda os códigos de recuperação para o perfil os mostrar uma vez. */
	private static function mostrar_codigos( int $user_id, array $codigos ): void {
		set_transient( self::CODIGOS . $user_id, $codigos, 10 * MINUTE_IN_SECONDS );
	}

	/**
	 * Códigos de recuperação acabados de criar. Só se mostram uma vez.
	 *
	 * @return string[]
	 */
	public static function tirar_codigos( int $user_id ): array {
		$c = get_transient( self::CODIGOS . $user_id );
		delete_transient( self::CODIGOS . $user_id );
		return is_array( $c ) ? $c : array();
	}

	/** Código de recuperação em quatro grupos de quatro, como o Wordfence o aceita. */
	public static function formatar_codigo( string $hex ): string {
		return trim( chunk_split( strtolower( $hex ), 4, ' ' ) );
	}

	/* ------------------------------------------------------------------
	 * Código QR e chave
	 * ------------------------------------------------------------------ */

	/** Segredo em base32 (RFC 4648, sem preenchimento), como as apps o pedem. */
	public static function base32( string $hex ): string {
		$bin  = (string) hex2bin( $hex );
		$abc  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
		$bits = '';
		$len  = strlen( $bin );
		for ( $i = 0; $i < $len; $i++ ) {
			$bits .= str_pad( decbin( ord( $bin[ $i ] ) ), 8, '0', STR_PAD_LEFT );
		}
		$out = '';
		foreach ( str_split( $bits, 5 ) as $grupo ) {
			$out .= $abc[ bindec( str_pad( $grupo, 5, '0', STR_PAD_RIGHT ) ) ];
		}
		return $out;
	}

	/** Endereço otpauth:// do código QR. */
	public static function uri( \WP_User $u, string $segredo_hex ): string {
		$conta = self::EMISSOR . ':' . $u->user_email;
		return 'otpauth://totp/' . rawurlencode( $conta ) . '?secret=' . self::base32( $segredo_hex ) . '&issuer=' . rawurlencode( self::EMISSOR ) . '&algorithm=SHA1&digits=6&period=30';
	}

	/**
	 * Regista o script do código QR, que vem com o Wordfence (jquery.qrcode).
	 * Sem ele, o perfil mostra só a chave para escrever na app.
	 */
	public static function registar_script(): void {
		if ( ! self::disponivel() || ! class_exists( 'WordfenceLS\Model_Asset' ) || ! method_exists( 'WordfenceLS\Model_Asset', 'js' ) ) {
			return;
		}
		wp_register_script( 'condu-qr', \WordfenceLS\Model_Asset::js( 'jquery.qrcode.min.js' ), array( 'jquery' ), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		wp_add_inline_script(
			'condu-qr',
			'jQuery(function($){$("[data-condu-qr]").each(function(){var e=$(this);if(!$.fn.qrcode){return;}e.qrcode({render:"canvas",width:176,height:176,text:e.attr("data-condu-qr")});e.prop("hidden",false);});});'
		);
	}

	/** Pede o script do código QR, se o Wordfence o tiver. */
	public static function pedir_script(): void {
		if ( wp_script_is( 'condu-qr', 'registered' ) ) {
			wp_enqueue_script( 'condu-qr' );
		}
	}

	/**
	 * Aviso no topo da área quando o Wordfence vai tornar a verificação em dois
	 * passos obrigatória para a conta e ela ainda não a ativou. Depois do prazo,
	 * o Wordfence recusa a entrada; por isso o aviso aparece antes. Não aparece
	 * no próprio perfil, que já o mostra no cartão.
	 */
	public static function aviso(): string {
		$u = wp_get_current_user();
		if ( ! self::pode_ativar( $u ) || self::ativo( $u ) ) {
			return '';
		}
		$o = self::obrigacao( $u );
		if ( ! $o['prazo'] ) {
			return '';
		}
		$vista = isset( $_GET['vista'] ) ? sanitize_key( wp_unslash( $_GET['vista'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $vista, array( 'definicoes', 'perfil' ), true ) ) {
			return '';
		}
		$texto = sprintf( 'A partir de %s, a entrada no CONDU passa a pedir o código de uma app de autenticação. Sem a verificação ativa até lá, deixa de conseguir entrar.', wp_date( 'j \\d\\e F \\d\\e Y', $o['prazo'] ) );
		$botao = condu_button( 'Ativar agora', 'secundario', array( 'href' => self::url_perfil(), 'icon' => 'escudo' ) );
		return condu_alert( 'aviso', 'Ative a verificação em dois passos', $texto ) . '<div class="condu-actions condu-2p__aviso">' . $botao . '</div>';
	}

	/* ------------------------------------------------------------------
	 * Ligações
	 * ------------------------------------------------------------------ */

	/** Cartão da verificação em dois passos no perfil da conta da sessão. */
	public static function url_perfil(): string {
		$vista = Access::empresa() ? 'definicoes' : 'perfil';
		return condu_url( array( 'vista' => $vista ) ) . '#dois-passos';
	}
}
