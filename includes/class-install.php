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
		self::migrar_documentos_condomino();
		self::roles();
		self::pages();
		self::private_dir();
		Quotas::schedule();
		update_option( 'condu_db_version', CONDU_DB_VERSION );
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'condu_diario' );
		wp_clear_scheduled_hook( 'condu_push_enviar' );
		flush_rewrite_rules();
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'condu_db_version' ) !== CONDU_DB_VERSION ) {
			self::tables();
			self::migrar_anexos_ocorrencias();
			self::migrar_documentos_condomino();
			self::roles();
			update_option( 'condu_db_version', CONDU_DB_VERSION );
		}
	}

	/**
	 * Documentos de frações guardados antes da 0.5.0, ligados só à fração: liga
	 * cada um ao registo de condómino a que pertence (RN08, RN20, RN23), para o
	 * comprador de uma fração não abrir os recibos e anexos do vendedor.
	 *
	 * - Declarações de encargos: o registo de quem a pediu.
	 * - Restantes documentos da fração, por esta ordem:
	 *   1. o registo cujo período (desde/ate) inclui a data do documento; se
	 *      houver dois (o dia da venda), o da conta que enviou o documento e,
	 *      sem essa pista, o mais antigo, para os dados do vendedor não
	 *      passarem ao comprador;
	 *   2. o registo mais recente que começou antes ou no dia do documento;
	 *   3. o condómino atual da fração.
	 * Uma fração que nunca teve condómino deixa o documento com 0: só a empresa
	 * o abre.
	 *
	 * Corre uma só vez (opção condu_docs_condomino), em SQL e por intervalos de
	 * id, sem carregar linhas para memória (128 MB e 30 s). Só toca em linhas
	 * com condomino_id = 0, por isso repeti-la não muda o que já foi ligado.
	 */
	public static function migrar_documentos_condomino(): void {
		global $wpdb;
		if ( get_option( 'condu_docs_condomino' ) ) {
			return;
		}
		$d  = condu_table( 'documentos' );
		$dc = condu_table( 'declaracoes' );
		$r  = condu_table( 'condominos' );

		// Declarações: o registo da conta que pediu (o que cobre a data do pedido
		// e, sem esse, o mais recente dessa conta na fração); sem conta, a data.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$dc} x SET x.condomino_id = COALESCE(
				( SELECT c.id FROM {$r} c WHERE c.fracao_id = x.fracao_id AND x.pedido_por > 0 AND c.user_id = x.pedido_por ORDER BY ( ( c.desde IS NULL OR c.desde <= DATE( x.pedido_em ) ) AND ( c.ate IS NULL OR c.ate >= DATE( x.pedido_em ) ) ) DESC, c.id DESC LIMIT 1 ),
				( SELECT c.id FROM {$r} c WHERE c.fracao_id = x.fracao_id AND ( c.desde IS NULL OR c.desde <= DATE( x.pedido_em ) ) AND ( c.ate IS NULL OR c.ate >= DATE( x.pedido_em ) ) ORDER BY c.id ASC LIMIT 1 ),
				0 )
			WHERE x.condomino_id = 0" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		// O documento de cada declaração emitida segue a declaração.
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"UPDATE {$d} o INNER JOIN {$dc} x ON x.documento_id = o.id AND x.fracao_id = o.fracao_id
			SET o.condomino_id = x.condomino_id
			WHERE o.condomino_id = 0 AND o.fracao_id > 0 AND x.condomino_id > 0" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		$max   = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$d} WHERE fracao_id > 0 AND condomino_id = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$bloco = 2000;
		for ( $de = 0; $de < $max; $de += $bloco ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"UPDATE {$d} o SET o.condomino_id = COALESCE(
						( SELECT c.id FROM {$r} c WHERE c.fracao_id = o.fracao_id AND ( c.desde IS NULL OR c.desde <= DATE( o.criado_em ) ) AND ( c.ate IS NULL OR c.ate >= DATE( o.criado_em ) ) ORDER BY ( c.user_id > 0 AND c.user_id = o.enviado_por ) DESC, c.id ASC LIMIT 1 ),
						( SELECT c.id FROM {$r} c WHERE c.fracao_id = o.fracao_id AND ( c.desde IS NULL OR c.desde <= DATE( o.criado_em ) ) ORDER BY c.desde DESC, c.id DESC LIMIT 1 ),
						( SELECT c.id FROM {$r} c WHERE c.fracao_id = o.fracao_id AND c.ativo = 1 ORDER BY c.id DESC LIMIT 1 ),
						0 )
					WHERE o.fracao_id > 0 AND o.condomino_id = 0 AND o.id > %d AND o.id <= %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$de,
					$de + $bloco
				)
			);
		}
		update_option( 'condu_docs_condomino', 1, false );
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
				estado varchar(20) NOT NULL DEFAULT 'ativo',
				permissoes text NULL,
				condominios text NULL,
				criado_em datetime NULL,
				atualizado_em datetime NULL,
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
				imagem varchar(255) NOT NULL DEFAULT '',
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
				resposta_a bigint(20) unsigned NOT NULL DEFAULT 0,
				editado_em datetime NULL,
				apagado_em datetime NULL,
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
				condomino_id bigint(20) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id),
				KEY ocorrencia_id (ocorrencia_id),
				KEY condomino_id (condomino_id)
			) $c;",
			"CREATE TABLE {$t('declaracoes')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				fracao_id bigint(20) unsigned NOT NULL,
				condominio_id bigint(20) unsigned NOT NULL,
				condomino_id bigint(20) unsigned NOT NULL DEFAULT 0,
				pedido_por bigint(20) unsigned NOT NULL DEFAULT 0,
				pedido_em datetime NOT NULL,
				prazo date NOT NULL,
				estado varchar(20) NOT NULL DEFAULT 'pendente',
				documento_id bigint(20) unsigned NOT NULL DEFAULT 0,
				emitida_em datetime NULL,
				PRIMARY KEY  (id),
				KEY condominio_id (condominio_id),
				KEY fracao_id (fracao_id)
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
				resposta_a bigint(20) unsigned NOT NULL DEFAULT 0,
				lida tinyint(1) NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				editado_em datetime NULL,
				apagado_em datetime NULL,
				PRIMARY KEY  (id),
				KEY para_user_id (para_user_id),
				KEY de_user_id (de_user_id),
				KEY para_lida (para_user_id,lida),
				KEY conversa_de (condominio_id,de_user_id,para_user_id),
				KEY conversa_para (condominio_id,para_user_id,de_user_id)
			) $c;",
			"CREATE TABLE {$t('mural_comentarios')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				publicacao_id bigint(20) unsigned NOT NULL,
				condominio_id bigint(20) unsigned NOT NULL,
				autor_user_id bigint(20) unsigned NOT NULL,
				texto text NOT NULL,
				resposta_a bigint(20) unsigned NOT NULL DEFAULT 0,
				criado_em datetime NOT NULL,
				editado_em datetime NULL,
				apagado_em datetime NULL,
				removido tinyint(1) NOT NULL DEFAULT 0,
				removido_por bigint(20) unsigned NOT NULL DEFAULT 0,
				removido_em datetime NULL,
				PRIMARY KEY  (id),
				KEY publicacao_id (publicacao_id,id),
				KEY condominio_id (condominio_id)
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
			// Registos de empresa por confirmar (RN01). Do token da ligação só se
			// guarda o HMAC (token_hash). A palavra-passe escolhe-se na confirmação
			// e nunca passa por esta tabela.
			"CREATE TABLE {$t('registos_pendentes')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				token_hash char(64) NOT NULL,
				email varchar(190) NOT NULL,
				dados text NOT NULL,
				ip_hash char(64) NOT NULL DEFAULT '',
				criado_em datetime NOT NULL,
				expira_em datetime NOT NULL,
				enviado_em datetime NOT NULL,
				envios smallint(5) unsigned NOT NULL DEFAULT 1,
				origem varchar(10) NOT NULL DEFAULT 'email',
				PRIMARY KEY  (id),
				UNIQUE KEY token_hash (token_hash),
				UNIQUE KEY email (email),
				KEY expira_em (expira_em)
			) $c;",
			// Browsers com notificações push (Condu\Push). O endpoint é secreto:
			// procura-se sempre pelo hash.
			"CREATE TABLE {$t('push')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				endpoint text NOT NULL,
				endpoint_hash char(64) NOT NULL,
				p256dh varchar(100) NOT NULL,
				auth varchar(40) NOT NULL,
				criado_em datetime NOT NULL,
				atualizado_em datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY endpoint_hash (endpoint_hash),
				KEY user_id (user_id)
			) $c;",
			// Avisos push por enviar, um por destinatário (tarefa condu_push_enviar).
			"CREATE TABLE {$t('push_fila')} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				user_id bigint(20) unsigned NOT NULL,
				dados text NOT NULL,
				criado_em datetime NOT NULL,
				PRIMARY KEY  (id)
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
		/*
		 * O administrador do WordPress recebe condu_gerir desde as primeiras
		 * versões. A capacidade não dá acesso a condomínios: esse acesso depende
		 * sempre da empresa do utilizador (Access::empresa(), RN23).
		 */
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
