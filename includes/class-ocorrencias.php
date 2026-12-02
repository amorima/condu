<?php
/**
 * Ocorrências, orçamentos, despesas e sinistros (RN18, RN19).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Ocorrencias {

	public const ESTADOS = array(
		'aberta'     => 'Aberta',
		'em_analise' => 'Em análise',
		'orcamentos' => 'A aguardar orçamentos',
		'assembleia' => 'Para assembleia',
		'aprovada'   => 'Aprovada',
		'em_curso'   => 'Em curso',
		'concluida'  => 'Concluída',
		'fechada'    => 'Fechada',
	);

	public const TIPOS = array(
		'corrente'       => 'Conservação corrente',
		'extraordinaria' => 'Conservação extraordinária',
		'inovacao'       => 'Inovação',
	);

	public const PRIORIDADES = array(
		'baixa'   => 'Baixa',
		'normal'  => 'Normal',
		'urgente' => 'Urgente',
	);

	public const RUBRICAS = array(
		'limpeza'      => 'Limpeza',
		'eletricidade' => 'Eletricidade das partes comuns',
		'agua'         => 'Água das partes comuns',
		'elevador'     => 'Manutenção do elevador',
		'seguro'       => 'Seguro do edifício',
		'administracao' => 'Administração',
		'bancarias'    => 'Despesas bancárias',
		'outras'       => 'Outras despesas correntes',
	);

	/** Transições permitidas a partir de cada estado. */
	public static function proximos( object $o ): array {
		$ext = in_array( $o->tipo_obra, array( 'extraordinaria', 'inovacao' ), true );
		$map = array(
			'aberta'     => array( 'em_analise', 'fechada' ),
			'em_analise' => $ext ? array( 'orcamentos', 'fechada' ) : array( 'aprovada', 'orcamentos', 'fechada' ),
			'orcamentos' => $ext ? array( 'assembleia' ) : array( 'aprovada' ),
			'assembleia' => array( 'aprovada', 'fechada' ),
			'aprovada'   => array( 'em_curso' ),
			'em_curso'   => array( 'concluida' ),
			'concluida'  => array( 'fechada', 'em_curso' ),
			'fechada'    => array(),
		);
		return $map[ $o->estado ] ?? array();
	}

	/**
	 * Número de ocorrências por condomínio, sem os estados indicados, contado em
	 * SQL (o painel da empresa percorre todos os condomínios da carteira).
	 *
	 * @param int[]    $ids     Identificadores dos condomínios.
	 * @param string[] $excluir Estados que não contam, por exemplo fechada e concluida.
	 * @return array condominio_id => número de ocorrências.
	 */
	public static function contar_por_condominio( array $ids, array $excluir = array( 'fechada' ) ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t   = condu_table( 'ocorrencias' );
		$sql = "SELECT condominio_id, COUNT(*) AS n FROM {$t} WHERE condominio_id IN (" . implode( ',', $ids ) . ')';
		$est = array_values( array_intersect( array_keys( self::ESTADOS ), $excluir ) );
		if ( $est ) {
			$sql .= " AND estado NOT IN ('" . implode( "','", $est ) . "')";
		}
		$out = array();
		foreach ( (array) $wpdb->get_results( $sql . ' GROUP BY condominio_id' ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$out[ (int) $r->condominio_id ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Ocorrências de um condomínio que não estão fechadas, as mais recentes
	 * primeiro, filtradas e limitadas em SQL.
	 */
	public static function em_curso( int $condominio_id, int $limite = 0 ): array {
		global $wpdb;
		$t   = condu_table( 'ocorrencias' );
		$sql = $wpdb->prepare( "SELECT * FROM {$t} WHERE condominio_id = %d AND estado <> 'fechada' ORDER BY atualizado_em DESC", $condominio_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $limite > 0 ) {
			$sql .= ' LIMIT ' . (int) $limite;
		}
		return (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public static function criar( int $condominio_id, array $d ): int {
		$id = Db::insert(
			'ocorrencias',
			array(
				'condominio_id' => $condominio_id,
				'fracao_id'     => (int) ( $d['fracao_id'] ?? 0 ),
				'autor_user_id' => get_current_user_id(),
				'titulo'        => sanitize_text_field( $d['titulo'] ?? '' ),
				'descricao'     => sanitize_textarea_field( $d['descricao'] ?? '' ),
				'local'         => sanitize_text_field( $d['local'] ?? '' ),
				'prioridade'    => isset( self::PRIORIDADES[ $d['prioridade'] ?? '' ] ) ? $d['prioridade'] : 'normal',
				'tipo_obra'     => 'corrente',
				'estado'        => 'aberta',
				'criado_em'     => condu_now(),
				'atualizado_em' => condu_now(),
			)
		);
		Db::log( $condominio_id, 'ocorrencia_criada', '#' . $id );
		Emails::nova_ocorrencia( $id );
		return $id;
	}

	/**
	 * Orçamentos de proveniências diferentes (fornecedores distintos por NIF ou nome).
	 */
	public static function n_fornecedores( int $ocorrencia_id ): int {
		$keys = array();
		foreach ( Db::where( 'orcamentos', array( 'ocorrencia_id' => $ocorrencia_id ) ) as $o ) {
			$keys[ $o->nif ? 'nif:' . $o->nif : 'nome:' . mb_strtolower( trim( $o->fornecedor ) ) ] = true;
		}
		return count( $keys );
	}

	/**
	 * Muda o estado de uma ocorrência validando as regras.
	 *
	 * @return string Mensagem de erro, ou vazio.
	 */
	public static function mudar_estado( int $id, string $novo, string $nota = '', bool $como_responsavel = false ): string {
		$o = Db::get( 'ocorrencias', $id );
		if ( ! $o ) {
			return 'Ocorrência inexistente.';
		}
		if ( ! in_array( $novo, self::proximos( $o ), true ) ) {
			return 'Esta mudança de estado não é permitida.';
		}
		$ext = in_array( $o->tipo_obra, array( 'extraordinaria', 'inovacao' ), true );
		if ( $ext && 'assembleia' === $novo && self::n_fornecedores( $id ) < 3 && '' === $o->dispensa_orcamentos_ref ) {
			return 'As obras extraordinárias e de inovação precisam de três orçamentos de fornecedores diferentes, salvo dispensa do regulamento ou da assembleia.';
		}
		if ( 'aprovada' === $novo && ! Db::first( 'orcamentos', array( 'ocorrencia_id' => $id, 'escolhido' => 1 ) ) && ( $ext || 'orcamentos' === $o->estado ) ) {
			return 'Escolha o orçamento aprovado antes de avançar.';
		}
		$upd = array(
			'estado'        => $novo,
			'atualizado_em' => condu_now(),
		);
		if ( 'concluida' === $novo && $como_responsavel ) {
			$upd['confirmado_por'] = get_current_user_id();
		}
		Db::update( 'ocorrencias', $id, $upd );
		self::nota( $id, $nota ?: 'Estado alterado para ' . self::ESTADOS[ $novo ] . '.', $novo );
		Db::log( (int) $o->condominio_id, 'ocorrencia_estado', '#' . $id . ' → ' . $novo );
		Emails::estado_ocorrencia( $id );
		return '';
	}

	/**
	 * Acrescenta uma nota ao histórico. As notas internas só aparecem a quem gere
	 * o condomínio e nunca seguem por email.
	 */
	public static function nota( int $id, string $texto, string $estado = '', bool $interna = false ): int {
		return Db::insert(
			'ocorrencia_notas',
			array(
				'ocorrencia_id' => $id,
				'user_id'       => get_current_user_id(),
				'texto'         => sanitize_textarea_field( $texto ),
				'estado_novo'   => $estado,
				'interna'       => $interna ? 1 : 0,
				'criado_em'     => condu_now(),
			)
		);
	}

	/**
	 * Histórico de uma ocorrência por ordem cronológica, com as notas internas só
	 * quando $internas for true (quem gere o condomínio).
	 */
	public static function notas( int $id, bool $internas = false ): array {
		$where = array( 'ocorrencia_id' => $id );
		if ( ! $internas ) {
			$where['interna'] = 0;
		}
		return Db::where( 'ocorrencia_notas', $where, 'criado_em ASC, id ASC' );
	}

	/**
	 * Quem reportou a ocorrência ou é condómino da fração dela, enquanto for
	 * condómino do prédio. Pode abrir os anexos que não estão no arquivo (RN23).
	 */
	public static function e_interveniente( object $o, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		$cid     = (int) $o->condominio_id;
		if ( ! $user_id || ! Access::e_condomino_de( $cid, $user_id ) ) {
			return false;
		}
		return (int) $o->autor_user_id === $user_id || ( $o->fracao_id && Access::e_dono_fracao( (int) $o->fracao_id, $user_id ) );
	}

	/** A ocorrência deu origem a um sinistro. */
	public static function tem_sinistro( object $o ): bool {
		return Db::count( 'sinistros', array( 'ocorrencia_id' => (int) $o->id ) ) > 0;
	}

	/**
	 * Área de permissão com que a empresa trata a ocorrência (Equipa::AREAS):
	 * ocorrências ou, se a ocorrência tiver sinistro e o funcionário só gerir
	 * sinistros, sinistros.
	 */
	public static function area( object $o ): string {
		$cid = (int) $o->condominio_id;
		if ( ! Access::pode_area( 'ocorrencias', $cid, 'gerir' ) && Access::pode_area( 'sinistros', $cid, 'gerir' ) && self::tem_sinistro( $o ) ) {
			return 'sinistros';
		}
		return 'ocorrencias';
	}

	/**
	 * Pode abrir a ficha da ocorrência: os condóminos do prédio (RN23) e, na
	 * empresa, quem vê as ocorrências ou, se tiver sinistro, os sinistros.
	 */
	public static function pode_ver( object $o ): bool {
		$cid = (int) $o->condominio_id;
		if ( Access::pode_gerir( $cid ) ) {
			return Access::pode_area( 'ocorrencias', $cid ) || ( Access::pode_area( 'sinistros', $cid ) && self::tem_sinistro( $o ) ) || Access::e_condomino_de( $cid );
		}
		return Access::e_condomino_de( $cid );
	}

	/**
	 * Pode acrescentar notas e anexos: a empresa com escrita, quem reportou, os
	 * condóminos da fração da ocorrência e o responsável de prédio (RN09). Os
	 * restantes vizinhos só leem.
	 */
	public static function pode_comentar( object $o ): bool {
		$cid = (int) $o->condominio_id;
		if ( Access::pode_gerir( $cid ) ) {
			return Access::pode_escrever( $cid, self::area( $o ) );
		}
		if ( ! Access::e_condomino_de( $cid ) ) {
			return false;
		}
		return self::e_interveniente( $o ) || Access::e_responsavel( $cid );
	}

	public static function classificar( int $id, string $tipo, string $dispensa ): void {
		if ( ! isset( self::TIPOS[ $tipo ] ) ) {
			return;
		}
		Db::update(
			'ocorrencias',
			$id,
			array(
				'tipo_obra'               => $tipo,
				'dispensa_orcamentos_ref' => sanitize_text_field( $dispensa ),
				'atualizado_em'           => condu_now(),
			)
		);
	}

	public static function escolher_orcamento( int $orcamento_id ): void {
		$o = Db::get( 'orcamentos', $orcamento_id );
		if ( ! $o ) {
			return;
		}
		global $wpdb;
		$wpdb->update( condu_table( 'orcamentos' ), array( 'escolhido' => 0 ), array( 'ocorrencia_id' => (int) $o->ocorrencia_id ) );
		Db::update( 'orcamentos', $orcamento_id, array( 'escolhido' => 1 ) );
	}

	/**
	 * Lança uma despesa. Tem de estar ligada a uma ocorrência, contrato ou rubrica (RN18).
	 *
	 * @return int|\WP_Error
	 */
	public static function despesa( int $condominio_id, array $d ) {
		$ocorrencia = (int) ( $d['ocorrencia_id'] ?? 0 );
		$contrato   = sanitize_text_field( $d['contrato'] ?? '' );
		$rubrica    = sanitize_key( $d['rubrica'] ?? '' );
		if ( ! $ocorrencia && '' === $contrato && ! isset( self::RUBRICAS[ $rubrica ] ) ) {
			return new \WP_Error( 'condu', 'A despesa tem de estar ligada a uma ocorrência, a um contrato ou a uma rubrica do orçamento.' );
		}
		if ( $ocorrencia ) {
			$o = Db::get( 'ocorrencias', $ocorrencia );
			if ( ! $o || (int) $o->condominio_id !== $condominio_id ) {
				return new \WP_Error( 'condu', 'A ocorrência indicada não pertence a este condomínio.' );
			}
		}
		$valor = (float) str_replace( ',', '.', (string) ( $d['valor'] ?? 0 ) );
		if ( $valor <= 0 ) {
			return new \WP_Error( 'condu', 'Indique o valor da despesa.' );
		}
		$id = Db::insert(
			'despesas',
			array(
				'condominio_id' => $condominio_id,
				'descricao'     => sanitize_text_field( $d['descricao'] ?? '' ),
				'fornecedor'    => sanitize_text_field( $d['fornecedor'] ?? '' ),
				'valor'         => round( $valor, 2 ),
				'data'          => preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $d['data'] ?? '' ) ) ? $d['data'] : condu_today(),
				'ocorrencia_id' => $ocorrencia,
				'contrato'      => $contrato,
				'rubrica'       => isset( self::RUBRICAS[ $rubrica ] ) ? $rubrica : '',
				'fundo'         => 'fcr' === ( $d['fundo'] ?? '' ) ? 'fcr' : 'corrente',
				'documento_id'  => (int) ( $d['documento_id'] ?? 0 ),
				'criado_em'     => condu_now(),
			)
		);
		Db::log( $condominio_id, 'despesa', condu_money( $valor ) );
		return $id;
	}

	public const SINISTRO_ESTADOS = array(
		'participado' => 'Participado',
		'peritagem'   => 'Peritagem',
		'aceite'      => 'Aceite',
		'recusado'    => 'Recusado',
		'indemnizado' => 'Indemnizado',
		'fechado'     => 'Fechado',
	);
}
