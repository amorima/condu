<?php
/**
 * Emissão de quotas, conta corrente e cobrança (RN11, RN14, RN15, RN17).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Quotas {

	/** Meios de pagamento, com o nome mostrado nas listas e nos recibos. */
	public const MEIOS = array(
		'transferencia' => 'Transferência bancária',
		'balcao'        => 'Balcão',
		'numerario'     => 'Numerário',
		'cheque'        => 'Cheque',
		'cartao'        => 'Cartão',
		'multibanco'    => 'Referência Multibanco',
		'sepa'          => 'Débito direto SEPA',
		'stripe'        => 'Pagamento online',
	);

	public static function init(): void {
		add_action( 'condu_diario', array( __CLASS__, 'diario' ) );
		if ( ! wp_next_scheduled( 'condu_diario' ) ) {
			self::schedule();
		}
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'condu_diario' ) ) {
			wp_schedule_event( strtotime( 'tomorrow 06:00' ), 'daily', 'condu_diario' );
		}
	}

	/**
	 * Tarefas diárias: canais pendentes, emissão do mês, atrasos, lembretes, faturação.
	 *
	 * A emissão, os alertas de 90 dias e os lembretes só correm nos condomínios
	 * ativos de empresas em experiência ou ativas: uma empresa em consulta ou
	 * cancelada já não pode editar nada e o serviço deixou de ser pago (RN02,
	 * RN04). Os condomínios ignorados ficam contados no resultado.
	 */
	public static function diario(): array {
		$servico = self::condominios_em_servico();
		$out     = array(
			'canais'    => Condominios::aplicar_canais_pendentes(),
			'emitidas'  => 0,
			'atraso'    => 0,
			'alertas'   => 0,
			'ignorados' => self::condominios_fora_de_servico(),
		);
		$periodo = substr( condu_today(), 0, 7 );
		foreach ( $servico as $cid ) {
			$out['emitidas'] += self::emitir( $cid, $periodo );
		}
		$out['atraso']  = self::marcar_atrasos();
		$out['alertas'] = self::alertas_90_dias( $servico );
		Billing::faturar_mes_anterior();
		Empresas::rever_experiencias();
		// Registos de empresa com a ligação de confirmação expirada (RN01).
		$out['registos'] = Registos::limpar_expirados();
		// Lembretes por notificação (assembleias, reservas, prazos, experiência),
		// uma vez por dia, antes do Stripe.
		$out['lembretes'] = Lembretes::diario( $servico );
		// Fica no fim: cada pedido ao Stripe pode demorar até 30 s e, se o Stripe
		// falhar ou o pedido for interrompido, as tarefas acima já correram (RN15).
		$out['stripe'] = self::verificar_pagamentos_stripe();
		return $out;
	}

	/**
	 * Condomínios ativos de empresas em experiência ou ativas, filtrados em SQL.
	 *
	 * @return int[]
	 */
	public static function condominios_em_servico(): array {
		global $wpdb;
		$tc = condu_table( 'condominios' );
		$te = condu_table( 'empresas' );
		return array_map( 'intval', (array) $wpdb->get_col( "SELECT c.id FROM {$tc} c INNER JOIN {$te} e ON e.id = c.empresa_id WHERE c.ativo = 1 AND e.estado IN ('experiencia', 'ativa') ORDER BY c.id ASC" ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Número de condomínios ativos que a tarefa diária ignora, por a empresa
	 * estar em consulta, cancelada ou já não existir.
	 */
	public static function condominios_fora_de_servico(): int {
		global $wpdb;
		$tc = condu_table( 'condominios' );
		$te = condu_table( 'empresas' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tc} c LEFT JOIN {$te} e ON e.id = c.empresa_id WHERE c.ativo = 1 AND ( e.id IS NULL OR e.estado NOT IN ('experiencia', 'ativa') )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Calcula a quota mensal da fração. A parcela do FCR é sempre pelo menos 10 % (RN11).
	 */
	public static function calcular( object $cond, object $fracao, int $n_fracoes, float $soma_perm ): array {
		$anual = (float) $cond->orcamento_anual;
		if ( 'igual' === $cond->reparticao || $soma_perm <= 0 ) {
			$base = $n_fracoes ? $anual / 12 / $n_fracoes : 0;
		} else {
			$base = $anual / 12 * ( (float) $fracao->permilagem / $soma_perm );
		}
		$pct = max( 10.0, (float) $cond->fcr_pct );
		$base = round( $base, 2 );
		$fcr  = round( $base * $pct / 100, 2 );
		return array(
			'base'  => $base,
			'fcr'   => $fcr,
			'total' => round( $base + $fcr, 2 ),
		);
	}

	/**
	 * Emite as quotas de um período para todas as frações ativas. Ignora as já emitidas.
	 */
	public static function emitir( int $condominio_id, string $periodo ): int {
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond || (float) $cond->orcamento_anual <= 0 || ! preg_match( '/^\d{4}-\d{2}$/', $periodo ) ) {
			return 0;
		}
		$fracoes = Condominios::fracoes( $condominio_id );
		$soma    = array_sum( array_map( static fn( $f ) => (float) $f->permilagem, $fracoes ) );
		$dia     = min( 28, max( 1, (int) $cond->dia_vencimento ) );
		$venc    = $periodo . '-' . str_pad( (string) $dia, 2, '0', STR_PAD_LEFT );
		$n       = 0;
		$novas   = array();
		// Frações que já têm quota no período, numa só consulta (a tarefa diária
		// corre sobre todos os condomínios).
		$ja = array();
		if ( $fracoes ) {
			global $wpdb;
			$t  = condu_table( 'quotas' );
			$in = implode( ',', array_map( static fn( $f ) => (int) $f->id, $fracoes ) );
			$ja = array_flip( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT fracao_id FROM {$t} WHERE periodo = %s AND fracao_id IN ({$in})", $periodo ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		foreach ( $fracoes as $f ) {
			if ( isset( $ja[ (int) $f->id ] ) ) {
				continue;
			}
			$v     = self::calcular( $cond, $f, count( $fracoes ), $soma );
			$linha = array(
				'fracao_id'     => (int) $f->id,
				'condominio_id' => $condominio_id,
				'periodo'       => $periodo,
				'valor_base'    => $v['base'],
				'valor_fcr'     => $v['fcr'],
				'valor_total'   => $v['total'],
				'vencimento'    => $venc,
				'estado'        => $venc < condu_today() ? 'atraso' : 'emitida',
			);
			// Emitida já vencida: o aviso da emissão serve de primeiro lembrete,
			// para lembretes(), na mesma corrida, não avisar outra vez.
			if ( 'atraso' === $linha['estado'] ) {
				$linha['lembrete_em'] = current_time( 'mysql', true );
			}
			$qid = Db::insert( 'quotas', $linha );
			if ( $qid ) {
				$novas[] = (int) $f->id;
			}
			++$n;
		}
		if ( $n ) {
			Db::log( $condominio_id, 'quotas_emitidas', $periodo . ' · ' . $n );
			// Um só aviso por condomínio, às frações com quota nova.
			Emails::quotas_emitidas( $condominio_id, $novas, $periodo );
		}
		return $n;
	}

	/**
	 * Pergunta ao Stripe o estado dos pagamentos online que ficaram por confirmar,
	 * para quando o webhook não chega ao servidor (RN15). Só os dos últimos 14
	 * dias, filtrados em SQL e no máximo 50 por dia, por causa dos 128 MB de
	 * memória e dos 30 s de execução dos pedidos fora do wp-admin.
	 *
	 * @return int Pagamentos cujo estado mudou.
	 */
	public static function verificar_pagamentos_stripe(): int {
		if ( ! Stripe::configurado() ) {
			return 0;
		}
		global $wpdb;
		$t      = condu_table( 'pagamentos' );
		$desde  = gmdate( 'Y-m-d H:i:s', strtotime( condu_now() ) - 14 * DAY_IN_SECONDS );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT id, estado FROM {$t} WHERE origem = 'stripe' AND estado IN ('pendente', 'processamento') AND stripe_session_id <> '' AND criado_em >= %s ORDER BY id ASC LIMIT 50", $desde ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$inicio = microtime( true );
		$n      = 0;
		foreach ( (array) $rows as $r ) {
			// Deixa margem para o resto da tarefa diária dentro do limite de 30 s.
			if ( microtime( true ) - $inicio > 15 ) {
				break;
			}
			$novo = Stripe::verificar_pagamento( (int) $r->id );
			if ( in_array( $novo, array( 'confirmado', 'processamento', 'falhado' ), true ) && $novo !== $r->estado ) {
				++$n;
			}
		}
		return $n;
	}

	public static function marcar_atrasos(): int {
		global $wpdb;
		$t = condu_table( 'quotas' );
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = 'atraso' WHERE estado = 'emitida' AND vencimento < %s", condu_today() ) ); // phpcs:ignore
	}

	/**
	 * Valor já pago de uma quota.
	 */
	public static function pago( int $quota_id ): float {
		$pagos = self::pagos( array( $quota_id ) );
		return $pagos[ $quota_id ] ?? 0.0;
	}

	/**
	 * Valor pago de várias quotas numa só consulta, para evitar uma consulta por
	 * quota nas listas (limite de 128 MB e 30 s fora do wp-admin).
	 *
	 * @param int[] $ids Identificadores das quotas.
	 * @return array quota_id => valor pago (só as quotas com pagamentos confirmados).
	 */
	public static function pagos( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t    = condu_table( 'pagamentos' );
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( "SELECT quota_id, SUM(valor) AS pago FROM {$t} WHERE estado = 'confirmado' AND quota_id IN ({$in}) GROUP BY quota_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->quota_id ] = round( (float) $r->pago, 2 );
		}
		return $out;
	}

	public static function em_divida( object $q ): float {
		if ( in_array( $q->estado, array( 'paga', 'anulada' ), true ) ) {
			return 0;
		}
		return self::divida_quota( $q, self::pago( (int) $q->id ) );
	}

	/**
	 * Valor em dívida de uma quota quando o valor pago já é conhecido (por
	 * exemplo, de Quotas::pagos()). Dá o mesmo resultado que em_divida().
	 */
	public static function divida_quota( object $q, float $pago ): float {
		if ( in_array( $q->estado, array( 'paga', 'anulada' ), true ) ) {
			return 0;
		}
		return max( 0, round( (float) $q->valor_total - $pago, 2 ) );
	}

	/**
	 * Meses com quotas emitidas no condomínio, do mais recente para o mais antigo,
	 * sem carregar as quotas.
	 *
	 * @return string[] Períodos no formato AAAA-MM.
	 */
	public static function periodos( int $condominio_id ): array {
		global $wpdb;
		$t = condu_table( 'quotas' );
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT periodo FROM {$t} WHERE condominio_id = %d ORDER BY periodo DESC", $condominio_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Conta corrente: quotas da fração com o valor em dívida.
	 */
	public static function conta_corrente( int $fracao_id ): array {
		$quotas = Db::where( 'quotas', array( 'fracao_id' => $fracao_id ), 'periodo DESC' );
		$pagos  = self::pagos( array_map( static fn( $q ) => (int) $q->id, $quotas ) );
		$divida = 0;
		foreach ( $quotas as $q ) {
			$q->divida = self::divida_quota( $q, $pagos[ (int) $q->id ] ?? 0.0 );
			$divida   += $q->divida;
		}
		return array(
			'quotas' => $quotas,
			'divida' => round( $divida, 2 ),
		);
	}

	/**
	 * Confirma um pagamento e fecha a quota quando estiver totalmente paga.
	 */
	public static function confirmar_pagamento( int $pagamento_id ): void {
		$p = Db::get( 'pagamentos', $pagamento_id );
		if ( ! $p || 'confirmado' === $p->estado ) {
			return;
		}
		global $wpdb;
		$s        = condu_settings();
		$comissao = 'stripe' === $p->origem ? round( (float) $p->valor * (float) $s['comissao_pct'] / 100, 2 ) : 0; // RN16.
		$tp       = condu_table( 'pagamentos' );
		// UPDATE condicional: se o webhook e o regresso do Checkout confirmarem o mesmo
		// pagamento ao mesmo tempo, só um continua, e não saem dois recibos (RN15).
		$mudou = $wpdb->query( $wpdb->prepare( "UPDATE {$tp} SET estado = 'confirmado', comissao = %f, confirmado_em = %s WHERE id = %d AND estado <> 'confirmado'", $comissao, condu_now(), $pagamento_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $mudou ) {
			return;
		}
		$q = Db::get( 'quotas', (int) $p->quota_id );
		if ( $q && self::em_divida( $q ) <= 0 ) {
			$tq   = condu_table( 'quotas' );
			$paga = $wpdb->query( $wpdb->prepare( "UPDATE {$tq} SET estado = 'paga', paga_em = %s WHERE id = %d AND estado <> 'paga'", condu_now(), (int) $q->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( $paga ) {
				// O recibo fica arquivado antes do email, que remete para ele.
				Documentos::emitir_recibo( (int) $q->id, $pagamento_id );
				Emails::recibo( (int) $q->id, $pagamento_id );
			}
		}
		Db::log( (int) $p->condominio_id, 'pagamento_confirmado', $p->meio . ' · ' . condu_money( $p->valor ) );
	}

	/**
	 * Recibos em vigor de várias quotas, numa só consulta.
	 *
	 * @param int[]      $ids        Identificadores das quotas.
	 * @param int[]|null $condominos Só os recibos ligados a estes registos de
	 *                               condómino (área do condómino: depois de uma
	 *                               venda, o comprador não vê os do vendedor,
	 *                               RN08, RN20). null para todos (empresa).
	 * @return array quota_id => documento_id (só as quotas com recibo).
	 */
	public static function recibos( array $ids, ?array $condominos = null ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t     = condu_table( 'pagamentos' );
		$in    = implode( ',', $ids );
		$junta = '';
		if ( null !== $condominos ) {
			$condominos = array_values( array_unique( array_filter( array_map( 'intval', $condominos ) ) ) );
			if ( ! $condominos ) {
				return array();
			}
			$junta = ' INNER JOIN ' . condu_table( 'documentos' ) . ' d ON d.id = p.documento_id AND d.condomino_id IN (' . implode( ',', $condominos ) . ')';
		}
		$rows = $wpdb->get_results( "SELECT p.quota_id, MAX(p.documento_id) AS documento_id FROM {$t} p{$junta} WHERE p.estado = 'confirmado' AND p.documento_id > 0 AND p.quota_id IN ({$in}) GROUP BY p.quota_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->quota_id ] = (int) $r->documento_id;
		}
		return $out;
	}

	/**
	 * Anula um pagamento registado à mão por engano. O pagamento passa a
	 * 'anulado' e fica no registo; a quota volta a ficar por pagar (emitida ou em
	 * atraso) se o que resta não chegar, e o recibo que existia é anulado. Se a
	 * quota continuar paga, emite-se um recibo novo com os pagamentos que ficam.
	 * Os pagamentos do Stripe não se anulam aqui: só o Stripe os confirma (RN15).
	 *
	 * @return string|\WP_Error Mensagem para mostrar.
	 */
	public static function anular_pagamento( int $pagamento_id ) {
		$p = Db::get( 'pagamentos', $pagamento_id );
		if ( ! $p || 'manual' !== $p->origem ) {
			return new \WP_Error( 'condu', 'Só é possível anular pagamentos registados à mão.' );
		}
		if ( 'confirmado' !== $p->estado ) {
			return new \WP_Error( 'condu', 'Este pagamento já não está confirmado.' );
		}
		$q = Db::get( 'quotas', (int) $p->quota_id );
		if ( ! $q ) {
			return new \WP_Error( 'condu', 'Quota inexistente.' );
		}
		// Recibos em vigor da quota, lidos antes de o pagamento deixar de contar.
		$com_recibo = array_filter( Db::where( 'pagamentos', array( 'quota_id' => (int) $q->id, 'estado' => 'confirmado' ), 'id ASC' ), static fn( $r ) => (int) $r->documento_id > 0 );
		Db::update( 'pagamentos', $pagamento_id, array( 'estado' => 'anulado' ) );
		$anulados = 0;
		foreach ( $com_recibo as $r ) {
			Documentos::anular_recibo( (int) $r->documento_id, 'Pagamento de ' . condu_money( $p->valor ) . ' anulado a ' . wp_date( 'd/m/Y' ) . '.' );
			Db::update( 'pagamentos', (int) $r->id, array( 'documento_id' => 0 ) );
			++$anulados;
		}
		$msg = 'Pagamento anulado.';
		if ( 'anulada' !== $q->estado ) {
			$divida = round( (float) $q->valor_total - self::pago( (int) $q->id ), 2 );
			if ( $divida > 0.004 ) {
				Db::update(
					'quotas',
					(int) $q->id,
					array(
						'estado'  => $q->vencimento < condu_today() ? 'atraso' : 'emitida',
						'paga_em' => null,
					)
				);
				$msg .= ' A quota voltou a ficar por pagar' . ( $anulados ? ' e o recibo foi anulado.' : '.' );
				Emails::pagamento_anulado( (int) $q->id );
			} elseif ( $anulados ) {
				// Continua paga com os outros pagamentos: recibo novo com o que fica.
				$ultimo = Db::first( 'pagamentos', array( 'quota_id' => (int) $q->id, 'estado' => 'confirmado' ), 'id DESC' );
				if ( $ultimo && Documentos::emitir_recibo( (int) $q->id, (int) $ultimo->id ) ) {
					$msg .= ' A quota continua paga com os outros pagamentos e foi emitido um recibo novo.';
				}
			}
		}
		Db::log( (int) $q->condominio_id, 'pagamento_anulado', '#' . $pagamento_id . ' · ' . $q->periodo . ' · ' . ( self::MEIOS[ $p->meio ] ?? $p->meio ) . ' · ' . condu_money( $p->valor ) );
		return $msg;
	}

	/**
	 * Pagamento registado pela empresa (transferência, balcão).
	 */
	public static function registar_manual( int $quota_id, float $valor, string $meio ): int {
		$q = Db::get( 'quotas', $quota_id );
		if ( ! $q || $valor <= 0 ) {
			return 0;
		}
		$id = Db::insert(
			'pagamentos',
			array(
				'quota_id'      => $quota_id,
				'condominio_id' => (int) $q->condominio_id,
				'valor'         => round( $valor, 2 ),
				'meio'          => in_array( $meio, array( 'transferencia', 'balcao', 'numerario', 'cheque' ), true ) ? $meio : 'transferencia',
				'origem'        => 'manual',
				'estado'        => 'pendente',
				'registado_por' => get_current_user_id(),
				'criado_em'     => condu_now(),
			)
		);
		self::confirmar_pagamento( $id );
		return $id;
	}

	/**
	 * Dívida por fração: total e data da quota mais antiga por pagar. Agregada em
	 * SQL, sem uma consulta por quota.
	 */
	public static function devedores( int $condominio_id ): array {
		global $wpdb;
		$tq   = condu_table( 'quotas' );
		$tp   = condu_table( 'pagamentos' );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT d.fracao_id, SUM(d.divida) AS divida, MIN(d.vencimento) AS mais_antiga, COUNT(*) AS quotas, MIN(d.id) AS primeira
				FROM (
					SELECT q.id, q.fracao_id, q.vencimento, q.valor_total - COALESCE(SUM(p.valor), 0) AS divida
					FROM {$tq} q
					LEFT JOIN {$tp} p ON p.quota_id = q.id AND p.estado = 'confirmado'
					WHERE q.condominio_id = %d AND q.estado = 'atraso'
					GROUP BY q.id, q.fracao_id, q.vencimento, q.valor_total
				) d
				WHERE d.divida > 0
				GROUP BY d.fracao_id
				ORDER BY mais_antiga ASC, primeira ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$condominio_id
			)
		);
		$out  = array();
		$hoje = strtotime( condu_today() );
		foreach ( (array) $rows as $r ) {
			$fid         = (int) $r->fracao_id;
			$out[ $fid ] = (object) array(
				'fracao_id'   => $fid,
				'divida'      => round( (float) $r->divida, 2 ),
				'mais_antiga' => $r->mais_antiga,
				'quotas'      => (int) $r->quotas,
				'dias'        => (int) floor( ( $hoje - strtotime( $r->mais_antiga ) ) / DAY_IN_SECONDS ),
			);
		}
		return $out;
	}

	/**
	 * Dívida em atraso de vários condomínios numa só consulta, para o painel da
	 * empresa: valor total e número de frações com quotas em atraso por pagar.
	 *
	 * @param int[] $ids Identificadores dos condomínios.
	 * @return array condominio_id => (object) array( divida, fracoes, mais_antiga ).
	 */
	public static function dividas_por_condominio( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$tq   = condu_table( 'quotas' );
		$tp   = condu_table( 'pagamentos' );
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT d.condominio_id, SUM(d.divida) AS divida, COUNT(DISTINCT d.fracao_id) AS fracoes, MIN(d.vencimento) AS mais_antiga
			FROM (
				SELECT q.id, q.condominio_id, q.fracao_id, q.vencimento, q.valor_total - COALESCE(SUM(p.valor), 0) AS divida
				FROM {$tq} q
				LEFT JOIN {$tp} p ON p.quota_id = q.id AND p.estado = 'confirmado'
				WHERE q.condominio_id IN ({$in}) AND q.estado = 'atraso'
				GROUP BY q.id, q.condominio_id, q.fracao_id, q.vencimento, q.valor_total
			) d
			WHERE d.divida > 0
			GROUP BY d.condominio_id"
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->condominio_id ] = (object) array(
				'divida'      => round( (float) $r->divida, 2 ),
				'fracoes'     => (int) $r->fracoes,
				'mais_antiga' => $r->mais_antiga,
			);
		}
		return $out;
	}

	/**
	 * Valor por pagar de várias frações, incluindo as quotas emitidas que ainda
	 * não venceram, numa só consulta. Serve para saber que frações podem ser
	 * desativadas sem se perder dívida.
	 *
	 * @param int[] $fracao_ids Identificadores das frações.
	 * @return array fracao_id => valor por pagar (só as frações com dívida).
	 */
	public static function por_pagar_por_fracao( array $fracao_ids ): array {
		global $wpdb;
		$fracao_ids = array_values( array_unique( array_filter( array_map( 'intval', $fracao_ids ) ) ) );
		if ( ! $fracao_ids ) {
			return array();
		}
		$tq   = condu_table( 'quotas' );
		$tp   = condu_table( 'pagamentos' );
		$in   = implode( ',', $fracao_ids );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT d.fracao_id, SUM(d.divida) AS divida
			FROM (
				SELECT q.id, q.fracao_id, q.valor_total - COALESCE(SUM(p.valor), 0) AS divida
				FROM {$tq} q
				LEFT JOIN {$tp} p ON p.quota_id = q.id AND p.estado = 'confirmado'
				WHERE q.fracao_id IN ({$in}) AND q.estado NOT IN ('paga', 'anulada')
				GROUP BY q.id, q.fracao_id, q.valor_total
			) d
			WHERE d.divida > 0.004
			GROUP BY d.fracao_id"
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->fracao_id ] = round( (float) $r->divida, 2 );
		}
		return $out;
	}

	/**
	 * Aviso à empresa quando a dívida se aproxima dos 90 dias (RN17). Considera o IAS
	 * definido nas definições: abaixo desse valor a lei não obriga à ação judicial.
	 *
	 * @param int[]|null $condominios Condomínios a rever; por omissão, os de
	 *                                empresas em experiência ou ativas.
	 */
	public static function alertas_90_dias( ?array $condominios = null ): int {
		$s   = condu_settings();
		$ias = (float) $s['ias'];
		$n   = 0;
		// Só condomínios de empresas em experiência ou ativas (ver diario()).
		$ids = null === $condominios ? self::condominios_em_servico() : array_map( 'intval', $condominios );
		foreach ( $ids as $cid ) {
			foreach ( self::devedores( $cid ) as $d ) {
				if ( $d->dias < 75 || ( $ias > 0 && $d->divida < $ias ) ) {
					continue;
				}
				$q = Db::first( 'quotas', array( 'fracao_id' => $d->fracao_id, 'estado' => 'atraso' ), 'vencimento ASC' );
				if ( $q && ! $q->alerta_90 ) {
					Db::update( 'quotas', (int) $q->id, array( 'alerta_90' => 1 ) );
					Emails::alerta_divida( $cid, $d );
					++$n;
				}
			}
			self::lembretes( $cid );
		}
		return $n;
	}

	/**
	 * Lembrete das quotas em atraso, no máximo de 7 em 7 dias por quota. O
	 * email vai por quota e só às frações digitais (RN06, Emails::email_fracao);
	 * o aviso push vai a todas, porque não é correspondência e só chega a quem
	 * o ativou, mas sai um só por fração (Emails::lembrete_atraso). Qualquer
	 * dos dois conta como lembrete enviado.
	 */
	public static function lembretes( int $condominio_id ): void {
		global $wpdb;
		$limite = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		$t      = condu_table( 'quotas' );
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, fracao_id FROM {$t} WHERE condominio_id = %d AND estado = 'atraso' AND ( lembrete_em IS NULL OR lembrete_em <= %s ) ORDER BY fracao_id ASC, id ASC", $condominio_id, $limite ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$por_fracao = array();
		foreach ( $linhas as $l ) {
			$por_fracao[ (int) $l->fracao_id ][] = (int) $l->id;
		}
		foreach ( $por_fracao as $fracao_id => $qids ) {
			$push     = Emails::lembrete_atraso( $condominio_id, (int) $fracao_id, count( $qids ) ) > 0;
			$enviados = array();
			foreach ( $qids as $qid ) {
				if ( Emails::lembrete_quota( $qid ) || $push ) {
					$enviados[] = $qid;
				}
			}
			if ( $enviados ) {
				$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET lembrete_em = %s WHERE id IN (" . implode( ',', $enviados ) . ')', current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
			}
		}
	}

	/**
	 * Saúde financeira para o painel do condomínio. Filtra o ano e soma em SQL,
	 * sem carregar as quotas de todos os anos.
	 */
	public static function resumo( int $condominio_id, int $ano = 0 ): array {
		global $wpdb;
		$ano = $ano ?: (int) substr( condu_today(), 0, 4 );
		$tq  = condu_table( 'quotas' );
		$tp  = condu_table( 'pagamentos' );
		$td  = condu_table( 'despesas' );
		$tot = $wpdb->get_row( // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->prepare(
				"SELECT SUM(r.valor_total) AS emitido, SUM(r.pago) AS recebido,
					SUM(CASE WHEN r.valor_total > 0 THEN r.pago * r.valor_fcr / r.valor_total ELSE 0 END) AS fcr
				FROM (
					SELECT q.id, q.valor_total, q.valor_fcr, COALESCE(SUM(p.valor), 0) AS pago
					FROM {$tq} q
					LEFT JOIN {$tp} p ON p.quota_id = q.id AND p.estado = 'confirmado'
					WHERE q.condominio_id = %d AND q.periodo LIKE %s AND q.estado <> 'anulada'
					GROUP BY q.id, q.valor_total, q.valor_fcr
				) r", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$condominio_id,
				$ano . '-%'
			)
		);
		$despesas = (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(valor) FROM {$td} WHERE condominio_id = %d AND data BETWEEN %s AND %s", $condominio_id, $ano . '-01-01', $ano . '-12-31' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$emitido  = round( (float) ( $tot->emitido ?? 0 ), 2 );
		$recebido = round( (float) ( $tot->recebido ?? 0 ), 2 );
		return array(
			'ano'        => $ano,
			'emitido'    => $emitido,
			'recebido'   => $recebido,
			'por_cobrar' => round( $emitido - $recebido, 2 ),
			'cobranca'   => $emitido > 0 ? round( $recebido / $emitido * 100, 1 ) : 0,
			'despesas'   => round( $despesas, 2 ),
			'fcr'        => round( (float) ( $tot->fcr ?? 0 ), 2 ),
			'saldo'      => round( $recebido - $despesas, 2 ),
		);
	}
}
