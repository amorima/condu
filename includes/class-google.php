<?php
/**
 * Entrada e registo com a conta Google (Google Identity Services).
 *
 * O navegador mostra o botão do Google (biblioteca gsi/client) e recebe um ID
 * token (JWT), que envia num formulário do CONDU para o admin-post.php. O
 * Google nunca contacta o servidor: é o servidor que valida o token com as
 * chaves públicas do Google (ou, sem OpenSSL, com o endpoint tokeninfo). Não
 * há fluxo de código OAuth nem segredo do cliente.
 *
 * Proteções de cada pedido:
 * - o nonce do formulário (_condu_nonce) e, nas ações públicas,
 *   Actions::mesma_origem();
 * - o g_csrf_token: o condu.js escreve um valor aleatório num cookie com esse
 *   nome, passa-o ao Google como nonce do token e envia-o no formulário. O
 *   servidor exige o cookie, o campo e o nonce assinado dentro do token iguais,
 *   para um token obtido noutro navegador não servir aqui.
 *
 * A ligação entre a conta do CONDU e a conta Google fica na meta de utilizador
 * condu_google_sub (o "sub" do Google, que não muda). Procura-se sempre
 * primeiro pelo sub e só depois pelo email, que o Google confirmou
 * (email_verified).
 *
 * Os administradores do sítio (edit_posts ou condu_admin) nunca entram pelo
 * Google: continuam com a palavra-passe e a verificação do wp-admin.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Google {

	/** Biblioteca do Google Identity Services. */
	public const SCRIPT = 'https://accounts.google.com/gsi/client';

	/** Chaves públicas do Google, em formato JWK. */
	private const CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

	/** Validação alternativa, quando o PHP não tem OpenSSL. */
	private const TOKENINFO = 'https://oauth2.googleapis.com/tokeninfo';

	/** Emissores aceites no campo iss. */
	private const EMISSORES = array( 'accounts.google.com', 'https://accounts.google.com' );

	/** Transiente com as chaves públicas (kid => PEM). */
	private const TRANSIENTE = 'condu_google_chaves';

	/** Nome do cookie e do campo da proteção contra pedidos de outros sítios. */
	public const CSRF = 'g_csrf_token';

	/** Meta de utilizador com o sub do Google. */
	public const META_SUB = 'condu_google_sub';

	/** Meta de utilizador com o email da conta Google ligada (só para mostrar). */
	public const META_EMAIL = 'condu_google_email';

	/**
	 * Meta de utilizador: '0' quando a conta nunca teve uma palavra-passe
	 * escolhida pela pessoa (criada pelo Google, por convite ou ativada pelo
	 * administrador). Sem a meta, as contas antigas contam como tendo.
	 */
	public const META_PASSWORD = 'condu_password_definida';

	/** Mensagem para as contas de administração. */
	public const MSG_ADMIN = 'As contas de administração do sítio não entram com o Google. Entre com o email e a palavra-passe; no wp-admin, a entrada continua com a verificação em dois passos do Wordfence.';

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'registar_script' ), 5 );
	}

	/** Client ID do Google, das definições do CONDU, ou vazio. */
	public static function client_id(): string {
		return trim( (string) ( condu_settings()['google_client_id'] ?? '' ) );
	}

	/** Sem Client ID, os botões do Google não aparecem e tudo funciona como antes. */
	public static function ativo(): bool {
		return '' !== self::client_id();
	}

	/**
	 * Regista a biblioteca do Google com um handle começado por condu (o
	 * templates/app.php só retira folhas de estilo, mas o prefixo marca o que é
	 * do CONDU). Só é carregada nas vistas que mostram o botão (botao()).
	 */
	public static function registar_script(): void {
		if ( ! self::ativo() ) {
			return;
		}
		wp_register_script(
			'condu-google',
			self::SCRIPT,
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}

	/**
	 * Formulário com o botão do Google. O condu.js desenha o botão oficial
	 * (renderButton), põe o token no campo credential e envia o formulário.
	 *
	 * @param string $acao  Ação do CONDU (google_entrar, google_registo, ...).
	 * @param array  $extra Campos ocultos do formulário.
	 * @param string $texto signin_with, signup_with ou continue_with.
	 */
	public static function botao( string $acao, array $extra = array(), string $texto = 'signin_with' ): string {
		if ( ! self::ativo() ) {
			return '';
		}
		if ( did_action( 'wp_enqueue_scripts' ) ) {
			wp_enqueue_script( 'condu-google' );
		}
		return condu_template(
			'partials/google-botao',
			array(
				'acao'  => $acao,
				'extra' => $extra,
				'texto' => in_array( $texto, array( 'signin_with', 'signup_with', 'continue_with' ), true ) ? $texto : 'signin_with',
			)
		);
	}

	/* ------------------------------------------------------------------
	 * Validação do pedido e do token
	 * ------------------------------------------------------------------ */

	/**
	 * Lê e valida o token enviado pelo formulário do botão do Google.
	 *
	 * @return array|\WP_Error sub, email, nome, nome_proprio e apelido.
	 */
	public static function do_pedido() {
		if ( ! self::ativo() ) {
			return new \WP_Error( 'condu_google', 'A entrada com o Google não está disponível.' );
		}
		$token = isset( $_POST['credential'] ) ? (string) wp_unslash( $_POST['credential'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$campo = isset( $_POST[ self::CSRF ] ) ? (string) wp_unslash( $_POST[ self::CSRF ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cook  = isset( $_COOKIE[ self::CSRF ] ) ? (string) wp_unslash( $_COOKIE[ self::CSRF ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $token || strlen( $token ) > 8192 || ! preg_match( '/^[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+\.[A-Za-z0-9_\-]+$/', $token ) ) {
			return new \WP_Error( 'condu_google', 'O Google não enviou a identificação da conta. Tente de novo.' );
		}
		if ( ! preg_match( '/^[a-f0-9]{32,64}$/', $campo ) || '' === $cook || ! hash_equals( $cook, $campo ) ) {
			return new \WP_Error( 'condu_google', 'Não foi possível validar o pedido. Abra a página de novo e tente outra vez.' );
		}
		return self::validar_token( $token, $campo );
	}

	/**
	 * Valida o ID token: assinatura (chaves públicas do Google ou tokeninfo),
	 * aud igual ao Client ID, iss do Google, exp no futuro, email confirmado e
	 * nonce igual ao do pedido.
	 *
	 * @return array|\WP_Error
	 */
	public static function validar_token( string $jwt, string $nonce ) {
		$invalido = new \WP_Error( 'condu_google', 'Não foi possível confirmar a conta Google. Tente de novo.' );
		$partes   = explode( '.', $jwt );
		if ( 3 !== count( $partes ) ) {
			return $invalido;
		}
		$cab   = json_decode( self::b64( $partes[0] ), true );
		$dados = json_decode( self::b64( $partes[1] ), true );
		$assin = self::b64( $partes[2] );
		if ( ! is_array( $cab ) || ! is_array( $dados ) || '' === $assin ) {
			return $invalido;
		}
		if ( function_exists( 'openssl_verify' ) ) {
			if ( 'RS256' !== ( $cab['alg'] ?? '' ) || empty( $cab['kid'] ) || ! is_string( $cab['kid'] ) ) {
				return $invalido;
			}
			$pem = self::chave( $cab['kid'] );
			if ( '' === $pem ) {
				return new \WP_Error( 'condu_google', 'Não foi possível contactar o Google para confirmar a conta. Tente de novo daqui a pouco ou entre com o email e a palavra-passe.' );
			}
			if ( 1 !== openssl_verify( $partes[0] . '.' . $partes[1], $assin, $pem, OPENSSL_ALGO_SHA256 ) ) {
				return $invalido;
			}
		} else {
			$dados = self::tokeninfo( $jwt );
			if ( is_wp_error( $dados ) ) {
				return $dados;
			}
		}
		return self::verificar_dados( $dados, $nonce );
	}

	/**
	 * Verifica as afirmações do token já autenticado.
	 *
	 * @param array  $d     Conteúdo do token.
	 * @param string $nonce Valor do g_csrf_token deste pedido.
	 * @return array|\WP_Error
	 */
	private static function verificar_dados( array $d, string $nonce ) {
		$invalido = new \WP_Error( 'condu_google', 'Não foi possível confirmar a conta Google. Tente de novo.' );
		$aud      = $d['aud'] ?? '';
		if ( ! is_string( $aud ) || ! hash_equals( self::client_id(), $aud ) ) {
			return $invalido;
		}
		if ( ! in_array( (string) ( $d['iss'] ?? '' ), self::EMISSORES, true ) ) {
			return $invalido;
		}
		$agora = time();
		if ( (int) ( $d['exp'] ?? 0 ) <= $agora || (int) ( $d['iat'] ?? 0 ) > $agora + 300 ) {
			return new \WP_Error( 'condu_google', 'A confirmação do Google expirou. Carregue de novo no botão do Google.' );
		}
		$verificado = $d['email_verified'] ?? false;
		if ( true !== $verificado && 'true' !== $verificado ) {
			return new \WP_Error( 'condu_google', 'O email desta conta Google não está confirmado pelo Google. Use outra conta ou entre com o email e a palavra-passe.' );
		}
		$sub   = (string) ( $d['sub'] ?? '' );
		$email = sanitize_email( (string) ( $d['email'] ?? '' ) );
		if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,255}$/', $sub ) || ! is_email( $email ) ) {
			return $invalido;
		}
		if ( ! is_string( $d['nonce'] ?? null ) || ! hash_equals( $nonce, (string) $d['nonce'] ) ) {
			return new \WP_Error( 'condu_google', 'Não foi possível validar o pedido. Abra a página de novo e tente outra vez.' );
		}
		return array(
			'sub'          => $sub,
			'email'        => $email,
			'nome'         => mb_substr( sanitize_text_field( (string) ( $d['name'] ?? '' ) ), 0, 190 ),
			'nome_proprio' => mb_substr( sanitize_text_field( (string) ( $d['given_name'] ?? '' ) ), 0, 100 ),
			'apelido'      => mb_substr( sanitize_text_field( (string) ( $d['family_name'] ?? '' ) ), 0, 100 ),
		);
	}

	/** Descodifica base64url; texto vazio se falhar. */
	private static function b64( string $s ): string {
		$r = base64_decode( strtr( $s, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $s ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return false === $r ? '' : $r;
	}

	/**
	 * Chave pública (PEM) de um kid. As chaves ficam em cache pelo tempo do
	 * Cache-Control do Google; um kid desconhecido (rotação das chaves) obriga
	 * a pedi-las de novo, no máximo uma vez a cada 5 minutos.
	 */
	private static function chave( string $kid ): string {
		$chaves = get_transient( self::TRANSIENTE );
		$chaves = is_array( $chaves ) ? $chaves : array();
		if ( ! isset( $chaves[ $kid ] ) && ! get_transient( self::TRANSIENTE . '_recente' ) ) {
			$novas  = self::obter_chaves();
			$chaves = $novas ? $novas : $chaves;
		}
		return (string) ( $chaves[ $kid ] ?? '' );
	}

	/**
	 * Pede as chaves públicas ao Google e guarda-as em cache.
	 *
	 * @return array kid => PEM, ou vazio se o pedido falhar.
	 */
	private static function obter_chaves(): array {
		set_transient( self::TRANSIENTE . '_recente', 1, 5 * MINUTE_IN_SECONDS );
		$r = wp_remote_get( self::CERTS, array( 'timeout' => 8 ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			Db::log( 0, 'google_chaves_falhou', 'O servidor não obteve as chaves públicas do Google.' );
			return array();
		}
		$json   = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		$chaves = array();
		foreach ( (array) ( $json['keys'] ?? array() ) as $k ) {
			if ( ! is_array( $k ) || 'RSA' !== ( $k['kty'] ?? '' ) || empty( $k['kid'] ) || empty( $k['n'] ) || empty( $k['e'] ) ) {
				continue;
			}
			$pem = self::jwk_pem( (string) $k['n'], (string) $k['e'] );
			if ( '' !== $pem ) {
				$chaves[ (string) $k['kid'] ] = $pem;
			}
		}
		if ( ! $chaves ) {
			return array();
		}
		$ttl = HOUR_IN_SECONDS;
		if ( preg_match( '/max-age=(\d+)/i', (string) wp_remote_retrieve_header( $r, 'cache-control' ), $m ) ) {
			$ttl = (int) $m[1];
		}
		set_transient( self::TRANSIENTE, $chaves, max( 5 * MINUTE_IN_SECONDS, min( DAY_IN_SECONDS, $ttl ) ) );
		return $chaves;
	}

	/**
	 * Converte uma chave RSA em JWK (n e e em base64url) numa chave pública PEM
	 * (SubjectPublicKeyInfo em DER), que o openssl_verify() aceita.
	 */
	public static function jwk_pem( string $n, string $e ): string {
		$n = self::b64( $n );
		$e = self::b64( $e );
		if ( '' === $n || '' === $e ) {
			return '';
		}
		$inteiro = static function ( string $v ): string {
			if ( ord( $v[0] ) > 0x7f ) {
				$v = "\0" . $v;
			}
			return "\x02" . self::der_tamanho( strlen( $v ) ) . $v;
		};
		$rsa  = $inteiro( $n ) . $inteiro( $e );
		$rsa  = "\x30" . self::der_tamanho( strlen( $rsa ) ) . $rsa;
		$bits = "\0" . $rsa;
		$bits = "\x03" . self::der_tamanho( strlen( $bits ) ) . $bits;
		// AlgorithmIdentifier: rsaEncryption (1.2.840.113549.1.1.1) com parâmetros NULL.
		$alg  = hex2bin( '300d06092a864886f70d0101010500' );
		$spki = $alg . $bits;
		$spki = "\x30" . self::der_tamanho( strlen( $spki ) ) . $spki;
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/** Comprimento em DER (forma curta ou longa). */
	private static function der_tamanho( int $l ): string {
		if ( $l < 0x80 ) {
			return chr( $l );
		}
		$b = ltrim( pack( 'N', $l ), "\0" );
		return chr( 0x80 | strlen( $b ) ) . $b;
	}

	/**
	 * Validação pelo endpoint tokeninfo do Google, quando o PHP não tem OpenSSL.
	 * O Google confirma a assinatura e devolve o conteúdo do token.
	 *
	 * @return array|\WP_Error
	 */
	private static function tokeninfo( string $jwt ) {
		$r = wp_remote_get( add_query_arg( 'id_token', rawurlencode( $jwt ), self::TOKENINFO ), array( 'timeout' => 8 ) );
		if ( is_wp_error( $r ) ) {
			return new \WP_Error( 'condu_google', 'Não foi possível contactar o Google para confirmar a conta. Tente de novo daqui a pouco ou entre com o email e a palavra-passe.' );
		}
		$d = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) || ! is_array( $d ) ) {
			return new \WP_Error( 'condu_google', 'Não foi possível confirmar a conta Google. Tente de novo.' );
		}
		return $d;
	}

	/* ------------------------------------------------------------------
	 * Contas
	 * ------------------------------------------------------------------ */

	/** Administradores do sítio: nunca entram pelo Google nem recebem o código por email. */
	public static function excluido( \WP_User $u ): bool {
		return $u->has_cap( 'edit_posts' ) || $u->has_cap( 'condu_admin' );
	}

	/** Conta de empresa (titular ou funcionário) ou de condómino. */
	public static function do_condu( \WP_User $u ): bool {
		return $u->has_cap( 'condu_gerir' ) || $u->has_cap( 'condu_condomino' );
	}

	/** Sub do Google ligado à conta, ou vazio. */
	public static function sub( int $user_id ): string {
		return (string) get_user_meta( $user_id, self::META_SUB, true );
	}

	/** Utilizador ligado a um sub do Google. */
	public static function por_sub( string $sub ): ?\WP_User {
		if ( '' === $sub ) {
			return null;
		}
		$ids = get_users(
			array(
				'meta_key'   => self::META_SUB, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => $sub, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		$u = $ids ? get_userdata( (int) $ids[0] ) : false;
		return $u ? $u : null;
	}

	/**
	 * Conta do CONDU de uma conta Google: primeiro pelo sub, depois pelo email
	 * confirmado. Recusa uma conta já ligada a outra conta Google.
	 *
	 * @return \WP_User|\WP_Error|null Null quando não há conta.
	 */
	public static function utilizador( array $c ) {
		$u = self::por_sub( (string) $c['sub'] );
		if ( $u ) {
			return $u;
		}
		$u = get_user_by( 'email', (string) $c['email'] );
		if ( ! $u ) {
			return null;
		}
		$atual = self::sub( (int) $u->ID );
		if ( '' !== $atual && $atual !== (string) $c['sub'] ) {
			return new \WP_Error( 'condu_google', 'Esta conta do CONDU está ligada a outra conta Google. Entre com essa conta Google ou com o email e a palavra-passe.' );
		}
		return $u;
	}

	/**
	 * Liga a conta Google à conta do CONDU.
	 *
	 * @return bool|\WP_Error Verdadeiro se a ligação é nova; falso se já existia.
	 */
	public static function ligar( int $user_id, array $c ) {
		$sub   = (string) $c['sub'];
		$outro = self::por_sub( $sub );
		if ( $outro && (int) $outro->ID !== $user_id ) {
			return new \WP_Error( 'condu_google', 'Esta conta Google já está ligada a outra conta do CONDU.' );
		}
		$atual = self::sub( $user_id );
		if ( $atual === $sub ) {
			return false;
		}
		if ( '' !== $atual ) {
			return new \WP_Error( 'condu_google', 'A conta já está ligada a outra conta Google. Desligue-a primeiro, no perfil.' );
		}
		update_user_meta( $user_id, self::META_SUB, $sub );
		update_user_meta( $user_id, self::META_EMAIL, (string) $c['email'] );
		return true;
	}

	public static function desligar( int $user_id ): void {
		delete_user_meta( $user_id, self::META_SUB );
		delete_user_meta( $user_id, self::META_EMAIL );
	}

	/** Diz se a pessoa já escolheu uma palavra-passe (as contas antigas contam como sim). */
	public static function password_definida( int $user_id ): bool {
		return '0' !== (string) get_user_meta( $user_id, self::META_PASSWORD, true );
	}

	public static function marcar_password( int $user_id, bool $definida ): void {
		update_user_meta( $user_id, self::META_PASSWORD, $definida ? '1' : '0' );
	}
}
