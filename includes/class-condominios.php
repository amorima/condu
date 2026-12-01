<?php
/**
 * Condomínios, frações, condóminos e regimes de serviço (RN05 a RN10).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Condominios {

	public const REGIMES = array(
		'digital'     => '100% digital',
		'hibrido'     => 'Híbrido',
		'tradicional' => 'Tradicional',
	);

	public const CANAIS = array(
		'digital'    => 'Digital',
		'presencial' => 'Papel e balcão',
	);

	public static function fracoes( int $condominio_id, bool $so_ativas = true ): array {
		$where = array( 'condominio_id' => $condominio_id );
		if ( $so_ativas ) {
			$where['ativa'] = 1;
		}
		return Db::where( 'fracoes', $where, 'designacao ASC' );
	}

	/**
	 * Condómino atual de uma fração.
	 */
	public static function condomino_atual( int $fracao_id ): ?object {
		return Db::first( 'condominos', array( 'fracao_id' => $fracao_id, 'ativo' => 1 ) );
	}

	public static function condominos( int $condominio_id ): array {
		$ids = array_map( static fn( $f ) => (int) $f->id, self::fracoes( $condominio_id ) );
		return $ids ? Db::where( 'condominos', array( 'fracao_id' => $ids, 'ativo' => 1 ), 'nome ASC' ) : array();
	}

	public static function soma_permilagem( int $condominio_id ): float {
		return array_sum( array_map( static fn( $f ) => (float) $f->permilagem, self::fracoes( $condominio_id ) ) );
	}

	/**
	 * Verifica se o condomínio pode passar ao regime pedido.
	 *
	 * @return string[] Lista de impedimentos; vazia quando a mudança é válida.
	 */
	public static function impedimentos_regime( int $condominio_id, string $regime, string $ata, int $responsavel ): array {
		$erros = array();
		if ( ! isset( self::REGIMES[ $regime ] ) ) {
			$erros[] = 'Regime desconhecido.';
			return $erros;
		}
		if ( '' === trim( $ata ) ) {
			$erros[] = 'Indique a ata da assembleia que deliberou o regime.';
		}
		if ( 'tradicional' !== $regime && ! $responsavel ) {
			$erros[] = 'Os regimes digital e híbrido exigem um responsável de prédio designado pela assembleia.';
		}
		if ( 'digital' === $regime ) {
			foreach ( self::fracoes( $condominio_id ) as $f ) {
				$c = self::condomino_atual( (int) $f->id );
				if ( ! $c ) {
					$erros[] = sprintf( 'A fração %s não tem condómino registado.', $f->designacao );
				} elseif ( ! $c->consent_email || '' === $c->consent_email_ata ) {
					$erros[] = sprintf( 'Falta o consentimento para correio eletrónico de %s (fração %s), registado em ata.', $c->nome, $f->designacao );
				}
			}
		}
		return $erros;
	}

	/**
	 * Aplica o regime e ajusta os canais das frações.
	 */
	public static function aplicar_regime( int $condominio_id, string $regime, string $ata, int $responsavel ): void {
		Db::update(
			'condominios',
			$condominio_id,
			array(
				'regime'              => $regime,
				'regime_ata'          => $ata,
				'responsavel_user_id' => $responsavel,
			)
		);
		foreach ( self::fracoes( $condominio_id ) as $f ) {
			$c     = self::condomino_atual( (int) $f->id );
			$canal = 'presencial';
			if ( 'digital' === $regime ) {
				$canal = 'digital';
			} elseif ( 'hibrido' === $regime && $c && $c->consent_email && $c->consent_email_ata ) {
				$canal = $f->canal;
			}
			Db::update( 'fracoes', (int) $f->id, array( 'canal' => $canal, 'canal_pendente' => '' ) );
		}
		Db::log( $condominio_id, 'regime', self::REGIMES[ $regime ] . ' · ' . $ata );
	}

	/**
	 * Pedido de mudança de canal. Produz efeito no mês seguinte (RN07).
	 */
	public static function pedir_canal( int $fracao_id, string $canal ): string {
		$f = Db::get( 'fracoes', $fracao_id );
		if ( ! $f || ! isset( self::CANAIS[ $canal ] ) ) {
			return 'Pedido inválido.';
		}
		$cond = Db::get( 'condominios', (int) $f->condominio_id );
		if ( 'tradicional' === $cond->regime && 'digital' === $canal ) {
			return 'No regime tradicional todas as frações usam o circuito em papel. A mudança exige deliberação da assembleia.';
		}
		if ( 'digital' === $cond->regime && 'presencial' === $canal ) {
			return 'No regime 100% digital a passagem ao papel exige deliberação da assembleia sobre o regime.';
		}
		if ( 'digital' === $canal ) {
			$c = self::condomino_atual( $fracao_id );
			if ( ! $c || ! $c->consent_email ) {
				return 'O canal digital exige o consentimento do condómino para receber convocatórias por correio eletrónico.';
			}
		}
		Db::update(
			'fracoes',
			$fracao_id,
			array(
				'canal_pendente'       => $canal === $f->canal ? '' : $canal,
				'canal_pendente_desde' => condu_today(),
			)
		);
		Db::log( (int) $f->condominio_id, 'canal_pedido', $f->designacao . ' → ' . $canal );
		return '';
	}

	/**
	 * No primeiro dia do mês aplica as mudanças de canal pendentes.
	 */
	public static function aplicar_canais_pendentes(): int {
		global $wpdb;
		$t    = condu_table( 'fracoes' );
		$hoje = condu_today();
		$mes  = substr( $hoje, 0, 7 ) . '-01';
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE canal_pendente <> '' AND canal_pendente_desde < %s", $mes ) ); // phpcs:ignore
		foreach ( $rows as $f ) {
			Db::update( 'fracoes', (int) $f->id, array( 'canal' => $f->canal_pendente, 'canal_pendente' => '' ) );
		}
		return count( $rows );
	}

	/**
	 * Venda da fração: termina o condómino anterior e passa a fração ao papel (RN08).
	 */
	public static function transmitir( int $fracao_id, array $novo ): int {
		$f = Db::get( 'fracoes', $fracao_id );
		if ( ! $f ) {
			return 0;
		}
		$atual = self::condomino_atual( $fracao_id );
		if ( $atual ) {
			Db::update( 'condominos', (int) $atual->id, array( 'ativo' => 0, 'ate' => condu_today() ) );
		}
		$id = self::criar_condomino( $fracao_id, $novo );
		Db::update( 'fracoes', $fracao_id, array( 'canal' => 'presencial', 'canal_pendente' => '' ) );
		Db::log( (int) $f->condominio_id, 'transmissao', $f->designacao );
		return $id;
	}

	/**
	 * Cria um condómino e, se houver email, a respetiva conta de utilizador.
	 */
	/**
	 * Conta de utilizador para um email. Reaproveita a conta se já existir.
	 */
	public static function utilizador( string $email, string $nome, bool $convidar ): int {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return 0;
		}
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			if ( ! $user->has_cap( 'condu_condomino' ) && ! $user->has_cap( 'condu_gerir' ) ) {
				$user->add_role( 'condu_condomino' );
			}
			return (int) $user->ID;
		}
		$login = sanitize_user( strstr( $email, '@', true ), true ) ?: 'condomino';
		$base  = $login;
		$n     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$n );
		}
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 20 ),
				'display_name' => sanitize_text_field( $nome ?: $login ),
				'role'         => 'condu_condomino',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}
		if ( $convidar ) {
			Emails::convite( (int) $user_id );
		}
		return (int) $user_id;
	}

	public static function criar_condomino( int $fracao_id, array $d ): int {
		$email   = sanitize_email( $d['email'] ?? '' );
		$user_id = $email ? self::utilizador( $email, (string) ( $d['nome'] ?? '' ), ! empty( $d['convidar'] ) ) : 0;
		return Db::insert(
			'condominos',
			array(
				'fracao_id'         => $fracao_id,
				'user_id'           => (int) $user_id,
				'nome'              => sanitize_text_field( $d['nome'] ?? '' ),
				'email'             => $email,
				'telefone'          => sanitize_text_field( $d['telefone'] ?? '' ),
				'nif'               => sanitize_text_field( $d['nif'] ?? '' ),
				'consent_email'     => empty( $d['consent_email'] ) ? 0 : 1,
				'consent_email_ata' => sanitize_text_field( $d['consent_email_ata'] ?? '' ),
				'consent_contactos' => empty( $d['consent_contactos'] ) ? 0 : 1,
				'sem_meios'         => empty( $d['sem_meios'] ) ? 0 : 1,
				'desde'             => condu_today(),
				'ativo'             => 1,
			)
		);
	}

	/**
	 * Preço mensal que a empresa cobra ao condomínio, segundo o regime.
	 */
	public static function preco_servico( int $condominio_id ): float {
		$s    = condu_settings();
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			return 0;
		}
		$total = 0;
		foreach ( self::fracoes( $condominio_id ) as $f ) {
			if ( 'digital' === $cond->regime ) {
				$total += (float) $s['preco_digital'];
			} elseif ( 'hibrido' === $cond->regime ) {
				$total += 'digital' === $f->canal ? (float) $s['preco_hibrido_digital'] : (float) $s['preco_presencial'];
			} else {
				$total += (float) $s['preco_presencial'];
			}
		}
		return round( $total, 2 );
	}

	/**
	 * Assembleia à distância só quando todos têm meios ou a empresa os assegura (RN10).
	 */
	public static function pode_reuniao_distancia( int $condominio_id, bool $meios_assegurados ): bool {
		if ( $meios_assegurados ) {
			return true;
		}
		foreach ( self::condominos( $condominio_id ) as $c ) {
			if ( $c->sem_meios ) {
				return false;
			}
		}
		return true;
	}
}
