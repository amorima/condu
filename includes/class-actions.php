<?php
/**
 * Tratamento dos formulários da área privada (admin-post.php), sempre com nonce
 * e verificação de permissões.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Actions {

	/** Ações da empresa: nome => método. */
	private const GESTAO = array(
		'condominio_guardar', 'condominio_regime', 'condominio_pagamentos', 'stripe_ligar',
		'fracao_guardar', 'fracoes_importar', 'condomino_guardar', 'fracao_transmitir',
		'quotas_emitir', 'quota_anular', 'pagamento_manual',
		'ocorrencia_classificar', 'orcamento_adicionar', 'orcamento_escolher', 'despesa_adicionar',
		'sinistro_guardar', 'assembleia_criar', 'assembleia_convocar', 'convocatoria_entregue',
		'ata_arquivar', 'documento_enviar', 'declaracao_emitir', 'espaco_guardar',
		'stripe_conta_teste', 'stripe_conta_teste_apagar',
	);

	/** Ações de qualquer utilizador autenticado com acesso ao condomínio. */
	private const GERAIS = array(
		'quota_pagar', 'ocorrencia_criar', 'ocorrencia_nota', 'ocorrencia_estado', 'declaracao_pedir',
		'canal_pedir', 'contactos_consentimento', 'mensagem_enviar', 'mural_publicar',
		'reserva_criar', 'reserva_cancelar', 'empresa_subscrever', 'empresa_cancelar', 'exportar',
		'condominio_criar', 'pagamento_verificar',
		'perfil_guardar', 'perfil_avatar', 'perfil_avatar_remover', 'perfil_password', 'empresa_dados_guardar',
	);

	public static function init(): void {
		foreach ( array_merge( self::GESTAO, self::GERAIS ) as $a ) {
			add_action( 'admin_post_condu_' . $a, array( __CLASS__, 'dispatch' ) );
		}
		add_action( 'admin_post_nopriv_condu_registo_empresa', array( __CLASS__, 'dispatch' ) );
		add_action( 'admin_post_condu_registo_empresa', array( __CLASS__, 'dispatch' ) );
		add_action( 'admin_post', array( __CLASS__, 'pedido_grande' ) );
		add_action( 'admin_post_nopriv', array( __CLASS__, 'pedido_grande' ) );
	}

	/**
	 * Pedido maior do que o post_max_size do servidor (8 MB na faculdade): o PHP
	 * descarta o formulário inteiro, incluindo a ação e o nonce, e o
	 * admin-post.php chama o gancho genérico. Regressa à página anterior com uma
	 * explicação, em vez de uma página em branco.
	 */
	public static function pedido_grande(): void {
		$len = isset( $_SERVER['CONTENT_LENGTH'] ) ? absint( $_SERVER['CONTENT_LENGTH'] ) : 0;
		$max = (int) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
		if ( empty( $_POST ) && $len > 0 && $max > 0 && $len > $max ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$ref = wp_get_referer();
			self::back( sprintf( 'O envio tem %s e o servidor só aceita %s por formulário. Escolha um ficheiro mais pequeno.', size_format( $len, 1 ), size_format( $max ) ), 'erro', $ref ? $ref : condu_url() );
		}
	}

	public static function dispatch(): void {
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$name   = substr( $action, 6 );
		if ( 0 !== strpos( $action, 'condu_' ) || ! method_exists( __CLASS__, 'a_' . $name ) ) {
			Access::deny();
		}
		if ( ! isset( $_POST['_condu_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_condu_nonce'] ) ), $action ) ) {
			self::back( 'A sessão do formulário expirou. Tente de novo.', 'erro' );
		}
		if ( 'registo_empresa' !== $name && ! is_user_logged_in() ) {
			Access::deny();
		}
		if ( in_array( $name, self::GESTAO, true ) ) {
			$c   = self::int( 'c' );
			$obj = self::condominio_de_objeto( $name );
			if ( $obj && $c && $obj !== $c ) {
				Access::deny();
			}
			$c = $obj ?: $c;
			if ( ! Access::pode_escrever( $c ) ) {
				self::back( Access::pode_gerir( $c ) ? 'A conta está em modo de consulta. Subscreva um plano para voltar a editar.' : 'Sem permissão.', 'erro' );
			}
		}
		call_user_func( array( __CLASS__, 'a_' . $name ) );
		self::back( 'Guardado.' );
	}

	/* ------------------------------------------------------------------ */

	private static function str( string $k ): string {
		return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	private static function text( string $k ): string {
		return isset( $_POST[ $k ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	private static function int( string $k ): int {
		return isset( $_POST[ $k ] ) ? absint( $_POST[ $k ] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Número escrito à portuguesa ("1.234,50") ou com ponto decimal ("1234.50").
	 */
	private static function num( string $k ): float {
		$v = str_replace( array( ' ', "\u{00A0}", '€', '%' ), '', self::str( $k ) );
		if ( false !== strpos( $v, ',' ) ) {
			$v = str_replace( array( '.', ',' ), array( '', '.' ), $v );
		}
		return (float) $v;
	}

	private static function bool( string $k ): bool {
		return ! empty( $_POST[ $k ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	private static function file( string $k ): ?array {
		return ( isset( $_FILES[ $k ] ) && ! empty( $_FILES[ $k ]['name'] ) ) ? $_FILES[ $k ] : null; // phpcs:ignore
	}

	/**
	 * Recusa a escrita a quem só pode ver o condomínio: na prática, a empresa em
	 * modo de consulta ou cancelada, nas ações gerais que não passam pela
	 * verificação de GESTAO em dispatch() (RN02, RN04).
	 */
	private static function exigir_participacao( int $c ): void {
		if ( ! Access::pode_participar( $c ) ) {
			self::back( 'A conta está em modo de consulta. Subscreva um plano para voltar a escrever.', 'erro' );
		}
	}

	/**
	 * Redireciona para a página de origem com uma mensagem.
	 */
	public static function back( string $msg, string $tipo = 'sucesso', string $url = '' ): void {
		$url = $url ?: ( isset( $_POST['_condu_back'] ) ? esc_url_raw( wp_unslash( $_POST['_condu_back'] ) ) : condu_url() ); // phpcs:ignore
		$url = wp_validate_redirect( $url, condu_url() );
		wp_safe_redirect( condu_flash_url( $url, $msg, $tipo ) );
		exit;
	}

	/**
	 * Descobre o condomínio a partir do objeto do formulário, para validar permissões.
	 */
	private static function condominio_de_objeto( string $name ): int {
		$map = array(
			'fracao'      => 'fracoes',
			'quota'       => 'quotas',
			'ocorrencia'  => 'ocorrencias',
			'assembleia'  => 'assembleias',
			'declaracao'  => 'declaracoes',
		);
		foreach ( $map as $campo => $tabela ) {
			$id = self::int( $campo );
			if ( $id ) {
				$row = Db::get( $tabela, $id );
				return $row ? (int) $row->condominio_id : 0;
			}
		}
		if ( self::int( 'orcamento' ) ) {
			$o  = Db::get( 'orcamentos', self::int( 'orcamento' ) );
			$oc = $o ? Db::get( 'ocorrencias', (int) $o->ocorrencia_id ) : null;
			return $oc ? (int) $oc->condominio_id : 0;
		}
		if ( self::int( 'convocatoria' ) ) {
			$cv = Db::get( 'convocatorias', self::int( 'convocatoria' ) );
			$a  = $cv ? Db::get( 'assembleias', (int) $cv->assembleia_id ) : null;
			return $a ? (int) $a->condominio_id : 0;
		}
		if ( self::int( 'condomino' ) ) {
			$cd = Db::get( 'condominos', self::int( 'condomino' ) );
			$f  = $cd ? Db::get( 'fracoes', (int) $cd->fracao_id ) : null;
			return $f ? (int) $f->condominio_id : 0;
		}
		return 0;
	}

	/* ---------------------------------------------------------------------
	 * Empresa
	 * ------------------------------------------------------------------ */

	private static function a_registo_empresa(): void {
		if ( ! self::bool( 'termos' ) ) {
			self::back( 'Aceite os termos e a política de privacidade para continuar.', 'erro' );
		}
		$r = Empresas::registar(
			array(
				'nome'        => self::str( 'nome' ),
				'nif'         => self::str( 'nif' ),
				'email'       => self::str( 'email' ),
				'telefone'    => self::str( 'telefone' ),
				'responsavel' => self::str( 'responsavel' ),
				'password'    => isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '', // phpcs:ignore
				'plano'       => self::str( 'plano' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		$e = Db::get( 'empresas', $r );
		wp_set_current_user( (int) $e->owner_user_id );
		wp_set_auth_cookie( (int) $e->owner_user_id );
		self::back( 'Conta criada. Tem 30 dias de experiência.', 'sucesso', condu_url() );
	}

	private static function a_empresa_subscrever(): void {
		$e = Access::empresa();
		if ( ! $e ) {
			Access::deny();
		}
		Empresas::subscrever( (int) $e->id, self::str( 'plano' ) );
		self::back( 'Subscrição ativa. Obrigado.' );
	}

	private static function a_empresa_cancelar(): void {
		$e = Access::empresa();
		if ( ! $e || (int) $e->owner_user_id !== get_current_user_id() ) {
			Access::deny();
		}
		if ( 'CANCELAR' !== self::str( 'confirmar' ) ) {
			self::back( 'Escreva CANCELAR para confirmar.', 'erro' );
		}
		Empresas::cancelar( (int) $e->id );
		self::back( 'Subscrição cancelada. Pode exportar os dados a qualquer momento.', 'aviso' );
	}

	private static function a_exportar(): void {
		$e = Access::empresa();
		if ( ! $e ) {
			Access::deny();
		}
		Export::empresa( (int) $e->id );
	}

	/**
	 * Dados da empresa gestora. Só o titular da conta (owner_user_id) os altera,
	 * e só com a conta em experiência ou ativa (RN02, RN04). O email é o endereço
	 * para onde vão os avisos do CONDU à empresa.
	 */
	private static function a_empresa_dados_guardar(): void {
		$e = Access::empresa();
		if ( ! $e || (int) $e->owner_user_id !== get_current_user_id() ) {
			Access::deny();
		}
		if ( ! in_array( $e->estado, array( 'experiencia', 'ativa' ), true ) ) {
			self::back( 'A conta da empresa está só de consulta. Subscreva um plano para alterar os dados da empresa.', 'erro' );
		}
		$nome  = self::str( 'nome' );
		$nif   = preg_replace( '/\D/', '', self::str( 'nif' ) );
		$email = sanitize_email( self::str( 'email' ) );
		$tel   = self::str( 'telefone' );
		if ( '' === $nome ) {
			self::back( 'Indique o nome da empresa.', 'erro' );
		}
		if ( mb_strlen( $nome ) > 190 ) {
			self::back( 'O nome da empresa tem no máximo 190 caracteres.', 'erro' );
		}
		if ( '' !== $nif && 9 !== strlen( $nif ) ) {
			self::back( 'O NIF da empresa tem 9 algarismos.', 'erro' );
		}
		if ( ! is_email( $email ) || strlen( $email ) > 190 ) {
			self::back( 'Indique um email de contacto válido. É para este endereço que o CONDU envia os avisos à empresa.', 'erro' );
		}
		if ( '' !== $tel && ( ! preg_match( '/^[0-9 +().\-]+$/', $tel ) || strlen( $tel ) > 40 ) ) {
			self::back( 'O telefone só pode ter algarismos, espaços e os sinais + ( ) -, até 40 caracteres.', 'erro' );
		}
		$ok = Db::update(
			'empresas',
			(int) $e->id,
			array(
				'nome'     => $nome,
				'nif'      => $nif,
				'morada'   => mb_substr( self::str( 'morada' ), 0, 255 ),
				'email'    => $email,
				'telefone' => $tel,
			)
		);
		if ( ! $ok ) {
			self::back( 'Não foi possível guardar os dados da empresa. Tente de novo.', 'erro' );
		}
		Db::log( 0, 'empresa_dados', 'Empresa #' . (int) $e->id . ': dados de identificação atualizados' );
		self::back( 'Dados da empresa guardados.' );
	}

	/* ---------------------------------------------------------------------
	 * Perfil do utilizador (empresa e condómino). Cada pessoa só altera a
	 * própria conta: o ID vem sempre da sessão, nunca do formulário.
	 * ------------------------------------------------------------------ */

	private static function a_perfil_guardar(): void {
		$uid     = get_current_user_id();
		$display = self::str( 'display_name' );
		$nome    = self::str( 'first_name' );
		$apelido = self::str( 'last_name' );
		if ( '' === $display ) {
			self::back( 'O nome a apresentar não pode ficar vazio.', 'erro' );
		}
		if ( mb_strlen( $display ) > 100 || mb_strlen( $nome ) > 100 || mb_strlen( $apelido ) > 100 ) {
			self::back( 'Cada nome tem no máximo 100 caracteres.', 'erro' );
		}
		$r = wp_update_user(
			array(
				'ID'           => $uid,
				'display_name' => $display,
				'first_name'   => $nome,
				'last_name'    => $apelido,
			)
		);
		if ( is_wp_error( $r ) ) {
			self::back( 'Não foi possível guardar o perfil. ' . $r->get_error_message(), 'erro' );
		}
		self::back( 'Perfil guardado.' );
	}

	private static function a_perfil_avatar(): void {
		$file = self::file( 'avatar' );
		if ( ! $file ) {
			// Sem nome: nenhum ficheiro escolhido, ou o servidor recusou-o antes de o receber.
			$code = isset( $_FILES['avatar']['error'] ) ? (int) $_FILES['avatar']['error'] : UPLOAD_ERR_NO_FILE; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::back( UPLOAD_ERR_NO_FILE === $code ? 'Escolha uma imagem para enviar.' : 'A imagem não foi recebida pelo servidor. O limite é ' . Perfil::limite_texto() . '.', 'erro' );
		}
		$r = Perfil::enviar_avatar( get_current_user_id(), $file );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( 'Imagem de perfil atualizada.' );
	}

	private static function a_perfil_avatar_remover(): void {
		if ( ! Perfil::remover_avatar( get_current_user_id() ) ) {
			self::back( 'Não há imagem de perfil para remover.', 'info' );
		}
		self::back( 'Imagem de perfil removida. Passam a aparecer as iniciais do seu nome.' );
	}

	/**
	 * Mudança de palavra-passe com confirmação da atual. As outras sessões
	 * terminam e esta continua, com um cookie novo.
	 */
	private static function a_perfil_password(): void {
		$u     = wp_get_current_user();
		$atual = isset( $_POST['password_atual'] ) ? (string) wp_unslash( $_POST['password_atual'] ) : ''; // phpcs:ignore
		$nova  = isset( $_POST['password_nova'] ) ? (string) wp_unslash( $_POST['password_nova'] ) : ''; // phpcs:ignore
		$conf  = isset( $_POST['password_confirmar'] ) ? (string) wp_unslash( $_POST['password_confirmar'] ) : ''; // phpcs:ignore
		if ( ! $u->exists() ) {
			Access::deny();
		}
		if ( '' === $atual || ! wp_check_password( $atual, $u->user_pass, $u->ID ) ) {
			self::back( 'A palavra-passe atual não está correta.', 'erro' );
		}
		if ( mb_strlen( $nova ) < 10 ) {
			self::back( 'A nova palavra-passe tem de ter pelo menos 10 caracteres.', 'erro' );
		}
		if ( $nova !== $conf ) {
			self::back( 'A confirmação não coincide com a nova palavra-passe.', 'erro' );
		}
		if ( $nova === $atual ) {
			self::back( 'A nova palavra-passe é igual à atual.', 'aviso' );
		}
		// Mantém a opção "lembrar-me" da sessão atual, como faz o wp_update_user().
		$cookie  = wp_parse_auth_cookie( '', 'logged_in' );
		$lembrar = $cookie && ( (int) $cookie['expiration'] - time() ) > (int) apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, $u->ID, false );

		wp_set_password( $nova, $u->ID );
		\WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		wp_set_current_user( $u->ID );
		wp_set_auth_cookie( $u->ID, $lembrar );
		Db::log( 0, 'perfil_password', 'Palavra-passe alterada pelo próprio utilizador' );
		self::back( 'Palavra-passe alterada. As outras sessões abertas foram terminadas.' );
	}

	/* ---------------------------------------------------------------------
	 * Condomínios e frações
	 * ------------------------------------------------------------------ */

	private static function dados_condominio(): array {
		$fcr = self::num( 'fcr_pct' );
		if ( $fcr < 10 ) {
			self::back( 'A percentagem do fundo comum de reserva não pode ser inferior a 10 %.', 'erro' );
		}
		if ( $fcr > 100 ) {
			self::back( 'A percentagem do fundo comum de reserva não pode passar de 100 %.', 'erro' );
		}
		return array(
			'nome'            => self::str( 'nome' ),
			'morada'          => self::str( 'morada' ),
			'nif'             => preg_replace( '/\D/', '', self::str( 'nif' ) ),
			'iban'            => strtoupper( preg_replace( '/\s/', '', self::str( 'iban' ) ) ),
			'orcamento_anual' => max( 0, self::num( 'orcamento_anual' ) ),
			'fcr_pct'         => $fcr,
			'dia_vencimento'  => min( 28, max( 1, self::int( 'dia_vencimento' ) ?: 8 ) ),
			'reparticao'      => 'igual' === self::str( 'reparticao' ) ? 'igual' : 'permilagem',
		);
	}

	/**
	 * Cria um condomínio. O administrador da plataforma não tem empresa própria e
	 * escolhe a empresa gestora no formulário. Só empresas em experiência ou ativas
	 * podem criar (RN02, RN04).
	 */
	private static function a_condominio_criar(): void {
		$painel = condu_url();
		$e      = Access::empresa();
		if ( ! $e && Access::is_admin() ) {
			$eid = self::int( 'empresa_id' );
			$e   = $eid ? Db::get( 'empresas', $eid ) : null;
			if ( ! $e ) {
				self::back( 'Escolha a empresa gestora do condomínio.', 'erro', $painel );
			}
		}
		if ( ! $e ) {
			self::back( 'Esta conta não está associada a nenhuma empresa gestora.', 'erro', $painel );
		}
		if ( ! in_array( $e->estado, array( 'experiencia', 'ativa' ), true ) ) {
			self::back( 'A conta da empresa está só de consulta. Subscreva um plano para criar condomínios.', 'erro', $painel );
		}
		$_POST['_condu_back'] = $painel; // Os erros de dados_condominio() também regressam ao painel.
		$d = self::dados_condominio();
		if ( '' === $d['nome'] ) {
			self::back( 'Indique o nome do condomínio.', 'erro', $painel );
		}
		if ( mb_strlen( $d['nome'] ) > 190 ) {
			self::back( 'O nome do condomínio tem no máximo 190 caracteres.', 'erro', $painel );
		}
		if ( '' !== $d['nif'] && 9 !== strlen( $d['nif'] ) ) {
			self::back( 'O NIF do condomínio tem 9 algarismos.', 'erro', $painel );
		}
		if ( strlen( $d['iban'] ) > 34 ) {
			self::back( 'O IBAN tem no máximo 34 caracteres.', 'erro', $painel );
		}
		$d['morada'] = mb_substr( $d['morada'], 0, 255 );
		$id          = Db::insert( 'condominios', $d + array( 'empresa_id' => (int) $e->id, 'regime' => 'tradicional', 'criado_em' => condu_now() ) );
		if ( ! $id ) {
			$erro = Db::last_error();
			self::back( 'Não foi possível guardar o condomínio.' . ( Access::is_admin() && $erro ? ' Erro da base de dados: ' . $erro : ' Tente de novo; se persistir, contacte o administrador da plataforma.' ), 'erro', $painel );
		}
		Db::log( $id, 'condominio_criar', $d['nome'] );
		self::back( 'Condomínio criado. Acrescente as frações.', 'sucesso', condu_url( array( 'vista' => 'condominio', 'c' => $id, 'tab' => 'fracoes' ) ) );
	}

	private static function a_condominio_guardar(): void {
		Db::update( 'condominios', self::int( 'c' ), self::dados_condominio() );
	}

	private static function a_condominio_regime(): void {
		$c   = self::int( 'c' );
		$reg = self::str( 'regime' );
		$ata = self::str( 'ata' );
		$res = self::int( 'responsavel' );
		$err = Condominios::impedimentos_regime( $c, $reg, $ata, $res );
		if ( $err ) {
			self::back( implode( ' ', $err ), 'erro' );
		}
		Condominios::aplicar_regime( $c, $reg, $ata, $res );
		self::back( 'Regime alterado para ' . Condominios::REGIMES[ $reg ] . '.' );
	}

	private static function a_condominio_pagamentos(): void {
		$c     = self::int( 'c' );
		$ativo = self::bool( 'pagamentos_online' );
		$ata   = self::str( 'pagamentos_online_ata' );
		if ( $ativo && '' === $ata ) {
			self::back( 'Os pagamentos online só podem ser ativados depois de aprovados em assembleia. Indique a ata.', 'erro' );
		}
		$acct = self::str( 'stripe_account_id' );
		if ( $acct && ! preg_match( '/^acct_[A-Za-z0-9]+$/', $acct ) ) {
			self::back( 'O identificador da conta Stripe começa por acct_.', 'erro' );
		}
		Db::update(
			'condominios',
			$c,
			array(
				'pagamentos_online'     => $ativo ? 1 : 0,
				'pagamentos_online_ata' => $ata,
				'stripe_account_id'     => $acct,
			)
		);
		// Ao guardar, o separador Definições volta a ler o estado da conta ao Stripe.
		Stripe::esquecer_estado_conta( $acct );
	}

	private static function a_stripe_ligar(): void {
		$c = self::int( 'c' );
		$r = Stripe::ligar_conta( $c );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		wp_redirect( $r ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Separador Definições do condomínio, na secção dos pagamentos online.
	 */
	private static function url_pagamentos( int $c ): string {
		return condu_url( array( 'vista' => 'condominio', 'c' => $c, 'tab' => 'definicoes' ) ) . '#pagamentos';
	}

	/**
	 * Conta ligada de teste, já verificada, só em modo de teste (RN12, RN13).
	 */
	private static function a_stripe_conta_teste(): void {
		$c = self::int( 'c' );
		$r = Stripe::criar_conta_teste( $c );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', self::url_pagamentos( $c ) );
		}
		self::back( 'Conta de teste criada no Stripe. Para a experimentar, ative os pagamentos online com a referência da ata.', 'sucesso', self::url_pagamentos( $c ) );
	}

	private static function a_stripe_conta_teste_apagar(): void {
		$c = self::int( 'c' );
		$r = Stripe::apagar_conta_teste( $c );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', self::url_pagamentos( $c ) );
		}
		self::back( 'Conta de teste apagada e desligada do condomínio.', 'sucesso', self::url_pagamentos( $c ) );
	}

	/**
	 * Pede ao Stripe o estado de um pagamento em curso, para quando o webhook não
	 * chega ao servidor. Pode pedi-lo o condómino dono da fração ou o gestor do
	 * condomínio. A quota só fica paga com a confirmação do Stripe (RN15).
	 */
	private static function a_pagamento_verificar(): void {
		$p = Db::get( 'pagamentos', self::int( 'pagamento' ) );
		$q = $p ? Db::get( 'quotas', (int) $p->quota_id ) : null;
		if ( ! $p || ! $q || 'stripe' !== $p->origem ) {
			Access::deny();
		}
		if ( ! Access::e_dono_fracao( (int) $q->fracao_id ) && ! Access::pode_gerir( (int) $q->condominio_id ) ) {
			Access::deny();
		}
		// Regressa sem os parâmetros do Checkout, para não repetir a mensagem do regresso.
		$url = isset( $_POST['_condu_back'] ) ? remove_query_arg( array( 'condu_stripe', 'condu_pg', 'session_id' ), esc_url_raw( wp_unslash( $_POST['_condu_back'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! in_array( $p->estado, array( 'pendente', 'processamento' ), true ) ) {
			self::back( 'confirmado' === $p->estado ? 'Este pagamento já está confirmado.' : 'Este pagamento já não está em curso.', 'info', $url );
		}
		$r = Stripe::verificar_pagamento( (int) $p->id );
		$p = Db::get( 'pagamentos', (int) $p->id );
		switch ( $r ) {
			case 'confirmado':
				self::back( 'O Stripe confirmou o pagamento. A conta corrente já está atualizada.', 'sucesso', $url );
				break;
			case 'processamento':
				if ( $p && 'multibanco' === $p->meio ) {
					self::back( 'O Stripe ainda aguarda o pagamento da referência Multibanco, válida durante 7 dias. A quota fica paga quando o pagamento for confirmado.', 'info', $url );
				}
				if ( $p && 'sepa' === $p->meio ) {
					self::back( 'O débito direto SEPA ainda está a ser processado. A confirmação demora cerca de 5 dias úteis.', 'info', $url );
				}
				self::back( 'O pagamento ainda está a ser processado pelo Stripe.', 'info', $url );
				break;
			case 'falhado':
				self::back( 'O pagamento não foi concluído: a sessão expirou ou o pagamento foi recusado. Não foi cobrado nenhum valor e pode tentar de novo.', 'aviso', $url );
				break;
			case 'pendente':
				self::back( 'O pagamento ainda não foi concluído no Stripe. Se fechou a janela de pagamento, pode iniciar um novo.', 'info', $url );
				break;
			case 'erro':
				self::back( 'Não foi possível contactar o Stripe. Tente de novo daqui a pouco.', 'erro', $url );
				break;
		}
		self::back( 'Não foi possível verificar este pagamento.', 'erro', $url );
	}

	private static function a_fracao_guardar(): void {
		$c    = self::int( 'c' );
		$id   = self::int( 'fracao' );
		$data = array(
			'designacao' => self::str( 'designacao' ),
			'andar'      => self::str( 'andar' ),
			'permilagem' => max( 0, self::num( 'permilagem' ) ),
		);
		if ( '' === $data['designacao'] ) {
			self::back( 'Indique a designação da fração.', 'erro' );
		}
		if ( $id ) {
			Db::update( 'fracoes', $id, $data );
			return;
		}
		$fid = Db::insert( 'fracoes', $data + array( 'condominio_id' => $c, 'canal' => 'presencial' ) );
		if ( ! $fid ) {
			$erro = Db::last_error();
			self::back( 'Não foi possível guardar a fração.' . ( Access::is_admin() && $erro ? ' Erro da base de dados: ' . $erro : '' ), 'erro' );
		}
		if ( self::str( 'nome' ) ) {
			Condominios::criar_condomino(
				$fid,
				array(
					'nome'              => self::str( 'nome' ),
					'email'             => self::str( 'email' ),
					'telefone'          => self::str( 'telefone' ),
					'nif'               => self::str( 'nif' ),
					'consent_email'     => self::bool( 'consent_email' ),
					'consent_email_ata' => self::str( 'consent_email_ata' ),
					'convidar'          => self::bool( 'convidar' ),
				)
			);
		}
		if ( Condominios::email_de_gestao( self::str( 'email' ) ) ) {
			self::back( 'Fração guardada. O email indicado pertence a uma conta de gestão da plataforma e não ficou ligado à fração.', 'aviso' );
		}
	}

	/**
	 * Importação de frações por CSV: designação; permilagem; nome; email; telefone; NIF.
	 */
	private static function a_fracoes_importar(): void {
		$c    = self::int( 'c' );
		$file = self::file( 'csv' );
		if ( $file && in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			self::back( sprintf( 'O ficheiro excede o limite de envio do servidor (%s).', size_format( wp_max_upload_size() ) ), 'erro' );
		}
		if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) || $file['size'] > 1048576 ) {
			self::back( 'Escolha um ficheiro CSV com menos de 1 MB.', 'erro' );
		}
		$fh  = fopen( $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			self::back( 'Não foi possível ler o ficheiro CSV.', 'erro' );
		}
		$n   = 0;
		$sep = ';';
		$first = fgets( $fh );
		if ( $first && substr_count( $first, ',' ) > substr_count( $first, ';' ) ) {
			$sep = ',';
		}
		rewind( $fh );
		while ( ( $row = fgetcsv( $fh, 0, $sep ) ) !== false ) {
			$row = array_map( static fn( $v ) => trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $v ) ), $row );
			if ( ! $row[0] || 0 === stripos( $row[0], 'design' ) ) {
				continue;
			}
			$fid = Db::insert(
				'fracoes',
				array(
					'condominio_id' => $c,
					'designacao'    => sanitize_text_field( $row[0] ),
					'permilagem'    => (float) str_replace( ',', '.', $row[1] ?? '0' ),
					'canal'         => 'presencial',
				)
			);
			if ( ! $fid ) {
				continue;
			}
			if ( ! empty( $row[2] ) ) {
				Condominios::criar_condomino(
					$fid,
					array(
						'nome'     => $row[2],
						'email'    => $row[3] ?? '',
						'telefone' => $row[4] ?? '',
						'nif'      => $row[5] ?? '',
					)
				);
			}
			++$n;
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		self::back( sprintf( '%d frações importadas.', $n ) );
	}

	private static function a_condomino_guardar(): void {
		$id = self::int( 'condomino' );
		$cd = Db::get( 'condominos', $id );
		if ( ! $cd ) {
			self::back( 'Condómino inexistente.', 'erro' );
		}
		$consent = self::bool( 'consent_email' );
		$ata     = self::str( 'consent_email_ata' );
		if ( $consent && '' === $ata ) {
			self::back( 'O consentimento para convocatórias por correio eletrónico tem de ficar registado em ata.', 'erro' );
		}
		$email = sanitize_email( self::str( 'email' ) );
		if ( '' !== self::str( 'email' ) && '' === $email ) {
			self::back( 'Indique um endereço de correio eletrónico válido.', 'erro' );
		}
		// Também conta como mudança quando a conta ligada tem outro email: apanha os
		// registos corrigidos antes da versão 0.3.1, que ficaram com a conta antiga.
		$ligada      = $cd->user_id ? get_userdata( (int) $cd->user_id ) : false;
		$avisos      = array();
		$email_mudou = strtolower( $email ) !== strtolower( (string) $cd->email )
			|| ( $ligada && strtolower( $ligada->user_email ) !== strtolower( $email ) );
		Db::update(
			'condominos',
			$id,
			array(
				'nome'              => self::str( 'nome' ),
				'email'             => $email,
				'telefone'          => self::str( 'telefone' ),
				'nif'               => self::str( 'nif' ),
				'consent_email'     => $consent ? 1 : 0,
				'consent_email_ata' => $consent ? $ata : '',
				'sem_meios'         => self::bool( 'sem_meios' ) ? 1 : 0,
			)
		);
		$f = Db::get( 'fracoes', (int) $cd->fracao_id );
		if ( ! $consent && 'digital' === $f->canal ) {
			Db::update( 'fracoes', (int) $f->id, array( 'canal' => 'presencial', 'canal_pendente' => '' ) );
		}
		$user_id = (int) $cd->user_id;
		if ( $email_mudou && $user_id ) {
			// O email mudou: a conta antiga deixa de ter acesso à fração e passa a
			// valer a conta do novo email, se houver (RN23).
			$antigo  = $user_id;
			$user_id = '' !== $email ? Condominios::utilizador( $email, self::str( 'nome' ), false ) : 0;
			Db::update( 'condominos', $id, array( 'user_id' => $user_id ) );
			if ( $antigo !== $user_id ) {
				Db::log( (int) $f->condominio_id, 'condomino_acesso', sprintf( 'Condómino #%d: acesso passou da conta #%d para a conta #%d.', $id, $antigo, $user_id ) );
				if ( Condominios::desligar_conta( $antigo, (int) $f->condominio_id ) ) {
					$avisos[] = 'A conta antiga era a responsável de prédio. Designe um novo responsável em Definições.';
				}
			}
		} elseif ( ! $user_id && '' !== $email ) {
			$user_id = Condominios::utilizador( $email, self::str( 'nome' ), false );
			Db::update( 'condominos', $id, array( 'user_id' => $user_id ) );
		}
		if ( self::bool( 'convidar' ) && $user_id ) {
			Emails::convite( $user_id );
		}
		if ( Condominios::email_de_gestao( $email ) ) {
			$avisos[] = 'Este email pertence a uma conta de gestão da plataforma e não fica ligado à fração. Use o email pessoal do condómino.';
		}
		if ( $avisos ) {
			self::back( 'Guardado. ' . implode( ' ', $avisos ), 'aviso' );
		}
	}

	private static function a_fracao_transmitir(): void {
		$fr  = Db::get( 'fracoes', self::int( 'fracao' ) );
		$cnd = $fr ? Db::get( 'condominios', (int) $fr->condominio_id ) : null;
		$rsp = $cnd ? (int) $cnd->responsavel_user_id : 0;
		Condominios::transmitir(
			self::int( 'fracao' ),
			array(
				'nome'     => self::str( 'nome' ),
				'email'    => self::str( 'email' ),
				'telefone' => self::str( 'telefone' ),
				'nif'      => self::str( 'nif' ),
				'convidar' => self::bool( 'convidar' ),
			)
		);
		$msg = 'Transmissão registada. A fração passa ao circuito em papel até o novo condómino dar consentimento.';
		$dep = $cnd ? Db::get( 'condominios', (int) $cnd->id ) : null;
		if ( $rsp && $dep && 0 === (int) $dep->responsavel_user_id ) {
			$msg .= ' O antigo condómino era o responsável de prédio. Designe um novo responsável em Definições.';
		}
		if ( Condominios::email_de_gestao( self::str( 'email' ) ) ) {
			$msg .= ' O email indicado pertence a uma conta de gestão da plataforma e não ficou ligado à fração.';
		}
		self::back( $msg, 'aviso' );
	}

	/* ---------------------------------------------------------------------
	 * Quotas e pagamentos
	 * ------------------------------------------------------------------ */

	private static function a_quotas_emitir(): void {
		$periodo = self::str( 'periodo' );
		$n       = Quotas::emitir( self::int( 'c' ), $periodo );
		self::back( $n ? sprintf( '%d quotas emitidas.', $n ) : 'Não há quotas novas para emitir. Confirme o orçamento anual e o período.', $n ? 'sucesso' : 'aviso' );
	}

	private static function a_quota_anular(): void {
		$q = Db::get( 'quotas', self::int( 'quota' ) );
		if ( $q && Quotas::pago( (int) $q->id ) <= 0 ) {
			Db::update( 'quotas', (int) $q->id, array( 'estado' => 'anulada' ) );
			Db::log( (int) $q->condominio_id, 'quota_anulada', $q->periodo );
			self::back( 'Quota anulada.' );
		}
		self::back( 'Só é possível anular quotas sem pagamentos.', 'erro' );
	}

	private static function a_pagamento_manual(): void {
		$id = Quotas::registar_manual( self::int( 'quota' ), self::num( 'valor' ), self::str( 'meio' ) );
		self::back( $id ? 'Pagamento registado.' : 'Indique um valor válido.', $id ? 'sucesso' : 'erro' );
	}

	private static function a_quota_pagar(): void {
		$q = Db::get( 'quotas', self::int( 'quota' ) );
		if ( ! $q || ! Access::e_dono_fracao( (int) $q->fracao_id ) ) {
			Access::deny();
		}
		$url = Stripe::checkout( (int) $q->id );
		if ( is_wp_error( $url ) ) {
			self::back( $url->get_error_message(), 'erro' );
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Ocorrências
	 * ------------------------------------------------------------------ */

	private static function a_ocorrencia_criar(): void {
		$c = self::int( 'c' );
		if ( ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		self::exigir_participacao( $c );
		if ( '' === self::str( 'titulo' ) ) {
			self::back( 'Dê um título à ocorrência.', 'erro' );
		}
		$fracao = self::int( 'fracao_id' );
		if ( $fracao && ! Access::pode_gerir( $c ) && ! Access::e_dono_fracao( $fracao ) ) {
			$fracao = 0;
		}
		$id = Ocorrencias::criar(
			$c,
			array(
				'titulo'     => self::str( 'titulo' ),
				'descricao'  => self::text( 'descricao' ),
				'local'      => self::str( 'local' ),
				'prioridade' => self::str( 'prioridade' ),
				'fracao_id'  => $fracao,
			)
		);
		$file = self::file( 'anexo' );
		if ( $file ) {
			$doc = Documentos::upload( $file, $c, 'ocorrencia', 'Ocorrência #' . $id . ' · anexo' );
			if ( is_wp_error( $doc ) ) {
				self::back( 'Ocorrência registada, mas o anexo não foi aceite: ' . $doc->get_error_message(), 'aviso', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
			}
			Ocorrencias::nota( $id, 'Anexo: documento #' . $doc );
		}
		self::back( 'Ocorrência registada.', 'sucesso', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
	}

	private static function ocorrencia_acessivel(): object {
		$o = Db::get( 'ocorrencias', self::int( 'ocorrencia' ) );
		if ( ! $o || ! Access::pode_ver( (int) $o->condominio_id ) ) {
			Access::deny();
		}
		return $o;
	}

	private static function a_ocorrencia_nota(): void {
		$o = self::ocorrencia_acessivel();
		self::exigir_participacao( (int) $o->condominio_id );
		if ( '' === self::text( 'texto' ) && ! self::file( 'anexo' ) ) {
			self::back( 'Escreva a nota ou junte um ficheiro.', 'erro' );
		}
		$texto = self::text( 'texto' );
		$file  = self::file( 'anexo' );
		if ( $file ) {
			$doc = Documentos::upload( $file, (int) $o->condominio_id, 'ocorrencia', 'Ocorrência #' . $o->id . ' · anexo' );
			if ( is_wp_error( $doc ) ) {
				self::back( $doc->get_error_message(), 'erro' );
			}
			$texto .= ( $texto ? "\n" : '' ) . 'Anexo: documento #' . $doc;
		}
		Ocorrencias::nota( (int) $o->id, $texto );
	}

	/**
	 * A empresa muda qualquer estado permitido; o responsável de prédio só confirma
	 * no local que o trabalho foi feito (RN09).
	 */
	private static function a_ocorrencia_estado(): void {
		$o    = self::ocorrencia_acessivel();
		$novo = self::str( 'estado' );
		$c    = (int) $o->condominio_id;
		if ( ! Access::pode_escrever( $c ) ) {
			if ( ! ( Access::e_responsavel( $c ) && 'em_curso' === $o->estado && 'concluida' === $novo ) ) {
				Access::deny();
			}
		}
		$err = Ocorrencias::mudar_estado( (int) $o->id, $novo, self::text( 'nota' ), Access::e_responsavel( $c ) );
		if ( $err ) {
			self::back( $err, 'erro' );
		}
	}

	private static function a_ocorrencia_classificar(): void {
		Ocorrencias::classificar( self::int( 'ocorrencia' ), self::str( 'tipo_obra' ), self::str( 'dispensa' ) );
	}

	private static function a_orcamento_adicionar(): void {
		$o   = self::ocorrencia_acessivel();
		$doc = 0;
		$file = self::file( 'documento' );
		if ( $file ) {
			$doc = Documentos::upload( $file, (int) $o->condominio_id, 'orcamento', 'Orçamento · ' . self::str( 'fornecedor' ) );
			if ( is_wp_error( $doc ) ) {
				self::back( $doc->get_error_message(), 'erro' );
			}
		}
		if ( '' === self::str( 'fornecedor' ) || self::num( 'valor' ) <= 0 ) {
			self::back( 'Indique o fornecedor e o valor.', 'erro' );
		}
		Db::insert(
			'orcamentos',
			array(
				'ocorrencia_id' => (int) $o->id,
				'fornecedor'    => self::str( 'fornecedor' ),
				'nif'           => preg_replace( '/\D/', '', self::str( 'nif' ) ),
				'valor'         => self::num( 'valor' ),
				'prazo'         => self::str( 'prazo' ),
				'documento_id'  => (int) $doc,
				'criado_em'     => condu_now(),
			)
		);
		if ( 'em_analise' === $o->estado ) {
			Db::update( 'ocorrencias', (int) $o->id, array( 'estado' => 'orcamentos', 'atualizado_em' => condu_now() ) );
		}
	}

	private static function a_orcamento_escolher(): void {
		Ocorrencias::escolher_orcamento( self::int( 'orcamento' ) );
	}

	private static function a_despesa_adicionar(): void {
		$c    = self::int( 'c' );
		$doc  = 0;
		$file = self::file( 'documento' );
		if ( $file ) {
			$doc = Documentos::upload( $file, $c, 'fatura', 'Fatura · ' . self::str( 'fornecedor' ) );
			if ( is_wp_error( $doc ) ) {
				self::back( $doc->get_error_message(), 'erro' );
			}
		}
		$r = Ocorrencias::despesa(
			$c,
			array(
				'descricao'     => self::str( 'descricao' ),
				'fornecedor'    => self::str( 'fornecedor' ),
				'valor'         => self::str( 'valor' ),
				'data'          => self::str( 'data' ),
				'ocorrencia_id' => self::int( 'ocorrencia_id' ),
				'contrato'      => self::str( 'contrato' ),
				'rubrica'       => self::str( 'rubrica' ),
				'fundo'         => self::str( 'fundo' ),
				'documento_id'  => (int) $doc,
			)
		);
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( 'Despesa lançada.' );
	}

	private static function a_sinistro_guardar(): void {
		$c    = self::int( 'c' );
		$id   = self::int( 'sinistro' );
		$oc   = self::int( 'ocorrencia_id' );
		if ( $oc ) {
			$o = Db::get( 'ocorrencias', $oc );
			if ( ! $o || (int) $o->condominio_id !== $c ) {
				Access::deny();
			}
		}
		$data = array(
			'ocorrencia_id'      => self::int( 'ocorrencia_id' ),
			'seguradora'         => self::str( 'seguradora' ),
			'apolice'            => self::str( 'apolice' ),
			'processo'           => self::str( 'processo' ),
			'data_sinistro'      => self::str( 'data_sinistro' ) ?: null,
			'descricao'          => self::text( 'descricao' ),
			'estado'             => isset( Ocorrencias::SINISTRO_ESTADOS[ self::str( 'estado' ) ] ) ? self::str( 'estado' ) : 'participado',
			'valor_indemnizacao' => max( 0, self::num( 'valor_indemnizacao' ) ),
		);
		if ( $id ) {
			$s = Db::get( 'sinistros', $id );
			if ( ! $s || (int) $s->condominio_id !== $c ) {
				Access::deny();
			}
			Db::update( 'sinistros', $id, $data );
		} else {
			Db::insert( 'sinistros', $data + array( 'condominio_id' => $c, 'criado_em' => condu_now() ) );
		}
		self::back( 'Sinistro guardado.' );
	}

	/* ---------------------------------------------------------------------
	 * Assembleias e documentos
	 * ------------------------------------------------------------------ */

	private static function a_assembleia_criar(): void {
		$r = Assembleias::criar(
			self::int( 'c' ),
			array(
				'tipo'              => self::str( 'tipo' ),
				'data'              => self::str( 'data' ),
				'local'             => self::str( 'local' ),
				'modalidade'        => self::str( 'modalidade' ),
				'meios_assegurados' => self::bool( 'meios_assegurados' ),
				'link_reuniao'      => self::str( 'link_reuniao' ),
				'ordem_trabalhos'   => self::text( 'ordem_trabalhos' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( 'Assembleia agendada. Envie as convocatórias quando estiver pronto.' );
	}

	private static function a_assembleia_convocar(): void {
		$r = Assembleias::convocar( self::int( 'assembleia' ) );
		self::back( sprintf( 'Convocatórias: %d por correio eletrónico e %d em papel, para imprimir e enviar por carta registada.', $r['email'], $r['papel'] ) );
	}

	private static function a_convocatoria_entregue(): void {
		Assembleias::marcar_entregue( self::int( 'convocatoria' ) );
	}

	private static function a_ata_arquivar(): void {
		$file = self::file( 'ata' );
		$r    = Assembleias::arquivar_ata( self::int( 'assembleia' ), $file ?: array(), self::bool( 'assinada' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( 'Ata arquivada.' );
	}

	private static function a_documento_enviar(): void {
		$c    = self::int( 'c' );
		$file = self::file( 'ficheiro' );
		$r    = Documentos::upload( $file ?: array(), $c, self::str( 'categoria' ), self::str( 'titulo' ), self::int( 'fracao_id' ), ! self::bool( 'interno' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( 'Documento arquivado.' );
	}

	private static function a_declaracao_pedir(): void {
		$f = self::int( 'fracao' );
		if ( ! Access::e_dono_fracao( $f ) ) {
			Access::deny();
		}
		Documentos::pedir_declaracao( $f );
		self::back( 'Pedido enviado. A empresa tem dez dias para emitir a declaração.' );
	}

	private static function a_declaracao_emitir(): void {
		$doc = Documentos::emitir_declaracao( self::int( 'declaracao' ) );
		self::back( $doc ? 'Declaração emitida e arquivada nos documentos da fração.' : 'A declaração já foi emitida.', $doc ? 'sucesso' : 'aviso' );
	}

	/* ---------------------------------------------------------------------
	 * Comunicação e reservas
	 * ------------------------------------------------------------------ */

	private static function a_canal_pedir(): void {
		$f  = self::int( 'fracao' );
		$fr = Db::get( 'fracoes', $f );
		if ( ! $fr || ( ! Access::e_dono_fracao( $f ) && ! Access::pode_escrever( (int) $fr->condominio_id ) ) ) {
			Access::deny();
		}
		$err = Condominios::pedir_canal( $f, self::str( 'canal' ) );
		if ( $err ) {
			self::back( $err, 'erro' );
		}
		self::back( 'Pedido registado. A mudança de canal produz efeito no início do próximo mês.' );
	}

	private static function a_contactos_consentimento(): void {
		$sim = self::bool( 'consent_contactos' );
		foreach ( Access::condominos_do_utilizador() as $c ) {
			Db::update( 'condominos', (int) $c->id, array( 'consent_contactos' => $sim ? 1 : 0 ) );
		}
		self::back( $sim ? 'Os seus contactos ficam visíveis aos vizinhos.' : 'Os seus contactos deixaram de estar visíveis.' );
	}

	private static function a_mensagem_enviar(): void {
		$c = self::int( 'c' );
		if ( ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		self::exigir_participacao( $c );
		$err = Comunicacao::enviar( $c, self::int( 'para' ), self::str( 'assunto' ), self::text( 'texto' ) );
		if ( $err ) {
			self::back( $err, 'erro' );
		}
		self::back( 'Mensagem enviada.' );
	}

	private static function a_mural_publicar(): void {
		$c = self::int( 'c' );
		if ( ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		self::exigir_participacao( $c );
		if ( '' === self::str( 'titulo' ) ) {
			self::back( 'Dê um título à publicação.', 'erro' );
		}
		$oficial = Access::pode_escrever( $c ) && self::bool( 'oficial' );
		Comunicacao::publicar( $c, self::str( 'titulo' ), self::text( 'texto' ), $oficial );
		self::back( 'Publicado no mural.' );
	}

	private static function a_espaco_guardar(): void {
		Db::insert(
			'espacos',
			array(
				'condominio_id' => self::int( 'c' ),
				'nome'          => self::str( 'nome' ),
				'regras'        => self::text( 'regras' ),
				'ativo'         => 1,
			)
		);
		self::back( 'Espaço comum criado.' );
	}

	private static function a_reserva_criar(): void {
		$f = self::int( 'fracao' );
		if ( ! Access::e_dono_fracao( $f ) ) {
			Access::deny();
		}
		$r = Comunicacao::reservar( self::int( 'espaco' ), $f, self::str( 'inicio' ), self::str( 'fim' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( 'Reserva confirmada.' );
	}

	private static function a_reserva_cancelar(): void {
		$r  = Db::get( 'reservas', self::int( 'reserva' ) );
		$es = $r ? Db::get( 'espacos', (int) $r->espaco_id ) : null;
		if ( ! $r || ( (int) $r->user_id !== get_current_user_id() && ! ( $es && Access::pode_escrever( (int) $es->condominio_id ) ) ) ) {
			Access::deny();
		}
		Db::update( 'reservas', (int) $r->id, array( 'estado' => 'cancelada' ) );
		self::back( 'Reserva cancelada.' );
	}
}
