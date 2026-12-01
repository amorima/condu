<?php
/**
 * Faturação da plataforma à empresa: subscrição por escalões e comissão (RN03, RN16).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Billing {

	public static function init(): void {}

	/**
	 * Subscrição mensal. Cada escalão aplica-se só às frações que nele cabem,
	 * com o mínimo mensal por empresa.
	 */
	public static function subscricao( int $fracoes ): float {
		$s        = condu_settings();
		$restante = $fracoes;
		$anterior = 0;
		$total    = 0;
		foreach ( (array) $s['escaloes'] as $e ) {
			if ( $restante <= 0 ) {
				break;
			}
			$ate   = (int) $e['ate'];
			$cabem = $ate > 0 ? min( $restante, $ate - $anterior ) : $restante;
			$total += $cabem * (float) $e['preco'];
			$restante -= $cabem;
			$anterior  = $ate;
		}
		return round( max( (float) $s['minimo_mensal'], $total ), 2 );
	}

	public static function fracoes_ativas( int $empresa_id ): int {
		$n = 0;
		foreach ( Db::where( 'condominios', array( 'empresa_id' => $empresa_id, 'ativo' => 1 ) ) as $c ) {
			$n += count( Condominios::fracoes( (int) $c->id ) );
		}
		return $n;
	}

	/**
	 * Comissão de 0,5 % sobre as quotas pagas online no período (RN16).
	 */
	public static function comissao( int $empresa_id, string $periodo ): float {
		global $wpdb;
		$ids = array_map( static fn( $c ) => (int) $c->id, Db::where( 'condominios', array( 'empresa_id' => $empresa_id ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$t   = condu_table( 'pagamentos' );
		$in  = implode( ',', array_map( 'intval', $ids ) );
		$sum = $wpdb->get_var( $wpdb->prepare( "SELECT SUM(comissao) FROM {$t} WHERE origem = 'stripe' AND estado = 'confirmado' AND condominio_id IN ({$in}) AND confirmado_em LIKE %s", $wpdb->esc_like( $periodo ) . '%' ) ); // phpcs:ignore
		return round( (float) $sum, 2 );
	}

	public static function faturar( int $empresa_id, string $periodo ): int {
		$e = Db::get( 'empresas', $empresa_id );
		if ( ! $e || Db::first( 'faturas', array( 'empresa_id' => $empresa_id, 'periodo' => $periodo ) ) ) {
			return 0;
		}
		$n     = self::fracoes_ativas( $empresa_id );
		$sub   = 'experiencia' === $e->estado || 'cancelada' === $e->estado ? 0 : self::subscricao( $n );
		if ( 'anual' === $e->plano && 'ativa' === $e->estado ) {
			$sub = 0; // O plano anual é faturado de uma vez, equivalente a dez meses.
		}
		$com   = self::comissao( $empresa_id, $periodo );
		return Db::insert(
			'faturas',
			array(
				'empresa_id'       => $empresa_id,
				'periodo'          => $periodo,
				'fracoes_ativas'   => $n,
				'valor_subscricao' => $sub,
				'valor_comissao'   => $com,
				'valor_total'      => round( $sub + $com, 2 ),
				'estado'           => 'emitida',
				'criado_em'        => condu_now(),
			)
		);
	}

	public static function faturar_mes_anterior(): void {
		$periodo = wp_date( 'Y-m', strtotime( 'first day of last month', current_time( 'timestamp' ) ) );
		foreach ( Db::where( 'empresas', array() ) as $e ) {
			self::faturar( (int) $e->id, $periodo );
		}
	}

	public static function anual( int $fracoes ): float {
		return round( self::subscricao( $fracoes ) * 10, 2 );
	}
}
