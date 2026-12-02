<?php
/**
 * Controlo de acesso. Cada utilizador só vê o seu condomínio (RN23).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Access {

	/**
	 * Empresa gerida pelo utilizador (dono ou membro).
	 */
	public static function empresa( int $user_id = 0 ): ?object {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id ) {
			return null;
		}
		$e = Db::first( 'empresas', array( 'owner_user_id' => $user_id ) );
		if ( $e ) {
			return $e;
		}
		$m = Db::first( 'empresa_membros', array( 'user_id' => $user_id ) );
		return $m ? Db::get( 'empresas', (int) $m->empresa_id ) : null;
	}

	/**
	 * Administrador da plataforma: gere as empresas registadas, as subscrições e
	 * a faturação, no wp-admin. Não dá acesso a condomínios: esse acesso depende
	 * sempre da empresa do utilizador (empresa()) ou de ser condómino (RN23).
	 * Serve ao wp-admin e para mostrar os detalhes dos erros da base de dados.
	 */
	public static function is_admin(): bool {
		return current_user_can( 'condu_admin' );
	}

	/**
	 * Condomínios que o utilizador pode gerir: só os da sua empresa (RN23). O
	 * administrador da plataforma sem empresa própria não gere nenhum.
	 */
	public static function condominios_geridos(): array {
		$e = self::empresa();
		return $e ? Db::where( 'condominios', array( 'empresa_id' => (int) $e->id ), 'nome ASC' ) : array();
	}

	/**
	 * O condomínio pertence à empresa do utilizador (dono ou membro). É a única
	 * via de gestão: nem o papel de administrador nem a capacidade condu_gerir
	 * sozinha dão acesso a um condomínio (RN23).
	 */
	public static function pode_gerir( int $condominio_id ): bool {
		if ( ! $condominio_id ) {
			return false;
		}
		$c = Db::get( 'condominios', $condominio_id );
		$e = self::empresa();
		return $c && $e && (int) $c->empresa_id === (int) $e->id;
	}

	/**
	 * Escrita bloqueada quando a empresa está em modo de consulta (RN02) ou cancelada.
	 */
	public static function pode_escrever( int $condominio_id ): bool {
		if ( ! self::pode_gerir( $condominio_id ) ) {
			return false;
		}
		$e = self::empresa();
		return $e && in_array( $e->estado, array( 'experiencia', 'ativa' ), true );
	}

	/**
	 * Pode escrever como participante (ocorrências, notas, mural, mensagens): o
	 * condómino do prédio, ou a empresa que o gere quando pode escrever. Uma empresa
	 * só de consulta ou cancelada continua a ver, mas não escreve (RN02, RN04).
	 */
	public static function pode_participar( int $condominio_id ): bool {
		// Quem gere o condomínio escreve como empresa, mesmo que esteja ligado a uma
		// fração dele: assim o modo de consulta não se contorna por aí.
		if ( self::pode_gerir( $condominio_id ) ) {
			return self::pode_escrever( $condominio_id );
		}
		return self::e_condomino_de( $condominio_id );
	}

	/**
	 * Registos de condómino ativos do utilizador (uma pessoa pode ter várias frações).
	 * Só contam as frações ativas: uma fração desativada pela empresa deixa de dar
	 * acesso ao condomínio, e volta a dá-lo se for reativada (RN23).
	 */
	public static function condominos_do_utilizador( int $user_id = 0 ): array {
		global $wpdb;
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id ) {
			return array();
		}
		$tc = condu_table( 'condominos' );
		$tf = condu_table( 'fracoes' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT c.* FROM {$tc} c INNER JOIN {$tf} f ON f.id = c.fracao_id WHERE c.user_id = %d AND c.ativo = 1 AND f.ativa = 1 ORDER BY c.id ASC", $user_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Registos de condómino ativos do utilizador num condomínio, em frações
	 * ativas. Os documentos de uma fração ficam ligados a um destes registos, e
	 * não à fração, para quem compra uma fração não ver os do vendedor (RN08,
	 * RN20, RN23).
	 *
	 * @return array id do registo de condómino => id da fração.
	 */
	public static function registos_no_condominio( int $condominio_id, int $user_id = 0 ): array {
		global $wpdb;
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id || ! $condominio_id ) {
			return array();
		}
		$tc   = condu_table( 'condominos' );
		$tf   = condu_table( 'fracoes' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT c.id, c.fracao_id FROM {$tc} c INNER JOIN {$tf} f ON f.id = c.fracao_id WHERE c.user_id = %d AND c.ativo = 1 AND f.ativa = 1 AND f.condominio_id = %d ORDER BY c.id ASC", $user_id, $condominio_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->id ] = (int) $r->fracao_id;
		}
		return $out;
	}

	/**
	 * Frações ativas do utilizador como condómino.
	 */
	public static function fracoes_do_utilizador( int $user_id = 0 ): array {
		$ids = array_map( static fn( $c ) => (int) $c->fracao_id, self::condominos_do_utilizador( $user_id ) );
		return $ids ? Db::where( 'fracoes', array( 'id' => $ids, 'ativa' => 1 ), 'designacao ASC' ) : array();
	}

	public static function condominios_do_condomino( int $user_id = 0 ): array {
		$ids = array_values( array_unique( array_map( static fn( $f ) => (int) $f->condominio_id, self::fracoes_do_utilizador( $user_id ) ) ) );
		return $ids ? Db::where( 'condominios', array( 'id' => $ids ), 'nome ASC' ) : array();
	}

	public static function e_condomino_de( int $condominio_id, int $user_id = 0 ): bool {
		foreach ( self::fracoes_do_utilizador( $user_id ) as $f ) {
			if ( (int) $f->condominio_id === $condominio_id ) {
				return true;
			}
		}
		return false;
	}

	public static function e_dono_fracao( int $fracao_id, int $user_id = 0 ): bool {
		foreach ( self::fracoes_do_utilizador( $user_id ) as $f ) {
			if ( (int) $f->id === $fracao_id ) {
				return true;
			}
		}
		return false;
	}

	public static function e_responsavel( int $condominio_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		$c       = Db::get( 'condominios', $condominio_id );
		return $c && $user_id && (int) $c->responsavel_user_id === $user_id;
	}

	/**
	 * Pode ver dados do condomínio, como gestor ou como condómino.
	 */
	public static function pode_ver( int $condominio_id ): bool {
		return self::pode_gerir( $condominio_id ) || self::e_condomino_de( $condominio_id );
	}

	/**
	 * Termina um pedido sem autorização (403).
	 *
	 * Nas páginas do wp-admin (CONDU › …), em AJAX e na REST mantém o wp_die. No
	 * resto (admin-post.php, frontend) mostra uma página completa do CONDU, com a
	 * barra superior, para o utilizador poder voltar à área ou sair.
	 */
	public static function deny(): void {
		$script   = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
		$wp_admin = is_admin() && 'admin-post.php' !== $script;
		$rest     = defined( 'REST_REQUEST' ) && REST_REQUEST;
		if ( $wp_admin || $rest || wp_doing_ajax() || wp_doing_cron() || headers_sent() ) {
			wp_die( esc_html__( 'Não tem permissão para esta operação.', 'condu' ), '', array( 'response' => 403 ) );
		}
		Frontend::pagina_negada();
		exit;
	}
}
