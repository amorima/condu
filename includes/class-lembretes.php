<?php
/**
 * Lembretes por notificação push da tarefa diária (condu_diario).
 *
 * - Cada lembrete usa uma janela de um dia exato (amanhã, daqui a N dias), por
 *   isso o mesmo objeto só cai na janela num dia.
 * - Para não repetir quando a tarefa corre à mão em CONDU › Definições, a
 *   opção condu_lembretes_dia (sem autoload) guarda o dia em que já correu.
 *   Se o cron falhar um dia, os lembretes desse dia perdem-se.
 * - Só nos condomínios em serviço (empresas em experiência ou ativas), com
 *   tudo filtrado em SQL e com LIMIT, por causa dos 128 MB de memória.
 * - Os textos não levam valores, nomes nem frações; os avisos à equipa que
 *   pedem uma ação vão só a quem gere a área.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Lembretes {

	/** Opção com o último dia em que os lembretes saíram. */
	private const OPCAO = 'condu_lembretes_dia';

	/** Linhas lidas por lembrete, no máximo. */
	private const LIMITE = 500;

	/**
	 * Envia os lembretes do dia, uma só vez por dia.
	 *
	 * @param int[]|null $servico Condomínios em serviço (Quotas::condominios_em_servico()).
	 * @return int Avisos postos na fila.
	 */
	public static function diario( ?array $servico = null ): int {
		if ( ! Push::ativa() ) {
			return 0;
		}
		$hoje = condu_today();
		if ( get_option( self::OPCAO ) === $hoje ) {
			return 0;
		}
		update_option( self::OPCAO, $hoje, false );
		$servico = array_values( array_unique( array_filter( array_map( 'intval', null === $servico ? Quotas::condominios_em_servico() : $servico ) ) ) );
		$n       = 0;
		if ( $servico ) {
			$n += self::assembleias_amanha( $servico );
			$n += self::reservas_amanha( $servico );
			$n += self::prazos_declaracoes( $servico );
			$n += self::ultimo_dia_convocar( $servico );
			$n += self::atas_por_arquivar( $servico );
		}
		$n += self::experiencias_a_terminar();
		return $n;
	}

	/** Dia a $n dias de hoje (negativo para trás), no formato AAAA-MM-DD. */
	private static function dia( int $n ): string {
		return gmdate( 'Y-m-d', (int) strtotime( condu_today() . ' 00:00:00 UTC' ) + $n * DAY_IN_SECONDS );
	}

	/** Início e fim (exclusivo) de um dia, para comparar com colunas datetime na hora local. */
	private static function janela( int $n ): array {
		return array( self::dia( $n ) . ' 00:00:00', self::dia( $n + 1 ) . ' 00:00:00' );
	}

	/** Lista de IDs para IN (), só inteiros. */
	private static function in( array $ids ): string {
		return implode( ',', array_map( 'intval', $ids ) );
	}

	/**
	 * Assembleia amanhã: os condóminos convocados que continuam ativos, um
	 * aviso por assembleia.
	 */
	private static function assembleias_amanha( array $servico ): int {
		global $wpdb;
		$ta = condu_table( 'assembleias' );
		$tv = condu_table( 'convocatorias' );
		$tc = condu_table( 'condominos' );
		$tf = condu_table( 'fracoes' );
		$in = self::in( $servico );
		list( $de, $ate ) = self::janela( 1 );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT a.id, a.condominio_id, c.user_id FROM {$ta} a INNER JOIN {$tv} v ON v.assembleia_id = a.id INNER JOIN {$tc} c ON c.id = v.condomino_id AND c.ativo = 1 AND c.user_id > 0 INNER JOIN {$tf} f ON f.id = c.fracao_id AND f.ativa = 1 WHERE a.estado = 'convocada' AND a.condominio_id IN ({$in}) AND a.data >= %s AND a.data < %s ORDER BY a.id ASC LIMIT %d", $de, $ate, self::LIMITE * 10 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$por  = array();
		foreach ( $rows as $r ) {
			$por[ (int) $r->id ]['c']   = (int) $r->condominio_id;
			$por[ (int) $r->id ]['u'][] = (int) $r->user_id;
		}
		$n = 0;
		foreach ( $por as $id => $a ) {
			$n += Push::enviar( $a['u'], 'assembleias', 'Assembleia amanhã', 'Tem uma assembleia do condomínio amanhã.', Emails::url_condomino( 'assembleias', $a['c'] ), 'assembleia-' . $id );
		}
		return $n;
	}

	/**
	 * Reserva de um espaço comum amanhã: quem reservou, enquanto for condómino
	 * ativo da fração da reserva.
	 */
	private static function reservas_amanha( array $servico ): int {
		global $wpdb;
		$tr = condu_table( 'reservas' );
		$te = condu_table( 'espacos' );
		$tc = condu_table( 'condominos' );
		$tf = condu_table( 'fracoes' );
		$in = self::in( $servico );
		list( $de, $ate ) = self::janela( 1 );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT r.id, e.condominio_id, r.user_id FROM {$tr} r INNER JOIN {$te} e ON e.id = r.espaco_id INNER JOIN {$tc} c ON c.fracao_id = r.fracao_id AND c.user_id = r.user_id AND c.ativo = 1 INNER JOIN {$tf} f ON f.id = r.fracao_id AND f.ativa = 1 WHERE r.estado = 'confirmado' AND r.user_id > 0 AND e.condominio_id IN ({$in}) AND r.inicio >= %s AND r.inicio < %s ORDER BY r.id ASC LIMIT %d", $de, $ate, self::LIMITE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$n    = 0;
		foreach ( $rows as $r ) {
			$n += Push::enviar( array( (int) $r->user_id ), 'reservas', 'Reserva amanhã', 'Tem uma reserva de um espaço comum amanhã.', Emails::url_condomino( 'reservas', (int) $r->condominio_id ), 'reserva-' . (int) $r->id );
		}
		return $n;
	}

	/**
	 * Prazo da declaração de encargos (RN20, dez dias): dois dias antes e no
	 * próprio dia, a quem gere os documentos.
	 */
	private static function prazos_declaracoes( array $servico ): int {
		global $wpdb;
		$td   = condu_table( 'declaracoes' );
		$in   = self::in( $servico );
		$hoje = self::dia( 0 );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, condominio_id, prazo FROM {$td} WHERE estado = 'pendente' AND condominio_id IN ({$in}) AND prazo IN (%s, %s) ORDER BY id ASC LIMIT %d", $hoje, self::dia( 2 ), self::LIMITE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$n    = 0;
		foreach ( $rows as $r ) {
			$cid   = (int) $r->condominio_id;
			$texto = substr( (string) $r->prazo, 0, 10 ) === $hoje ? 'O prazo de uma declaração de encargos termina hoje.' : 'Uma declaração de encargos tem de ser emitida em dois dias.';
			$n    += Push::enviar( self::equipa( $cid, 'documentos' ), 'documentos', 'Prazo de declaração a terminar', $texto, self::url_empresa( $cid, 'documentos' ), 'declaracao-' . (int) $r->id );
		}
		return $n;
	}

	/**
	 * Último dia para convocar com a antecedência legal (Código Civil, art.
	 * 1432.º): assembleias ainda por convocar daqui a ANTECEDENCIA_DIAS + 1 dias.
	 */
	private static function ultimo_dia_convocar( array $servico ): int {
		global $wpdb;
		$ta = condu_table( 'assembleias' );
		$in = self::in( $servico );
		list( $de, $ate ) = self::janela( Assembleias::ANTECEDENCIA_DIAS + 1 );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, condominio_id FROM {$ta} WHERE estado = 'agendada' AND condominio_id IN ({$in}) AND data >= %s AND data < %s ORDER BY id ASC LIMIT %d", $de, $ate, self::LIMITE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$n    = 0;
		foreach ( $rows as $r ) {
			$cid = (int) $r->condominio_id;
			$n  += Push::enviar( self::equipa( $cid, 'assembleias' ), 'assembleias', 'Convocatórias por enviar', 'Amanhã é o último dia para convocar uma assembleia com a antecedência legal.', self::url_empresa( $cid, 'assembleias' ), 'assembleia-' . (int) $r->id );
		}
		return $n;
	}

	/**
	 * Ata por arquivar (RN21): assembleias convocadas há sete dias que ainda não
	 * têm ata.
	 */
	private static function atas_por_arquivar( array $servico ): int {
		global $wpdb;
		$ta = condu_table( 'assembleias' );
		$in = self::in( $servico );
		list( $de, $ate ) = self::janela( -7 );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, condominio_id FROM {$ta} WHERE estado = 'convocada' AND ata_documento_id = 0 AND condominio_id IN ({$in}) AND data >= %s AND data < %s ORDER BY id ASC LIMIT %d", $de, $ate, self::LIMITE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$n    = 0;
		foreach ( $rows as $r ) {
			$cid = (int) $r->condominio_id;
			$n  += Push::enviar( self::equipa( $cid, 'assembleias' ), 'assembleias', 'Ata por arquivar', 'Uma assembleia realizada ainda não tem a ata arquivada.', self::url_empresa( $cid, 'assembleias' ), 'assembleia-' . (int) $r->id );
		}
		return $n;
	}

	/** Experiência a terminar (RN02): sete dias antes e na véspera, ao titular. */
	private static function experiencias_a_terminar(): int {
		global $wpdb;
		$te   = condu_table( 'empresas' );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, owner_user_id FROM {$te} WHERE estado = 'experiencia' AND owner_user_id > 0 AND trial_ends IN (%s, %s) ORDER BY id ASC LIMIT %d", self::dia( 7 ), self::dia( 1 ), self::LIMITE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$n    = 0;
		foreach ( $rows as $e ) {
			$n += Empresas::avisar_titular( $e, 'Experiência a terminar', 'A experiência gratuita termina em breve.' );
		}
		return $n;
	}

	/**
	 * Quem gere a área no condomínio (titular e funcionários com gerir), com
	 * cache durante a corrida: vários avisos do mesmo condomínio não repetem as
	 * consultas.
	 *
	 * @return int[]
	 */
	private static function equipa( int $condominio_id, string $area ): array {
		static $cache = array();
		$k = $condominio_id . ':' . $area;
		if ( ! isset( $cache[ $k ] ) ) {
			$cache[ $k ] = Push::equipa( $condominio_id, $area, 'gerir' );
		}
		return $cache[ $k ];
	}

	/** Separador do condomínio na área da empresa. */
	private static function url_empresa( int $condominio_id, string $tab ): string {
		return condu_url(
			array(
				'vista' => 'condominio',
				'c'     => $condominio_id,
				'tab'   => $tab,
			)
		);
	}
}
