<?php
/**
 * Instalação: tabelas, papéis, páginas e pasta privada de documentos.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Install {

	public static function activate(): void {
		self::tables();
		self::migrar_anexos_ocorrencias();
		self::roles();
		self::pages();
		self::private_dir();
		Quotas::schedule();
		update_option( 'condu_db_version', CONDU_DB_VERSION );
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'condu_diario' );
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'condu_db_version' ) !== CONDU_DB_VERSION ) {
			self::tables();
			self::migrar_anexos_ocorrencias();
			self::roles();
			update_option( 'condu_db_version', CONDU_DB_VERSION );
		}
	}

	/**
	 * Anexos de ocorrências guardados antes da 0.4.0 sem ligação à ocorrência,
	 * visíveis no arquivo de todo o prédio. Liga cada um à sua ocorrência (pelo
	 * título "Ocorrência #N · anexo", que só o CONDU escreve) e aplica as regras
	 * novas: com fração, fica no arquivo dessa fração; sem fração, só se abre
	 * pela ficha da ocorrência (RN23). Só toca em linhas por ligar, por isso
	 * pode correr mais de uma vez; os anexos de notas internas (invisíveis e sem
	 * ligação) ficam de fora.
	 */
	private static function migrar_anexos_ocorrencias(): void {
		global $wpdb;
		$d = condu_table( 'documentos' );
		$o = condu_table( 'ocorrencias' );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$d} d INNER JOIN {$o} o ON o.id = CAST( SUBSTRING_INDEX( SUBSTRING_INDEX( d.titulo, '#', -1 ), ' ', 1 ) AS UNSIGNED ) AND o.condominio_id = d.condominio_id
			SET d.ocorrencia_id = o.id, d.fracao_id = o.fracao_id, d.visivel = IF( o.fracao_id > 0, 1, 0 )
			WHERE d.categoria = 'ocorrencia' AND d.ocorrencia_id = 0 AND d.fracao_id = 0 AND d.visivel = 1 AND d.titulo LIKE 'Ocorr%ncia #%anexo'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Esquema da base de dados. Valores em cêntimos não são usados: guardam-se
	 * decimais com duas casas, como no relatório.
	 */
	public static function schema(): array {
		global $wpdb;
		$c = $wpdb->get_charset_collate();
		$t = static fn( $n ) => condu_table( $n );

		return array(
			"CREATE TABLE {$t('empresas')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				nome varchar(190) NOT NULL,
				nif varchar(20) NOT NULL DEFAULT '',
				morada varchar(255) NOT NULL DEFAULT '',
				email varchar(190) NOT NULL DEFAULT '',
				telefone varchar(40) NOT NULL DEFAULT '',
				owner_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				plano varchar(20) NOT NULL DEFAULT 'mensal',
				estado varchar(20) NOT NULL DEFAULT 'experiencia',
				trial_ends date NULL,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY owner_user_id (owner_user_id)
			) $c;",
			"CREATE TABLE {$t('empresa_membros')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				empresa_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				papel varchar(20) NOT NULL DEFAULT 'gestor',
				PRIMARY KEY  (id),
				KEY empresa_id (empresa_id),
				KEY user_id (user_id)
			) $c;",
			"CREATE TABLE {$t('condominios')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				empresa_id bigint(20) unsigned NOT NULL,
				nome varchar(190) NOT NULL,
				morada varchar(255) NOT NULL DEFAULT '',
				nif varchar(20) NOT NULL DEFAULT '',
				iban varchar(40) NOT NULL DEFAULT '',
				regime varchar(20) NOT NULL DEFAULT 'tradicional',
				regime_ata varchar(190) NOT NULL DEFAULT '',
				responsavel_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				orcamento_anual decimal(12,2) NOT NULL DEFAULT 0,
				fcr_pct decimal(5,2) NOT NULL DEFAULT 10,
				dia_vencimento tinyint(3) unsigned NOT NULL DEFAULT 8,
				reparticao varchar(20) NOT NULL DEFAULT 'permilagem',
				pagamentos_online tinyint(1) NOT NULL DEFAULT 0,
				pagamentos_online_ata varchar(190) NOT NULL DEFAULT '',
				stripe_account_id varchar(60) NOT NULL DEFAULT '',
				ativo tinyint(1) NOT NULL DEFAULT 1,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY empresa_id (empresa_id)
			) $c;",
			"CREATE TABLE {$t('fracoes')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				designacao varchar(40) NOT NULL,
				andar varchar(40) NOT NULL DEFAULT '',
				permilagem decimal(8,3) NOT NULL DEFAULT 0,
				canal varchar(20) NOT NULL DEFAULT 'presencial',
				canal_pendente varchar(20) NOT NULL DEFAULT '',
				canal_pendente_desde date NULL,
				ativa tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('condominos')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fracao_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				nome varchar(190) NOT NULL,
				email varchar(190) NOT NULL DEFAULT '',
				telefone varchar(40) NOT NULL DEFAULT '',
				nif varchar(20) NOT NULL DEFAULT '',
				consent_email tinyint(1) NOT NULL DEFAULT 0,
				consent_email_ata varchar(190) NOT NULL DEFAULT '',
				consent_contactos tinyint(1) NOT NULL DEFAULT 0,
				sem_meios tinyint(1) NOT NULL DEFAULT 0,
				desde date NULL,
				ate date NULL,
				ativo tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				KEY fracao_id (fracao_id),
				KEY user_id (user_id)
			) $c;",
			"CREATE TABLE {$t('quotas')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fracao_id bigint(20) unsigned NOT NULL,
				condominio_id bigint(20) unsigned NOT NULL,
				periodo char(7) NOT NULL,
				valor_base decimal(10,2) NOT NULL DEFAULT 0,
				valor_fcr decimal(10,2) NOT NULL DEFAULT 0,
				valor_total decimal(10,2) NOT NULL DEFAULT 0,
				vencimento date NOT NULL,
				estado varchar(20) NOT NULL DEFAULT 'emitida',
				lembrete_em datetime NULL,
				alerta_90 tinyint(1) NOT NULL DEFAULT 0,
				paga_em datetime NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY fracao_periodo (fracao_id,periodo),
				KEY condominio_id (condominio_id),
				KEY estado (estado)
			) $c;",
			"CREATE TABLE {$t('pagamentos')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				quota_id bigint(20) unsigned NOT NULL,
				condominio_id bigint(20) unsigned NOT NULL,
				valor decimal(10,2) NOT NULL,
				meio varchar(20) NOT NULL,
				origem varchar(20) NOT NULL DEFAULT 'manual',
				stripe_session_id varchar(120) NOT NULL DEFAULT '',
				stripe_payment_intent varchar(120) NOT NULL DEFAULT '',
				estado varchar(20) NOT NULL DEFAULT 'pendente',
				comissao decimal(10,2) NOT NULL DEFAULT 0,
				registado_por bigint(20) unsigned NOT NULL DEFAULT 0,
				documento_id bigint(20) unsigned NOT NULL DEFAULT 0,
				recibo_numero int(10) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				confirmado_em datetime NULL,
				PRIMARY KEY  (id),
				KEY quota_id (quota_id),
				KEY stripe_session_id (stripe_session_id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('ocorrencias')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				fracao_id bigint(20) unsigned NOT NULL DEFAULT 0,
				autor_user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				titulo varchar(190) NOT NULL,
				descricao text NOT NULL,
				local varchar(120) NOT NULL DEFAULT '',
				prioridade varchar(20) NOT NULL DEFAULT 'normal',
				tipo_obra varchar(20) NOT NULL DEFAULT 'corrente',
				estado varchar(20) NOT NULL DEFAULT 'aberta',
				dispensa_orcamentos_ref varchar(190) NOT NULL DEFAULT '',
				confirmado_por bigint(20) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				atualizado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id),
				KEY estado (estado)
			) $c;",
			"CREATE TABLE {$t('ocorrencia_notas')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ocorrencia_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				texto text NOT NULL,
				estado_novo varchar(20) NOT NULL DEFAULT '',
				interna tinyint(1) NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY ocorrencia_id (ocorrencia_id)
			) $c;",
			"CREATE TABLE {$t('orcamentos')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ocorrencia_id bigint(20) unsigned NOT NULL,
				fornecedor varchar(190) NOT NULL,
				nif varchar(20) NOT NULL DEFAULT '',
				valor decimal(12,2) NOT NULL,
				prazo varchar(60) NOT NULL DEFAULT '',
				documento_id bigint(20) unsigned NOT NULL DEFAULT 0,
				escolhido tinyint(1) NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY ocorrencia_id (ocorrencia_id)
			) $c;",
			"CREATE TABLE {$t('despesas')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				descricao varchar(190) NOT NULL,
				fornecedor varchar(190) NOT NULL DEFAULT '',
				valor decimal(12,2) NOT NULL,
				data date NOT NULL,
				ocorrencia_id bigint(20) unsigned NOT NULL DEFAULT 0,
				contrato varchar(190) NOT NULL DEFAULT '',
				rubrica varchar(120) NOT NULL DEFAULT '',
				fundo varchar(20) NOT NULL DEFAULT 'corrente',
				documento_id bigint(20) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('sinistros')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				ocorrencia_id bigint(20) unsigned NOT NULL DEFAULT 0,
				seguradora varchar(120) NOT NULL DEFAULT '',
				apolice varchar(60) NOT NULL DEFAULT '',
				processo varchar(60) NOT NULL DEFAULT '',
				data_sinistro date NULL,
				descricao text NOT NULL,
				estado varchar(20) NOT NULL DEFAULT 'participado',
				valor_indemnizacao decimal(12,2) NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('assembleias')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				tipo varchar(20) NOT NULL DEFAULT 'ordinaria',
				data datetime NOT NULL,
				local varchar(190) NOT NULL DEFAULT '',
				modalidade varchar(20) NOT NULL DEFAULT 'presencial',
				meios_assegurados tinyint(1) NOT NULL DEFAULT 0,
				link_reuniao varchar(255) NOT NULL DEFAULT '',
				ordem_trabalhos text NOT NULL,
				estado varchar(20) NOT NULL DEFAULT 'agendada',
				ata_documento_id bigint(20) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('convocatorias')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				assembleia_id bigint(20) unsigned NOT NULL,
				condomino_id bigint(20) unsigned NOT NULL,
				canal varchar(20) NOT NULL,
				token varchar(64) NOT NULL DEFAULT '',
				enviada_em datetime NULL,
				recebida_em datetime NULL,
				tentativas tinyint(3) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY assembleia_id (assembleia_id),
				KEY token (token)
			) $c;",
			"CREATE TABLE {$t('documentos')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				fracao_id bigint(20) unsigned NOT NULL DEFAULT 0,
				categoria varchar(30) NOT NULL DEFAULT 'outro',
				titulo varchar(190) NOT NULL,
				ficheiro varchar(255) NOT NULL,
				mime varchar(100) NOT NULL DEFAULT '',
				tamanho bigint(20) unsigned NOT NULL DEFAULT 0,
				visivel tinyint(1) NOT NULL DEFAULT 1,
				enviado_por bigint(20) unsigned NOT NULL DEFAULT 0,
				ocorrencia_id bigint(20) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id),
				KEY ocorrencia_id (ocorrencia_id)
			) $c;",
			"CREATE TABLE {$t('declaracoes')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fracao_id bigint(20) unsigned NOT NULL,
				condominio_id bigint(20) unsigned NOT NULL,
				pedido_por bigint(20) unsigned NOT NULL DEFAULT 0,
				pedido_em datetime NOT NULL,
				prazo date NOT NULL,
				estado varchar(20) NOT NULL DEFAULT 'pendente',
				documento_id bigint(20) unsigned NOT NULL DEFAULT 0,
				emitida_em datetime NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('mural')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				autor_user_id bigint(20) unsigned NOT NULL,
				titulo varchar(190) NOT NULL,
				texto text NOT NULL,
				oficial tinyint(1) NOT NULL DEFAULT 0,
				fixado tinyint(1) NOT NULL DEFAULT 0,
				removido tinyint(1) NOT NULL DEFAULT 0,
				removido_por bigint(20) unsigned NOT NULL DEFAULT 0,
				removido_em datetime NULL,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('mensagens')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				de_user_id bigint(20) unsigned NOT NULL,
				para_user_id bigint(20) unsigned NOT NULL,
				assunto varchar(190) NOT NULL DEFAULT '',
				texto text NOT NULL,
				lida tinyint(1) NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY para_user_id (para_user_id),
				KEY de_user_id (de_user_id)
			) $c;",
			"CREATE TABLE {$t('espacos')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL,
				nome varchar(120) NOT NULL,
				regras text NOT NULL,
				ativo tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
			"CREATE TABLE {$t('reservas')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				espaco_id bigint(20) unsigned NOT NULL,
				fracao_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				inicio datetime NOT NULL,
				fim datetime NOT NULL,
				estado varchar(20) NOT NULL DEFAULT 'confirmado',
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY espaco_id (espaco_id)
			) $c;",
			"CREATE TABLE {$t('faturas')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				empresa_id bigint(20) unsigned NOT NULL,
				periodo char(7) NOT NULL,
				fracoes_ativas int(10) unsigned NOT NULL DEFAULT 0,
				valor_subscricao decimal(10,2) NOT NULL DEFAULT 0,
				valor_comissao decimal(10,2) NOT NULL DEFAULT 0,
				valor_total decimal(10,2) NOT NULL DEFAULT 0,
				estado varchar(20) NOT NULL DEFAULT 'emitida',
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY empresa_periodo (empresa_id,periodo)
			) $c;",
			"CREATE TABLE {$t('registo')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				condominio_id bigint(20) unsigned NOT NULL DEFAULT 0,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				acao varchar(60) NOT NULL,
				detalhe varchar(255) NOT NULL DEFAULT '',
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id)
			) $c;",
		);
	}

	public static function tables(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::schema() as $sql ) {
			dbDelta( $sql );
		}
	}

	public static function roles(): void {
		add_role(
			'condu_empresa',
			'Gestor de condomínios (CONDU)',
			array(
				'read'                 => true,
				'upload_files'         => false,
				'condu_gerir'          => true,
			)
		);
		add_role(
			'condu_condomino',
			'Condómino (CONDU)',
			array(
				'read'           => true,
				'condu_condomino' => true,
			)
		);
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( 'condu_admin' );
			$admin->add_cap( 'condu_gerir' );
		}
	}

	public static function pages(): void {
		$settings = get_option( 'condu_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$pages    = array(
			'pagina_area'      => array( 'Área CONDU', '[condu_area]', 'area' ),
			'pagina_registo'   => array( 'Registo de empresa', '[condu_registo]', 'registo' ),
			'pagina_simulador' => array( 'Simulador de custos', '[condu_simulador]', 'simulador' ),
		);
		foreach ( $pages as $key => $p ) {
			if ( ! empty( $settings[ $key ] ) && get_post( (int) $settings[ $key ] ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_title'   => $p[0],
					'post_name'    => $p[2],
					'post_content' => '<!-- wp:shortcode -->' . $p[1] . '<!-- /wp:shortcode -->',
					'post_status'  => 'publish',
					'post_type'    => 'page',
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				$settings[ $key ] = $id;
			}
		}
		update_option( 'condu_settings', $settings );
	}

	public static function private_dir(): string {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'condu-private';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silêncio.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}
}
