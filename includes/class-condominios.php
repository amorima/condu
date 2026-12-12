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

	/**
	 * URL da imagem do condomínio, ou vazio sem imagem (aparecem as iniciais).
	 *
	 * @param object $cond Linha da tabela condominios.
	 */
	public static function imagem_url( object $cond ): string {
		return Perfil::url_imagem( (string) ( $cond->imagem ?? '' ) );
	}

	/**
	 * Grava a imagem do condomínio, recortada em quadrado, e apaga a anterior.
	 * As permissões verificam-se em Actions::dispatch().
	 *
	 * @param array $file Entrada de $_FILES.
	 * @return true|\WP_Error
	 */
	public static function guardar_imagem( int $condominio_id, array $file ) {
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond ) {
			return new \WP_Error( 'condu', 'Condomínio não encontrado.' );
		}
		$img = Perfil::guardar_imagem( $file );
		if ( is_wp_error( $img ) ) {
			return $img;
		}
		if ( ! Db::update( 'condominios', $condominio_id, array( 'imagem' => $img['file'] ) ) ) {
			Perfil::apagar_imagem( $img['file'] );
			return new \WP_Error( 'condu', 'Não foi possível guardar a imagem do condomínio. Tente de novo.' );
		}
		Perfil::apagar_imagem( (string) ( $cond->imagem ?? '' ) );
		return true;
	}

	/**
	 * Remove a imagem do condomínio.
	 *
	 * @return bool false se não havia imagem.
	 */
	public static function remover_imagem( int $condominio_id ): bool {
		$cond = Db::get( 'condominios', $condominio_id );
		if ( ! $cond || '' === (string) ( $cond->imagem ?? '' ) ) {
			return false;
		}
		Db::update( 'condominios', $condominio_id, array( 'imagem' => '' ) );
		Perfil::apagar_imagem( (string) $cond->imagem );
		return true;
	}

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

	/**
	 * Condóminos atuais de várias frações numa só consulta. Quando uma fração
	 * tem mais de um registo ativo, fica o mais recente, como em condomino_atual().
	 *
	 * @param int[] $fracao_ids Identificadores das frações.
	 * @return array fracao_id => condómino (objeto).
	 */
	public static function condominos_atuais( array $fracao_ids ): array {
		$fracao_ids = array_values( array_unique( array_filter( array_map( 'intval', $fracao_ids ) ) ) );
		$out        = array();
		if ( ! $fracao_ids ) {
			return $out;
		}
		foreach ( Db::where( 'condominos', array( 'fracao_id' => $fracao_ids, 'ativo' => 1 ), 'id ASC' ) as $c ) {
			$out[ (int) $c->fracao_id ] = $c;
		}
		return $out;
	}

	/**
	 * Número de frações ativas por condomínio, contado em SQL.
	 *
	 * @param int[] $ids Identificadores dos condomínios.
	 * @return array condominio_id => número de frações ativas.
	 */
	public static function contar_fracoes( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$t    = condu_table( 'fracoes' );
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( "SELECT condominio_id, COUNT(*) AS n FROM {$t} WHERE ativa = 1 AND condominio_id IN ({$in}) GROUP BY condominio_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->condominio_id ] = (int) $r->n;
		}
		return $out;
	}

	public static function condominos( int $condominio_id ): array {
		$ids = array_map( static fn( $f ) => (int) $f->id, self::fracoes( $condominio_id ) );
		return $ids ? Db::where( 'condominos', array( 'fracao_id' => $ids, 'ativo' => 1 ), 'nome ASC' ) : array();
	}

	public static function soma_permilagem( int $condominio_id ): float {
		return array_sum( array_map( static fn( $f ) => (float) $f->permilagem, self::fracoes( $condominio_id ) ) );
	}

	/**
	 * Fração ativa do condomínio com esta designação, para evitar frações
	 * repetidas. A comparação segue a colação da tabela (sem distinguir
	 * maiúsculas nem acentos).
	 *
	 * @param int $exceto Fração a ignorar (a que está a ser editada ou reativada).
	 */
	public static function fracao_por_designacao( int $condominio_id, string $designacao, int $exceto = 0 ): ?object {
		global $wpdb;
		$t   = condu_table( 'fracoes' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE condominio_id = %d AND ativa = 1 AND designacao = %s AND id <> %d ORDER BY id ASC LIMIT 1", $condominio_id, trim( $designacao ), $exceto ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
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
		$antes = Db::get( 'condominios', $condominio_id );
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
		// Novo responsável de prédio (RN09): passa a acompanhar e confirmar os
		// trabalhos no local, por isso é avisado. O texto não leva nomes.
		if ( $responsavel > 0 && ( ! $antes || (int) $antes->responsavel_user_id !== $responsavel ) && self::responsavel_ativo( $condominio_id ) === $responsavel ) {
			Push::enviar( array( $responsavel ), 'ocorrencias', 'Responsável de prédio', 'Foi designado responsável de prédio. Pode acompanhar e confirmar trabalhos no local.', Emails::url_condomino( 'ocorrencias', $condominio_id ), 'responsavel-' . $condominio_id );
		}
	}

	/**
	 * Conta do responsável de prédio, se ainda for condómino ativo do prédio
	 * (só assim abre a área), ou 0.
	 */
	public static function responsavel_ativo( int $condominio_id ): int {
		$c   = Db::get( 'condominios', $condominio_id );
		$uid = $c ? (int) $c->responsavel_user_id : 0;
		return ( $uid > 0 && Access::e_condomino_de( $condominio_id, $uid ) ) ? $uid : 0;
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
	 * Desliga uma conta de um condomínio depois de a fração deixar de lhe pertencer
	 * (correção do email ou venda), para não ficar com acesso por engano (RN23).
	 *
	 * - Se a conta continua a ser condómino desse condomínio por outra fração, nada muda.
	 * - Se era a responsável de prédio, o cargo fica vago e regista-se (RN09).
	 * - O papel condu_condomino só sai quando a conta já não tem frações e tem outro
	 *   papel; uma conta só de condómino mantém-no e passa a ver o ecrã "sem acesso"
	 *   do CONDU, em vez de cair no wp-admin.
	 *
	 * @return bool true se o cargo de responsável de prédio ficou vago.
	 */
	public static function desligar_conta( int $user_id, int $condominio_id ): bool {
		if ( ! $user_id || Access::e_condomino_de( $condominio_id, $user_id ) ) {
			return false;
		}
		$vago = false;
		$cond = Db::get( 'condominios', $condominio_id );
		if ( $cond && (int) $cond->responsavel_user_id === $user_id ) {
			Db::update( 'condominios', $condominio_id, array( 'responsavel_user_id' => 0 ) );
			Db::log( $condominio_id, 'responsavel_vago', sprintf( 'A conta #%d deixou de ser condómino e de ser responsável de prédio.', $user_id ) );
			$vago = true;
		}
		if ( ! Db::first( 'condominos', array( 'user_id' => $user_id, 'ativo' => 1 ) ) ) {
			$u = get_userdata( $user_id );
			if ( $u && in_array( 'condu_condomino', (array) $u->roles, true ) && count( (array) $u->roles ) > 1 ) {
				$u->remove_role( 'condu_condomino' );
			}
		}
		return $vago;
	}

	/**
	 * O email pertence a uma conta de gestão (empresa ou administrador da plataforma)?
	 * Essas contas não são ligadas a frações: um gestor ligado como condómino
	 * contornaria o modo de consulta da empresa (RN02, RN04).
	 */
	public static function email_de_gestao( string $email ): bool {
		$user = '' !== $email ? get_user_by( 'email', sanitize_email( $email ) ) : false;
		return $user && ( $user->has_cap( 'condu_gerir' ) || $user->has_cap( 'condu_admin' ) );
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
		// Depois de criar o novo condómino, para a revenda à mesma pessoa não lhe tirar o acesso.
		if ( $atual ) {
			self::desligar_conta( (int) $atual->user_id, (int) $f->condominio_id );
		}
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
		if ( $user && ( $user->has_cap( 'condu_gerir' ) || $user->has_cap( 'condu_admin' ) ) ) {
			return 0; // Contas de gestão não ficam ligadas a frações (ver email_de_gestao()).
		}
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
		// A palavra-passe aleatória não é da pessoa: define-a com o convite.
		Google::marcar_password( (int) $user_id, false );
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
