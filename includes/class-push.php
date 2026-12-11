<?php
/**
 * Notificações push da app (Web Push com VAPID), sem bibliotecas externas.
 *
 * - Chaves VAPID (P-256) geradas uma vez e guardadas na opção condu_push_vapid,
 *   sem autoload. A privada nunca sai do servidor.
 * - Cada browser que aceita as notificações fica numa linha da tabela push
 *   (endpoint, p256dh, auth), ligada ao utilizador da sessão.
 * - Os avisos entram na tabela push_fila e saem pela tarefa condu_push_enviar
 *   (WP-Cron), em lotes, por causa do limite de 30 s por pedido.
 * - O conteúdo segue cifrado (RFC 8291, aes128gcm): o serviço de push do
 *   browser (Google, Apple, Mozilla, Microsoft) não o lê.
 *
 * Privacidade: a notificação aparece no ecrã bloqueado, por isso o texto não
 * leva valores, nomes nem frações. O detalhe fica dentro da área.
 *
 * O domínio é partilhado com os sítios de outros grupos: a permissão de
 * notificações do browser é do domínio inteiro, mas só quem tem a chave VAPID
 * privada envia para as subscrições do CONDU.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Push {

	/** Tipos de aviso que o utilizador pode ligar ou desligar. */
	public const TIPOS = array(
		'quotas'      => 'Quotas e pagamentos',
		'ocorrencias' => 'Ocorrências',
		'assembleias' => 'Convocatórias de assembleia',
		'mural'       => 'Avisos do mural',
		'mensagens'   => 'Mensagens',
		'documentos'  => 'Pedidos de declaração de encargos',
	);

	/** Tipos que fazem sentido para cada perfil, pela ordem do cartão. */
	public const TIPOS_PERFIL = array(
		'empresa'   => array( 'ocorrencias', 'quotas', 'documentos', 'mensagens' ),
		'condomino' => array( 'quotas', 'ocorrencias', 'assembleias', 'mural', 'mensagens' ),
	);

	private const OPCAO = 'condu_push_vapid';
	private const META  = 'condu_push_tipos';
	private const HOOK  = 'condu_push_enviar';

	/** Avisos tratados por corrida da tarefa e tempo máximo, em segundos. */
	private const LOTE  = 50;
	private const TEMPO = 15;

	/** Browsers por conta: acima disto, sai o mais antigo. */
	private const MAX_POR_CONTA = 10;

	/** Tempo que o serviço de push guarda um aviso para um aparelho desligado. */
	private const TTL = DAY_IN_SECONDS;

	/**
	 * Serviços de push aceites. O endpoint vem do browser: sem esta lista, o
	 * servidor faria pedidos para qualquer endereço que lhe enviassem.
	 */
	private const ANFITRIOES = array( 'fcm.googleapis.com', '.push.apple.com', '.push.services.mozilla.com', '.notify.windows.com' );

	/** Cabeçalho DER de uma chave pública P-256 (SubjectPublicKeyInfo), antes do ponto. */
	private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'processar' ) );
		add_action( 'deleted_user', array( __CLASS__, 'apagar_utilizador' ) );
	}

	/** O servidor tem o que a cifra e a assinatura precisam. */
	public static function disponivel(): bool {
		return function_exists( 'openssl_pkey_new' ) && function_exists( 'openssl_pkey_derive' ) && function_exists( 'openssl_sign' )
			&& function_exists( 'hash_hkdf' ) && in_array( 'aes-128-gcm', openssl_get_cipher_methods(), true );
	}

	/** Notificações ligadas em CONDU › Definições, com a app ligada. */
	public static function ativa(): bool {
		$s = condu_settings();
		return ! empty( $s['notificacoes'] ) && App::ativa() && self::disponivel();
	}

	/* ------------------------------------------------------------------ */
	/* Chaves VAPID                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Par de chaves VAPID: array( 'privada' => PEM, 'publica' => base64url do
	 * ponto não comprimido ). Gera-o na primeira vez.
	 */
	private static function chaves(): ?array {
		$k = get_option( self::OPCAO );
		if ( is_array( $k ) && ! empty( $k['privada'] ) && ! empty( $k['publica'] ) ) {
			return $k;
		}
		$par = self::novo_par();
		if ( ! $par ) {
			return null;
		}
		$k = array(
			'privada' => $par['pem'],
			'publica' => self::b64( $par['publica'] ),
		);
		// add_option não substitui: com dois pedidos ao mesmo tempo, fica o primeiro.
		if ( ! add_option( self::OPCAO, $k, '', false ) ) {
			$guardado = get_option( self::OPCAO );
			return is_array( $guardado ) ? $guardado : null;
		}
		return $k;
	}

	/** Chave pública VAPID, para o pushManager.subscribe() do browser. */
	public static function chave_publica(): string {
		$k = self::chaves();
		return $k ? (string) $k['publica'] : '';
	}

	/**
	 * Novo par P-256.
	 *
	 * @return array{pem:string,publica:string,chave:\OpenSSLAsymmetricKey}|null
	 */
	private static function novo_par(): ?array {
		$chave = openssl_pkey_new(
			array(
				'curve_name'       => 'prime256v1',
				'private_key_type' => OPENSSL_KEYTYPE_EC,
			)
		);
		if ( ! $chave || ! openssl_pkey_export( $chave, $pem ) ) {
			return null;
		}
		$d = openssl_pkey_get_details( $chave );
		if ( empty( $d['ec']['x'] ) || empty( $d['ec']['y'] ) ) {
			return null;
		}
		return array(
			'pem'     => (string) $pem,
			'publica' => "\x04" . str_pad( $d['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $d['ec']['y'], 32, "\0", STR_PAD_LEFT ),
			'chave'   => $chave,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Subscrições                                                         */
	/* ------------------------------------------------------------------ */

	/** O endpoint é de um serviço de push conhecido, em HTTPS. */
	public static function endpoint_valido( string $endpoint ): bool {
		$p = wp_parse_url( $endpoint );
		if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || empty( $p['host'] ) || strlen( $endpoint ) > 1000 ) {
			return false;
		}
		$host = strtolower( (string) $p['host'] );
		foreach ( self::ANFITRIOES as $a ) {
			if ( '.' === $a[0] ? str_ends_with( $host, $a ) : $host === $a ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Guarda a subscrição deste browser para o utilizador. Um endpoint que já
	 * exista passa para este utilizador: num aparelho só há uma subscrição.
	 */
	public static function guardar( int $user_id, string $endpoint, string $p256dh, string $auth ): bool {
		$ponto   = self::de_b64( $p256dh );
		$segredo = self::de_b64( $auth );
		if ( ! $user_id || ! self::endpoint_valido( $endpoint ) || 65 !== strlen( $ponto ) || "\x04" !== $ponto[0] || 16 !== strlen( $segredo ) ) {
			return false;
		}
		$hash  = hash( 'sha256', $endpoint );
		$dados = array(
			'user_id'       => $user_id,
			'p256dh'        => self::b64( $ponto ),
			'auth'          => self::b64( $segredo ),
			'atualizado_em' => condu_now(),
		);
		$atual = Db::first( 'push', array( 'endpoint_hash' => $hash ) );
		if ( $atual ) {
			Db::update( 'push', (int) $atual->id, $dados );
		} else {
			$dados['endpoint']      = $endpoint;
			$dados['endpoint_hash'] = $hash;
			$dados['criado_em']     = condu_now();
			if ( ! Db::insert( 'push', $dados ) ) {
				return false;
			}
		}
		// Sem limite, uma conta podia encher a tabela com subscrições falsas.
		$todas = Db::where( 'push', array( 'user_id' => $user_id ), 'atualizado_em DESC, id DESC' );
		foreach ( array_slice( $todas, self::MAX_POR_CONTA ) as $velha ) {
			Db::delete( 'push', (int) $velha->id );
		}
		return true;
	}

	/**
	 * Estado da subscrição deste browser: meu (é do utilizador), outro (era de
	 * outra conta e foi apagada: o aparelho mudou de mãos) ou novo (o servidor
	 * não a conhece).
	 */
	public static function verificar( int $user_id, string $endpoint ): string {
		$atual = '' !== $endpoint ? Db::first( 'push', array( 'endpoint_hash' => hash( 'sha256', $endpoint ) ) ) : null;
		if ( ! $atual ) {
			return 'novo';
		}
		if ( (int) $atual->user_id === $user_id ) {
			return 'meu';
		}
		Db::delete( 'push', (int) $atual->id );
		return 'outro';
	}

	/** Apaga a subscrição deste browser (quem a envia tem o endpoint, que é secreto). */
	public static function apagar( string $endpoint ): void {
		global $wpdb;
		if ( '' === $endpoint ) {
			return;
		}
		$wpdb->delete( condu_table( 'push' ), array( 'endpoint_hash' => hash( 'sha256', $endpoint ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Conta apagada: as subscrições e os avisos por enviar também. */
	public static function apagar_utilizador( int $user_id ): void {
		global $wpdb;
		$wpdb->delete( condu_table( 'push' ), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( condu_table( 'push_fila' ), array( 'user_id' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Número de browsers com notificações nesta conta. */
	public static function contar( int $user_id ): int {
		return Db::count( 'push', array( 'user_id' => $user_id ) );
	}

	/**
	 * Tipos de aviso ligados. Sem escolha guardada, estão todos.
	 *
	 * @return string[]
	 */
	public static function preferencias( int $user_id ): array {
		$v = get_user_meta( $user_id, self::META, true );
		return is_array( $v ) ? array_values( array_intersect( array_keys( self::TIPOS ), $v ) ) : array_keys( self::TIPOS );
	}

	/**
	 * Guarda os tipos escolhidos. Os tipos que o cartão não mostra a este
	 * perfil ficam como estavam.
	 *
	 * @param string[] $tipos     Tipos marcados.
	 * @param string[] $mostrados Tipos que o cartão mostrou.
	 */
	public static function guardar_preferencias( int $user_id, array $tipos, array $mostrados ): void {
		$mostrados = array_intersect( array_keys( self::TIPOS ), $mostrados );
		$atuais    = array_diff( self::preferencias( $user_id ), $mostrados );
		$novos     = array_intersect( $mostrados, $tipos );
		update_user_meta( $user_id, self::META, array_values( array_unique( array_merge( $atuais, $novos ) ) ) );
	}

	/* ------------------------------------------------------------------ */
	/* Avisos                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Põe um aviso na fila para estes utilizadores. Fica de fora quem causou o
	 * aviso (o utilizador da sessão), quem não tem browsers com notificações e
	 * quem desligou este tipo.
	 *
	 * @param int[]  $user_ids Destinatários.
	 * @param string $tipo     Chave de TIPOS.
	 * @param string $titulo   Título curto, sem dados pessoais.
	 * @param string $texto    Uma frase, sem valores nem nomes.
	 * @param string $url      Página da área a abrir no clique.
	 */
	public static function enviar( array $user_ids, string $tipo, string $titulo, string $texto, string $url ): int {
		global $wpdb;
		if ( ! self::ativa() || ! isset( self::TIPOS[ $tipo ] ) ) {
			return 0;
		}
		$eu       = get_current_user_id();
		$user_ids = array_values( array_diff( array_unique( array_filter( array_map( 'intval', $user_ids ) ) ), array( $eu ) ) );
		if ( ! $user_ids ) {
			return 0;
		}
		$tp      = condu_table( 'push' );
		$marcas  = implode( ',', array_fill( 0, count( $user_ids ), '%d' ) );
		$com_sub = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$tp} WHERE user_id IN ({$marcas})", $user_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		if ( ! $com_sub ) {
			return 0;
		}
		update_meta_cache( 'user', $com_sub );
		$dados = wp_json_encode(
			array(
				'titulo' => $titulo,
				'texto'  => $texto,
				'url'    => $url,
				'tag'    => $tipo,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		$linhas = array();
		$agora  = condu_now();
		foreach ( $com_sub as $uid ) {
			if ( in_array( $tipo, self::preferencias( $uid ), true ) ) {
				$linhas[] = $wpdb->prepare( '(%d, %s, %s)', $uid, $dados, $agora );
			}
		}
		if ( ! $linhas ) {
			return 0;
		}
		$tf = condu_table( 'push_fila' );
		foreach ( array_chunk( $linhas, 200 ) as $bloco ) {
			$wpdb->query( "INSERT INTO {$tf} (user_id, dados, criado_em) VALUES " . implode( ',', $bloco ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		self::agendar();
		return count( $linhas );
	}

	/** Agenda a tarefa de envio, se ainda não estiver agendada. */
	private static function agendar( int $daqui = 0 ): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + $daqui, self::HOOK );
		}
	}

	/**
	 * Utilizadores da empresa que gere o condomínio e veem esta área: o titular
	 * e os funcionários ativos com a área e o condomínio no seu âmbito.
	 *
	 * @return int[]
	 */
	public static function equipa( int $condominio_id, string $area ): array {
		$c = Db::get( 'condominios', $condominio_id );
		$e = $c ? Db::get( 'empresas', (int) $c->empresa_id ) : null;
		if ( ! $e ) {
			return array();
		}
		$ids = array( (int) $e->owner_user_id );
		foreach ( Db::where( 'empresa_membros', array( 'empresa_id' => (int) $e->id ) ) as $m ) {
			if ( 'funcionario' !== $m->papel || 'ativo' !== ( $m->estado ?? 'ativo' ) ) {
				continue;
			}
			$ambito = Equipa::ambito( $m );
			$nivel  = Equipa::permissoes( $m )[ $area ] ?? 'nenhum';
			if ( 'nenhum' !== $nivel && ( ! $ambito || in_array( $condominio_id, $ambito, true ) ) ) {
				$ids[] = (int) $m->user_id;
			}
		}
		return $ids;
	}

	/**
	 * Tarefa condu_push_enviar: envia um lote da fila e volta a agendar-se se
	 * ficar trabalho. Cada aviso tenta-se uma vez.
	 */
	public static function processar(): void {
		global $wpdb;
		if ( get_transient( 'condu_push_a_enviar' ) ) {
			self::agendar( 60 );
			return;
		}
		set_transient( 'condu_push_a_enviar', 1, 2 * MINUTE_IN_SECONDS );
		$tf = condu_table( 'push_fila' );
		$tp = condu_table( 'push' );
		// Avisos com mais de um dia já não interessam.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$tf} WHERE criado_em < DATE_SUB( %s, INTERVAL 1 DAY )", condu_now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		$inicio = microtime( true );
		$fila   = ( self::ativa() && self::chaves() ) ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tf} ORDER BY id ASC LIMIT %d", self::LOTE ) ) : array(); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! self::ativa() ) {
			// Notificações desligadas: a fila esvazia-se sem enviar.
			$wpdb->query( "DELETE FROM {$tf}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		$subs = array();
		if ( $fila ) {
			$uids   = array_values( array_unique( array_map( static fn( $r ) => (int) $r->user_id, $fila ) ) );
			$marcas = implode( ',', array_fill( 0, count( $uids ), '%d' ) );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tp} WHERE user_id IN ({$marcas})", $uids ) ) as $s ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
				$subs[ (int) $s->user_id ][] = $s;
			}
		}
		foreach ( $fila as $aviso ) {
			if ( microtime( true ) - $inicio > self::TEMPO ) {
				break;
			}
			foreach ( $subs[ (int) $aviso->user_id ] ?? array() as $s ) {
				self::entregar( $s, (string) $aviso->dados );
			}
			$wpdb->delete( $tf, array( 'id' => (int) $aviso->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		delete_transient( 'condu_push_a_enviar' );
		if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tf}" ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			self::agendar( 5 );
		}
	}

	/**
	 * Envia um aviso a um browser. Com 404 ou 410 o browser já não aceita
	 * notificações e a subscrição apaga-se; com 403 a subscrição foi feita com
	 * outra chave VAPID.
	 *
	 * @return int Código HTTP da resposta, ou 0 se o pedido falhou.
	 */
	public static function entregar( object $sub, string $dados ): int {
		$k      = self::chaves();
		$corpo  = $k ? self::cifrar( $dados, self::de_b64( (string) $sub->p256dh ), self::de_b64( (string) $sub->auth ) ) : null;
		$origem = self::origem( (string) $sub->endpoint );
		$jwt    = ( $k && $origem ) ? self::jwt( $origem, (string) $k['privada'] ) : '';
		if ( null === $corpo || '' === $jwt || ! self::endpoint_valido( (string) $sub->endpoint ) ) {
			return 0;
		}
		$r = wp_safe_remote_post(
			(string) $sub->endpoint,
			array(
				'timeout' => 10,
				'headers' => array(
					'Authorization'    => 'vapid t=' . $jwt . ', k=' . $k['publica'],
					'Content-Type'     => 'application/octet-stream',
					'Content-Encoding' => 'aes128gcm',
					'TTL'              => (string) self::TTL,
					'Urgency'          => 'normal',
				),
				'body'    => $corpo,
			)
		);
		if ( is_wp_error( $r ) ) {
			return 0;
		}
		$codigo = (int) wp_remote_retrieve_response_code( $r );
		if ( in_array( $codigo, array( 403, 404, 410 ), true ) && ! empty( $sub->id ) ) {
			Db::delete( 'push', (int) $sub->id );
		}
		return $codigo;
	}

	/* ------------------------------------------------------------------ */
	/* Cifra (RFC 8291) e assinatura (RFC 8292)                            */
	/* ------------------------------------------------------------------ */

	/** Esquema e anfitrião do endpoint, que é a audiência do JWT. */
	private static function origem( string $endpoint ): string {
		$p = wp_parse_url( $endpoint );
		return ( is_array( $p ) && ! empty( $p['host'] ) ) ? 'https://' . strtolower( (string) $p['host'] ) : '';
	}

	/** JWT ES256 do VAPID, válido 12 horas e reutilizado na mesma corrida. */
	private static function jwt( string $origem, string $pem ): string {
		static $feitos = array();
		if ( isset( $feitos[ $origem ] ) ) {
			return $feitos[ $origem ];
		}
		$cab   = self::b64( (string) wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
		$corpo = self::b64(
			(string) wp_json_encode(
				array(
					'aud' => $origem,
					'exp' => time() + 12 * HOUR_IN_SECONDS,
					'sub' => home_url( '/' ),
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$der = '';
		if ( ! openssl_sign( $cab . '.' . $corpo, $der, $pem, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		$raw = self::der_para_raw( $der );
		if ( 64 !== strlen( $raw ) ) {
			return '';
		}
		$feitos[ $origem ] = $cab . '.' . $corpo . '.' . self::b64( $raw );
		return $feitos[ $origem ];
	}

	/**
	 * Assinatura ECDSA em DER (SEQUENCE de dois INTEGER) para R||S com 32 bytes
	 * cada, como o JWT pede.
	 */
	private static function der_para_raw( string $der ): string {
		if ( strlen( $der ) < 8 || "\x30" !== $der[0] ) {
			return '';
		}
		$pos = 2;
		if ( ord( $der[1] ) & 0x80 ) {
			$pos += ord( $der[1] ) & 0x7f;
		}
		$out = '';
		for ( $i = 0; $i < 2; $i++ ) {
			if ( ! isset( $der[ $pos + 1 ] ) || "\x02" !== $der[ $pos ] ) {
				return '';
			}
			$len = ord( $der[ $pos + 1 ] );
			$num = ltrim( substr( $der, $pos + 2, $len ), "\0" );
			if ( strlen( $num ) > 32 ) {
				return '';
			}
			$out .= str_pad( $num, 32, "\0", STR_PAD_LEFT );
			$pos += 2 + $len;
		}
		return $out;
	}

	/**
	 * Cifra o aviso para um browser (aes128gcm, um só registo).
	 *
	 * @param string      $texto      Conteúdo (JSON).
	 * @param string      $ua_publica Chave p256dh do browser (65 bytes).
	 * @param string      $segredo    Segredo auth do browser (16 bytes).
	 * @param string|null $as_pem     Chave efémera do servidor (só nos testes).
	 * @param string|null $sal        Sal de 16 bytes (só nos testes).
	 */
	public static function cifrar( string $texto, string $ua_publica, string $segredo, ?string $as_pem = null, ?string $sal = null ): ?string {
		if ( 65 !== strlen( $ua_publica ) || 16 !== strlen( $segredo ) || strlen( $texto ) > 3800 ) {
			return null;
		}
		if ( null === $as_pem ) {
			$par = self::novo_par();
			if ( ! $par ) {
				return null;
			}
			$as_chave   = $par['chave'];
			$as_publica = $par['publica'];
		} else {
			$as_chave = openssl_pkey_get_private( $as_pem );
			$d        = $as_chave ? openssl_pkey_get_details( $as_chave ) : array();
			if ( empty( $d['ec']['x'] ) ) {
				return null;
			}
			$as_publica = "\x04" . str_pad( $d['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $d['ec']['y'], 32, "\0", STR_PAD_LEFT );
		}
		$ua_chave = openssl_pkey_get_public( self::pem_publica( $ua_publica ) );
		if ( ! $ua_chave ) {
			return null;
		}
		$ecdh = openssl_pkey_derive( $ua_chave, $as_chave, 32 );
		if ( false === $ecdh || 32 !== strlen( $ecdh ) ) {
			return null;
		}
		$sal   = $sal ?? random_bytes( 16 );
		$ikm   = hash_hkdf( 'sha256', $ecdh, 32, "WebPush: info\0" . $ua_publica . $as_publica, $segredo );
		$cek   = hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sal );
		$nonce = hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $sal );
		$tag   = '';
		// \x02 marca o último (e único) registo.
		$cifra = openssl_encrypt( $texto . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag );
		if ( false === $cifra ) {
			return null;
		}
		return $sal . pack( 'N', 4096 ) . chr( 65 ) . $as_publica . $cifra . $tag;
	}

	/** PEM de uma chave pública P-256 a partir do ponto não comprimido. */
	private static function pem_publica( string $ponto ): string {
		$der = hex2bin( self::SPKI_P256 ) . $ponto;
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/** Base64url sem preenchimento. */
	public static function b64( string $bin ): string {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/** Descodifica base64url (ou base64 normal); vazio se for inválido. */
	public static function de_b64( string $txt ): string {
		$txt = strtr( trim( $txt ), '-_', '+/' );
		$r   = base64_decode( $txt . str_repeat( '=', ( 4 - strlen( $txt ) % 4 ) % 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		return false === $r ? '' : $r;
	}
}
