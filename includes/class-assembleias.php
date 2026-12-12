<?php
/**
 * Assembleias, convocatórias com registo de receção e atas (RN06, RN10, RN21).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Assembleias {

	/**
	 * Máximo de convocatórias enviadas por email num pedido. O envio é síncrono
	 * (wp_mail) e tem de caber nos 30 s de execução do servidor.
	 */
	public const MAX_ENVIOS = 40;

	/** Antecedência mínima da convocatória, em dias (Código Civil, art. 1432.º). */
	public const ANTECEDENCIA_DIAS = 10;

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
			return new \WP_Error( 'condu', 'Indique a data e a hora da assembleia.', array( 'campo' => 'data' ) );
		}
		// A data é escrita na hora local, tal como condu_now().
		$agora = strtotime( condu_now() );
		if ( $ts <= $agora ) {
			return new \WP_Error( 'condu', 'A data da assembleia já passou. Indique uma data futura.', array( 'campo' => 'data' ) );
		}
		if ( $ts - $agora < self::ANTECEDENCIA_DIAS * DAY_IN_SECONDS && empty( $d['antecedencia_curta'] ) ) {
			$dias = (int) floor( ( $ts - $agora ) / DAY_IN_SECONDS );
			return new \WP_Error(
				'condu',
				sprintf(
					'A assembleia é daqui a %s. O Código Civil (art. 1432.º) exige que as convocatórias sejam enviadas com pelo menos %d dias de antecedência. Escolha uma data mais tarde ou marque a confirmação de antecedência curta.',
					0 === $dias ? 'menos de um dia' : ( 1 === $dias ? '1 dia' : $dias . ' dias' ),
					self::ANTECEDENCIA_DIAS
				),
				array( 'campo' => 'data' )
			);
		}
		$modalidade = 'distancia' === ( $d['modalidade'] ?? '' ) ? 'distancia' : 'presencial';
		$meios      = ! empty( $d['meios_assegurados'] );
		if ( 'distancia' === $modalidade && ! Condominios::pode_reuniao_distancia( $condominio_id, $meios ) ) {
			return new \WP_Error( 'condu', 'Há condóminos sem meios para participar à distância. Marque a reunião presencial ou confirme que a empresa assegura esses meios.', array( 'campo' => 'meios_assegurados' ) );
		}
		$ot = sanitize_textarea_field( $d['ordem_trabalhos'] ?? '' );
		if ( '' === trim( $ot ) ) {
			return new \WP_Error( 'condu', 'A convocatória tem de indicar a ordem de trabalhos.', array( 'campo' => 'ordem_trabalhos' ) );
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
	 *
	 * Pode ser chamada várias vezes: cria as convocatórias que faltam e volta a
	 * tentar as de email que ainda não seguiram. À segunda falha, a convocatória
	 * passa a papel, para seguir por carta. Envia no máximo MAX_ENVIOS emails por
	 * pedido, por causa do limite de 30 s.
	 *
	 * @return array email (enviadas agora), papel (novas em papel, incluindo as
	 *               que passaram a papel), falhadas (falharam pela primeira vez),
	 *               passaram_papel e por_enviar (ficaram para o pedido seguinte).
	 */
	public static function convocar( int $assembleia_id ): array {
		$a   = Db::get( 'assembleias', $assembleia_id );
		$out = array(
			'email'          => 0,
			'papel'          => 0,
			'falhadas'       => 0,
			'passaram_papel' => 0,
			'por_enviar'     => 0,
		);
		if ( ! $a ) {
			return $out;
		}
		$cid = (int) $a->condominio_id;
		// Convocatórias já criadas e frações carregadas de uma vez, em mapas por id.
		$existentes = array();
		foreach ( Db::where( 'convocatorias', array( 'assembleia_id' => $assembleia_id ), 'id ASC' ) as $cv ) {
			$existentes[ (int) $cv->condomino_id ] = $cv;
		}
		$fracoes = array();
		foreach ( Condominios::fracoes( $cid, false ) as $f ) {
			$fracoes[ (int) $f->id ] = $f;
		}
		$fila  = array();
		$novos = array();
		foreach ( Condominios::condominos( $cid ) as $c ) {
			$cv = $existentes[ (int) $c->id ] ?? null;
			if ( $cv ) {
				if ( 'email' === $cv->canal && ! $cv->enviada_em ) {
					$fila[] = $cv;
				}
				continue;
			}
			$f     = $fracoes[ (int) $c->fracao_id ] ?? null;
			$email = $c->email && $c->consent_email && $c->consent_email_ata && $f && 'digital' === $f->canal;
			$id    = Db::insert(
				'convocatorias',
				array(
					'assembleia_id' => $assembleia_id,
					'condomino_id'  => (int) $c->id,
					'canal'         => $email ? 'email' : 'papel',
					'token'         => $email ? wp_generate_password( 40, false ) : '',
				)
			);
			if ( ! $id ) {
				continue;
			}
			$novos[] = (int) $c->user_id;
			if ( $email ) {
				$fila[] = (object) array(
					'id'         => $id,
					'tentativas' => 0,
				);
			} else {
				++$out['papel'];
			}
		}
		// Aviso push a quem tem conta, seja qual for o canal: não substitui a
		// convocatória por email ou carta (RN06).
		Push::enviar(
			$novos,
			'assembleias',
			'Convocatória de assembleia',
			'Foi convocado para uma assembleia do condomínio.',
			condu_url(
				array(
					'vista' => 'assembleias',
					'c'     => $cid,
				)
			),
			'assembleia-' . $assembleia_id
		);
		$inicio   = microtime( true );
		$tentados = 0;
		foreach ( $fila as $i => $cv ) {
			if ( $tentados >= self::MAX_ENVIOS || microtime( true ) - $inicio > 20 ) {
				$out['por_enviar'] = count( $fila ) - $i;
				break;
			}
			++$tentados;
			if ( Emails::convocatoria( (int) $cv->id ) ) {
				Db::update( 'convocatorias', (int) $cv->id, array( 'enviada_em' => condu_now() ) );
				++$out['email'];
				continue;
			}
			$tentativas = (int) $cv->tentativas + 1;
			if ( $tentativas >= 2 ) {
				// Segunda falha: segue por carta e entra na lista para imprimir (RN06).
				Db::update(
					'convocatorias',
					(int) $cv->id,
					array(
						'canal'      => 'papel',
						'tentativas' => $tentativas,
					)
				);
				++$out['passaram_papel'];
				++$out['papel'];
			} else {
				Db::update( 'convocatorias', (int) $cv->id, array( 'tentativas' => $tentativas ) );
				++$out['falhadas'];
			}
		}
		Db::update( 'assembleias', $assembleia_id, array( 'estado' => 'convocada' ) );
		Db::log( $cid, 'convocatorias', 'email ' . $out['email'] . ' · papel ' . $out['papel'] . ' · falhadas ' . $out['falhadas'] . ' · por enviar ' . $out['por_enviar'] );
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
		// Ata disponível aos condóminos atuais (RN21). Não substitui a
		// comunicação formal das deliberações.
		$cid = (int) $a->condominio_id;
		Push::enviar( wp_list_pluck( Condominios::condominos( $cid ), 'user_id' ), 'assembleias', 'Ata disponível', 'A ata da assembleia já está disponível.', Emails::url_condomino( 'assembleias', $cid ), 'assembleia-' . $assembleia_id );
		return $doc;
	}
}
