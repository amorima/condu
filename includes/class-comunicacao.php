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
		$quem = (int) $p->autor_user_id === get_current_user_id() ? 'pelo autor' : 'pela empresa';
		Db::log( (int) $p->condominio_id, 'mural_removido', '#' . $id . ' · ' . $p->titulo . ' · ' . $quem );
	}

	public static function fixar( int $id, bool $fixar ): void {
		$p = Db::get( 'mural', $id );
		if ( ! $p || $p->removido ) {
			return;
		}
		Db::update( 'mural', $id, array( 'fixado' => $fixar ? 1 : 0 ) );
		Db::log( (int) $p->condominio_id, $fixar ? 'mural_fixado' : 'mural_solto', '#' . $id . ' · ' . $p->titulo );
	}

	/**
	 * Destinatários a quem o utilizador pode escrever: a empresa e, entre condóminos,
	 * apenas quem autorizou a partilha de contactos (RN22).
	 */
	public static function destinatarios( int $condominio_id ): array {
		$out  = array();
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			return $out;
		}
		$emp = Db::get( 'empresas', (int) $cond->empresa_id );
		if ( $emp && $emp->owner_user_id ) {
			$out[ (int) $emp->owner_user_id ] = $emp->nome . ' (empresa gestora)';
		}
		if ( $cond->responsavel_user_id ) {
			$u = get_userdata( (int) $cond->responsavel_user_id );
			if ( $u ) {
				$out[ (int) $u->ID ] = $u->display_name . ' (responsável de prédio)';
			}
		}
		$eu = get_current_user_id();
		foreach ( Condominios::condominos( $condominio_id ) as $c ) {
			if ( $c->user_id && $c->consent_contactos && (int) $c->user_id !== $eu ) {
				$f                       = Db::get( 'fracoes', (int) $c->fracao_id );
				$out[ (int) $c->user_id ] = $out[ (int) $c->user_id ] ?? $c->nome . ' (fração ' . $f->designacao . ')';
			}
		}
		if ( Access::pode_area( 'comunicacao', $condominio_id ) ) {
			foreach ( Condominios::condominos( $condominio_id ) as $c ) {
				if ( $c->user_id && (int) $c->user_id !== $eu ) {
					$f                        = Db::get( 'fracoes', (int) $c->fracao_id );
					$out[ (int) $c->user_id ] = $c->nome . ' (fração ' . $f->designacao . ')';
				}
			}
		}
		unset( $out[ $eu ] );
		return $out;
	}

	public static function enviar( int $condominio_id, int $para, string $assunto, string $texto ): string {
		if ( ! isset( self::destinatarios( $condominio_id )[ $para ] ) ) {
			return 'Não pode enviar mensagens a este destinatário.';
		}
		if ( '' === trim( $texto ) ) {
			return 'Escreva a mensagem.';
		}
		$id = Db::insert(
			'mensagens',
			array(
				'condominio_id' => $condominio_id,
				'de_user_id'    => get_current_user_id(),
				'para_user_id'  => $para,
				'assunto'       => sanitize_text_field( $assunto ),
				'texto'         => sanitize_textarea_field( $texto ),
				'criado_em'     => condu_now(),
			)
		);
		Emails::nova_mensagem( $id );
		return '';
	}

	public static function caixa( int $condominio_id ): array {
		global $wpdb;
		$t  = condu_table( 'mensagens' );
		$eu = get_current_user_id();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE condominio_id = %d AND (para_user_id = %d OR de_user_id = %d) ORDER BY criado_em DESC LIMIT 100", $condominio_id, $eu, $eu ) ); // phpcs:ignore
	}

	public static function nao_lidas(): int {
		global $wpdb;
		$t = condu_table( 'mensagens' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE para_user_id = %d AND lida = 0", get_current_user_id() ) ); // phpcs:ignore
	}

	public static function marcar_lidas( int $condominio_id ): void {
		global $wpdb;
		$wpdb->update( condu_table( 'mensagens' ), array( 'lida' => 1 ), array( 'condominio_id' => $condominio_id, 'para_user_id' => get_current_user_id() ) );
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

	public static function reservas_futuras( int $condominio_id ): array {
		global $wpdb;
		$r = condu_table( 'reservas' );
		$e = condu_table( 'espacos' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT r.*, e.nome AS espaco FROM {$r} r JOIN {$e} e ON e.id = r.espaco_id WHERE e.condominio_id = %d AND r.estado = 'confirmado' AND r.fim >= %s ORDER BY r.inicio ASC", $condominio_id, condu_now() ) ); // phpcs:ignore
	}
}
