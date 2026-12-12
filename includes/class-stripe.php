<?php
/**
 * Pagamentos com Stripe Checkout e Stripe Connect, sem WooCommerce.
 *
 * Cobranças diretas na conta ligada do condomínio (RN12): o dinheiro nunca passa
 * pela plataforma e a tarifa do Stripe é descontada ao condomínio, nunca somada
 * ao valor pago pelo condómino (RN13).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Stripe {

	private const API = 'https://api.stripe.com/v1/';

	/** API v2, usada só para criar e fechar contas ligadas (Accounts v2). */
	private const API_V2 = 'https://api.stripe.com/v2/';

	/** Versões da API: a v1 mantém a versão com que o CONDU foi feito; a v2 exige a sua. */
	private const VERSAO_V1 = '2024-06-20';
	private const VERSAO_V2 = '2026-11-18.endive';

	public const MEIOS = array(
		'card'       => 'Cartão',
		'multibanco' => 'Referência Multibanco',
		'sepa_debit' => 'Débito direto SEPA',
	);

	/** Tarifas do Stripe em Portugal usadas nas estimativas: percentagem e fixo em euros. */
	public const TARIFAS = array(
		'card'       => array( 1.5, 0.25 ),
		'multibanco' => array( 2.95, 0.25 ),
		'sepa_debit' => array( 0.0, 0.35 ),
	);

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function teste(): bool {
		return 'real' !== condu_settings()['stripe_modo'];
	}

	public static function secret(): string {
		$s = condu_settings();
		return (string) ( self::teste() ? $s['stripe_sk_teste'] : $s['stripe_sk_real'] );
	}

	public static function webhook_secret(): string {
		$s = condu_settings();
		return (string) ( self::teste() ? $s['stripe_whsec_teste'] : $s['stripe_whsec_real'] );
	}

	public static function configurado(): bool {
		return '' !== self::secret();
	}

	/**
	 * A chave secreta em uso é de teste. Segunda proteção, além do modo, para as
	 * operações que só podem existir em teste (contas fictícias, termos simulados).
	 */
	public static function chave_teste(): bool {
		return 0 === strpos( self::secret(), 'sk_test_' );
	}

	public static function tarifa( string $meio, float $valor ): float {
		if ( ! isset( self::TARIFAS[ $meio ] ) ) {
			return 0;
		}
		list( $pct, $fixo ) = self::TARIFAS[ $meio ];
		return round( $valor * $pct / 100 + $fixo, 2 );
	}

	/**
	 * Pedido à API do Stripe.
	 *
	 * @param int $timeout Segundos de espera; mais curto nas leituras feitas ao mostrar uma página.
	 * @return array|\WP_Error
	 */
	public static function request( string $method, string $path, array $body = array(), string $account = '', int $timeout = 30 ) {
		$key = self::secret();
		if ( '' === $key ) {
			return new \WP_Error( 'condu_stripe', 'A chave secreta do Stripe não está configurada.' );
		}
		$headers = array(
			'Authorization'  => 'Bearer ' . $key,
			'Stripe-Version' => self::VERSAO_V1,
		);
		if ( $account ) {
			$headers['Stripe-Account'] = $account;
		}
		$args = array(
			'method'  => $method,
			'headers' => $headers,
			'timeout' => max( 1, $timeout ),
		);
		$url  = self::API . ltrim( $path, '/' );
		if ( 'GET' === $method ) {
			$url = $body ? $url . '?' . http_build_query( $body ) : $url;
		} else {
			$args['body'] = http_build_query( $body );
			$headers['Idempotency-Key'] = wp_generate_uuid4();
			$args['headers']            = $headers;
		}
		return self::resposta( wp_remote_request( $url, $args ) );
	}

	/**
	 * Pedido à API v2 do Stripe: corpo em JSON e versão própria. Serve só para as
	 * contas ligadas, que o Stripe deixou de aceitar criar pela v1. O resto do
	 * CONDU continua na v1, que aceita os identificadores das contas v2.
	 *
	 * @return array|\WP_Error
	 */
	public static function request_v2( string $method, string $path, array $body = array(), int $timeout = 30 ) {
		$key = self::secret();
		if ( '' === $key ) {
			return new \WP_Error( 'condu_stripe', 'A chave secreta do Stripe não está configurada.' );
		}
		$args = array(
			'method'  => $method,
			'headers' => array(
				'Authorization'  => 'Bearer ' . $key,
				'Stripe-Version' => self::VERSAO_V2,
			),
			'timeout' => max( 1, $timeout ),
		);
		if ( 'GET' !== $method ) {
			$args['headers']['Content-Type']    = 'application/json';
			$args['headers']['Idempotency-Key'] = wp_generate_uuid4();
			$args['body']                       = $body ? wp_json_encode( $body ) : '{}';
		}
		return self::resposta( wp_remote_request( self::API_V2 . ltrim( $path, '/' ), $args ) );
	}

	/**
	 * Lê a resposta do Stripe. Os erros da v1 e da v2 têm a mesma forma
	 * (error.message e error.code); o código fica nos dados do erro.
	 *
	 * @param array|\WP_Error $res Resposta de wp_remote_request().
	 * @return array|\WP_Error
	 */
	private static function resposta( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$code = wp_remote_retrieve_response_code( $res );
		if ( $code >= 400 || ! is_array( $data ) ) {
			$erro = is_array( $data ) && is_array( $data['error'] ?? null ) ? $data['error'] : array();
			$msg  = (string) ( $erro['message'] ?? $erro['user_message'] ?? '' );
			return new \WP_Error(
				'condu_stripe',
				'' !== $msg ? $msg : 'Erro na comunicação com o Stripe.',
				array(
					'status' => $code,
					'codigo' => (string) ( $erro['code'] ?? '' ),
				)
			);
		}
		return $data;
	}

	/** Estado HTTP de um erro devolvido por request() ou request_v2(). */
	private static function estado_erro( \WP_Error $e ): int {
		$dados = $e->get_error_data();
		return is_array( $dados ) ? (int) ( $dados['status'] ?? 0 ) : 0;
	}

	/**
	 * Conta Stripe onde a cobrança é feita. Em modo de teste, sem conta ligada,
	 * usa a conta da plataforma para permitir experimentar o fluxo.
	 */
	public static function conta( object $cond ): string {
		return (string) $cond->stripe_account_id;
	}

	/**
	 * Pagamentos online só depois de aprovados em assembleia (RN14).
	 */
	public static function disponivel( object $cond ): bool {
		if ( ! self::configurado() || ! $cond->pagamentos_online || '' === $cond->pagamentos_online_ata ) {
			return false;
		}
		return self::teste() || '' !== $cond->stripe_account_id;
	}

	/**
	 * Cria a sessão de Checkout para uma quota.
	 *
	 * @return string|\WP_Error URL do Checkout.
	 */
	public static function checkout( int $quota_id ) {
		$q = Db::get( 'quotas', $quota_id );
		if ( ! $q ) {
			return new \WP_Error( 'condu', 'Quota inexistente.' );
		}
		$cond = Db::get( 'condominios', (int) $q->condominio_id );
		$f    = Db::get( 'fracoes', (int) $q->fracao_id );
		if ( ! $cond || ! $f || ! self::disponivel( $cond ) ) {
			return new \WP_Error( 'condu', 'Os pagamentos online não estão ativos neste condomínio.' );
		}
		$em_curso = self::pagamento_em_curso( $quota_id );
		if ( is_wp_error( $em_curso ) ) {
			return $em_curso;
		}
		// A verificação anterior pode ter confirmado um pagamento: volta a ler a quota.
		$q     = Db::get( 'quotas', $quota_id ) ?: $q;
		$valor = Quotas::em_divida( $q );
		if ( $valor <= 0 ) {
			return new \WP_Error( 'condu', 'Esta quota já está paga.' );
		}

		$user  = wp_get_current_user();
		$pid   = Db::insert(
			'pagamentos',
			array(
				'quota_id'      => $quota_id,
				'condominio_id' => (int) $cond->id,
				'valor'         => $valor,
				'meio'          => 'stripe',
				'origem'        => 'stripe',
				'estado'        => 'pendente',
				'registado_por' => (int) $user->ID,
				'criado_em'     => condu_now(),
			)
		);
		$back  = condu_url( array( 'vista' => 'quotas' ) );
		$meios = array_values( array_intersect( array_keys( self::MEIOS ), (array) condu_settings()['meios_pagamento'] ) );
		$body  = array(
			'mode'                 => 'payment',
			'payment_method_types' => $meios ?: array( 'card' ),
			'line_items'           => array(
				array(
					'quantity'   => 1,
					'price_data' => array(
						'currency'     => 'eur',
						'unit_amount'  => (int) round( $valor * 100 ),
						'product_data' => array(
							'name'        => sprintf( 'Quota %s · Fração %s', self::periodo_legivel( $q->periodo ), $f->designacao ),
							'description' => $cond->nome,
						),
					),
				),
			),
			'client_reference_id'  => (string) $pid,
			'metadata'             => array(
				'condu_pagamento' => $pid,
				'condu_quota'     => $quota_id,
			),
			'payment_intent_data'  => array(
				'description' => sprintf( 'CONDU · %s · %s · %s', $cond->nome, $f->designacao, $q->periodo ),
				'metadata'    => array( 'condu_pagamento' => $pid ),
			),
			'success_url'          => add_query_arg( array( 'condu_stripe' => 'regresso', 'condu_pg' => $pid ), $back ) . '&session_id={CHECKOUT_SESSION_ID}',
			'cancel_url'           => add_query_arg( array( 'condu_stripe' => 'cancelado', 'condu_pg' => $pid ), $back ),
			'locale'               => 'pt',
		);
		// Em modo de teste não se pré-preenche o email: o cenário do Multibanco
		// escolhe-se pelo email escrito no Checkout (por exemplo,
		// teste.succeed_immediately@example.com paga em segundos).
		if ( ! self::teste() && $user->user_email ) {
			$body['customer_email'] = $user->user_email;
		}
		$res = self::request( 'POST', 'checkout/sessions', $body, self::conta( $cond ) );
		if ( is_wp_error( $res ) ) {
			Db::update( 'pagamentos', $pid, array( 'estado' => 'falhado' ) );
			return $res;
		}
		Db::update( 'pagamentos', $pid, array( 'stripe_session_id' => $res['id'] ) );
		return (string) $res['url'];
	}

	/**
	 * Proteção contra pagamentos em duplicado da mesma quota. Antes de decidir,
	 * pergunta ao Stripe o estado real de cada pagamento em curso (RN15):
	 * - em processamento (referência Multibanco por pagar, débito direto a
	 *   confirmar), bloqueia;
	 * - pendente com sessão criada há menos de 24 h (o prazo máximo de uma sessão
	 *   de Checkout), faz expirar essa sessão antes de abrir outra, para nunca
	 *   haver duas sessões pagáveis; se já não for possível expirá-la, bloqueia;
	 * - pendente mais antigo, ignora, para não bloquear a quota para sempre.
	 *
	 * @return true|\WP_Error
	 */
	private static function pagamento_em_curso( int $quota_id ) {
		$limite = strtotime( condu_now() ) - DAY_IN_SECONDS;
		$rows   = Db::where(
			'pagamentos',
			array(
				'quota_id' => $quota_id,
				'origem'   => 'stripe',
				'estado'   => array( 'pendente', 'processamento' ),
			),
			'id DESC',
			5
		);
		foreach ( $rows as $ant ) {
			$estado = $ant->stripe_session_id ? self::verificar_pagamento( (int) $ant->id ) : $ant->estado;
			if ( 'erro' === $estado ) {
				$estado = $ant->estado;
			}
			if ( 'processamento' === $estado ) {
				return new \WP_Error( 'condu', 'Já existe um pagamento desta quota a aguardar confirmação. A referência Multibanco é válida durante 7 dias e o débito direto confirma em cerca de 5 dias úteis.' );
			}
			if ( 'pendente' !== $estado || ! $ant->stripe_session_id || strtotime( $ant->criado_em ) < $limite ) {
				continue;
			}
			if ( is_wp_error( self::expirar_sessao( $ant ) ) ) {
				return new \WP_Error( 'condu', 'Há um pagamento desta quota em curso no Stripe. Conclua-o na janela de pagamento que abriu ou tente de novo daqui a alguns minutos.' );
			}
		}
		return true;
	}

	/**
	 * Faz expirar a sessão de Checkout de um pagamento, para não ficar pagável, e
	 * marca o pagamento como falhado. Em modo de teste a sessão pode ter sido criada
	 * na conta da plataforma, antes de o condomínio ter conta ligada; nesse caso
	 * tenta também aí.
	 *
	 * @return array|\WP_Error Sessão expirada.
	 */
	public static function expirar_sessao( object $p ) {
		if ( empty( $p->stripe_session_id ) ) {
			return new \WP_Error( 'condu', 'O pagamento não tem sessão de Checkout.' );
		}
		$cond  = Db::get( 'condominios', (int) $p->condominio_id );
		$conta = $cond ? self::conta( $cond ) : '';
		$path  = 'checkout/sessions/' . rawurlencode( $p->stripe_session_id ) . '/expire';
		$exp   = self::request( 'POST', $path, array(), $conta );
		if ( is_wp_error( $exp ) && $conta && self::teste() ) {
			$plataforma = self::request( 'POST', $path, array(), '' );
			if ( ! is_wp_error( $plataforma ) ) {
				$exp   = $plataforma;
				$conta = '';
			}
		}
		if ( ! is_wp_error( $exp ) ) {
			self::aplicar_sessao( $exp, 'checkout.session.expired', $conta );
		}
		return $exp;
	}

	public static function periodo_legivel( string $periodo ): string {
		$meses = array( '', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro' );
		$m     = (int) substr( $periodo, 5, 2 );
		return ( $meses[ $m ] ?? '' ) . ' de ' . substr( $periodo, 0, 4 );
	}

	/**
	 * Meio de pagamento real (card, multibanco, sepa_debit) a partir do
	 * PaymentIntent expandido ou, quando só há um meio, da própria sessão.
	 * Devolve texto vazio quando não é possível sabê-lo.
	 *
	 * @param array      $session Sessão de Checkout.
	 * @param array|null $pi      PaymentIntent expandido, se existir.
	 */
	private static function meio( array $session, ?array $pi ): string {
		if ( $pi ) {
			if ( is_array( $pi['payment_method'] ?? null ) && ! empty( $pi['payment_method']['type'] ) ) {
				return (string) $pi['payment_method']['type'];
			}
			if ( ! empty( $pi['payment_method_types'] ) && 1 === count( (array) $pi['payment_method_types'] ) ) {
				return (string) $pi['payment_method_types'][0];
			}
		}
		if ( ! empty( $session['payment_method_types'] ) && 1 === count( (array) $session['payment_method_types'] ) ) {
			return (string) $session['payment_method_types'][0];
		}
		return '';
	}

	/**
	 * Trata uma sessão de Checkout devolvida pelo Stripe (webhook, regresso,
	 * botão «Verificar estado» ou tarefa diária).
	 *
	 * @param array  $session Sessão de Checkout.
	 * @param string $evento  Tipo de evento do webhook, quando existe.
	 * @param string $conta   Conta ligada onde a sessão foi criada, para pedir o
	 *                        PaymentIntent quando vem por expandir.
	 */
	public static function aplicar_sessao( array $session, string $evento = 'checkout.session.completed', string $conta = '' ): string {
		$pid = (int) ( $session['metadata']['condu_pagamento'] ?? $session['client_reference_id'] ?? 0 );
		$p   = $pid ? Db::get( 'pagamentos', $pid ) : null;
		if ( ! $p || ( $p->stripe_session_id && $p->stripe_session_id !== ( $session['id'] ?? '' ) ) ) {
			return 'desconhecido';
		}
		if ( 'confirmado' === $p->estado ) {
			return 'confirmado';
		}

		$pi = $session['payment_intent'] ?? null;
		if ( is_string( $pi ) && '' !== $pi && '' === self::meio( $session, null ) ) {
			// No webhook o PaymentIntent vem por expandir: pede-o à conta onde foi
			// feita a cobrança, para saber o meio e o estado reais.
			$obj = self::request( 'GET', 'payment_intents/' . rawurlencode( $pi ), array( 'expand' => array( 'payment_method' ) ), $conta );
			if ( ! is_wp_error( $obj ) ) {
				$pi = $obj;
			}
		}
		$pi_obj    = is_array( $pi ) ? $pi : null;
		$pi_id     = $pi_obj ? (string) ( $pi_obj['id'] ?? '' ) : (string) $pi;
		$pi_estado = $pi_obj ? (string) ( $pi_obj['status'] ?? '' ) : '';

		$upd = array();
		if ( '' !== $pi_id ) {
			$upd['stripe_payment_intent'] = $pi_id;
		}
		$map  = array(
			'card'       => 'cartao',
			'multibanco' => 'multibanco',
			'sepa_debit' => 'sepa',
		);
		$meio = self::meio( $session, $pi_obj );
		if ( isset( $map[ $meio ] ) ) {
			$upd['meio'] = $map[ $meio ];
		}

		$sessao = (string) ( $session['status'] ?? '' );
		$pago   = 'paid' === ( $session['payment_status'] ?? '' );
		// Falha: evento explícito, sessão expirada, PaymentIntent cancelado, ou sessão
		// concluída cujo pagamento voltou a pedir meio (Multibanco expirado, SEPA falhado).
		$falhou = in_array( $evento, array( 'checkout.session.async_payment_failed', 'checkout.session.expired' ), true )
			|| 'expired' === $sessao
			|| 'canceled' === $pi_estado
			|| ( 'complete' === $sessao && 'requires_payment_method' === $pi_estado );

		if ( $pago ) {
			Db::update( 'pagamentos', $pid, $upd );
			Quotas::confirmar_pagamento( $pid ); // RN15: só com confirmação do Stripe.
			return 'confirmado';
		}
		if ( $falhou ) {
			// Estava em processamento (Multibanco expirado, débito SEPA recusado):
			// o condómino já não está no Checkout e é avisado. O UPDATE condicional
			// evita dois avisos quando o webhook e a tarefa diária chegam juntos.
			global $wpdb;
			$tp     = condu_table( 'pagamentos' );
			$avisar = 'processamento' === $p->estado && $wpdb->query( $wpdb->prepare( "UPDATE {$tp} SET estado = 'falhado' WHERE id = %d AND estado = 'processamento'", $pid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$upd['estado'] = 'falhado';
			Db::update( 'pagamentos', $pid, $upd );
			if ( $avisar ) {
				Emails::pagamento_nao_concluido( (int) $p->quota_id );
			}
			return 'falhado';
		}
		if ( 'complete' === $sessao ) {
			$upd['estado'] = 'processamento';
			Db::update( 'pagamentos', $pid, $upd );
			return 'processamento';
		}
		if ( $upd ) {
			Db::update( 'pagamentos', $pid, $upd );
		}
		return 'pendente';
	}

	/**
	 * Sessão de Checkout com o PaymentIntent e o meio de pagamento expandidos.
	 *
	 * @return array|\WP_Error
	 */
	private static function sessao( string $session_id, string $conta ) {
		return self::request( 'GET', 'checkout/sessions/' . rawurlencode( $session_id ), array( 'expand' => array( 'payment_intent.payment_method' ) ), $conta );
	}

	/**
	 * Pergunta ao Stripe o estado da sessão de Checkout de um pagamento e aplica-o.
	 * Serve o regresso do Checkout, o botão «Verificar estado» e a tarefa diária,
	 * para que os pagamentos se confirmem mesmo quando o webhook não chega ao
	 * servidor. O estado vem sempre do Stripe (RN15).
	 *
	 * @return string confirmado, processamento, pendente, falhado, desconhecido ou erro.
	 */
	public static function verificar_pagamento( int $pid ): string {
		$p = Db::get( 'pagamentos', $pid );
		if ( ! $p || 'stripe' !== $p->origem || '' === (string) $p->stripe_session_id ) {
			return 'desconhecido';
		}
		if ( in_array( $p->estado, array( 'confirmado', 'falhado' ), true ) ) {
			return $p->estado;
		}
		$cond  = Db::get( 'condominios', (int) $p->condominio_id );
		$conta = $cond ? self::conta( $cond ) : '';
		$res   = self::sessao( (string) $p->stripe_session_id, $conta );
		$dados = is_wp_error( $res ) ? $res->get_error_data() : null;
		if ( is_array( $dados ) && 404 === (int) ( $dados['status'] ?? 0 ) && '' !== $conta && self::teste() ) {
			// Em teste, o pagamento pode ter sido feito na conta da plataforma antes
			// de o condomínio ter uma conta ligada.
			$conta = '';
			$res   = self::sessao( (string) $p->stripe_session_id, $conta );
		}
		if ( is_wp_error( $res ) ) {
			return 'erro';
		}
		return self::aplicar_sessao( $res, 'consulta', $conta );
	}

	/**
	 * Regresso do Checkout: confirma logo quando o webhook ainda não chegou.
	 */
	public static function regresso( int $pid, string $session_id ): string {
		$p = Db::get( 'pagamentos', $pid );
		if ( ! $p || '' === $session_id || $p->stripe_session_id !== $session_id ) {
			return 'desconhecido';
		}
		$r = self::verificar_pagamento( $pid );
		return 'erro' === $r ? 'pendente' : $r;
	}

	public static function routes(): void {
		register_rest_route(
			'condu/v1',
			'/stripe',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Verifica a assinatura Stripe-Signature (HMAC SHA-256, tolerância de 5 minutos).
	 */
	public static function assinatura_valida( string $payload, string $header, string $secret, int $tolerancia = 300 ): bool {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$t  = 0;
		$v1 = array();
		foreach ( explode( ',', $header ) as $part ) {
			$kv = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $kv ) ) {
				continue;
			}
			if ( 't' === $kv[0] ) {
				$t = (int) $kv[1];
			} elseif ( 'v1' === $kv[0] ) {
				$v1[] = $kv[1];
			}
		}
		if ( ! $t || ! $v1 || abs( time() - $t ) > $tolerancia ) {
			return false;
		}
		$esperado = hash_hmac( 'sha256', $t . '.' . $payload, $secret );
		foreach ( $v1 as $sig ) {
			if ( hash_equals( $esperado, $sig ) ) {
				return true;
			}
		}
		return false;
	}

	public static function webhook( \WP_REST_Request $req ): \WP_REST_Response {
		$payload = $req->get_body();
		if ( ! self::assinatura_valida( $payload, (string) $req->get_header( 'stripe_signature' ), self::webhook_secret() ) ) {
			return new \WP_REST_Response( array( 'erro' => 'assinatura' ), 400 );
		}
		$event = json_decode( $payload, true );
		$tipo  = $event['type'] ?? '';
		$obj   = $event['data']['object'] ?? array();
		$out   = 'ignorado';
		switch ( $tipo ) {
			case 'checkout.session.completed':
			case 'checkout.session.async_payment_succeeded':
			case 'checkout.session.async_payment_failed':
			case 'checkout.session.expired':
				// Nos eventos de contas ligadas, «account» indica a conta do condomínio.
				$out = self::aplicar_sessao( $obj, $tipo, (string) ( $event['account'] ?? '' ) );
				break;
			case 'account.updated':
				self::esquecer_estado_conta( (string) ( $obj['id'] ?? '' ) );
				$out = 'conta';
				break;
		}
		return new \WP_REST_Response( array( 'resultado' => $out ), 200 );
	}

	/**
	 * Configurações pedidas em todas as contas ligadas: receber pagamentos por
	 * cartão, Multibanco e débito direto SEPA (merchant) e saldo Stripe com
	 * transferências (recipient). Equivalem às capacidades da antiga conta v1.
	 */
	private static function configuracao_conta(): array {
		return array(
			'merchant'  => array(
				'mcc'          => '6513',
				'capabilities' => array(
					'card_payments'       => array( 'requested' => true ),
					'multibanco_payments' => array( 'requested' => true ),
					'sepa_debit_payments' => array( 'requested' => true ),
				),
			),
			'recipient' => array(
				'capabilities' => array(
					'stripe_balance' => array( 'stripe_transfers' => array( 'requested' => true ) ),
				),
			),
		);
	}

	/**
	 * Cria no Stripe uma conta ligada com o risco gerido pelo Stripe
	 * (fees_collector e losses_collector = stripe, com painel próprio) e liga-a ao
	 * condomínio.
	 *
	 * Desde 2026 o Stripe só aceita contas novas pela API v2 (POST
	 * /v2/core/accounts). Esta combinação corresponde à antiga conta v1 com
	 * controller.fees.payer=account: nas cobranças diretas o Stripe desconta a
	 * tarifa ao condomínio (RN13) e o dinheiro fica na conta dele (RN12). É também a
	 * única que o Stripe aceita a uma plataforma com o risco gerido pelo Stripe
	 * (managed risk). Os termos e a verificação são entregues pelo próprio
	 * condomínio, na ativação pelo Stripe (ligacao_ativacao()).
	 *
	 * @param object $cond     Condomínio.
	 * @param string $email    Email de contacto da conta.
	 * @param array  $metadata Metadados além de condu_condominio (condu_teste nas contas de teste).
	 * @param string $registo  Ação gravada no registo do condomínio.
	 * @return string|\WP_Error Identificador acct_ da conta, já guardado no condomínio.
	 */
	private static function criar_conta_gerida( object $cond, string $email, array $metadata = array(), string $registo = 'stripe_conta_criada' ) {
		$res = self::request_v2(
			'POST',
			'core/accounts',
			array(
				'display_name'  => mb_substr( (string) $cond->nome, 0, 100 ),
				'contact_email' => $email,
				'identity'      => array( 'country' => 'PT' ),
				'dashboard'     => 'full',
				'defaults'      => array(
					'responsibilities' => array(
						'fees_collector'   => 'stripe',
						'losses_collector' => 'stripe',
					),
				),
				'configuration' => self::configuracao_conta(),
				'metadata'      => array_merge( array( 'condu_condominio' => (string) $cond->id ), $metadata ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return self::erro_conta( $res );
		}
		$acct = (string) ( $res['id'] ?? '' );
		if ( ! preg_match( '/^acct_[A-Za-z0-9]+$/', $acct ) ) {
			return new \WP_Error( 'condu', 'O Stripe não devolveu o identificador da conta.' );
		}
		// A conta já existe no Stripe: liga-a logo, para nunca ficar perdida.
		Db::update( 'condominios', (int) $cond->id, array( 'stripe_account_id' => $acct ) );
		Db::log( (int) $cond->id, $registo, $acct );
		return $acct;
	}

	/**
	 * Ligação de ativação da conta no Stripe (termos, identidade e IBAN), que
	 * regressa ao separador Definições do condomínio. Usa account_links da v1, que
	 * aceita contas v2, e recorre às ligações da v2 se a v1 a recusar.
	 *
	 * @return string|\WP_Error
	 */
	private static function ligacao_ativacao( string $acct, int $condominio_id ) {
		// No regresso da ativação, o separador Definições volta a ler o estado ao Stripe.
		self::esquecer_estado_conta( $acct );
		$back = condu_url( array( 'vista' => 'condominio', 'c' => $condominio_id, 'tab' => 'definicoes' ) ) . '#pagamentos';
		$link = self::request(
			'POST',
			'account_links',
			array(
				'account'     => $acct,
				'refresh_url' => $back,
				'return_url'  => $back,
				'type'        => 'account_onboarding',
			)
		);
		if ( is_wp_error( $link ) ) {
			$link = self::request_v2(
				'POST',
				'core/account_links',
				array(
					'account'  => $acct,
					'use_case' => array(
						'type'               => 'account_onboarding',
						'account_onboarding' => array(
							'configurations' => array( 'merchant', 'recipient' ),
							'refresh_url'    => $back,
							'return_url'     => $back,
						),
					),
				)
			);
		}
		if ( is_wp_error( $link ) ) {
			return $link;
		}
		$url = (string) ( $link['url'] ?? '' );
		return 0 === strpos( $url, 'https://' ) ? $url : new \WP_Error( 'condu', 'O Stripe não devolveu a ligação de ativação.' );
	}

	/**
	 * Cria a conta ligada do condomínio, se ainda não existir, e devolve a ligação
	 * de ativação no Stripe.
	 *
	 * @return string|\WP_Error
	 */
	public static function ligar_conta( int $condominio_id ) {
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			return new \WP_Error( 'condu', 'Condomínio inexistente.' );
		}
		$acct = (string) $cond->stripe_account_id;
		if ( '' === $acct ) {
			$acct = self::criar_conta_gerida( $cond, (string) wp_get_current_user()->user_email );
			if ( is_wp_error( $acct ) ) {
				return $acct;
			}
		}
		return self::ligacao_ativacao( $acct, $condominio_id );
	}

	/**
	 * Explica os erros mais prováveis ao criar uma conta ligada, sem esconder a
	 * mensagem original do Stripe.
	 */
	private static function erro_conta( \WP_Error $e ): \WP_Error {
		$msg = $e->get_error_message();
		if ( 'condu_stripe' !== $e->get_error_code() ) {
			return $e;
		}
		$dica = '';
		if ( false !== stripos( $msg, 'connect' ) && false !== stripos( $msg, 'sign' ) ) {
			$dica = ' A conta Stripe da plataforma ainda não tem o Connect ativo: no painel do Stripe, em Connect, conclua a configuração da plataforma.';
		} elseif ( 401 === self::estado_erro( $e ) ) {
			$dica = ' Confirme a chave secreta em CONDU › Definições.';
		}
		return new \WP_Error( 'condu_stripe', 'O Stripe recusou a criação da conta: ' . $msg . $dica, $e->get_error_data() );
	}

	/**
	 * Cria uma conta ligada de teste para o condomínio. Só existe em modo de teste e
	 * com uma chave sk_test_. Os dados pessoais, a morada, o documento e o IBAN são
	 * os valores fictícios publicados pelo Stripe (docs.stripe.com/connect/testing).
	 *
	 * Desde 2026 o Stripe só aceita contas novas pela API v2. Há dois caminhos,
	 * conforme a responsabilidade pelas perdas definida no perfil de plataforma do
	 * Stripe:
	 *
	 * 1. Plataforma responsável pelas perdas: conta já verificada num clique.
	 *    POST /v2/core/accounts sem painel (dashboard=none), com fees_collector e
	 *    losses_collector = application, que é a única combinação em que a
	 *    plataforma pode aceitar os termos e entregar a verificação pela API. Depois,
	 *    POST /v1/accounts/{id} com os dados de verificação e o IBAN de teste. Nesta
	 *    combinação o Stripe cobra as tarifas das cobranças diretas à plataforma;
	 *    como só existe em modo de teste, com dinheiro fictício, não afeta a RN13.
	 * 2. Risco gerido pelo Stripe (o Stripe recusa o primeiro caminho e pede
	 *    losses_collector=stripe): conta igual à de produção (criar_conta_gerida()),
	 *    marcada como de teste, e ligação de ativação do Stripe, onde se preenchem os
	 *    dados de teste. Aqui o Stripe não deixa a plataforma aceitar os termos.
	 *
	 * @return array|\WP_Error acct (identificador da conta) e ativacao (ligação de
	 *                         ativação no Stripe, vazia se a conta já ficou
	 *                         verificada). Se a conta for criada mas um passo
	 *                         seguinte falhar, devolve um erro condu_stripe_parcial,
	 *                         com a conta já ligada.
	 */
	public static function criar_conta_teste( int $condominio_id ) {
		if ( ! self::teste() || ! self::chave_teste() ) {
			return new \WP_Error( 'condu', 'As contas de teste só podem ser criadas em modo de teste, com uma chave secreta sk_test_.' );
		}
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			return new \WP_Error( 'condu', 'Condomínio inexistente.' );
		}
		if ( '' !== (string) $cond->stripe_account_id ) {
			return new \WP_Error( 'condu', 'Este condomínio já tem uma conta Stripe ligada. Apague-a ou desligue-a antes de criar outra.' );
		}
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = '127.0.0.1';
		}
		$email = sprintf( 'condominio-%d@example.com', $condominio_id );
		$nome  = mb_substr( (string) $cond->nome, 0, 100 );
		$res   = self::request_v2(
			'POST',
			'core/accounts',
			array(
				'display_name'  => $nome,
				'contact_email' => $email,
				'identity'      => array(
					'country'      => 'PT',
					'entity_type'  => 'individual',
					'attestations' => array(
						'terms_of_service' => array(
							'account' => array(
								'date' => gmdate( 'Y-m-d\\TH:i:s.000\\Z' ),
								'ip'   => $ip,
							),
						),
					),
				),
				'dashboard'     => 'none',
				'defaults'      => array(
					'responsibilities' => array(
						'fees_collector'   => 'application',
						'losses_collector' => 'application',
					),
				),
				'configuration' => self::configuracao_conta(),
				'metadata'      => array(
					'condu_condominio' => (string) $condominio_id,
					'condu_teste'      => '1',
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			if ( ! self::perdas_so_stripe( $res ) ) {
				return self::erro_conta( $res );
			}
			// Caminho 2: risco gerido pelo Stripe, com ativação pelo Stripe.
			$acct = self::criar_conta_gerida( $cond, $email, array( 'condu_teste' => '1' ), 'stripe_conta_teste' );
			if ( is_wp_error( $acct ) ) {
				return $acct;
			}
			$url = self::ligacao_ativacao( $acct, $condominio_id );
			if ( is_wp_error( $url ) ) {
				return new \WP_Error(
					'condu_stripe_parcial',
					'A conta de teste foi criada e ligada ao condomínio, mas o Stripe não devolveu a ligação de ativação: ' . rtrim( $url->get_error_message(), '. ' ) . '. Carregue em «Continuar a ativação no Stripe».'
				);
			}
			return array(
				'acct'     => $acct,
				'ativacao' => $url,
			);
		}
		$acct = (string) ( $res['id'] ?? '' );
		if ( ! preg_match( '/^acct_[A-Za-z0-9]+$/', $acct ) ) {
			return new \WP_Error( 'condu', 'O Stripe não devolveu o identificador da conta.' );
		}
		// A conta já existe no Stripe: liga-a logo, para nunca ficar perdida.
		Db::update( 'condominios', $condominio_id, array( 'stripe_account_id' => $acct ) );
		Db::log( $condominio_id, 'stripe_conta_teste', $acct );

		$upd = self::request(
			'POST',
			'accounts/' . $acct,
			array(
				'business_type'    => 'individual',
				'business_profile' => array(
					'mcc'  => '6513',
					'url'  => 'https://accessible.stripe.com',
					'name' => $nome,
				),
				'individual'       => array(
					'first_name'   => 'Teste',
					'last_name'    => 'Condomínio',
					'email'        => $email,
					'phone'        => '0000000000',
					'dob'          => array(
						'day'   => 1,
						'month' => 1,
						'year'  => 1901,
					),
					'address'      => array(
						'line1'       => 'address_full_match',
						'city'        => 'Porto',
						'postal_code' => '4000-000',
						'country'     => 'PT',
					),
					'verification' => array(
						'document' => array( 'front' => 'file_identity_document_success' ),
					),
				),
				'external_account' => array(
					'object'         => 'bank_account',
					'country'        => 'PT',
					'currency'       => 'eur',
					'account_number' => 'PT50000201231234567890154',
				),
			)
		);
		self::esquecer_estado_conta( $acct );
		if ( is_wp_error( $upd ) ) {
			return new \WP_Error(
				'condu_stripe_parcial',
				'A conta de teste foi criada e ligada ao condomínio, mas o Stripe recusou os dados de verificação: ' . rtrim( $upd->get_error_message(), '. ' ) . '. O estado da conta aparece abaixo. Se não puder receber pagamentos, apague-a e tente de novo.'
			);
		}
		return array(
			'acct'     => $acct,
			'ativacao' => '',
		);
	}

	/**
	 * O Stripe recusou a conta porque a plataforma não aceitou a responsabilidade
	 * pelas perdas (perfil de plataforma com o risco gerido pelo Stripe) e pede
	 * losses_collector=stripe.
	 */
	private static function perdas_so_stripe( \WP_Error $e ): bool {
		if ( 'condu_stripe' !== $e->get_error_code() ) {
			return false;
		}
		$dados  = $e->get_error_data();
		$codigo = is_array( $dados ) ? (string) ( $dados['codigo'] ?? '' ) : '';
		$msg    = $e->get_error_message();
		return false !== stripos( $msg, 'losses_collector' ) || false !== stripos( $msg, 'losses collector' )
			|| in_array( $codigo, array( 'account_creation_liability_unacknowledged', 'account_creation_identity_verification_incomplete' ), true );
	}

	/**
	 * Apaga a conta de teste do condomínio no Stripe e desliga-a. Só apaga contas
	 * criadas por criar_conta_teste() (metadata condu_teste=1), em modo de teste e
	 * com chave de teste. Se a conta já não existir ou não pertencer à plataforma,
	 * limita-se a desligá-la.
	 *
	 * As contas criadas pela v2 fecham-se com POST /v2/core/accounts/{id}/close,
	 * que exige a lista de todas as configurações da conta. As contas de teste
	 * criadas pela v1, antes da versão 0.7.0, continuam a apagar-se pela v1.
	 *
	 * @return true|\WP_Error
	 */
	public static function apagar_conta_teste( int $condominio_id ) {
		if ( ! self::teste() || ! self::chave_teste() ) {
			return new \WP_Error( 'condu', 'As contas de teste só podem ser apagadas em modo de teste, com uma chave secreta sk_test_.' );
		}
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			return new \WP_Error( 'condu', 'Condomínio inexistente.' );
		}
		$acct = (string) $cond->stripe_account_id;
		if ( ! preg_match( '/^acct_[A-Za-z0-9]+$/', $acct ) ) {
			return new \WP_Error( 'condu', 'Este condomínio não tem uma conta Stripe ligada.' );
		}
		$fechar = self::fechar_conta_teste( $acct );
		if ( is_wp_error( $fechar ) ) {
			return $fechar;
		}
		Db::update( 'condominios', $condominio_id, array( 'stripe_account_id' => '' ) );
		self::esquecer_estado_conta( $acct );
		Db::log( $condominio_id, 'stripe_conta_teste_apagada', $acct );
		return true;
	}

	/**
	 * Fecha uma conta de teste no Stripe. Devolve true também quando a conta já
	 * não existe ou não é acessível à plataforma (403, 404): nesse caso só falta
	 * desligá-la.
	 *
	 * @return true|\WP_Error
	 */
	private static function fechar_conta_teste( string $acct ) {
		$nao_e_teste = new \WP_Error( 'condu', 'Só é possível apagar contas de teste criadas pelo CONDU. Para desligar outra conta, limpe o campo «Conta Stripe ligada».' );
		$v2          = self::request_v2( 'GET', 'core/accounts/' . $acct );
		if ( ! is_wp_error( $v2 ) ) {
			if ( ! empty( $v2['livemode'] ) || '1' !== (string) ( $v2['metadata']['condu_teste'] ?? '' ) ) {
				return $nao_e_teste;
			}
			if ( ! empty( $v2['closed'] ) ) {
				return true;
			}
			$configs = array_values( array_filter( array_map( 'strval', (array) ( $v2['applied_configurations'] ?? array() ) ) ) );
			$fecho   = self::request_v2( 'POST', 'core/accounts/' . $acct . '/close', array( 'applied_configurations' => $configs ) );
			if ( ! is_wp_error( $fecho ) ) {
				return true;
			}
			// Se o fecho pela v2 falhar, tenta ainda o DELETE da v1, que também fecha contas v2.
			$del = self::request( 'DELETE', 'accounts/' . $acct );
			if ( ! is_wp_error( $del ) ) {
				return true;
			}
			// As contas com o risco gerido pelo Stripe podem não se deixar fechar pela plataforma.
			return new \WP_Error( 'condu_stripe', 'O Stripe não deixou fechar a conta de teste: ' . rtrim( $fecho->get_error_message(), '. ' ) . '. Para a desligar do condomínio, limpe o campo «Conta Stripe ligada» e guarde. A conta pode ser fechada no painel do Stripe, em Connect.' );
		}
		// A v2 não a encontrou (conta antiga, criada pela v1, ou conta que já não
		// existe): confirma e apaga pela v1.
		$conta = self::request( 'GET', 'accounts/' . $acct );
		if ( is_wp_error( $conta ) ) {
			return in_array( self::estado_erro( $conta ), array( 403, 404 ), true ) ? true : $conta;
		}
		if ( ! empty( $conta['livemode'] ) || '1' !== (string) ( $conta['metadata']['condu_teste'] ?? '' ) ) {
			return $nao_e_teste;
		}
		$del = self::request( 'DELETE', 'accounts/' . $acct );
		return is_wp_error( $del ) ? $del : true;
	}

	/**
	 * Estado de uma conta ligada: cobranças e transferências ativas, capacidades e
	 * o que falta entregar ao Stripe.
	 *
	 * @return array|\WP_Error
	 */
	public static function estado_conta( string $acct ) {
		if ( ! preg_match( '/^acct_[A-Za-z0-9]+$/', $acct ) ) {
			return new \WP_Error( 'condu', 'O identificador da conta Stripe não é válido.' );
		}
		/*
		 * Corre ao abrir o separador Definições: guarda a resposta 5 minutos (os
		 * erros, 1 minuto) para não pedir ao Stripe em cada abertura nem prender a
		 * página. O webhook account.updated e a ativação limpam a cópia guardada.
		 */
		$chave  = self::chave_estado_conta( $acct, self::teste() );
		$cached = get_transient( $chave );
		if ( is_array( $cached ) && isset( $cached['estado'] ) ) {
			return $cached['estado'] ? $cached['estado'] : new \WP_Error( 'condu', (string) $cached['erro'] );
		}
		$res = self::request( 'GET', 'accounts/' . $acct, array(), '', 8 );
		if ( is_wp_error( $res ) ) {
			set_transient( $chave, array( 'estado' => array(), 'erro' => $res->get_error_message() ), MINUTE_IN_SECONDS );
			return $res;
		}
		$caps = array();
		foreach ( (array) ( $res['capabilities'] ?? array() ) as $nome => $estado ) {
			$caps[ sanitize_key( (string) $nome ) ] = is_string( $estado ) ? $estado : '';
		}
		$estado = array(
			'id'              => (string) ( $res['id'] ?? $acct ),
			'charges_enabled' => ! empty( $res['charges_enabled'] ),
			'payouts_enabled' => ! empty( $res['payouts_enabled'] ),
			'capabilities'    => $caps,
			'currently_due'   => array_map( 'strval', (array) ( $res['requirements']['currently_due'] ?? array() ) ),
			'teste'           => '1' === (string) ( $res['metadata']['condu_teste'] ?? '' ),
			'livemode'        => ! empty( $res['livemode'] ),
		);
		set_transient( $chave, array( 'estado' => $estado, 'erro' => '' ), 5 * MINUTE_IN_SECONDS );
		return $estado;
	}

	/**
	 * Apaga o estado guardado de uma conta ligada, nos dois modos, para o próximo
	 * pedido o ler de novo ao Stripe.
	 */
	public static function esquecer_estado_conta( string $acct ): void {
		if ( '' === $acct ) {
			return;
		}
		delete_transient( self::chave_estado_conta( $acct, true ) );
		delete_transient( self::chave_estado_conta( $acct, false ) );
	}

	private static function chave_estado_conta( string $acct, bool $teste ): string {
		return 'condu_stripe_conta_' . md5( $acct . ( $teste ? '|teste' : '|producao' ) );
	}

	/**
	 * Testa as chaves e a ligação do servidor a api.stripe.com com GET balance.
	 *
	 * @return array Tipo (sucesso, aviso, erro) e mensagem.
	 */
	public static function testar_ligacao(): array {
		$modo = self::teste() ? 'de teste' : 'de produção';
		if ( ! self::configurado() ) {
			return array( 'erro', 'Falta a chave secreta ' . $modo . '.' );
		}
		$res = self::request( 'GET', 'balance' );
		if ( is_wp_error( $res ) ) {
			if ( 'condu_stripe' !== $res->get_error_code() ) {
				return array( 'erro', 'O servidor não conseguiu chegar a api.stripe.com (' . $res->get_error_message() . '). Isto depende da rede do servidor e só o administrador do servidor o pode resolver.' );
			}
			return array( 'erro', 'O Stripe recusou o pedido: ' . $res->get_error_message() );
		}
		$disp = 0.0;
		$pend = 0.0;
		foreach ( (array) ( $res['available'] ?? array() ) as $b ) {
			$disp += 'eur' === ( $b['currency'] ?? '' ) ? (int) ( $b['amount'] ?? 0 ) / 100 : 0;
		}
		foreach ( (array) ( $res['pending'] ?? array() ) as $b ) {
			$pend += 'eur' === ( $b['currency'] ?? '' ) ? (int) ( $b['amount'] ?? 0 ) / 100 : 0;
		}
		$saldo = sprintf( 'Saldo da plataforma em euros: %s disponível e %s pendente.', condu_money( $disp ), condu_money( $pend ) );
		if ( self::teste() === ! empty( $res['livemode'] ) ) {
			return array( 'aviso', 'A ligação funciona, mas a chave é ' . ( empty( $res['livemode'] ) ? 'de teste' : 'de produção' ) . ' e o CONDU está em modo ' . $modo . '. ' . $saldo );
		}
		if ( self::teste() && ! self::chave_teste() ) {
			return array( 'aviso', 'A ligação funciona, mas a chave não começa por sk_test_. Uma chave restrita não permite criar contas de teste. ' . $saldo );
		}
		return array( 'sucesso', 'Ligação ao Stripe estabelecida em modo ' . $modo . '. ' . $saldo );
	}
}
