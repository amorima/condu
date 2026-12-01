<?php
/**
 * Emissão de quotas, conta corrente e cobrança (RN11, RN14, RN15, RN17).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Quotas {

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
	 */
	public static function diario(): array {
		$out = array(
			'canais'   => Condominios::aplicar_canais_pendentes(),
			'emitidas' => 0,
			'atraso'   => 0,
			'alertas'  => 0,
		);
		$periodo = substr( condu_today(), 0, 7 );
		foreach ( Db::where( 'condominios', array( 'ativo' => 1 ) ) as $c ) {
			$out['emitidas'] += self::emitir( (int) $c->id, $periodo );
		}
		$out['atraso']  = self::marcar_atrasos();
		$out['alertas'] = self::alertas_90_dias();
		Billing::faturar_mes_anterior();
		Empresas::rever_experiencias();
		// Fica no fim: cada pedido ao Stripe pode demorar até 30 s e, se o Stripe
		// falhar ou o pedido for interrompido, as tarefas acima já correram (RN15).
		$out['stripe'] = self::verificar_pagamentos_stripe();
		return $out;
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
		$soma    = Condominios::soma_permilagem( $condominio_id );
		$dia     = min( 28, max( 1, (int) $cond->dia_vencimento ) );
		$venc    = $periodo . '-' . str_pad( (string) $dia, 2, '0', STR_PAD_LEFT );
		$n       = 0;
		foreach ( $fracoes as $f ) {
			if ( Db::first( 'quotas', array( 'fracao_id' => (int) $f->id, 'periodo' => $periodo ) ) ) {
				continue;
			}
			$v = self::calcular( $cond, $f, count( $fracoes ), $soma );
			Db::insert(
				'quotas',
				array(
					'fracao_id'     => (int) $f->id,
					'condominio_id' => $condominio_id,
					'periodo'       => $periodo,
					'valor_base'    => $v['base'],
					'valor_fcr'     => $v['fcr'],
					'valor_total'   => $v['total'],
					'vencimento'    => $venc,
					'estado'        => $venc < condu_today() ? 'atraso' : 'emitida',
				)
			);
			++$n;
		}
		if ( $n ) {
			Db::log( $condominio_id, 'quotas_emitidas', $periodo . ' · ' . $n );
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
		$total = 0;
		foreach ( Db::where( 'pagamentos', array( 'quota_id' => $quota_id, 'estado' => 'confirmado' ) ) as $p ) {
			$total += (float) $p->valor;
		}
		return round( $total, 2 );
	}

	public static function em_divida( object $q ): float {
		if ( in_array( $q->estado, array( 'paga', 'anulada' ), true ) ) {
			return 0;
		}
		return max( 0, round( (float) $q->valor_total - self::pago( (int) $q->id ), 2 ) );
	}

	/**
	 * Conta corrente: quotas da fração com o valor em dívida.
	 */
	public static function conta_corrente( int $fracao_id ): array {
		$quotas = Db::where( 'quotas', array( 'fracao_id' => $fracao_id ), 'periodo DESC' );
		$divida = 0;
		foreach ( $quotas as $q ) {
			$q->divida = self::em_divida( $q );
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
		$s        = condu_settings();
		$comissao = 'stripe' === $p->origem ? round( (float) $p->valor * (float) $s['comissao_pct'] / 100, 2 ) : 0; // RN16.
		Db::update(
			'pagamentos',
			$pagamento_id,
			array(
				'estado'        => 'confirmado',
				'comissao'      => $comissao,
				'confirmado_em' => condu_now(),
			)
		);
		$q = Db::get( 'quotas', (int) $p->quota_id );
		if ( $q && self::em_divida( $q ) <= 0 ) {
			Db::update( 'quotas', (int) $q->id, array( 'estado' => 'paga', 'paga_em' => condu_now() ) );
			Emails::recibo( (int) $q->id, $pagamento_id );
		}
		Db::log( (int) $p->condominio_id, 'pagamento_confirmado', $p->meio . ' · ' . condu_money( $p->valor ) );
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
	 * Dívida por fração: total e data da quota mais antiga por pagar.
	 */
	public static function devedores( int $condominio_id ): array {
		$out = array();
		foreach ( Db::where( 'quotas', array( 'condominio_id' => $condominio_id, 'estado' => 'atraso' ), 'vencimento ASC' ) as $q ) {
			$d = self::em_divida( $q );
			if ( $d <= 0 ) {
				continue;
			}
			$fid = (int) $q->fracao_id;
			if ( ! isset( $out[ $fid ] ) ) {
				$out[ $fid ] = (object) array(
					'fracao_id'    => $fid,
					'divida'       => 0,
					'mais_antiga'  => $q->vencimento,
					'quotas'       => 0,
				);
			}
			$out[ $fid ]->divida += $d;
			++$out[ $fid ]->quotas;
		}
		foreach ( $out as $o ) {
			$o->dias = (int) floor( ( strtotime( condu_today() ) - strtotime( $o->mais_antiga ) ) / DAY_IN_SECONDS );
		}
		return $out;
	}

	/**
	 * Aviso à empresa quando a dívida se aproxima dos 90 dias (RN17). Considera o IAS
	 * definido nas definições: abaixo desse valor a lei não obriga à ação judicial.
	 */
	public static function alertas_90_dias(): int {
		$s   = condu_settings();
		$ias = (float) $s['ias'];
		$n   = 0;
		foreach ( Db::where( 'condominios', array( 'ativo' => 1 ) ) as $c ) {
			foreach ( self::devedores( (int) $c->id ) as $d ) {
				if ( $d->dias < 75 || ( $ias > 0 && $d->divida < $ias ) ) {
					continue;
				}
				$q = Db::first( 'quotas', array( 'fracao_id' => $d->fracao_id, 'estado' => 'atraso' ), 'vencimento ASC' );
				if ( $q && ! $q->alerta_90 ) {
					Db::update( 'quotas', (int) $q->id, array( 'alerta_90' => 1 ) );
					Emails::alerta_divida( (int) $c->id, $d );
					++$n;
				}
			}
			self::lembretes( (int) $c->id );
		}
		return $n;
	}

	/**
	 * Lembrete aos condóminos digitais, no máximo de 7 em 7 dias por quota.
	 */
	public static function lembretes( int $condominio_id ): void {
		$limite = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		foreach ( Db::where( 'quotas', array( 'condominio_id' => $condominio_id, 'estado' => 'atraso' ) ) as $q ) {
			if ( $q->lembrete_em && $q->lembrete_em > $limite ) {
				continue;
			}
			$f = Db::get( 'fracoes', (int) $q->fracao_id );
			if ( ! $f || 'digital' !== $f->canal ) {
				continue;
			}
			if ( Emails::lembrete_quota( (int) $q->id ) ) {
				Db::update( 'quotas', (int) $q->id, array( 'lembrete_em' => current_time( 'mysql', true ) ) );
			}
		}
	}

	/**
	 * Saúde financeira para o painel do condomínio.
	 */
	public static function resumo( int $condominio_id, int $ano = 0 ): array {
		$ano      = $ano ?: (int) substr( condu_today(), 0, 4 );
		$emitido  = 0;
		$recebido = 0;
		$fcr      = 0;
		foreach ( Db::where( 'quotas', array( 'condominio_id' => $condominio_id ) ) as $q ) {
			if ( (int) substr( $q->periodo, 0, 4 ) !== $ano || 'anulada' === $q->estado ) {
				continue;
			}
			$emitido += (float) $q->valor_total;
			$pago     = self::pago( (int) $q->id );
			$recebido += $pago;
			if ( (float) $q->valor_total > 0 ) {
				$fcr += $pago * ( (float) $q->valor_fcr / (float) $q->valor_total );
			}
		}
		$despesas = 0;
		foreach ( Db::where( 'despesas', array( 'condominio_id' => $condominio_id ) ) as $d ) {
			if ( (int) substr( $d->data, 0, 4 ) === $ano ) {
				$despesas += (float) $d->valor;
			}
		}
		return array(
			'ano'        => $ano,
			'emitido'    => round( $emitido, 2 ),
			'recebido'   => round( $recebido, 2 ),
			'por_cobrar' => round( $emitido - $recebido, 2 ),
			'cobranca'   => $emitido > 0 ? round( $recebido / $emitido * 100, 1 ) : 0,
			'despesas'   => round( $despesas, 2 ),
			'fcr'        => round( $fcr, 2 ),
			'saldo'      => round( $recebido - $despesas, 2 ),
		);
	}
}
