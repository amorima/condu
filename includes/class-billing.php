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

	/**
	 * Comissão de várias empresas num período, numa só consulta agrupada por
	 * empresa (RN16). Mesmas regras de comissao(): pagamentos do Stripe
	 * confirmados no período, em qualquer condomínio da empresa.
	 *
	 * @param string $periodo Mês no formato AAAA-MM.
	 * @param int[]  $ids     Identificadores das empresas; vazio para todas.
	 * @return array empresa_id => comissão.
	 */
	public static function comissao_por_empresa( string $periodo, array $ids = array() ): array {
		global $wpdb;
		$tp  = condu_table( 'pagamentos' );
		$tc  = condu_table( 'condominios' );
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$sql = "SELECT c.empresa_id, SUM(p.comissao) AS v FROM {$tp} p INNER JOIN {$tc} c ON c.id = p.condominio_id WHERE p.origem = 'stripe' AND p.estado = 'confirmado' AND p.confirmado_em LIKE %s";
		if ( $ids ) {
			$sql .= ' AND c.empresa_id IN (' . implode( ',', $ids ) . ')';
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql . ' GROUP BY c.empresa_id', $wpdb->esc_like( $periodo ) . '%' ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $r->empresa_id ] = round( (float) $r->v, 2 );
		}
		return $out;
	}

	/**
	 * Número de condomínios de cada empresa (ativos ou não, como na lista de
	 * empresas do wp-admin), numa só consulta.
	 *
	 * @param int[] $ids Identificadores das empresas; vazio para todas.
	 * @return array empresa_id => número de condomínios.
	 */
	public static function condominios_por_empresa( array $ids = array() ): array {
		global $wpdb;
		$tc  = condu_table( 'condominios' );
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$sql = "SELECT empresa_id, COUNT(*) AS n FROM {$tc}";
		if ( $ids ) {
			$sql .= ' WHERE empresa_id IN (' . implode( ',', $ids ) . ')';
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( $sql . ' GROUP BY empresa_id' ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $r->empresa_id ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Subscrição a faturar à empresa no mês, com as regras de faturar(): sem
	 * subscrição em experiência nem depois de cancelada (RN02, RN04), e o plano
	 * anual ativo não entra na fatura mensal, porque se fatura de uma vez.
	 *
	 * Decisão em aberto: uma conta em consulta (experiência terminada sem
	 * subscrever) paga o escalão ou o mínimo mensal, regra que já existia em
	 * faturar(). A RN02 diz «depois só consulta»; se o grupo decidir que a conta
	 * em consulta não paga, junta 'consulta' à primeira condição e dá-lhe um
	 * motivo em sem_subscricao_motivo().
	 *
	 * @param object $e       Linha da tabela empresas (estado e plano).
	 * @param int    $fracoes Frações ativas da empresa.
	 */
	public static function subscricao_do_mes( object $e, int $fracoes ): float {
		if ( 'experiencia' === $e->estado || 'cancelada' === $e->estado ) {
			return 0.0;
		}
		if ( 'anual' === $e->plano && 'ativa' === $e->estado ) {
			return 0.0; // O plano anual é faturado de uma vez, equivalente a dez meses.
		}
		return self::subscricao( $fracoes ); // RN03.
	}

	/**
	 * Porque é que a empresa não paga subscrição no mês (subscricao_do_mes()),
	 * em texto para a interface. Vazio quando paga.
	 *
	 * @param object $e Linha da tabela empresas (estado e plano).
	 */
	public static function sem_subscricao_motivo( object $e ): string {
		if ( 'experiencia' === $e->estado ) {
			return 'Em experiência, sem subscrição';
		}
		if ( 'cancelada' === $e->estado ) {
			return 'Cancelada, sem subscrição';
		}
		if ( 'anual' === $e->plano && 'ativa' === $e->estado ) {
			return 'Plano anual, faturado de uma vez';
		}
		return '';
	}

	/**
	 * Totais de várias empresas no período, com um número fixo de consultas
	 * (três), seja qual for o número de empresas: condomínios, frações ativas,
	 * subscrição a faturar (RN03) e comissão das quotas pagas online (RN16).
	 * Só totais: nenhum dado de condóminos.
	 *
	 * @param object[] $empresas Linhas da tabela empresas.
	 * @param string   $periodo  Mês no formato AAAA-MM.
	 * @return array empresa_id => array( condominios, fracoes, subscricao, comissao, total ).
	 */
	public static function totais_por_empresa( array $empresas, string $periodo ): array {
		$ids = array_map( static fn( $e ) => (int) $e->id, $empresas );
		if ( ! $ids ) {
			return array();
		}
		$conds = self::condominios_por_empresa( $ids );
		$fr    = self::fracoes_ativas_por_empresa( $ids );
		$com   = self::comissao_por_empresa( $periodo, $ids );
		$out   = array();
		foreach ( $empresas as $e ) {
			$id         = (int) $e->id;
			$n          = $fr[ $id ] ?? 0;
			$sub        = self::subscricao_do_mes( $e, $n );
			$c          = $com[ $id ] ?? 0.0;
			$out[ $id ] = array(
				'condominios' => $conds[ $id ] ?? 0,
				'fracoes'     => $n,
				'subscricao'  => $sub,
				'comissao'    => $c,
				'total'       => round( $sub + $c, 2 ),
			);
		}
		return $out;
	}

	public static function faturar( int $empresa_id, string $periodo ): int {
		$e = Db::get( 'empresas', $empresa_id );
		if ( ! $e || Db::first( 'faturas', array( 'empresa_id' => $empresa_id, 'periodo' => $periodo ) ) ) {
			return 0;
		}
		$n     = self::fracoes_ativas( $empresa_id );
		$sub   = self::subscricao_do_mes( $e, $n );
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
