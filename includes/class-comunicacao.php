<?php
/**
 * Mural, mensagens, contactos (RN22) e reservas de espaços comuns.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Comunicacao {

	public static function publicar( int $condominio_id, string $titulo, string $texto, bool $oficial ): int {
		$id = Db::insert(
			'mural',
			array(
				'condominio_id' => $condominio_id,
				'autor_user_id' => get_current_user_id(),
				'titulo'        => sanitize_text_field( $titulo ),
				'texto'         => sanitize_textarea_field( $texto ),
				'oficial'       => $oficial ? 1 : 0,
				'criado_em'     => condu_now(),
			)
		);
		if ( $oficial ) {
			Emails::aviso_mural( $id );
		}
		return $id;
	}

	/**
	 * Publicações do mural que não foram removidas: primeiro os avisos fixados,
	 * depois os oficiais, depois as restantes, as mais recentes primeiro.
	 */
	public static function mural( int $condominio_id, int $limite = 50, bool $so_oficiais = false ): array {
		$where = array(
			'condominio_id' => $condominio_id,
			'removido'      => 0,
		);
		if ( $so_oficiais ) {
			$where['oficial'] = 1;
		}
		return Db::where( 'mural', $where, 'fixado DESC, oficial DESC, criado_em DESC, id DESC', $limite );
	}

	/**
	 * O autor remove a sua publicação; quem gere o condomínio, com escrita, remove
	 * qualquer uma. Quem gere e está só em consulta não remove nenhuma (RN02, RN04).
	 */
	public static function pode_remover( object $p ): bool {
		$cid = (int) $p->condominio_id;
		if ( $p->removido || ! Access::pode_participar( $cid, 'comunicacao' ) ) {
			return false;
		}
		if ( Access::pode_gerir( $cid ) ) {
			return true;
		}
		$eu = get_current_user_id();
		return $eu && (int) $p->autor_user_id === $eu;
	}

	/**
	 * Exclusão lógica: a publicação deixa de aparecer no mural e nos emails, mas
	 * fica guardada com quem a removeu e quando.
	 */
	public static function remover( int $id ): void {
		$p = Db::get( 'mural', $id );
		if ( ! $p || $p->removido ) {
			return;
		}
		Db::update(
			'mural',
			$id,
			array(
				'removido'     => 1,
				'removido_por' => get_current_user_id(),
				'removido_em'  => condu_now(),
				'fixado'       => 0,
			)
		);
		$autor = (int) $p->autor_user_id;
		$quem  = $autor === get_current_user_id() ? 'pelo autor' : 'pela empresa';
		Db::log( (int) $p->condominio_id, 'mural_removido', '#' . $id . ' · ' . $p->titulo . ' · ' . $quem );
		// O autor sabe que a empresa removeu a publicação, se ainda tiver acesso ao mural.
		if ( 'pela empresa' === $quem && $autor ) {
			$cid    = (int) $p->condominio_id;
			$equipa = Push::equipa( $cid, 'comunicacao' );
			if ( in_array( $autor, $equipa, true ) || self::condomino_ativo( $cid, $autor ) ) {
				self::push_mural( array( $autor ), $equipa, 'Publicação removida', 'Uma publicação sua foi removida do mural pela empresa.', $cid, 0, 'mural-' . $id );
			}
		}
	}

	public static function fixar( int $id, bool $fixar ): void {
		$p = Db::get( 'mural', $id );
		if ( ! $p || $p->removido ) {
			return;
		}
		Db::update( 'mural', $id, array( 'fixado' => $fixar ? 1 : 0 ) );
		Db::log( (int) $p->condominio_id, $fixar ? 'mural_fixado' : 'mural_solto', '#' . $id . ' · ' . $p->titulo );
	}

	/* ---------------------------------------------------------------------
	 * Prazo para o autor alterar o que escreveu
	 * ------------------------------------------------------------------ */

	/**
	 * Prazo em que o autor pode editar ou apagar o que escreveu (mensagens,
	 * notas das ocorrências e comentários do mural). Conta com o relógio de
	 * condu_now() (hora local do sítio), o mesmo de criado_em.
	 */
	public const PRAZO = 5 * MINUTE_IN_SECONDS;

	/** Tamanho máximo de uma mensagem, nota ou comentário, em caracteres. */
	public const TEXTO_MAX = 5000;

	/** Mensagens de uma conversa por página. */
	public const FIO = 50;

	/** Segundos que faltam ao prazo de alteração (0 se já terminou). */
	private static function restante( object $linha ): int {
		$criado = strtotime( (string) ( $linha->criado_em ?? '' ) );
		if ( ! $criado ) {
			return 0;
		}
		return max( 0, self::PRAZO - ( (int) strtotime( condu_now() ) - $criado ) );
	}

	/**
	 * O utilizador da sessão é o autor, a linha não foi apagada nem removida e
	 * ainda está dentro do prazo. Serve para mostrar os botões; a gravação
	 * repete a condição num UPDATE condicional (limite_prazo()).
	 *
	 * @param object $linha     Linha de mensagens, ocorrencia_notas ou mural_comentarios.
	 * @param string $col_autor Coluna do autor (de_user_id, user_id, autor_user_id).
	 */
	public static function no_prazo( object $linha, string $col_autor ): bool {
		$eu = get_current_user_id();
		return $eu > 0
			&& isset( $linha->$col_autor ) && (int) $linha->$col_autor === $eu
			&& empty( $linha->apagado_em )
			&& empty( $linha->removido )
			&& self::restante( $linha ) > 0;
	}

	/**
	 * Fim do prazo em timestamp unix, para data-condu-prazo: o condu.js esconde
	 * os botões a essa hora. Parte de time() e do tempo que falta, para não
	 * depender do fuso horário do sítio.
	 */
	public static function fim_prazo( object $linha ): int {
		return time() + self::restante( $linha );
	}

	/** criado_em mínimo de uma linha ainda dentro do prazo, para os UPDATE condicionais. */
	public static function limite_prazo(): string {
		return gmdate( 'Y-m-d H:i:s', (int) strtotime( condu_now() ) - self::PRAZO );
	}

	/**
	 * Linhas citadas (resposta_a) que não estão na página, numa só consulta.
	 * Devolve id => linha, com as da página incluídas, para condu_citacao().
	 * A visibilidade de cada original verifica-se ao mostrar.
	 *
	 * @param string   $tabela mensagens, ocorrencia_notas ou mural_comentarios.
	 * @param object[] $linhas Linhas da página.
	 * @return array<int, object>
	 */
	public static function originais( string $tabela, array $linhas ): array {
		$por_id = array();
		foreach ( $linhas as $l ) {
			$por_id[ (int) $l->id ] = $l;
		}
		$faltam = array();
		foreach ( $linhas as $l ) {
			$r = (int) ( $l->resposta_a ?? 0 );
			if ( $r && ! isset( $por_id[ $r ] ) ) {
				$faltam[ $r ] = $r;
			}
		}
		if ( $faltam ) {
			foreach ( Db::where( $tabela, array( 'id' => array_values( $faltam ) ), 'id ASC', count( $faltam ) ) as $l ) {
				$por_id[ (int) $l->id ] = $l;
			}
		}
		return $por_id;
	}

	/* ---------------------------------------------------------------------
	 * Mensagens privadas, em conversas por pessoa
	 * ------------------------------------------------------------------ */

	/**
	 * Pessoas a quem o utilizador pode escrever, user_id => etiqueta: a empresa
	 * gestora (o titular), o responsável de prédio e, entre condóminos, só quem
	 * autorizou a partilha de contactos (RN22). Quem vê a comunicação do
	 * condomínio na empresa escreve a todos os condóminos. Uma consulta para os
	 * condóminos, em cache durante o pedido.
	 *
	 * @return array<int, string>
	 */
	public static function destinatarios( int $condominio_id ): array {
		static $cache = array();
		$eu    = get_current_user_id();
		$chave = $condominio_id . ':' . $eu;
		if ( isset( $cache[ $chave ] ) ) {
			return $cache[ $chave ];
		}
		$out  = array();
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			$cache[ $chave ] = $out;
			return $out;
		}
		$emp  = Db::get( 'empresas', (int) $cond->empresa_id );
		$dono = $emp ? (int) $emp->owner_user_id : 0;
		$resp = (int) $cond->responsavel_user_id;
		condu_preparar_utilizadores( array( $dono, $resp ) );
		if ( $dono ) {
			// O selo «Empresa gestora» aparece ao lado (condu_selo()).
			$out[ $dono ] = (string) $emp->nome;
		}
		if ( $resp ) {
			$u = get_userdata( $resp );
			if ( $u ) {
				$out[ $resp ] = $u->display_name . ' (responsável de prédio)';
			}
		}

		global $wpdb;
		$tc     = condu_table( 'condominos' );
		$tf     = condu_table( 'fracoes' );
		$linhas = $wpdb->get_results( $wpdb->prepare( "SELECT c.user_id, c.nome, c.consent_contactos, f.designacao FROM {$tc} c JOIN {$tf} f ON f.id = c.fracao_id WHERE f.condominio_id = %d AND f.ativa = 1 AND c.ativo = 1 AND c.user_id > 0 ORDER BY c.nome ASC, f.designacao ASC", $condominio_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$todos  = Access::pode_area( 'comunicacao', $condominio_id );
		$nomes  = array();
		$fracs  = array();
		foreach ( $linhas as $l ) {
			$uid = (int) $l->user_id;
			// Entre vizinhos, só quem autorizou (RN22); a empresa vê todos.
			if ( $uid === $eu || ( ! $todos && ! $l->consent_contactos ) ) {
				continue;
			}
			$nomes[ $uid ]   = $nomes[ $uid ] ?? $l->nome;
			$fracs[ $uid ][] = $l->designacao;
		}
		foreach ( $nomes as $uid => $nome ) {
			$rot = $nome . ( count( $fracs[ $uid ] ) > 1 ? ' (frações ' . implode( ', ', $fracs[ $uid ] ) . ')' : ' (fração ' . $fracs[ $uid ][0] . ')' );
			// A empresa vê a fração mesmo de quem também é responsável de prédio.
			if ( $todos || ! isset( $out[ $uid ] ) ) {
				$out[ $uid ] = $rot;
			}
		}
		unset( $out[ $eu ] );
		$cache[ $chave ] = $out;
		return $out;
	}

	/** O utilizador tem um registo de condómino ativo numa fração ativa do condomínio. */
	private static function condomino_ativo( int $condominio_id, int $user_id ): bool {
		global $wpdb;
		$tc = condu_table( 'condominos' );
		$tf = condu_table( 'fracoes' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$tc} c JOIN {$tf} f ON f.id = c.fracao_id WHERE f.condominio_id = %d AND f.ativa = 1 AND c.ativo = 1 AND c.user_id = %d LIMIT 1", $condominio_id, $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * O utilizador da sessão pode escrever a esta pessoa no condomínio:
	 * - se está em destinatarios();
	 * - se é da equipa da empresa (titular ou funcionário com a comunicação) e
	 *   já houve conversa: o condómino responde ao funcionário que lhe escreveu;
	 * - se é condómino ativo e foi ele a escrever primeiro: ao escrever, aceitou
	 *   o contacto, mesmo sem a partilha de contactos ligada (RN22).
	 * Quem deixou de estar ligado ao condomínio fica com a conversa só de leitura.
	 */
	public static function pode_conversar( int $condominio_id, int $outro ): bool {
		$eu = get_current_user_id();
		if ( ! $eu || $outro <= 0 || $outro === $eu ) {
			return false;
		}
		if ( isset( self::destinatarios( $condominio_id )[ $outro ] ) ) {
			return true;
		}
		global $wpdb;
		$t = condu_table( 'mensagens' );
		if ( in_array( $outro, Push::equipa( $condominio_id, 'comunicacao' ), true ) ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t} WHERE condominio_id = %d AND ((de_user_id = %d AND para_user_id = %d) OR (de_user_id = %d AND para_user_id = %d)) LIMIT 1", $condominio_id, $eu, $outro, $outro, $eu ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$escreveu = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$t} WHERE condominio_id = %d AND de_user_id = %d AND para_user_id = %d LIMIT 1", $condominio_id, $outro, $eu ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $escreveu && self::condomino_ativo( $condominio_id, $outro );
	}

	/**
	 * Conversas do utilizador no condomínio, a mais recente primeiro: cada uma
	 * com outro (user_id), por_ler (mensagens recebidas por ler, sem as
	 * apagadas) e ultima (a última mensagem). Duas consultas, com LIMIT.
	 *
	 * @return object[]
	 */
	public static function conversas( int $condominio_id, int $limite = 50 ): array {
		global $wpdb;
		$t      = condu_table( 'mensagens' );
		$eu     = get_current_user_id();
		$grupos = $wpdb->get_results( $wpdb->prepare( "SELECT outro, MAX(id) AS ultima, SUM(por_ler) AS por_ler FROM ( SELECT para_user_id AS outro, id, 0 AS por_ler FROM {$t} WHERE condominio_id = %d AND de_user_id = %d UNION ALL SELECT de_user_id AS outro, id, IF(lida = 0 AND apagado_em IS NULL, 1, 0) AS por_ler FROM {$t} WHERE condominio_id = %d AND para_user_id = %d ) x GROUP BY outro ORDER BY ultima DESC LIMIT %d", $condominio_id, $eu, $condominio_id, $eu, max( 1, $limite ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $grupos ) {
			return array();
		}
		$ultimas = array();
		foreach ( Db::where( 'mensagens', array( 'id' => array_map( static fn( $g ) => (int) $g->ultima, $grupos ) ), 'id DESC', count( $grupos ) ) as $m ) {
			$ultimas[ (int) $m->id ] = $m;
		}
		$out = array();
		foreach ( $grupos as $g ) {
			if ( isset( $ultimas[ (int) $g->ultima ] ) ) {
				$out[] = (object) array(
					'outro'   => (int) $g->outro,
					'por_ler' => (int) $g->por_ler,
					'ultima'  => $ultimas[ (int) $g->ultima ],
				);
			}
		}
		return $out;
	}

	/**
	 * Mensagens da conversa com $com, das mais antigas para as mais recentes:
	 * as últimas FIO, ou as FIO anteriores à mensagem $antes. Devolve
	 * array( 'mensagens' => object[], 'mais' => há mensagens anteriores ).
	 */
	public static function fio( int $condominio_id, int $com, int $antes = 0 ): array {
		global $wpdb;
		$t    = condu_table( 'mensagens' );
		$eu   = get_current_user_id();
		$sql  = "SELECT * FROM {$t} WHERE condominio_id = %d AND ((de_user_id = %d AND para_user_id = %d) OR (de_user_id = %d AND para_user_id = %d))";
		$args = array( $condominio_id, $eu, $com, $com, $eu );
		if ( $antes > 0 ) {
			$sql   .= ' AND id < %d';
			$args[] = $antes;
		}
		$sql   .= ' ORDER BY id DESC LIMIT %d';
		$args[] = self::FIO + 1;
		$linhas = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$mais   = count( $linhas ) > self::FIO;
		return array(
			'mensagens' => array_reverse( array_slice( $linhas, 0, self::FIO ) ),
			'mais'      => $mais,
		);
	}

	/**
	 * Mensagens por ler do utilizador, em todos os condomínios (contador do
	 * menu). As apagadas não contam.
	 */
	public static function nao_lidas(): int {
		global $wpdb;
		$t = condu_table( 'mensagens' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE para_user_id = %d AND lida = 0 AND apagado_em IS NULL", get_current_user_id() ) ); // phpcs:ignore
	}

	/** Marca como lidas só as mensagens recebidas na conversa aberta. */
	public static function marcar_lidas( int $condominio_id, int $com ): void {
		global $wpdb;
		$t = condu_table( 'mensagens' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET lida = 1 WHERE condominio_id = %d AND para_user_id = %d AND de_user_id = %d AND lida = 0", $condominio_id, get_current_user_id(), $com ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Mensagem de uma conversa do utilizador da sessão com $com, ainda não
	 * apagada: a única a que se pode responder.
	 */
	public static function mensagem_da_conversa( int $id, int $condominio_id, int $com ): ?object {
		$m  = $id ? Db::get( 'mensagens', $id ) : null;
		$eu = get_current_user_id();
		if ( ! $m || (int) $m->condominio_id !== $condominio_id || ! empty( $m->apagado_em ) ) {
			return null;
		}
		$par = array( (int) $m->de_user_id, (int) $m->para_user_id );
		sort( $par );
		$esp = array( $eu, $com );
		sort( $esp );
		return $par === $esp ? $m : null;
	}

	/**
	 * Envia uma mensagem a $para, opcionalmente em resposta a outra mensagem da
	 * mesma conversa. Sem assunto: a coluna fica para as mensagens antigas.
	 *
	 * @return int|\WP_Error ID da mensagem nova.
	 */
	public static function enviar( int $condominio_id, int $para, string $texto, int $resposta_a = 0 ) {
		if ( ! self::pode_conversar( $condominio_id, $para ) ) {
			return new \WP_Error( 'condu', 'Não pode enviar mensagens a esta pessoa.' );
		}
		$texto = trim( sanitize_textarea_field( $texto ) );
		if ( '' === $texto ) {
			return new \WP_Error( 'condu', 'Escreva a mensagem.', array( 'campo' => 'texto' ) );
		}
		if ( mb_strlen( $texto ) > self::TEXTO_MAX ) {
			return new \WP_Error( 'condu', 'A mensagem é demasiado longa. O máximo é de ' . self::TEXTO_MAX . ' caracteres.', array( 'campo' => 'texto' ) );
		}
		if ( $resposta_a && ! self::mensagem_da_conversa( $resposta_a, $condominio_id, $para ) ) {
			return new \WP_Error( 'condu', 'Não é possível responder a essa mensagem. Pode ter sido apagada.' );
		}
		$id = Db::insert(
			'mensagens',
			array(
				'condominio_id' => $condominio_id,
				'de_user_id'    => get_current_user_id(),
				'para_user_id'  => $para,
				'assunto'       => '',
				'texto'         => $texto,
				'resposta_a'    => $resposta_a,
				'criado_em'     => condu_now(),
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'condu', 'Não foi possível enviar a mensagem. Tente de novo.' );
		}
		Emails::nova_mensagem( $id );
		return $id;
	}

	/**
	 * Altera o texto de uma mensagem do utilizador da sessão, só dentro do prazo.
	 * UPDATE condicional: o autor, a mensagem não apagada e o prazo verificam-se
	 * na própria gravação. Devolve false se o prazo terminou.
	 */
	public static function editar_mensagem( int $id, string $texto ): bool {
		global $wpdb;
		$m = Db::get( 'mensagens', $id );
		if ( $m && (string) $m->texto === $texto && self::no_prazo( $m, 'de_user_id' ) ) {
			return true;
		}
		$t = condu_table( 'mensagens' );
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET texto = %s, editado_em = %s WHERE id = %d AND de_user_id = %d AND apagado_em IS NULL AND criado_em >= %s", $texto, condu_now(), $id, get_current_user_id(), self::limite_prazo() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Apaga uma mensagem do utilizador da sessão, só dentro do prazo. O texto e
	 * o assunto são limpos (minimização) e a mensagem conta como lida; a linha
	 * fica para as respostas continuarem a apontar para ela.
	 */
	public static function apagar_mensagem( int $id ): bool {
		global $wpdb;
		$t = condu_table( 'mensagens' );
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET texto = '', assunto = '', lida = 1, apagado_em = %s WHERE id = %d AND de_user_id = %d AND apagado_em IS NULL AND criado_em >= %s", condu_now(), $id, get_current_user_id(), self::limite_prazo() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ---------------------------------------------------------------------
	 * Comentários do mural
	 * ------------------------------------------------------------------ */

	/** Comentários mostrados em cada publicação, na lista do mural. */
	public const COMENTARIOS_RESUMO = 3;

	/** Comentários mostrados, no máximo, numa publicação aberta (os mais recentes). */
	public const COMENTARIOS_MAX = 200;

	/**
	 * Página do mural no condomínio, opcionalmente com uma publicação aberta
	 * sozinha (parâmetro publicacao: o p do WordPress abriria um artigo) e uma
	 * âncora. A empresa vê o mural no separador do condomínio; o condómino,
	 * na vista mural.
	 */
	public static function url_mural( int $condominio_id, int $publicacao_id = 0, bool $empresa = false, string $ancora = '' ): string {
		$args = $empresa
			? array(
				'vista' => 'condominio',
				'c'     => $condominio_id,
				'tab'   => 'comunicacao',
			)
			: array(
				'vista' => 'mural',
				'c'     => $condominio_id,
			);
		if ( $publicacao_id ) {
			$args['publicacao'] = $publicacao_id;
		}
		return condu_url( $args ) . $ancora;
	}

	/**
	 * Comentário a que se pode responder: da mesma publicação, nem apagado
	 * pelo autor nem removido pela empresa.
	 */
	public static function comentario_para_resposta( object $p, int $id ): ?object {
		$k = $id ? Db::get( 'mural_comentarios', $id ) : null;
		if ( ! $k || (int) $k->publicacao_id !== (int) $p->id || ! empty( $k->apagado_em ) || (int) $k->removido ) {
			return null;
		}
		return $k;
	}

	/**
	 * Comenta uma publicação do mural, opcionalmente em resposta a outro
	 * comentário da mesma publicação. Comenta quem pode publicar no mural
	 * (condóminos do prédio e a empresa com a comunicação, fora do modo de
	 * consulta), também nos avisos oficiais. Uma publicação removida não
	 * aceita comentários.
	 *
	 * @return int|\WP_Error ID do comentário novo.
	 */
	public static function comentar( int $publicacao_id, string $texto, int $resposta_a = 0 ) {
		$p = $publicacao_id ? Db::get( 'mural', $publicacao_id ) : null;
		if ( ! $p || (int) $p->removido ) {
			return new \WP_Error( 'condu', 'Esta publicação já não está no mural.' );
		}
		$cid = (int) $p->condominio_id;
		if ( ! Access::pode_participar( $cid, 'comunicacao' ) ) {
			return new \WP_Error( 'condu', 'Não pode comentar neste mural.' );
		}
		$texto = trim( sanitize_textarea_field( $texto ) );
		if ( '' === $texto ) {
			return new \WP_Error( 'condu', 'Escreva o comentário.', array( 'campo' => 'texto' ) );
		}
		if ( mb_strlen( $texto ) > self::TEXTO_MAX ) {
			return new \WP_Error( 'condu', 'O comentário é demasiado longo. O máximo é de ' . self::TEXTO_MAX . ' caracteres.', array( 'campo' => 'texto' ) );
		}
		$orig = null;
		if ( $resposta_a ) {
			$orig = self::comentario_para_resposta( $p, $resposta_a );
			if ( ! $orig ) {
				return new \WP_Error( 'condu', 'Não é possível responder a esse comentário. Pode ter sido apagado.' );
			}
		}
		$id = Db::insert(
			'mural_comentarios',
			array(
				'publicacao_id' => (int) $p->id,
				'condominio_id' => $cid,
				'autor_user_id' => get_current_user_id(),
				'texto'         => $texto,
				'resposta_a'    => $orig ? (int) $orig->id : 0,
				'criado_em'     => condu_now(),
			)
		);
		if ( ! $id ) {
			return new \WP_Error( 'condu', 'Não foi possível publicar o comentário. Tente de novo.' );
		}
		self::avisar_comentario( $p, $id, $orig );
		return $id;
	}

	/**
	 * Avisos push de um comentário novo (tipo mural, um aviso por publicação
	 * no aparelho). Os textos não levam nomes nem excertos.
	 * - Resposta: o autor do comentário original recebe «Nova resposta», se
	 *   ainda tiver acesso ao mural, e sai da outra lista.
	 * - Comentário: o autor da publicação, se ainda tiver acesso (condómino
	 *   ativo do prédio ou equipa com a comunicação) e, num aviso oficial,
	 *   também a equipa que gere a comunicação.
	 * Push::enviar já tira quem comentou.
	 */
	private static function avisar_comentario( object $p, int $comentario_id, ?object $orig ): void {
		$cid    = (int) $p->condominio_id;
		$pid    = (int) $p->id;
		$equipa = Push::equipa( $cid, 'comunicacao' );
		$acesso = static function ( int $uid ) use ( $cid, $equipa ): bool {
			return $uid > 0 && ( in_array( $uid, $equipa, true ) || self::condomino_ativo( $cid, $uid ) );
		};
		$tag   = 'mural-' . $pid;
		$todos = array();
		$autor = (int) $p->autor_user_id;
		if ( $acesso( $autor ) ) {
			$todos[] = $autor;
		}
		if ( (int) $p->oficial ) {
			$todos = array_merge( $todos, Push::equipa( $cid, 'comunicacao', 'gerir' ) );
		}
		$todos = array_values( array_unique( array_diff( $todos, array( get_current_user_id() ) ) ) );
		if ( $orig ) {
			$de = (int) $orig->autor_user_id;
			if ( $de !== get_current_user_id() && $acesso( $de ) ) {
				self::push_mural( array( $de ), $equipa, 'Nova resposta', 'Responderam a um comentário seu no mural.', $cid, $pid, $tag, '#k-' . $comentario_id );
			}
			$todos = array_values( array_diff( $todos, array( $de ) ) );
		}
		// O autor lê «numa publicação sua»; o resto da equipa (aviso oficial de
		// outra pessoa) lê «num aviso do condomínio».
		$ao_autor = array_values( array_intersect( $todos, array( $autor ) ) );
		$a_equipa = array_values( array_diff( $todos, array( $autor ) ) );
		if ( $ao_autor ) {
			self::push_mural( $ao_autor, $equipa, 'Novo comentário', 'Há um comentário novo numa publicação sua.', $cid, $pid, $tag, '#k-' . $comentario_id );
		}
		if ( $a_equipa ) {
			self::push_mural( $a_equipa, $equipa, 'Novo comentário', 'Há um comentário novo num aviso do condomínio.', $cid, $pid, $tag, '#k-' . $comentario_id );
		}
	}

	/**
	 * Envia um aviso do mural: a equipa da empresa abre o separador do
	 * condomínio e os condóminos a vista mural, cada um com o seu endereço.
	 *
	 * @param int[] $user_ids Destinatários.
	 * @param int[] $equipa   Push::equipa( $cid, 'comunicacao' ).
	 */
	private static function push_mural( array $user_ids, array $equipa, string $titulo, string $texto, int $cid, int $pid, string $tag, string $ancora = '' ): void {
		$da_equipa = array_values( array_intersect( $user_ids, $equipa ) );
		$outros    = array_values( array_diff( $user_ids, $equipa ) );
		if ( $da_equipa ) {
			Push::enviar( $da_equipa, 'mural', $titulo, $texto, self::url_mural( $cid, $pid, true, $ancora ), $tag );
		}
		if ( $outros ) {
			Push::enviar( $outros, 'mural', $titulo, $texto, self::url_mural( $cid, $pid, false, $ancora ), $tag );
		}
	}

	/**
	 * Número de comentários de cada publicação, sem os removidos pela empresa
	 * (os apagados pelo autor contam: aparecem como «Comentário apagado»).
	 * Uma consulta agregada.
	 *
	 * @param int[] $publicacao_ids
	 * @return array<int, int> publicacao_id => número.
	 */
	public static function contar_comentarios( array $publicacao_ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $publicacao_ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t   = condu_table( 'mural_comentarios' );
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$out = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT publicacao_id, COUNT(*) AS n FROM {$t} WHERE publicacao_id IN ({$in}) AND removido = 0 GROUP BY publicacao_id", $ids ) ) as $l ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
			$out[ (int) $l->publicacao_id ] = (int) $l->n;
		}
		return $out;
	}

	/**
	 * Os comentários mais recentes de cada publicação da lista do mural (até
	 * COMENTARIOS_RESUMO, dos mais antigos para os mais recentes) e o número
	 * total de cada uma. Duas consultas, seja qual for o número de
	 * publicações: a contagem agregada e uma com ROW_NUMBER() (funções de
	 * janela do MariaDB), só se houver comentários.
	 *
	 * @param int[] $publicacao_ids
	 * @return array{comentarios: array<int, object[]>, total: array<int, int>}
	 */
	public static function comentarios_resumo( array $publicacao_ids ): array {
		global $wpdb;
		$total = self::contar_comentarios( $publicacao_ids );
		$por   = array();
		$ids   = array_keys( $total );
		if ( $ids ) {
			$t   = condu_table( 'mural_comentarios' );
			$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$sql = "SELECT * FROM ( SELECT k.*, ROW_NUMBER() OVER (PARTITION BY k.publicacao_id ORDER BY k.id DESC) AS rn FROM {$t} k WHERE k.publicacao_id IN ({$in}) AND k.removido = 0 ) x WHERE x.rn <= %d ORDER BY x.publicacao_id ASC, x.id ASC";
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $ids, array( self::COMENTARIOS_RESUMO ) ) ) ) as $k ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders
				$por[ (int) $k->publicacao_id ][] = $k;
			}
		}
		return array(
			'comentarios' => $por,
			'total'       => $total,
		);
	}

	/**
	 * Comentários de uma publicação aberta, dos mais antigos para os mais
	 * recentes: os últimos COMENTARIOS_MAX, sem os removidos pela empresa.
	 *
	 * @return object[]
	 */
	public static function comentarios( int $publicacao_id ): array {
		global $wpdb;
		$t = condu_table( 'mural_comentarios' );
		return array_reverse( (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE publicacao_id = %d AND removido = 0 ORDER BY id DESC LIMIT %d", $publicacao_id, self::COMENTARIOS_MAX ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Altera o texto de um comentário do utilizador da sessão, só dentro do
	 * prazo. UPDATE condicional: o autor, o comentário nem apagado nem removido
	 * e o prazo verificam-se na própria gravação. Devolve false se o prazo
	 * terminou.
	 */
	public static function editar_comentario( int $id, string $texto ): bool {
		global $wpdb;
		$k = Db::get( 'mural_comentarios', $id );
		if ( $k && (string) $k->texto === $texto && self::no_prazo( $k, 'autor_user_id' ) ) {
			return true;
		}
		$t = condu_table( 'mural_comentarios' );
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET texto = %s, editado_em = %s WHERE id = %d AND autor_user_id = %d AND apagado_em IS NULL AND removido = 0 AND criado_em >= %s", $texto, condu_now(), $id, get_current_user_id(), self::limite_prazo() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Apaga um comentário do utilizador da sessão, a qualquer momento (como as
	 * publicações). O texto é limpo (minimização) e a linha fica, para as
	 * respostas continuarem a apontar para ela. Devolve false se já estava
	 * apagado ou removido.
	 */
	public static function apagar_comentario( int $id ): bool {
		global $wpdb;
		$k = Db::get( 'mural_comentarios', $id );
		if ( ! $k ) {
			return false;
		}
		$t  = condu_table( 'mural_comentarios' );
		$ok = (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET texto = '', apagado_em = %s WHERE id = %d AND autor_user_id = %d AND apagado_em IS NULL AND removido = 0", condu_now(), $id, get_current_user_id() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $ok ) {
			Db::log( (int) $k->condominio_id, 'mural_comentario_apagado', '#' . $id . ' · publicação #' . (int) $k->publicacao_id . ' · pelo autor' );
		}
		return $ok;
	}

	/**
	 * Quem gere o condomínio, com escrita na comunicação, remove qualquer
	 * comentário (moderação), como as publicações. Em consulta, não (RN02,
	 * RN04). O autor não remove: apaga (apagar_comentario()).
	 */
	public static function pode_remover_comentario( object $k ): bool {
		$cid = (int) $k->condominio_id;
		return ! (int) $k->removido && Access::pode_gerir( $cid ) && Access::pode_participar( $cid, 'comunicacao' );
	}

	/**
	 * Exclusão lógica de um comentário pela empresa: deixa de aparecer no
	 * mural, mas fica guardado (e na exportação) com quem o removeu e quando.
	 */
	public static function remover_comentario( int $id ): bool {
		global $wpdb;
		$k = Db::get( 'mural_comentarios', $id );
		if ( ! $k || (int) $k->removido ) {
			return false;
		}
		$t  = condu_table( 'mural_comentarios' );
		$ok = (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET removido = 1, removido_por = %d, removido_em = %s WHERE id = %d AND removido = 0", get_current_user_id(), condu_now(), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $ok ) {
			Db::log( (int) $k->condominio_id, 'mural_comentario_removido', '#' . $id . ' · publicação #' . (int) $k->publicacao_id . ' · pela empresa' );
		}
		return $ok;
	}

	/**
	 * Diretório de contactos: só quem autorizou (RN22).
	 */
	public static function contactos( int $condominio_id ): array {
		return array_values( array_filter( Condominios::condominos( $condominio_id ), static fn( $c ) => (bool) $c->consent_contactos ) );
	}

	/* ---------------------------------------------------------------------
	 * Reservas
	 * ------------------------------------------------------------------ */

	/**
	 * @return int|\WP_Error
	 */
	public static function reservar( int $espaco_id, int $fracao_id, string $inicio, string $fim ) {
		$e = Db::get( 'espacos', $espaco_id );
		$f = Db::get( 'fracoes', $fracao_id );
		if ( ! $e || ! $e->ativo || ! $f || (int) $f->condominio_id !== (int) $e->condominio_id ) {
			return new \WP_Error( 'condu', 'Espaço indisponível.' );
		}
		$i = strtotime( str_replace( 'T', ' ', $inicio ) );
		$j = strtotime( str_replace( 'T', ' ', $fim ) );
		if ( ! $i || ! $j || $j <= $i ) {
			return new \WP_Error( 'condu', 'A hora de fim tem de ser posterior à de início.' );
		}
		if ( $i < current_time( 'timestamp' ) ) {
			return new \WP_Error( 'condu', 'Não é possível reservar no passado.' );
		}
		$ini = gmdate( 'Y-m-d H:i:s', $i );
		$end = gmdate( 'Y-m-d H:i:s', $j );
		global $wpdb;
		$t     = condu_table( 'reservas' );
		$choca = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE espaco_id = %d AND estado = 'confirmado' AND inicio < %s AND fim > %s", $espaco_id, $end, $ini ) ); // phpcs:ignore
		if ( $choca ) {
			return new \WP_Error( 'condu', 'Já existe uma reserva nesse horário.' );
		}
		return Db::insert(
			'reservas',
			array(
				'espaco_id' => $espaco_id,
				'fracao_id' => $fracao_id,
				'user_id'   => get_current_user_id(),
				'inicio'    => $ini,
				'fim'       => $end,
				'estado'    => 'confirmado',
				'criado_em' => condu_now(),
			)
		);
	}

	/**
	 * Cancela uma reserva confirmada (as permissões verificam-se na ação). Se
	 * quem cancela não for quem reservou (a empresa) e a reserva ainda não tiver
	 * acabado, quem reservou é avisado, enquanto for condómino do prédio. Quem
	 * cancela a própria reserva não recebe aviso: Push::enviar exclui o
	 * utilizador da sessão.
	 */
	public static function cancelar_reserva( int $reserva_id ): bool {
		global $wpdb;
		$r  = Db::get( 'reservas', $reserva_id );
		$es = $r ? Db::get( 'espacos', (int) $r->espaco_id ) : null;
		if ( ! $r || ! $es ) {
			return false;
		}
		$t  = condu_table( 'reservas' );
		$ok = (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET estado = 'cancelada' WHERE id = %d AND estado <> 'cancelada'", $reserva_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $ok ) {
			return false;
		}
		$cid = (int) $es->condominio_id;
		$uid = (int) $r->user_id;
		Db::log( $cid, 'reserva_cancelada', '#' . $reserva_id );
		if ( $uid && $uid !== get_current_user_id() && $r->fim >= condu_now() && Access::e_condomino_de( $cid, $uid ) ) {
			Push::enviar( array( $uid ), 'reservas', 'Reserva cancelada', 'Uma reserva sua de um espaço comum foi cancelada.', Emails::url_condomino( 'reservas', $cid ), 'reserva-' . $reserva_id );
		}
		return true;
	}

	public static function reservas_futuras( int $condominio_id ): array {
		global $wpdb;
		$r = condu_table( 'reservas' );
		$e = condu_table( 'espacos' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT r.*, e.nome AS espaco FROM {$r} r JOIN {$e} e ON e.id = r.espaco_id WHERE e.condominio_id = %d AND r.estado = 'confirmado' AND r.fim >= %s ORDER BY r.inicio ASC", $condominio_id, condu_now() ) ); // phpcs:ignore
	}
}
