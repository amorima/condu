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
	 * Empresa gerida pelo utilizador: a de que é titular ou, para um
	 * funcionário, a da equipa a que pertence, se o acesso não estiver suspenso.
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
		$m = Equipa::membro( $user_id );
		return ( $m && Equipa::ativo( $m ) ) ? Db::get( 'empresas', (int) $m->empresa_id ) : null;
	}

	/**
	 * Titular da conta da empresa (owner_user_id). Só o titular gere a equipa,
	 * a subscrição, os dados da empresa e a exportação.
	 */
	public static function e_titular( int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		// Guardado durante o pedido: as verificações por área chamam-no muitas vezes.
		if ( ! isset( self::$titular[ $user_id ] ) ) {
			self::$titular[ $user_id ] = null !== Db::first( 'empresas', array( 'owner_user_id' => $user_id ) );
		}
		return self::$titular[ $user_id ];
	}

	/**
	 * Organização em nome da qual alguém escreve num condomínio, para o selo
	 * ao lado do nome nas conversas, notas e comentários:
	 * - 'empresa': titular ou funcionário não suspenso da empresa que gere o
	 *   condomínio, com o nome da empresa;
	 * - 'plataforma': administração do CONDU (condu_admin) sem empresa.
	 * Vem só da equipa guardada no servidor, nunca do nome que a pessoa
	 * escolhe, por isso confirma quem fala. Uma consulta por condomínio e por
	 * pedido, seja qual for o número de autores.
	 *
	 * @return array{tipo:string,nome:string}|null
	 */
	public static function organizacao( int $user_id, int $condominio_id ): ?array {
		static $equipas = array();
		if ( $user_id <= 0 ) {
			return null;
		}
		if ( ! array_key_exists( $condominio_id, $equipas ) ) {
			$equipas[ $condominio_id ] = null;
			$cond = $condominio_id ? Db::get( 'condominios', $condominio_id ) : null;
			$emp  = $cond ? Db::get( 'empresas', (int) $cond->empresa_id ) : null;
			if ( $emp ) {
				global $wpdb;
				$tm  = condu_table( 'empresa_membros' );
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$tm} WHERE empresa_id = %d AND estado <> 'suspenso'", (int) $emp->id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ids[] = (int) $emp->owner_user_id;
				$equipas[ $condominio_id ] = array(
					'nome' => (string) $emp->nome,
					'ids'  => array_flip( array_filter( $ids ) ),
				);
			}
		}
		$eq = $equipas[ $condominio_id ];
		if ( $eq && isset( $eq['ids'][ $user_id ] ) ) {
			return array(
				'tipo' => 'empresa',
				'nome' => $eq['nome'],
			);
		}
		$u = get_userdata( $user_id );
		if ( $u && $u->has_cap( 'condu_admin' ) && ! self::empresa( $user_id ) ) {
			return array(
				'tipo' => 'plataforma',
				'nome' => 'CONDU',
			);
		}
		return null;
	}

	/** @var array<int,bool> Utilizadores titulares de empresa, neste pedido. */
	private static $titular = array();

	/** Esquece o que foi guardado durante o pedido (depois de criar empresas ou mudar a equipa). */
	public static function limpar_cache(): void {
		self::$titular = array();
	}

	/**
	 * Membro da equipa com acesso ativo, ou null para o titular e para quem não
	 * pertence a nenhuma empresa.
	 */
	private static function funcionario(): ?object {
		if ( self::e_titular() ) {
			return null;
		}
		$m = Equipa::membro();
		return ( $m && Equipa::ativo( $m ) ) ? $m : null;
	}

	/**
	 * O condomínio está no âmbito do funcionário. O titular e os membros sem
	 * lista de condomínios têm acesso a todos os da empresa.
	 */
	private static function no_ambito( int $condominio_id ): bool {
		$m = self::funcionario();
		if ( ! $m ) {
			return true;
		}
		$ambito = Equipa::ambito( $m );
		return ! $ambito || in_array( $condominio_id, $ambito, true );
	}

	/**
	 * Nível do utilizador numa área (Equipa::AREAS): gerir, ver ou nenhum. O
	 * titular gere tudo; o funcionário tem o nível que o titular escolheu. Com
	 * $condominio_id, também exige que o condomínio seja gerido pelo utilizador.
	 */
	public static function nivel( string $area, int $condominio_id = 0 ): string {
		if ( $condominio_id && ! self::pode_gerir( $condominio_id ) ) {
			return 'nenhum';
		}
		if ( ! self::empresa() ) {
			return 'nenhum';
		}
		$m = self::funcionario();
		if ( ! $m ) {
			return 'gerir';
		}
		return Equipa::permissoes( $m )[ $area ] ?? 'nenhum';
	}

	/**
	 * Pode ver (ou, com $nivel gerir, gerir) uma área de um condomínio como
	 * empresa. Não considera o estado da empresa: para escrever, usa
	 * pode_escrever( $c, $area ).
	 */
	public static function pode_area( string $area, int $condominio_id = 0, string $nivel = 'ver' ): bool {
		$n = self::nivel( $area, $condominio_id );
		return 'gerir' === $n || ( 'ver' === $nivel && 'ver' === $n );
	}

	/**
	 * Pode criar condomínios: o titular, ou um funcionário com acesso a todos os
	 * condomínios e com gestão dos dados e definições.
	 */
	public static function pode_criar_condominios(): bool {
		$e = self::empresa();
		if ( ! $e ) {
			return false;
		}
		$m = self::funcionario();
		return ! $m || ( ! Equipa::ambito( $m ) && 'gerir' === ( Equipa::permissoes( $m )['definicoes'] ?? '' ) );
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
		if ( ! $e ) {
			return array();
		}
		$where = array( 'empresa_id' => (int) $e->id );
		$m     = self::funcionario();
		if ( $m && Equipa::ambito( $m ) ) {
			$where['id'] = Equipa::ambito( $m );
		}
		return Db::where( 'condominios', $where, 'nome ASC' );
	}

	/**
	 * O condomínio pertence à empresa do utilizador (titular ou funcionário) e,
	 * para um funcionário, está entre os condomínios a que o titular lhe deu
	 * acesso. É a única via de gestão: nem o papel de administrador nem a
	 * capacidade condu_gerir sozinha dão acesso a um condomínio (RN23).
	 *
	 * Diz só que o condomínio é do utilizador como empresa. Cada área (quotas,
	 * ocorrências, ...) verifica-se com pode_area() e pode_escrever( $c, $area ).
	 */
	public static function pode_gerir( int $condominio_id ): bool {
		if ( ! $condominio_id ) {
			return false;
		}
		$c = Db::get( 'condominios', $condominio_id );
		$e = self::empresa();
		return $c && $e && (int) $c->empresa_id === (int) $e->id && self::no_ambito( $condominio_id );
	}

	/**
	 * Escrita bloqueada quando a empresa está em modo de consulta (RN02) ou
	 * cancelada. Com $area, o funcionário também precisa de gerir essa área.
	 */
	public static function pode_escrever( int $condominio_id, string $area = '' ): bool {
		if ( ! self::pode_gerir( $condominio_id ) ) {
			return false;
		}
		$e = self::empresa();
		if ( ! $e || ! in_array( $e->estado, array( 'experiencia', 'ativa' ), true ) ) {
			return false;
		}
		return '' === $area || 'gerir' === self::nivel( $area );
	}

	/**
	 * Pode escrever como participante (ocorrências, notas, mural, mensagens): o
	 * condómino do prédio, ou a empresa que o gere quando pode escrever. Uma empresa
	 * só de consulta ou cancelada continua a ver, mas não escreve (RN02, RN04).
	 */
	public static function pode_participar( int $condominio_id, string $area = '' ): bool {
		// Quem gere o condomínio escreve como empresa, mesmo que esteja ligado a uma
		// fração dele: assim o modo de consulta não se contorna por aí. O
		// funcionário escreve só nas áreas que gere.
		if ( self::pode_gerir( $condominio_id ) ) {
			return self::pode_escrever( $condominio_id, $area );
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
