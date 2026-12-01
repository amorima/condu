<?php
/**
 * Assembleias, convocatórias com registo de receção e atas (RN06, RN10, RN21).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Assembleias {

	public static function init(): void {
		add_action( 'template_redirect', array( __CLASS__, 'rececao' ) );
	}

	/**
	 * Próxima assembleia não cancelada do condomínio, escolhida em SQL.
	 */
	public static function proxima( int $condominio_id ): ?object {
		global $wpdb;
		$t   = condu_table( 'assembleias' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE condominio_id = %d AND data >= %s AND estado <> 'cancelada' ORDER BY data ASC LIMIT 1", $condominio_id, condu_now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * @return int|\WP_Error
	 */
	public static function criar( int $condominio_id, array $d ) {
		$data = sanitize_text_field( $d['data'] ?? '' );
		$ts   = strtotime( str_replace( 'T', ' ', $data ) );
		if ( ! $ts ) {
			return new \WP_Error( 'condu', 'Indique a data e a hora da assembleia.' );
		}
		$modalidade = 'distancia' === ( $d['modalidade'] ?? '' ) ? 'distancia' : 'presencial';
		$meios      = ! empty( $d['meios_assegurados'] );
		if ( 'distancia' === $modalidade && ! Condominios::pode_reuniao_distancia( $condominio_id, $meios ) ) {
			return new \WP_Error( 'condu', 'Há condóminos sem meios para participar à distância. Marque a reunião presencial ou confirme que a empresa assegura esses meios.' );
		}
		$ot = sanitize_textarea_field( $d['ordem_trabalhos'] ?? '' );
		if ( '' === trim( $ot ) ) {
			return new \WP_Error( 'condu', 'A convocatória tem de indicar a ordem de trabalhos.' );
		}
		$id = Db::insert(
			'assembleias',
			array(
				'condominio_id'     => $condominio_id,
				'tipo'              => 'extraordinaria' === ( $d['tipo'] ?? '' ) ? 'extraordinaria' : 'ordinaria',
				'data'              => gmdate( 'Y-m-d H:i:s', $ts ),
				'local'             => sanitize_text_field( $d['local'] ?? '' ),
				'modalidade'        => $modalidade,
				'meios_assegurados' => $meios ? 1 : 0,
				'link_reuniao'      => esc_url_raw( $d['link_reuniao'] ?? '' ),
				'ordem_trabalhos'   => $ot,
				'estado'            => 'agendada',
				'criado_em'         => condu_now(),
			)
		);
		Db::log( $condominio_id, 'assembleia', '#' . $id );
		return $id;
	}

	/**
	 * Gera e envia as convocatórias. Correio eletrónico só para quem deu consentimento
	 * registado em ata; os restantes recebem carta (RN06).
	 */
	public static function convocar( int $assembleia_id ): array {
		$a   = Db::get( 'assembleias', $assembleia_id );
		$out = array( 'email' => 0, 'papel' => 0 );
		if ( ! $a ) {
			return $out;
		}
		foreach ( Condominios::condominos( (int) $a->condominio_id ) as $c ) {
			if ( Db::first( 'convocatorias', array( 'assembleia_id' => $assembleia_id, 'condomino_id' => (int) $c->id ) ) ) {
				continue;
			}
			$f     = Db::get( 'fracoes', (int) $c->fracao_id );
			$email = $c->email && $c->consent_email && $c->consent_email_ata && 'digital' === $f->canal;
			$id    = Db::insert(
				'convocatorias',
				array(
					'assembleia_id' => $assembleia_id,
					'condomino_id'  => (int) $c->id,
					'canal'         => $email ? 'email' : 'papel',
					'token'         => $email ? wp_generate_password( 40, false ) : '',
					'enviada_em'    => $email ? null : null,
				)
			);
			if ( $email && Emails::convocatoria( $id ) ) {
				Db::update( 'convocatorias', $id, array( 'enviada_em' => condu_now() ) );
				++$out['email'];
			} elseif ( ! $email ) {
				++$out['papel'];
			}
		}
		Db::update( 'assembleias', $assembleia_id, array( 'estado' => 'convocada' ) );
		Db::log( (int) $a->condominio_id, 'convocatorias', 'email ' . $out['email'] . ' · papel ' . $out['papel'] );
		return $out;
	}

	public static function url_rececao( string $token ): string {
		return add_query_arg( 'condu_rececao', rawurlencode( $token ), home_url( '/' ) );
	}

	/**
	 * Abertura da ligação do email: fica registada a receção da convocatória.
	 */
	public static function rececao(): void {
		if ( empty( $_GET['condu_rececao'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET['condu_rececao'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$c     = strlen( $token ) >= 32 ? Db::first( 'convocatorias', array( 'token' => $token ) ) : null;
		if ( $c && ! $c->recebida_em ) {
			Db::update( 'convocatorias', (int) $c->id, array( 'recebida_em' => condu_now() ) );
		}
		$a = $c ? Db::get( 'assembleias', (int) $c->assembleia_id ) : null;
		wp_safe_redirect( condu_flash_url( condu_url( array( 'vista' => 'assembleias' ) ), $a ? 'Receção da convocatória registada.' : 'Ligação inválida.', $a ? 'sucesso' : 'erro' ) );
		exit;
	}

	/**
	 * Regista uma convocatória em papel como entregue (carta registada ou em mão).
	 */
	public static function marcar_entregue( int $convocatoria_id ): void {
		Db::update(
			'convocatorias',
			$convocatoria_id,
			array(
				'enviada_em'  => condu_now(),
				'recebida_em' => condu_now(),
			)
		);
	}

	/**
	 * Arquiva a ata assinada e fecha a assembleia (RN21).
	 *
	 * @return int|\WP_Error
	 */
	public static function arquivar_ata( int $assembleia_id, array $file, bool $assinada ) {
		$a = Db::get( 'assembleias', $assembleia_id );
		if ( ! $a ) {
			return new \WP_Error( 'condu', 'Assembleia inexistente.' );
		}
		if ( ! $assinada ) {
			return new \WP_Error( 'condu', 'Confirme que a ata está assinada e tem anexas as declarações de voto.' );
		}
		$doc = Documentos::upload( $file, (int) $a->condominio_id, 'ata', 'Ata · ' . condu_date( $a->data ) );
		if ( is_wp_error( $doc ) ) {
			return $doc;
		}
		Db::update(
			'assembleias',
			$assembleia_id,
			array(
				'ata_documento_id' => $doc,
				'estado'           => 'realizada',
			)
		);
		return $doc;
	}
}
