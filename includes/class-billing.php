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

	/**
	 * Frações ativas dos condomínios ativos da empresa, contadas numa só consulta.
	 */
	public static function fracoes_ativas( int $empresa_id ): int {
		return self::fracoes_ativas_por_empresa( array( $empresa_id ) )[ $empresa_id ] ?? 0;
	}

	/**
	 * Frações ativas de várias empresas numa só consulta (lista de empresas no
	 * wp-admin e faturação mensal).
	 *
	 * @param int[] $ids Identificadores das empresas; vazio para todas.
	 * @return array empresa_id => número de frações ativas.
	 */
	public static function fracoes_ativas_por_empresa( array $ids = array() ): array {
		global $wpdb;
		$tf  = condu_table( 'fracoes' );
		$tc  = condu_table( 'condominios' );
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$sql = "SELECT c.empresa_id, COUNT(f.id) AS n FROM {$tf} f INNER JOIN {$tc} c ON c.id = f.condominio_id WHERE f.ativa = 1 AND c.ativo = 1";
		if ( $ids ) {
			$sql .= ' AND c.empresa_id IN (' . implode( ',', $ids ) . ')';
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( $sql . ' GROUP BY c.empresa_id' ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $r->empresa_id ] = (int) $r->n;
		}
		return $out;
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
