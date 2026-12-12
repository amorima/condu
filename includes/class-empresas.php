<?php
/**
 * Adesão e ciclo de vida da empresa gestora (RN01 a RN04).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Empresas {

	/** Estados da conta da empresa (RN02, RN04): só os dois primeiros escrevem. */
	public const ESTADOS = array(
		'experiencia' => 'Experiência',
		'ativa'       => 'Ativa',
		'consulta'    => 'Só consulta',
		'cancelada'   => 'Cancelada',
	);

	/**
	 * Valida os dados do formulário de registo (RN01), sem criar nada nem dizer
	 * se o email já tem conta: essa verificação fica para Registos::pedir(),
	 * que responde da mesma forma nos dois casos.
	 *
	 * A palavra-passe não faz parte do registo: escolhe-se na confirmação, por
	 * quem abriu a ligação do email (Registos::confirmar()).
	 *
	 * @param array $d nome, nif, responsavel, email, telefone e plano.
	 * @return array|\WP_Error Dados normalizados ou erro com
	 *                         array( 'campo' => … ) nos dados.
	 */
	public static function validar( array $d ) {
		$nome = sanitize_text_field( $d['nome'] ?? '' );
		if ( '' === $nome ) {
			return new \WP_Error( 'condu', 'Indique o nome da empresa.', array( 'campo' => 'nome' ) );
		}
		if ( mb_strlen( $nome ) > 190 ) {
			return new \WP_Error( 'condu', 'O nome da empresa tem no máximo 190 caracteres.', array( 'campo' => 'nome' ) );
		}
		$nif = preg_replace( '/\D/', '', (string) ( $d['nif'] ?? '' ) );
		if ( '' !== $nif && 9 !== strlen( $nif ) ) {
			return new \WP_Error( 'condu', 'O NIF da empresa tem 9 algarismos.', array( 'campo' => 'nif' ) );
		}
		$email = sanitize_email( $d['email'] ?? '' );
		if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
			return new \WP_Error( 'condu', 'Indique um endereço de correio eletrónico válido.', array( 'campo' => 'email' ) );
		}
		$tel = sanitize_text_field( $d['telefone'] ?? '' );
		if ( '' !== $tel && ( ! preg_match( '/^[0-9 +().\-]+$/', $tel ) || strlen( $tel ) > 40 ) ) {
			return new \WP_Error( 'condu', 'O telefone só pode ter algarismos, espaços e os sinais + ( ) -, até 40 caracteres.', array( 'campo' => 'telefone' ) );
		}
		$resp = mb_substr( sanitize_text_field( $d['responsavel'] ?? '' ), 0, 250 );
		return array(
			'nome'        => $nome,
			'nif'         => $nif,
			'email'       => $email,
			'telefone'    => $tel,
			'responsavel' => '' !== $resp ? $resp : $nome,
			'plano'       => 'anual' === ( $d['plano'] ?? '' ) ? 'anual' : 'mensal',
		);
	}

	/**
	 * Cria o utilizador (papel condu_empresa) e a empresa em experiência, a
	 * contar de hoje, depois de confirmado o email (RN01, RN02).
	 *
	 * A palavra-passe chega já em hash (wp_hash_password() da palavra-passe
	 * escolhida na confirmação): o utilizador é criado com uma palavra-passe
	 * aleatória e o hash escrito a seguir em user_pass, como faz o próprio
	 * wp_set_password().
	 *
	 * @param array  $d         Dados devolvidos por validar().
	 * @param string $pass_hash Hash da palavra-passe.
	 * @return int|\WP_Error Id da empresa. Código condu_conta quando o email já
	 *                       tem conta.
	 */
	public static function criar( array $d, string $pass_hash ) {
		global $wpdb;
		$email = sanitize_email( $d['email'] ?? '' );
		if ( ! is_email( $email ) || '' === $pass_hash ) {
			return new \WP_Error( 'condu', 'Não foi possível criar a conta. Registe a empresa de novo.' );
		}
		if ( email_exists( $email ) ) {
			return new \WP_Error( 'condu_conta', 'Não foi possível criar a conta com esta ligação. Se já tem conta no CONDU, entre ou recupere a palavra-passe.' );
		}
		$nome  = sanitize_text_field( $d['nome'] ?? '' );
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
				'user_pass'    => wp_generate_password( 32, true, true ),
				'display_name' => sanitize_text_field( $d['responsavel'] ?? '' ) ?: $nome,
				'role'         => 'condu_empresa',
			)
		);
		if ( is_wp_error( $user_id ) ) {
			// O texto do WordPress pode revelar contas existentes ou vir noutra língua.
			return new \WP_Error( 'condu', 'Não foi possível criar a conta. Registe a empresa de novo.' );
		}
		$wpdb->update( $wpdb->users, array( 'user_pass' => $pass_hash ), array( 'ID' => (int) $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( (int) $user_id );
		// Até a pessoa a escolher (confirmação do email, ligação ou perfil), a
		// conta conta como sem palavra-passe própria.
		Google::marcar_password( (int) $user_id, false );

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
		if ( ! $id ) {
			// Sem empresa, a conta ficava órfã: apaga-a e regista o erro.
			Db::last_error();
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $user_id );
			return new \WP_Error( 'condu', 'Não foi possível criar a conta. Tente de novo daqui a pouco.' );
		}
		Db::insert( 'empresa_membros', array( 'empresa_id' => $id, 'user_id' => (int) $user_id, 'papel' => 'dono', 'criado_em' => condu_now() ) );
		Equipa::limpar_cache();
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
				// Fim da experiência (RN02): o titular fica a saber que só consulta.
				self::avisar_titular( $e, 'Experiência terminada', 'A conta da empresa passou a só consulta. Subscreva para continuar a gerir.' );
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
	 * Muda o estado da conta da empresa por decisão do administrador da
	 * plataforma (wp-admin, CONDU › Empresas, ou painel da plataforma na área
	 * CONDU). Voltar a experiência dá um período novo, contado a partir de hoje
	 * com os dias das definições (RN02). Fica no registo de auditoria.
	 *
	 * Quem chama verifica a capacidade condu_admin e o nonce.
	 *
	 * @return true|\WP_Error
	 */
	public static function mudar_estado( int $empresa_id, string $estado ) {
		if ( ! isset( self::ESTADOS[ $estado ] ) ) {
			return new \WP_Error( 'condu', 'Escolha um estado válido.' );
		}
		$e = $empresa_id ? Db::get( 'empresas', $empresa_id ) : null;
		if ( ! $e ) {
			return new \WP_Error( 'condu', 'Esta empresa já não existe.' );
		}
		$upd = array( 'estado' => $estado );
		if ( 'experiencia' === $estado ) {
			$dias              = max( 0, (int) ( condu_settings()['experiencia_dias'] ?? 30 ) );
			$upd['trial_ends'] = wp_date( 'Y-m-d', strtotime( '+' . $dias . ' days', current_time( 'timestamp' ) ) );
		}
		if ( ! Db::update( 'empresas', (int) $e->id, $upd ) ) {
			Db::last_error();
			return new \WP_Error( 'condu', 'Não foi possível mudar o estado da empresa. Tente de novo.' );
		}
		Db::log( 0, 'empresa_estado', sprintf( 'Empresa #%d: de %s para %s', (int) $e->id, $e->estado, $estado ) );
		if ( $e->estado !== $estado ) {
			self::avisar_titular( $e, 'Estado da conta alterado', 'O estado da conta da empresa mudou.' );
		}
		return true;
	}

	/**
	 * Aviso push ao titular da empresa (tipo conta, que só o titular vê no
	 * cartão das notificações), com a página da conta.
	 */
	public static function avisar_titular( object $e, string $titulo, string $texto ): int {
		$dono = (int) $e->owner_user_id;
		return $dono ? Push::enviar( array( $dono ), 'conta', $titulo, $texto, condu_url( array( 'vista' => 'conta' ) ), 'conta-' . (int) $e->id ) : 0;
	}

	/**
	 * Cancelamento: a conta fica só de consulta e os dados continuam exportáveis (RN04).
	 */
	public static function cancelar( int $empresa_id ): void {
		Db::update( 'empresas', $empresa_id, array( 'estado' => 'cancelada' ) );
	}
}
