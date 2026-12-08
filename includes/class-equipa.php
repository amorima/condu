<?php
/**
 * Equipa da empresa gestora: funcionários com acesso aos condomínios e nível de
 * acesso escolhido pelo titular da conta.
 *
 * Cada funcionário é uma linha de empresa_membros (papel funcionario), com:
 * - permissoes: nível por área (nenhum, ver ou gerir), em JSON;
 * - condominios: lista de condomínios a que tem acesso, em JSON (vazia = todos);
 * - estado: ativo ou suspenso.
 *
 * O titular (owner_user_id da empresa) tem sempre acesso total e é o único que
 * gere a equipa, a subscrição, os dados da empresa e a exportação. Cada
 * funcionário continua a ver só os condomínios da sua empresa (RN23), e o modo
 * de consulta da empresa vale para todos (RN02, RN04).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Equipa {

	/** Áreas de permissão: chave => nome e separadores da ficha do condomínio que abrange. */
	public const AREAS = array(
		'fracoes'     => array(
			'label' => 'Frações e condóminos',
			'texto' => 'Frações, permilagens, condóminos, convites e vendas.',
			'tabs'  => array( 'fracoes' ),
		),
		'quotas'      => array(
			'label' => 'Quotas e pagamentos',
			'texto' => 'Emissão de quotas, pagamentos, recibos e devedores.',
			'tabs'  => array( 'quotas' ),
		),
		'ocorrencias' => array(
			'label' => 'Ocorrências e despesas',
			'texto' => 'Ocorrências, orçamentos, obras e despesas.',
			'tabs'  => array( 'ocorrencias', 'despesas' ),
		),
		'sinistros'   => array(
			'label' => 'Sinistros',
			'texto' => 'Participações ao seguro e acompanhamento dos processos.',
			'tabs'  => array( 'sinistros' ),
		),
		'assembleias' => array(
			'label' => 'Assembleias',
			'texto' => 'Assembleias, convocatórias e atas.',
			'tabs'  => array( 'assembleias' ),
		),
		'documentos'  => array(
			'label' => 'Documentos',
			'texto' => 'Arquivo do condomínio e declarações de encargos.',
			'tabs'  => array( 'documentos' ),
		),
		'comunicacao' => array(
			'label' => 'Comunicação',
			'texto' => 'Mural, mensagens aos condóminos e espaços comuns.',
			'tabs'  => array( 'comunicacao' ),
		),
		'definicoes'  => array(
			'label' => 'Dados e definições',
			'texto' => 'Dados do condomínio, regime, pagamentos online e conta Stripe.',
			'tabs'  => array( 'definicoes' ),
		),
	);

	public const NIVEIS = array(
		'nenhum' => 'Sem acesso',
		'ver'    => 'Ver',
		'gerir'  => 'Ver e gerir',
	);

	/** Perfis predefinidos. As áreas que não aparecem ficam sem acesso. */
	public const PERFIS = array(
		'completo'   => array(
			'label' => 'Gestão completa',
			'texto' => 'Gere tudo nos condomínios a que tem acesso.',
			'areas' => array(
				'fracoes'     => 'gerir',
				'quotas'      => 'gerir',
				'ocorrencias' => 'gerir',
				'sinistros'   => 'gerir',
				'assembleias' => 'gerir',
				'documentos'  => 'gerir',
				'comunicacao' => 'gerir',
				'definicoes'  => 'gerir',
			),
		),
		'consulta'   => array(
			'label' => 'Só visualizar',
			'texto' => 'Vê tudo e não altera nada.',
			'areas' => array(
				'fracoes'     => 'ver',
				'quotas'      => 'ver',
				'ocorrencias' => 'ver',
				'sinistros'   => 'ver',
				'assembleias' => 'ver',
				'documentos'  => 'ver',
				'comunicacao' => 'ver',
				'definicoes'  => 'ver',
			),
		),
		'sinistros'  => array(
			'label' => 'Sinistros',
			'texto' => 'Trata dos sinistros; vê as ocorrências e as frações. Abre as apólices e os anexos das ocorrências, mas não o arquivo todo.',
			'areas' => array(
				'sinistros'   => 'gerir',
				'ocorrencias' => 'ver',
				'fracoes'     => 'ver',
			),
		),
		'manutencao' => array(
			'label' => 'Manutenção',
			'texto' => 'Trata das ocorrências, das obras e dos sinistros e fala com os condóminos.',
			'areas' => array(
				'ocorrencias' => 'gerir',
				'sinistros'   => 'gerir',
				'comunicacao' => 'gerir',
				'fracoes'     => 'ver',
				'documentos'  => 'ver',
			),
		),
		'cobranca'   => array(
			'label' => 'Cobrança',
			'texto' => 'Emite quotas e regista pagamentos; vê as frações e os documentos.',
			'areas' => array(
				'quotas'     => 'gerir',
				'fracoes'    => 'ver',
				'documentos' => 'ver',
			),
		),
		'secretaria' => array(
			'label' => 'Secretaria',
			'texto' => 'Trata das assembleias, dos documentos e da comunicação; vê as frações.',
			'areas' => array(
				'assembleias' => 'gerir',
				'documentos'  => 'gerir',
				'comunicacao' => 'gerir',
				'fracoes'     => 'ver',
			),
		),
	);

	/**
	 * Área de cada ação de gestão (Actions::GESTAO). dispatch() exige o nível
	 * gerir nesta área, além da escrita da empresa. Uma ação de GESTAO sem área
	 * aqui fica reservada ao titular.
	 */
	public const ACOES = array(
		'condominio_guardar'        => 'definicoes',
		'condominio_imagem'         => 'definicoes',
		'condominio_imagem_remover' => 'definicoes',
		'condominio_regime'         => 'definicoes',
		'condominio_pagamentos'     => 'definicoes',
		'stripe_ligar'              => 'definicoes',
		'stripe_conta_teste'        => 'definicoes',
		'stripe_conta_teste_apagar' => 'definicoes',
		'fracao_guardar'            => 'fracoes',
		'fracoes_importar'          => 'fracoes',
		'condomino_guardar'         => 'fracoes',
		'fracao_transmitir'         => 'fracoes',
		'condomino_adicionar'       => 'fracoes',
		'fracao_desativar'          => 'fracoes',
		'fracao_reativar'           => 'fracoes',
		'quotas_emitir'             => 'quotas',
		'quota_anular'              => 'quotas',
		'pagamento_manual'          => 'quotas',
		'pagamento_anular'          => 'quotas',
		'ocorrencia_classificar'    => 'ocorrencias',
		'orcamento_adicionar'       => 'ocorrencias',
		'orcamento_escolher'        => 'ocorrencias',
		'despesa_adicionar'         => 'ocorrencias',
		'sinistro_guardar'          => 'sinistros',
		'assembleia_criar'          => 'assembleias',
		'assembleia_convocar'       => 'assembleias',
		'convocatoria_entregue'     => 'assembleias',
		'ata_arquivar'              => 'assembleias',
		'documento_enviar'          => 'documentos',
		'declaracao_emitir'         => 'documentos',
		'espaco_guardar'            => 'comunicacao',
		'mural_fixar'               => 'comunicacao',
	);

	/** @var array<int, object|false> Linha de membro por utilizador, neste pedido. */
	private static $cache = array();

	public static function limpar_cache(): void {
		self::$cache = array();
		Access::limpar_cache();
	}

	/**
	 * Linha de empresa_membros de um utilizador que não é titular de empresa
	 * (funcionário ou membro antigo), seja qual for o estado.
	 */
	public static function membro( int $user_id = 0 ): ?object {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id ) {
			return null;
		}
		if ( ! array_key_exists( $user_id, self::$cache ) ) {
			$m = Db::first( 'empresa_membros', array( 'user_id' => $user_id ), 'id ASC' );
			self::$cache[ $user_id ] = ( $m && 'dono' !== $m->papel ) ? $m : false;
		}
		return self::$cache[ $user_id ] ?: null;
	}

	/** Membro com acesso: não suspenso. */
	public static function ativo( object $m ): bool {
		return 'suspenso' !== (string) ( $m->estado ?? 'ativo' );
	}

	/**
	 * Nível de cada área. Os membros criados antes da equipa (papel gestor, sem
	 * permissões guardadas) mantêm o acesso total que tinham.
	 *
	 * @return array<string,string>
	 */
	public static function permissoes( object $m ): array {
		$guardado = json_decode( (string) ( $m->permissoes ?? '' ), true );
		if ( ! is_array( $guardado ) ) {
			return 'funcionario' === $m->papel ? self::normalizar( array() ) : self::PERFIS['completo']['areas'];
		}
		return self::normalizar( $guardado );
	}

	/**
	 * Lista completa de áreas com níveis válidos; o que faltar fica sem acesso.
	 *
	 * @param array $niveis área => nível.
	 * @return array<string,string>
	 */
	public static function normalizar( array $niveis ): array {
		$out = array();
		foreach ( array_keys( self::AREAS ) as $a ) {
			$n         = (string) ( $niveis[ $a ] ?? 'nenhum' );
			$out[ $a ] = isset( self::NIVEIS[ $n ] ) ? $n : 'nenhum';
		}
		return $out;
	}

	/**
	 * Condomínios a que o membro tem acesso. Lista vazia: todos os da empresa,
	 * incluindo os que forem criados depois.
	 *
	 * @return int[]
	 */
	public static function ambito( object $m ): array {
		$ids = json_decode( (string) ( $m->condominios ?? '' ), true );
		return is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) : array();
	}

	/** Perfil predefinido que corresponde às permissões, ou personalizado. */
	public static function perfil_de( array $perm ): string {
		$perm = self::normalizar( $perm );
		foreach ( self::PERFIS as $k => $p ) {
			if ( self::normalizar( $p['areas'] ) === $perm ) {
				return $k;
			}
		}
		return 'personalizado';
	}

	/** Nome do perfil para listas. */
	public static function perfil_label( array $perm ): string {
		$k = self::perfil_de( $perm );
		return self::PERFIS[ $k ]['label'] ?? 'Personalizado';
	}

	/**
	 * Área de cada separador da ficha do condomínio. O resumo não tem área: cada
	 * bloco dele verifica a sua.
	 */
	public static function area_do_separador( string $tab ): string {
		foreach ( self::AREAS as $a => $d ) {
			if ( in_array( $tab, $d['tabs'], true ) ) {
				return $a;
			}
		}
		return '';
	}

	/**
	 * Áreas de que depende a leitura de um documento: basta uma. Os anexos de
	 * ocorrências e os orçamentos seguem as ocorrências e os sinistros; os recibos
	 * das quotas (faturas de uma fração, Documentos::emitir_recibo()) seguem as
	 * quotas; as faturas das despesas (sem fração) seguem as ocorrências e as
	 * quotas; as atas e convocatórias as assembleias e os seguros os sinistros.
	 * Tudo segue também Documentos.
	 *
	 * @return string[]
	 */
	public static function areas_do_documento( object $doc ): array {
		if ( (int) $doc->ocorrencia_id > 0 || in_array( $doc->categoria, array( 'ocorrencia', 'orcamento' ), true ) ) {
			return array( 'ocorrencias', 'sinistros', 'documentos' );
		}
		if ( 'fatura' === $doc->categoria && (int) $doc->fracao_id > 0 ) {
			return array( 'quotas', 'documentos' );
		}
		$mapa = array(
			'fatura'       => array( 'ocorrencias', 'quotas', 'documentos' ),
			'ata'          => array( 'assembleias', 'documentos' ),
			'convocatoria' => array( 'assembleias', 'documentos' ),
			'seguro'       => array( 'sinistros', 'documentos' ),
		);
		return $mapa[ (string) $doc->categoria ] ?? array( 'documentos' );
	}

	/**
	 * Funcionários e outros membros da empresa (sem o titular), com o nome e o
	 * email da conta, numa só consulta.
	 *
	 * @return object[]
	 */
	public static function membros( int $empresa_id ): array {
		global $wpdb;
		$tm = condu_table( 'empresa_membros' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.*, u.display_name, u.user_email FROM {$tm} m LEFT JOIN {$wpdb->users} u ON u.ID = m.user_id WHERE m.empresa_id = %d AND m.papel <> 'dono' ORDER BY u.display_name ASC, m.id ASC", $empresa_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Valida o âmbito pedido: só condomínios da própria empresa (RN23).
	 *
	 * @param int[] $ids Condomínios escolhidos; vazio = todos.
	 * @return int[]|\WP_Error
	 */
	private static function validar_ambito( int $empresa_id, array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$validos = array_map( static fn( $c ) => (int) $c->id, Db::where( 'condominios', array( 'empresa_id' => $empresa_id, 'id' => $ids ), '' ) );
		if ( count( $validos ) !== count( $ids ) ) {
			return new \WP_Error( 'condu', 'Escolha só condomínios da sua empresa.', array( 'campo' => 'condominios' ) );
		}
		sort( $validos );
		return $validos;
	}

	/**
	 * Junta um funcionário à empresa. Sem conta com o email, cria-a e envia o
	 * convite para definir a palavra-passe. Com conta, só a aceita se for uma
	 * conta de gestão sem empresa (por exemplo, um funcionário removido antes):
	 * as contas de condómino e de administrador não passam a contas de gestão,
	 * tal como em Condominios::utilizador().
	 *
	 * @param array $d nome, email, permissoes (área => nível), condominios (ids).
	 * @return int|\WP_Error Id da linha de empresa_membros.
	 */
	public static function convidar( object $empresa, array $d ) {
		$email = sanitize_email( (string) ( $d['email'] ?? '' ) );
		$nome  = sanitize_text_field( (string) ( $d['nome'] ?? '' ) );
		if ( '' === $nome ) {
			return new \WP_Error( 'condu', 'Indique o nome do funcionário.', array( 'campo' => 'nome' ) );
		}
		if ( ! is_email( $email ) ) {
			return new \WP_Error( 'condu', 'Indique um email válido.', array( 'campo' => 'email' ) );
		}
		$ambito = self::validar_ambito( (int) $empresa->id, (array) ( $d['condominios'] ?? array() ) );
		if ( is_wp_error( $ambito ) ) {
			return $ambito;
		}
		$user = get_user_by( 'email', $email );
		$novo = false;
		if ( $user ) {
			if ( Db::first( 'empresa_membros', array( 'user_id' => (int) $user->ID ) ) || Db::first( 'empresas', array( 'owner_user_id' => (int) $user->ID ) ) ) {
				return new \WP_Error( 'condu', 'Este email já pertence a uma conta de empresa. Cada conta só pode estar numa empresa.', array( 'campo' => 'email' ) );
			}
			if ( ! $user->has_cap( 'condu_gerir' ) || $user->has_cap( 'condu_admin' ) || $user->has_cap( 'condu_condomino' ) ) {
				return new \WP_Error( 'condu', 'Este email já tem uma conta no CONDU que não é de gestão (por exemplo, de condómino). Use outro email para a conta de trabalho.', array( 'campo' => 'email' ) );
			}
			$user_id = (int) $user->ID;
		} else {
			$login = sanitize_user( (string) strstr( $email, '@', true ), true ) ?: 'funcionario';
			$base  = $login;
			$n     = 1;
			while ( username_exists( $login ) ) {
				$login = $base . ( ++$n );
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $login,
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 32, true, true ),
					'display_name' => $nome,
					'role'         => 'condu_empresa',
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return new \WP_Error( 'condu', 'Não foi possível criar a conta do funcionário. Tente de novo.' );
			}
			$user_id = (int) $user_id;
			// A palavra-passe aleatória não é da pessoa: define-a com o convite.
			Google::marcar_password( $user_id, false );
			$novo    = true;
		}
		$id = Db::insert(
			'empresa_membros',
			array(
				'empresa_id'    => (int) $empresa->id,
				'user_id'       => $user_id,
				'papel'         => 'funcionario',
				'estado'        => 'ativo',
				'permissoes'    => wp_json_encode( self::normalizar( (array) ( $d['permissoes'] ?? array() ) ) ),
				'condominios'   => wp_json_encode( $ambito ),
				'criado_em'     => condu_now(),
				'atualizado_em' => condu_now(),
			)
		);
		if ( ! $id ) {
			Db::last_error();
			if ( $novo ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
				wp_delete_user( $user_id );
			}
			return new \WP_Error( 'condu', 'Não foi possível juntar o funcionário à equipa. Tente de novo.' );
		}
		self::limpar_cache();
		Emails::convite_funcionario( $user_id, $empresa, $novo );
		Db::log( 0, 'equipa_convite', $email . ' · ' . self::perfil_label( (array) ( $d['permissoes'] ?? array() ) ) );
		return $id;
	}

	/**
	 * Linha de membro da empresa, recusando o titular e membros de outras empresas.
	 */
	public static function da_empresa( object $empresa, int $membro_id ): ?object {
		$m = $membro_id ? Db::get( 'empresa_membros', $membro_id ) : null;
		return ( $m && (int) $m->empresa_id === (int) $empresa->id && 'dono' !== $m->papel && (int) $m->user_id !== (int) $empresa->owner_user_id ) ? $m : null;
	}

	/**
	 * Altera o nível de acesso e os condomínios de um membro.
	 *
	 * @return true|\WP_Error
	 */
	public static function guardar( object $empresa, int $membro_id, array $d ) {
		$m = self::da_empresa( $empresa, $membro_id );
		if ( ! $m ) {
			return new \WP_Error( 'condu', 'Funcionário inexistente.' );
		}
		$ambito = self::validar_ambito( (int) $empresa->id, (array) ( $d['condominios'] ?? array() ) );
		if ( is_wp_error( $ambito ) ) {
			return $ambito;
		}
		$perm = self::normalizar( (array) ( $d['permissoes'] ?? array() ) );
		Db::update(
			'empresa_membros',
			(int) $m->id,
			array(
				'papel'         => 'funcionario',
				'permissoes'    => wp_json_encode( $perm ),
				'condominios'   => wp_json_encode( $ambito ),
				'atualizado_em' => condu_now(),
			)
		);
		self::limpar_cache();
		Db::log( 0, 'equipa_permissoes', self::nome( $m ) . ' · ' . self::perfil_label( $perm ) );
		return true;
	}

	/**
	 * Suspende ou reativa o acesso. Suspender termina as sessões abertas.
	 *
	 * @return true|\WP_Error
	 */
	public static function mudar_estado( object $empresa, int $membro_id, string $estado ) {
		$m = self::da_empresa( $empresa, $membro_id );
		if ( ! $m || ! in_array( $estado, array( 'ativo', 'suspenso' ), true ) ) {
			return new \WP_Error( 'condu', 'Funcionário inexistente.' );
		}
		Db::update( 'empresa_membros', (int) $m->id, array( 'estado' => $estado, 'atualizado_em' => condu_now() ) );
		if ( 'suspenso' === $estado ) {
			\WP_Session_Tokens::get_instance( (int) $m->user_id )->destroy_all();
		}
		self::limpar_cache();
		Db::log( 0, 'suspenso' === $estado ? 'equipa_suspensao' : 'equipa_reativacao', self::nome( $m ) );
		return true;
	}

	/**
	 * Retira o funcionário da equipa. A conta fica, sem empresa, e as sessões
	 * abertas terminam; o que fez continua no registo de auditoria.
	 *
	 * @return true|\WP_Error
	 */
	public static function remover( object $empresa, int $membro_id ) {
		$m = self::da_empresa( $empresa, $membro_id );
		if ( ! $m ) {
			return new \WP_Error( 'condu', 'Funcionário inexistente.' );
		}
		$nome = self::nome( $m );
		Db::delete( 'empresa_membros', (int) $m->id );
		\WP_Session_Tokens::get_instance( (int) $m->user_id )->destroy_all();
		self::limpar_cache();
		Db::log( 0, 'equipa_remocao', $nome );
		return true;
	}

	private static function nome( object $m ): string {
		$u = get_userdata( (int) $m->user_id );
		return $u ? ( $u->display_name . ' <' . $u->user_email . '>' ) : '#' . (int) $m->user_id;
	}

	/**
	 * Resumo das permissões para a lista da equipa: «Ver e gerir: …; Ver: …».
	 */
	public static function resumo( array $perm ): string {
		$perm   = self::normalizar( $perm );
		$partes = array();
		foreach ( array( 'gerir', 'ver' ) as $nivel ) {
			$areas = array();
			foreach ( $perm as $a => $n ) {
				if ( $n === $nivel ) {
					$areas[] = mb_strtolower( self::AREAS[ $a ]['label'] );
				}
			}
			if ( $areas ) {
				$partes[] = self::NIVEIS[ $nivel ] . ': ' . implode( ', ', $areas );
			}
		}
		return $partes ? implode( '. ', $partes ) . '.' : 'Sem acesso a nenhuma área.';
	}
}
