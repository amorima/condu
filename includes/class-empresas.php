<?php
/**
 * Adesão e ciclo de vida da empresa gestora (RN01 a RN04).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Empresas {

	/**
	 * Regista uma empresa com 30 dias de experiência, sem cartão (RN02).
	 *
	 * @return int|\WP_Error
	 */
	public static function registar( array $d ) {
		$email = sanitize_email( $d['email'] ?? '' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'condu', 'Indique um endereço de correio eletrónico válido.', array( 'campo' => 'email' ) );
		}
		// Mensagem neutra: não confirma que o endereço tem conta (RN01).
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'condu', 'Não foi possível criar a conta com este endereço. Se já tem conta no CONDU, entre ou recupere a palavra-passe.', array( 'campo' => 'email' ) );
		}
		$nome = sanitize_text_field( $d['nome'] ?? '' );
		if ( '' === $nome ) {
			return new \WP_Error( 'condu', 'Indique o nome da empresa.', array( 'campo' => 'nome' ) );
		}
		$pass = (string) ( $d['password'] ?? '' );
		if ( strlen( $pass ) < 10 ) {
			return new \WP_Error( 'condu', 'A palavra-passe tem de ter pelo menos 10 caracteres.', array( 'campo' => 'password' ) );
		}
		$login = sanitize_user( strstr( $email, '@', true ), true ) ?: 'empresa';
		$base  = $login;
		$i     = 1;
		while ( username_exists( $login ) ) {
			$login = $base . ( ++$i );
		}
		$user_id = wp_insert_user(
			array(
				'user_login'   => $login,
				'user_email'   => $email,
				'user_pass'    => $pass,
				'display_name' => sanitize_text_field( $d['responsavel'] ?? $nome ),
				'role'         => 'condu_empresa',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			// O texto do WordPress pode revelar contas existentes ou vir noutra língua.
			return new \WP_Error( 'condu', 'Não foi possível criar a conta. Confirme os dados e tente de novo.' );
		}
		$s  = condu_settings();
		$id = Db::insert(
			'empresas',
			array(
				'nome'          => $nome,
				'nif'           => preg_replace( '/\D/', '', (string) ( $d['nif'] ?? '' ) ),
				'email'         => $email,
				'telefone'      => sanitize_text_field( $d['telefone'] ?? '' ),
				'owner_user_id' => (int) $user_id,
				'plano'         => 'anual' === ( $d['plano'] ?? '' ) ? 'anual' : 'mensal',
				'estado'        => 'experiencia',
				'trial_ends'    => wp_date( 'Y-m-d', strtotime( '+' . (int) $s['experiencia_dias'] . ' days', current_time( 'timestamp' ) ) ),
				'criado_em'     => condu_now(),
			)
		);
		Db::insert( 'empresa_membros', array( 'empresa_id' => $id, 'user_id' => (int) $user_id, 'papel' => 'dono' ) );
		Emails::boas_vindas_empresa( $id );
		return $id;
	}

	/**
	 * Fim do período de experiência: a conta passa a modo de consulta (RN02).
	 */
	public static function rever_experiencias(): int {
		$n = 0;
		foreach ( Db::where( 'empresas', array( 'estado' => 'experiencia' ) ) as $e ) {
			if ( $e->trial_ends && $e->trial_ends < condu_today() ) {
				Db::update( 'empresas', (int) $e->id, array( 'estado' => 'consulta' ) );
				++$n;
			}
		}
		return $n;
	}

	public static function dias_experiencia( object $e ): int {
		if ( 'experiencia' !== $e->estado || ! $e->trial_ends ) {
			return 0;
		}
		return max( 0, (int) ceil( ( strtotime( $e->trial_ends ) - strtotime( condu_today() ) ) / DAY_IN_SECONDS ) );
	}

	public static function subscrever( int $empresa_id, string $plano ): void {
		Db::update(
			'empresas',
			$empresa_id,
			array(
				'estado' => 'ativa',
				'plano'  => 'anual' === $plano ? 'anual' : 'mensal',
			)
		);
	}

	/**
	 * Cancelamento: a conta fica só de consulta e os dados continuam exportáveis (RN04).
	 */
	public static function cancelar( int $empresa_id ): void {
		Db::update( 'empresas', $empresa_id, array( 'estado' => 'cancelada' ) );
	}
}
