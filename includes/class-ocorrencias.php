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
		Emails::estado_ocorrencia( $id, 'concluida' === $novo && $como_responsavel );
		return '';
	}

	/**
	 * Acrescenta uma nota ao histórico. As notas internas só aparecem a quem gere
	 * o condomínio e nunca seguem por email. Só grava: os avisos de uma nota
	 * escrita por alguém saem de comentar(), porque nota() também serve a
	 * mudança de estado e o anexo da criação.
	 *
	 * @param int $resposta_a Nota da mesma ocorrência a que esta responde (validada em comentar()).
	 * @param int $user_id    Autor (por omissão, o utilizador da sessão).
	 */
	public static function nota( int $id, string $texto, string $estado = '', bool $interna = false, int $resposta_a = 0, int $user_id = 0 ): int {
		return Db::insert(
			'ocorrencia_notas',
			array(
				'ocorrencia_id' => $id,
				'user_id'       => $user_id ?: get_current_user_id(),
				'texto'         => sanitize_textarea_field( $texto ),
				'estado_novo'   => $estado,
				'interna'       => $interna ? 1 : 0,
				'resposta_a'    => max( 0, $resposta_a ),
				'criado_em'     => condu_now(),
			)
		);
	}

	/** Linha de anexo que o servidor junta ao texto de uma nota. */
	private const LINHA_ANEXO = '/^Anexo: documento #\d+$/m';

	/** Texto de uma nota sem as linhas de anexo (o que o autor escreveu). */
	public static function sem_anexos( string $texto ): string {
		return trim( (string) preg_replace( '/\n{3,}/', "\n\n", (string) preg_replace( self::LINHA_ANEXO, '', str_replace( "\r", '', $texto ) ) ) );
	}

	/**
	 * Linhas de anexo de uma nota («Anexo: documento #N»), pela ordem do texto.
	 *
	 * @return string[]
	 */
	public static function linhas_anexo( string $texto ): array {
		preg_match_all( self::LINHA_ANEXO, str_replace( "\r", '', $texto ), $m );
		return $m[0];
	}

	/**
	 * Nota da ocorrência a que o utilizador da sessão pode responder: da mesma
	 * ocorrência, não apagada e visível a quem responde. Uma nota interna só a
	 * vê quem gere, e a resposta a uma nota interna é também interna: só quem
	 * pode escrever notas internas (escrita na área da ocorrência) lhe responde.
	 */
	public static function nota_para_resposta( object $o, int $nota_id ): ?object {
		$n = $nota_id ? Db::get( 'ocorrencia_notas', $nota_id ) : null;
		if ( ! $n || (int) $n->ocorrencia_id !== (int) $o->id || ! empty( $n->apagado_em ) ) {
			return null;
		}
		if ( (int) $n->interna && ! Access::pode_escrever( (int) $o->condominio_id, self::area( $o ) ) ) {
			return null;
		}
		return $n;
	}

	/**
	 * Nota escrita por uma pessoa na ficha da ocorrência, com os avisos push.
	 * As permissões de quem escreve (pode_comentar, participação, notas
	 * internas) verificam-se na ação; aqui valida-se a resposta e o texto.
	 *
	 * @param string $texto      Texto já com as linhas de anexo juntas pelo servidor.
	 * @param bool   $interna    Nota interna. A resposta a uma nota interna é sempre interna.
	 * @param int    $resposta_a Nota a que responde, ou 0.
	 * @param int    $user       Autor (por omissão, o utilizador da sessão).
	 * @return int|\WP_Error ID da nota nova.
	 */
	public static function comentar( int $id, string $texto, bool $interna = false, int $resposta_a = 0, int $user = 0 ) {
		$user = $user ?: get_current_user_id();
		$o    = Db::get( 'ocorrencias', $id );
		if ( ! $o || ! $user ) {
			return new \WP_Error( 'condu', 'Ocorrência inexistente.' );
		}
		$orig = null;
		if ( $resposta_a ) {
			$orig = self::nota_para_resposta( $o, $resposta_a );
			if ( ! $orig ) {
				return new \WP_Error( 'condu', 'Não é possível responder a essa nota. Pode ter sido apagada.' );
			}
			// Uma resposta pública mostraria aos condóminos a nota interna citada.
			$interna = $interna || (int) $orig->interna;
		}
		$texto = trim( sanitize_textarea_field( $texto ) );
		if ( '' === $texto ) {
			return new \WP_Error( 'condu', 'Escreva a nota ou junte um ficheiro.', array( 'campo' => 'texto' ) );
		}
		if ( mb_strlen( self::sem_anexos( $texto ) ) > Comunicacao::TEXTO_MAX ) {
			return new \WP_Error( 'condu', 'A nota é demasiado longa. O máximo é de ' . Comunicacao::TEXTO_MAX . ' caracteres.', array( 'campo' => 'texto' ) );
		}
		$nid = self::nota( $id, $texto, '', $interna, $orig ? (int) $orig->id : 0, $user );
		if ( ! $nid ) {
			return new \WP_Error( 'condu', 'Não foi possível guardar a nota. Tente de novo.' );
		}
		self::avisar_nota( $o, $nid, $interna, $orig, $user );
		return $nid;
	}

	/**
	 * Avisos push de uma nota nova (tipo ocorrencias, um aviso por ocorrência
	 * no aparelho). Os textos não levam valores, nomes nem frações.
	 * - Resposta: o autor da nota original recebe «Nova resposta», se ainda
	 *   acompanhar a ocorrência (e, numa nota interna, se for da equipa), e sai
	 *   da lista geral.
	 * - Nota pública: quem acompanha a ocorrência (destinatarios()), sem o autor.
	 * - Nota interna sem ser resposta: não avisa ninguém.
	 */
	private static function avisar_nota( object $o, int $nota_id, bool $interna, ?object $orig, int $autor ): void {
		$todos = array_values( array_diff( self::destinatarios( $o, $interna ), array( $autor ) ) );
		$url   = Emails::url_ocorrencia( $o ) . '#n-' . $nota_id;
		$tag   = 'ocorrencia-' . (int) $o->id;
		if ( $orig ) {
			$de = (int) $orig->user_id;
			if ( $de && $de !== $autor && in_array( $de, $todos, true ) ) {
				Push::enviar( array( $de ), 'ocorrencias', 'Nova resposta', 'Responderam a uma nota sua numa ocorrência.', $url, $tag );
			}
			$todos = array_values( array_diff( $todos, array( $de ) ) );
		}
		if ( ! $interna && $todos ) {
			Push::enviar( $todos, 'ocorrencias', 'Nova nota numa ocorrência', 'Há uma nota nova numa ocorrência que acompanha.', $url, $tag );
		}
	}

	/**
	 * Quem acompanha a ocorrência, para os avisos das notas:
	 * - a equipa da empresa com a área das ocorrências e, se houver sinistro,
	 *   também a dos sinistros (equipa());
	 * - numa nota pública, também o lado dos condóminos (acompanham()).
	 * Uma nota interna só vai à equipa.
	 *
	 * @return int[]
	 */
	public static function destinatarios( object $o, bool $interna ): array {
		$ids = self::equipa( $o );
		if ( ! $interna ) {
			$ids = array_merge( $ids, self::acompanham( $o ) );
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Equipa da empresa que trata a ocorrência: a área das ocorrências e, se
	 * houver sinistro, também a dos sinistros (Push::equipa respeita o âmbito).
	 * Com $nivel gerir, só quem pode agir.
	 *
	 * @param string $nivel ver ou gerir.
	 * @return int[]
	 */
	public static function equipa( object $o, string $nivel = 'ver' ): array {
		$cid = (int) $o->condominio_id;
		$ids = Push::equipa( $cid, 'ocorrencias', $nivel );
		if ( self::tem_sinistro( $o ) ) {
			$ids = array_merge( $ids, Push::equipa( $cid, 'sinistros', $nivel ) );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Lado dos condóminos de quem acompanha a ocorrência: quem reportou, os
	 * condóminos atuais da fração e quem já escreveu notas públicas, se ainda
	 * forem condóminos ativos do prédio. Só os intervenientes e o responsável
	 * de prédio comentam, por isso a lista não chega a outros vizinhos (RN23).
	 * Consultas agregadas, sem uma por pessoa.
	 *
	 * @return int[]
	 */
	public static function acompanham( object $o ): array {
		global $wpdb;
		$cid  = (int) $o->condominio_id;
		$ids  = (int) $o->fracao_id ? Push::condomino_da_fracao( (int) $o->fracao_id ) : array();
		$tn   = condu_table( 'ocorrencia_notas' );
		$cand = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$tn} WHERE ocorrencia_id = %d AND interna = 0 LIMIT 200", (int) $o->id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$cand[] = (int) $o->autor_user_id;
		$cand   = array_values( array_unique( array_filter( $cand ) ) );
		if ( $cand ) {
			$tc  = condu_table( 'condominos' );
			$tf  = condu_table( 'fracoes' );
			$ids = array_merge( $ids, array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT c.user_id FROM {$tc} c JOIN {$tf} f ON f.id = c.fracao_id WHERE f.condominio_id = %d AND f.ativa = 1 AND c.ativo = 1 AND c.user_id IN (" . implode( ',', $cand ) . ')', $cid ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * Altera o texto de uma nota do utilizador da sessão, só dentro do prazo
	 * (Comunicacao::PRAZO). As notas de mudança de estado não se alteram. As
	 * linhas de anexo ficam como estavam e não se aceitam linhas novas desse
	 * tipo. UPDATE condicional: autor, nota não apagada, sem estado e prazo
	 * verificam-se na própria gravação.
	 *
	 * @return true|\WP_Error
	 */
	public static function editar_nota( int $id, string $texto ) {
		global $wpdb;
		$n = Db::get( 'ocorrencia_notas', $id );
		if ( ! $n || '' !== (string) $n->estado_novo ) {
			return new \WP_Error( 'condu', 'Esta nota não se pode alterar.' );
		}
		$texto  = self::sem_anexos( sanitize_textarea_field( $texto ) );
		$anexos = self::linhas_anexo( (string) $n->texto );
		if ( '' === $texto && ! $anexos ) {
			return new \WP_Error( 'condu', 'Escreva a nota.', array( 'campo' => 'texto' ) );
		}
		if ( mb_strlen( $texto ) > Comunicacao::TEXTO_MAX ) {
			return new \WP_Error( 'condu', 'A nota é demasiado longa. O máximo é de ' . Comunicacao::TEXTO_MAX . ' caracteres.', array( 'campo' => 'texto' ) );
		}
		$novo = trim( $texto . ( $anexos ? "\n" . implode( "\n", $anexos ) : '' ) );
		if ( (string) $n->texto === $novo && Comunicacao::no_prazo( $n, 'user_id' ) ) {
			return true;
		}
		$t  = condu_table( 'ocorrencia_notas' );
		$ok = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET texto = %s, editado_em = %s WHERE id = %d AND user_id = %d AND apagado_em IS NULL AND estado_novo = '' AND criado_em >= %s", $novo, condu_now(), $id, get_current_user_id(), Comunicacao::limite_prazo() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $ok ? true : new \WP_Error( 'condu', 'O prazo de 5 minutos para alterar terminou.' );
	}

	/**
	 * Apaga uma nota do utilizador da sessão, só dentro do prazo. O texto é
	 * limpo (minimização) e a linha fica como marcador, para as respostas
	 * continuarem a apontar para ela. Um anexo fica no arquivo de documentos.
	 * As notas de mudança de estado não se apagam.
	 */
	public static function apagar_nota( int $id ): bool {
		global $wpdb;
		$n = Db::get( 'ocorrencia_notas', $id );
		$o = $n ? Db::get( 'ocorrencias', (int) $n->ocorrencia_id ) : null;
		if ( ! $n || ! $o ) {
			return false;
		}
		$t  = condu_table( 'ocorrencia_notas' );
		$ok = (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET texto = '', apagado_em = %s WHERE id = %d AND user_id = %d AND apagado_em IS NULL AND estado_novo = '' AND criado_em >= %s", condu_now(), $id, get_current_user_id(), Comunicacao::limite_prazo() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $ok ) {
			Db::log( (int) $o->condominio_id, 'nota_apagada', '#' . $id . ' · ocorrência #' . (int) $o->id );
		}
		return $ok;
	}

	/**
	 * Histórico de uma ocorrência por ordem cronológica, com as notas internas só
	 * quando $internas for true (quem gere o condomínio). Inclui as notas
	 * apagadas (apagado_em preenchido, texto vazio), que aparecem como marcador.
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
