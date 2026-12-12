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
		'condomino_adicionar', 'fracao_desativar', 'fracao_reativar',
		'quotas_emitir', 'quota_anular', 'pagamento_manual', 'pagamento_anular',
		'ocorrencia_classificar', 'orcamento_adicionar', 'orcamento_escolher', 'despesa_adicionar',
		'sinistro_guardar', 'assembleia_criar', 'assembleia_convocar', 'convocatoria_entregue',
		'ata_arquivar', 'documento_enviar', 'declaracao_emitir', 'espaco_guardar',
		'stripe_conta_teste', 'stripe_conta_teste_apagar', 'mural_fixar',
		'condominio_imagem', 'condominio_imagem_remover',
	);

	/** Ações de qualquer utilizador autenticado com acesso ao condomínio. */
	private const GERAIS = array(
		'quota_pagar', 'ocorrencia_criar', 'ocorrencia_nota', 'ocorrencia_estado', 'declaracao_pedir',
		'canal_pedir', 'contactos_consentimento', 'mensagem_enviar', 'mensagem_editar', 'mensagem_apagar',
		'ocorrencia_nota_editar', 'ocorrencia_nota_apagar', 'mural_publicar', 'mural_apagar',
		'mural_comentar', 'mural_comentario_editar', 'mural_comentario_apagar', 'mural_comentario_remover',
		'reserva_criar', 'reserva_cancelar', 'empresa_subscrever', 'empresa_cancelar', 'exportar',
		'condominio_criar', 'pagamento_verificar',
		'perfil_guardar', 'perfil_avatar', 'perfil_avatar_remover', 'perfil_password', 'empresa_dados_guardar',
		'equipa_convidar', 'equipa_guardar', 'equipa_estado', 'equipa_remover', 'tutorial',
		'google_ligar', 'google_desligar',
		'dois_passos_iniciar', 'dois_passos_ativar', 'dois_passos_cancelar', 'dois_passos_desativar', 'dois_passos_codigos',
		'push', 'push_preferencias',
	);

	/**
	 * Ações do administrador da plataforma no painel da área CONDU: estado das
	 * empresas e registos por confirmar. Exigem a capacidade condu_admin,
	 * verificada em dispatch(). Nenhuma toca em condomínios (RN23).
	 */
	private const PLATAFORMA = array( 'plataforma_empresa_estado', 'plataforma_registo' );

	/**
	 * Ações públicas, também sem sessão iniciada (admin_post_nopriv): registo
	 * da empresa e confirmação do email, pedido de recuperação e definição da
	 * palavra-passe, entrada e registo com o Google, aceitação do convite com o
	 * Google e código de entrada enviado por email.
	 */
	private const PUBLICAS = array(
		'registo_empresa', 'registo_confirmar', 'recuperar_password', 'definir_password',
		'google_entrar', 'google_registo', 'google_registo_concluir', 'google_registo_cancelar', 'google_convite',
		'codigo_confirmar', 'codigo_reenviar',
	);

	/**
	 * Registos de empresa validados por hora a partir do mesmo endereço IP
	 * (RN01). Cada um envia um email (confirmação ou aviso de conta existente).
	 */
	private const LIMITE_REGISTOS = 10;

	/** Emails do registo por hora para o mesmo endereço, contra o envio em massa a terceiros. */
	private const LIMITE_REGISTOS_EMAIL = 3;

	/** Pedidos de recuperação da palavra-passe por hora e endereço IP. */
	private const LIMITE_RECUPERAR = 10;

	/** Tempo mínimo, em segundos, entre abrir o formulário de registo e enviá-lo. */
	private const REGISTO_MIN_SEGUNDOS = 3;

	public static function init(): void {
		foreach ( array_merge( self::GESTAO, self::GERAIS, self::PLATAFORMA ) as $a ) {
			add_action( 'admin_post_condu_' . $a, array( __CLASS__, 'dispatch' ) );
		}
		foreach ( self::PUBLICAS as $a ) {
			add_action( 'admin_post_nopriv_condu_' . $a, array( __CLASS__, 'dispatch' ) );
			add_action( 'admin_post_condu_' . $a, array( __CLASS__, 'dispatch' ) );
		}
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
		if ( in_array( $name, self::PUBLICAS, true ) ) {
			// Sem sessão, o nonce é igual para todos os visitantes: não trava um
			// formulário de outro sítio que inicie aqui uma sessão (por exemplo,
			// a confirmação de um registo do atacante). Recusa-se a origem alheia.
			if ( ! self::mesma_origem() ) {
				self::back( 'Não foi possível validar o pedido. Abra a página de novo e tente outra vez.', 'erro' );
			}
		} elseif ( ! is_user_logged_in() ) {
			Access::deny();
		}
		if ( in_array( $name, self::PLATAFORMA, true ) && ! Access::is_admin() ) {
			Access::deny();
		}
		if ( in_array( $name, self::GESTAO, true ) ) {
			$c   = self::int( 'c' );
			$obj = self::condominio_de_objeto( $name );
			if ( $obj && $c && $obj !== $c ) {
				Access::deny();
			}
			$c = $obj ?: $c;
			// Cada ação de gestão pertence a uma área (Equipa::ACOES): o funcionário
			// precisa de gerir essa área; uma ação sem área fica para o titular.
			$area = Equipa::ACOES[ $name ] ?? '';
			$pode = '' !== $area ? Access::pode_escrever( $c, $area ) : ( Access::pode_escrever( $c ) && Access::e_titular() );
			if ( ! $pode ) {
				if ( ! Access::pode_gerir( $c ) ) {
					self::back( 'Sem permissão.', 'erro' );
				}
				self::back( Access::pode_escrever( $c ) ? 'A sua conta não tem permissão para esta operação. Fale com o titular da conta da empresa.' : 'A conta está em modo de consulta. Subscreva um plano para voltar a editar.', 'erro' );
			}
		}
		call_user_func( array( __CLASS__, 'a_' . $name ) );
		self::back( 'Guardado.' );
	}

	/**
	 * Diz se o pedido veio de uma página deste sítio.
	 *
	 * - Com Sec-Fetch-Site (navegadores atuais, que a página não consegue
	 *   alterar), só aceita same-origin e none.
	 * - Sem ele, recusa um Origin de outro anfitrião. Aceita Origin: null e a
	 *   falta de Origin: as páginas com chave no endereço (confirmar-registo,
	 *   definir-palavra-passe) enviam Referrer-Policy: no-referrer, e com essa
	 *   política os navegadores mandam Origin: null mesmo num formulário do
	 *   próprio sítio.
	 */
	private static function mesma_origem(): bool {
		$sfs = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) : '';
		if ( '' !== $sfs ) {
			return in_array( $sfs, array( 'same-origin', 'none' ), true );
		}
		$origem = isset( $_SERVER['HTTP_ORIGIN'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ORIGIN'] ) ) ) : '';
		if ( '' === $origem || 'null' === $origem ) {
			return true;
		}
		$o    = wp_parse_url( $origem );
		$site = wp_parse_url( home_url() );
		return is_array( $o ) && ! empty( $o['host'] ) && strtolower( (string) $o['host'] ) === strtolower( (string) ( $site['host'] ?? '' ) );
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
	 * Número escrito à portuguesa ("1.234,50", "12.000") ou com ponto decimal
	 * ("1234.50"). Com $milhares a false, um ponto sem vírgula é sempre decimal,
	 * o que serve para permilagens e percentagens ("83.333" ‰).
	 */
	private static function num( string $k, bool $milhares = true ): float {
		return (float) self::normalizar_numero( self::str( $k ), $milhares );
	}

	/**
	 * Texto de um número sem espaços nem símbolos, com ponto decimal. Os pontos
	 * só em grupos de três algarismos e sem vírgula ("12.000", "1.234.567") são
	 * separadores de milhares, salvo com $milhares a false ou quando o número
	 * começa por zero ("0.500" fica 0,5).
	 */
	private static function normalizar_numero( string $v, bool $milhares = true ): string {
		$v = str_replace( array( ' ', "\u{00A0}", '€', '%' ), '', trim( $v ) );
		if ( false !== strpos( $v, ',' ) ) {
			$v = str_replace( array( '.', ',' ), array( '', '.' ), $v );
		} elseif ( $milhares && preg_match( '/^-?[1-9]\d{0,2}(\.\d{3})+$/', $v ) ) {
			$v = str_replace( '.', '', $v );
		}
		return $v;
	}

	/**
	 * Número lido de um texto (por exemplo, uma coluna de CSV), com as mesmas
	 * regras de num(). Devolve null quando o texto não é um número.
	 */
	private static function numero( string $v, bool $milhares = true ): ?float {
		$v = self::normalizar_numero( $v, $milhares );
		return is_numeric( $v ) ? (float) $v : null;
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
	private static function exigir_participacao( int $c, string $area = '' ): void {
		if ( ! Access::pode_participar( $c, $area ) ) {
			if ( Access::pode_escrever( $c ) ) {
				self::back( 'A sua conta não tem permissão para esta operação. Fale com o titular da conta da empresa.', 'erro' );
			}
			self::back( 'A conta está em modo de consulta. Subscreva um plano para voltar a escrever.', 'erro' );
		}
	}

	/**
	 * Campo indicado num WP_Error com array( 'campo' => nome ) nos dados, para
	 * back() o assinalar no formulário.
	 */
	private static function campo_de( \WP_Error $e ): string {
		$d = $e->get_error_data();
		return is_array( $d ) && isset( $d['campo'] ) ? (string) $d['campo'] : '';
	}

	/**
	 * Redireciona para a página de origem com uma mensagem.
	 *
	 * Num erro, guarda o que foi escrito (ver guardar_formulario()) para o
	 * formulário voltar preenchido, aberto e com o foco no campo errado.
	 *
	 * @param string $msg   Mensagem.
	 * @param string $tipo  sucesso, erro, aviso ou info.
	 * @param string $url   Endereço de regresso (por omissão, a página do formulário).
	 * @param string $campo Nome do campo com o erro, para aria-invalid e a mensagem junto dele.
	 */
	public static function back( string $msg, string $tipo = 'sucesso', string $url = '', string $campo = '' ): void {
		$url = $url ?: ( isset( $_POST['_condu_back'] ) ? esc_url_raw( wp_unslash( $_POST['_condu_back'] ) ) : condu_url() ); // phpcs:ignore
		$url = wp_validate_redirect( $url, condu_url() );
		if ( 'erro' === $tipo ) {
			$url = self::guardar_formulario( $url, $msg, $campo );
		}
		wp_safe_redirect( condu_flash_url( $url, $msg, $tipo ) );
		exit;
	}

	/**
	 * Guarda os campos enviados, já sanitizados, num transiente de 5 minutos
	 * ligado ao utilizador (ou, sem sessão, ao endereço IP), como
	 * condu_flash_url(). O URL leva só o identificador (condu_old) e a âncora do
	 * formulário. Ficam de fora as palavras-passe, o nonce, os campos internos
	 * (começados por _), a ação e os ficheiros, que o navegador nunca repõe.
	 */
	private static function guardar_formulario( string $url, string $msg, string $campo ): string {
		$chave = isset( $_POST['_condu_form'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_POST['_condu_form'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $chave || strlen( $chave ) > 32 ) {
			return $url;
		}
		$campos = array();
		$n      = 0;
		foreach ( (array) wp_unslash( $_POST ) as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$k = (string) $k;
			if ( '' === $k || '_' === $k[0] || 'action' === $k || preg_match( '/pass|senha|palavra|pwd|token|nonce|cartao|cvc|credential|codigo/i', $k ) ) {
				continue;
			}
			if ( ++$n > 200 ) {
				break;
			}
			$campos[ sanitize_text_field( $k ) ] = self::limpar_valor( $v );
		}
		// Também corre sem sessão (registo, entrada) e antes do nonce: um envio
		// enorme não pode encher a tabela de opções. Acima do limite, o formulário
		// volta vazio, só com a mensagem.
		if ( strlen( (string) wp_json_encode( $campos ) ) > 64 * KB_IN_BYTES ) {
			return $url;
		}
		$id = wp_generate_password( 20, false );
		set_transient(
			'condu_old_' . $id,
			array(
				'form'   => $chave,
				'acao'   => isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Missing
				'campos' => $campos,
				'campo'  => sanitize_text_field( $campo ),
				'msg'    => $msg,
				'quem'   => condu_form_quem(),
			),
			5 * MINUTE_IN_SECONDS
		);
		$url = preg_replace( '/#.*$/', '', $url );
		return add_query_arg( 'condu_old', $id, remove_query_arg( 'condu_old', $url ) ) . '#condu-f-' . $chave;
	}

	/**
	 * Valor de um campo para guardar: texto sanitizado e curto, também dentro de
	 * listas (até dois níveis).
	 *
	 * @param mixed $v     Valor enviado (já sem barras).
	 * @param int   $nivel Profundidade atual.
	 * @return string|array
	 */
	private static function limpar_valor( $v, int $nivel = 0 ) {
		if ( is_array( $v ) ) {
			if ( $nivel >= 2 ) {
				return array();
			}
			$out = array();
			foreach ( array_slice( $v, 0, 200, true ) as $k => $x ) {
				$out[ sanitize_text_field( (string) $k ) ] = self::limpar_valor( $x, $nivel + 1 );
			}
			return $out;
		}
		return mb_substr( sanitize_textarea_field( (string) $v ), 0, 5000 );
	}

	/**
	 * Descobre o condomínio a partir dos objetos do formulário, para validar
	 * permissões. Todos os objetos enviados têm de ser do mesmo condomínio: um
	 * campo a mais (por exemplo, uma fração do condomínio A junto com um
	 * pagamento ou uma publicação do B) não pode servir para passar a
	 * verificação de dispatch() e agir sobre outro condomínio (RN23).
	 */
	private static function condominio_de_objeto( string $name ): int {
		$map = array(
			'fracao'      => 'fracoes',
			'quota'       => 'quotas',
			'ocorrencia'  => 'ocorrencias',
			'assembleia'  => 'assembleias',
			'declaracao'  => 'declaracoes',
			'pagamento'   => 'pagamentos',
			'publicacao'  => 'mural',
			'mensagem'    => 'mensagens',
			'comentario'  => 'mural_comentarios',
		);
		$cids = array();
		foreach ( $map as $campo => $tabela ) {
			$id = self::int( $campo );
			if ( $id ) {
				$row    = Db::get( $tabela, $id );
				$cids[] = $row ? (int) $row->condominio_id : 0;
			}
		}
		if ( self::int( 'orcamento' ) ) {
			$o      = Db::get( 'orcamentos', self::int( 'orcamento' ) );
			$oc     = $o ? Db::get( 'ocorrencias', (int) $o->ocorrencia_id ) : null;
			$cids[] = $oc ? (int) $oc->condominio_id : 0;
		}
		if ( self::int( 'convocatoria' ) ) {
			$cv     = Db::get( 'convocatorias', self::int( 'convocatoria' ) );
			$a      = $cv ? Db::get( 'assembleias', (int) $cv->assembleia_id ) : null;
			$cids[] = $a ? (int) $a->condominio_id : 0;
		}
		if ( self::int( 'condomino' ) ) {
			$cd     = Db::get( 'condominos', self::int( 'condomino' ) );
			$f      = $cd ? Db::get( 'fracoes', (int) $cd->fracao_id ) : null;
			$cids[] = $f ? (int) $f->condominio_id : 0;
		}
		$cids = array_values( array_unique( array_filter( $cids ) ) );
		if ( count( $cids ) > 1 ) {
			Access::deny();
		}
		return $cids ? $cids[0] : 0;
	}

	/* ---------------------------------------------------------------------
	 * Empresa
	 * ------------------------------------------------------------------ */

	/**
	 * Endereço IP do pedido (REMOTE_ADDR, sem confiar em cabeçalhos de proxy),
	 * ou texto vazio quando não é um IP válido.
	 */
	public static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Nome do transiente que conta os pedidos de um tipo a partir deste IP ou,
	 * com $quem, de outra origem (por exemplo, um email).
	 */
	private static function chave_limite( string $tipo, ?string $quem = null ): string {
		return 'condu_lim_' . $tipo . '_' . substr( wp_hash( null === $quem ? self::ip() : $quem ), 0, 20 );
	}

	/** Diz se este IP (ou $quem) já chegou ao limite de pedidos do tipo na última hora. */
	public static function excede_limite( string $tipo, int $max, ?string $quem = null ): bool {
		$d = get_transient( self::chave_limite( $tipo, $quem ) );
		return is_array( $d ) && (int) ( $d['n'] ?? 0 ) >= $max;
	}

	/**
	 * Conta mais um pedido do tipo para este IP (ou $quem). A janela de uma hora
	 * começa no primeiro pedido e não se prolonga com os seguintes.
	 */
	public static function contar_limite( string $tipo, ?string $quem = null ): void {
		$k = self::chave_limite( $tipo, $quem );
		$d = get_transient( $k );
		$t = time();
		if ( ! is_array( $d ) || (int) ( $d['desde'] ?? 0 ) + HOUR_IN_SECONDS <= $t ) {
			$d = array(
				'n'     => 0,
				'desde' => $t,
			);
		}
		++$d['n'];
		set_transient( $k, $d, max( 60, (int) $d['desde'] + HOUR_IN_SECONDS - $t ) );
	}

	/**
	 * Carimbo temporal assinado do formulário de registo: hora de abertura e
	 * assinatura com wp_hash(), para recusar envios automáticos imediatos.
	 */
	public static function carimbo_registo(): string {
		$t = (string) time();
		return $t . '.' . wp_hash( 'condu_registo|' . $t );
	}

	/**
	 * Verifica o campo armadilha e o carimbo temporal do registo. Devolve falso
	 * quando o envio parece automático.
	 */
	private static function registo_humano(): bool {
		if ( '' !== self::str( 'website' ) ) {
			return false;
		}
		$v = self::str( '_condu_t' );
		if ( ! preg_match( '/^(\d{9,11})\.([a-f0-9]{32,64})$/', $v, $m ) ) {
			return false;
		}
		if ( ! hash_equals( wp_hash( 'condu_registo|' . $m[1] ), $m[2] ) ) {
			return false;
		}
		$idade = time() - (int) $m[1];
		return $idade >= self::REGISTO_MIN_SEGUNDOS && $idade <= 2 * DAY_IN_SECONDS;
	}

	/**
	 * Registo da empresa (RN01). Valida os dados, mas não cria a conta: guarda
	 * um registo por confirmar e envia a ligação de confirmação (ver Registos).
	 * A resposta é sempre o mesmo ecrã, exista ou não conta com o email, e
	 * também quando o limite por email não deixa enviar nada. Os erros de
	 * formato continuam a assinalar o campo.
	 */
	private static function a_registo_empresa(): void {
		// Proteção contra registos automáticos, com mensagens que não explicam o
		// que falhou.
		if ( ! self::registo_humano() ) {
			self::back( 'Não foi possível concluir o registo. Confirme os dados e tente de novo.', 'erro' );
		}
		if ( self::excede_limite( 'registo', self::LIMITE_REGISTOS ) ) {
			self::back( 'Não foi possível concluir o registo neste momento. Tente de novo mais tarde.', 'erro' );
		}
		if ( ! self::bool( 'termos' ) ) {
			self::back( 'Aceite os termos e a política de privacidade para continuar.', 'erro', '', 'termos' );
		}
		// Sem palavra-passe: escolhe-a quem abre a ligação do email, para que
		// um registo enviado por outra pessoa não lhe dê acesso à conta.
		$d = Empresas::validar(
			array(
				'nome'        => self::str( 'nome' ),
				'nif'         => self::str( 'nif' ),
				'email'       => self::str( 'email' ),
				'telefone'    => self::str( 'telefone' ),
				'responsavel' => self::str( 'responsavel' ),
				'plano'       => self::str( 'plano' ),
			)
		);
		if ( is_wp_error( $d ) ) {
			self::back( $d->get_error_message(), 'erro', '', self::campo_de( $d ) );
		}
		self::contar_limite( 'registo' );
		$quem = 'registo|' . strtolower( $d['email'] );
		if ( ! self::excede_limite( 'registo_email', self::LIMITE_REGISTOS_EMAIL, $quem ) ) {
			self::contar_limite( 'registo_email', $quem );
			Registos::pedir( $d );
		}
		$base = isset( $_POST['_condu_back'] ) ? esc_url_raw( wp_unslash( $_POST['_condu_back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reg  = (int) ( condu_settings()['pagina_registo'] ?? 0 );
		$base = wp_validate_redirect( $base, $reg ? (string) get_permalink( $reg ) : condu_url() );
		// O ecrã "Confirme o seu email" não é uma mensagem de formulário: o email
		// mostrado fica num transiente (Registos::url_enviado()), nunca no URL.
		wp_safe_redirect( Registos::url_enviado( $base, $d['email'] ) );
		exit;
	}

	/**
	 * Confirmação do email do registo (RN01): cria a conta e a empresa com a
	 * chave da ligação e a palavra-passe escolhida agora, por quem recebeu o
	 * email. Abrir a ligação (GET) só mostra o formulário que envia esta ação.
	 * Com outra sessão iniciada, não troca de conta.
	 */
	private static function a_registo_confirmar(): void {
		$chave = substr( (string) preg_replace( '/[^A-Za-z0-9]/', '', self::str( '_chave' ) ), 0, 64 );
		$volta = Registos::url_confirmar( $chave );
		if ( is_user_logged_in() ) {
			self::back( 'Tem sessão iniciada com outra conta. Termine a sessão e abra de novo a ligação do email.', 'aviso', $volta );
		}
		$r = Registos::confirmar(
			$chave,
			isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '', // phpcs:ignore
			isset( $_POST['password_confirmar'] ) ? (string) wp_unslash( $_POST['password_confirmar'] ) : '' // phpcs:ignore
		);
		if ( is_wp_error( $r ) ) {
			if ( 'condu_conta' === $r->get_error_code() ) {
				self::back( $r->get_error_message(), 'erro', condu_url() );
			}
			self::back( $r->get_error_message(), 'erro', $volta, self::campo_de( $r ) );
		}
		$e = Db::get( 'empresas', (int) $r );
		// A palavra-passe foi escolhida agora, por quem recebeu o email.
		Google::marcar_password( (int) $e->owner_user_id, true );
		wp_set_current_user( (int) $e->owner_user_id );
		wp_set_auth_cookie( (int) $e->owner_user_id, false, is_ssl() );
		self::depois_do_registo( sprintf( 'Conta criada. Tem %d dias de experiência.', (int) condu_settings()['experiencia_dias'] ) );
	}

	/**
	 * Pedido do email para definir uma nova palavra-passe. A mensagem é sempre a
	 * mesma, exista ou não a conta, e mesmo depois do limite por IP (que só
	 * deixa de enviar emails).
	 */
	private static function a_recuperar_password(): void {
		$login = self::str( 'login' );
		if ( '' === $login ) {
			self::back( 'Indique o email ou o nome de utilizador da conta.', 'erro', Entrada::url_recuperar(), 'login' );
		}
		if ( ! self::excede_limite( 'recuperar', self::LIMITE_RECUPERAR ) ) {
			self::contar_limite( 'recuperar' );
			Entrada::recuperar( $login );
		}
		self::back( 'Se existir uma conta com estes dados, enviámos um email com uma ligação para definir uma nova palavra-passe. A ligação é válida durante 24 horas. Se não o receber, veja a pasta de correio não desejado.', 'info', Entrada::url_recuperar() );
	}

	/**
	 * Define a palavra-passe com a chave do email de recuperação ou do convite.
	 * Sem outra sessão aberta, a pessoa fica logo com sessão iniciada.
	 */
	private static function a_definir_password(): void {
		$chave = preg_replace( '/[^A-Za-z0-9]/', '', self::str( '_chave' ) );
		$login = self::str( 'conta' );
		$user  = Entrada::definir(
			$chave,
			$login,
			isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '', // phpcs:ignore
			isset( $_POST['password_confirmar'] ) ? (string) wp_unslash( $_POST['password_confirmar'] ) : '' // phpcs:ignore
		);
		if ( is_wp_error( $user ) ) {
			if ( 'condu_chave' === $user->get_error_code() ) {
				self::back( $user->get_error_message(), 'erro', Entrada::url_recuperar() );
			}
			self::back( $user->get_error_message(), 'erro', Entrada::url_definir( $chave, $login ), self::campo_de( $user ) );
		}
		$atual = get_current_user_id();
		if ( $atual && $atual !== (int) $user->ID ) {
			Google::marcar_password( (int) $user->ID, true );
			self::back( 'Palavra-passe definida. Para entrar com essa conta, termine primeiro a sessão atual.', 'sucesso', condu_url() );
		}
		Google::marcar_password( (int) $user->ID, true );
		Db::log( 0, 'palavra_passe_definida', 'Pela ligação enviada por email.' );
		// Com a verificação em dois passos ativa, a ligação do email não chega para entrar.
		Entrada::entrar( $user, false, condu_url(), 'Palavra-passe definida. Para entrar, escreva o código da app de autenticação.' );
		wp_set_current_user( (int) $user->ID );
		if ( self::bool( 'dois_passos' ) && Dois_Passos::pode_ativar( $user ) ) {
			Dois_Passos::iniciar( $user );
			self::back( 'Palavra-passe definida. Para ativar a verificação em dois passos, leia o código QR com a app de autenticação e escreva o código que ela mostra.', 'sucesso', Dois_Passos::url_perfil() );
		}
		self::back( 'Palavra-passe definida. Já tem sessão iniciada no CONDU.', 'sucesso', condu_url() );
	}

	/* ---------------------------------------------------------------------
	 * Entrada e registo com o Google, código de entrada por email
	 * ------------------------------------------------------------------ */

	/**
	 * Entrada com a conta Google. Nunca cria contas: sem conta com o email
	 * confirmado pelo Google, volta à entrada com a explicação. Os
	 * administradores do sítio não entram por aqui.
	 */
	private static function a_google_entrar(): void {
		if ( is_user_logged_in() ) {
			self::back( 'Já tem sessão iniciada no CONDU.', 'info', condu_url() );
		}
		$c = Google::do_pedido();
		if ( is_wp_error( $c ) ) {
			self::back( $c->get_error_message(), 'erro' );
		}
		$u = Google::utilizador( $c );
		if ( is_wp_error( $u ) ) {
			self::back( $u->get_error_message(), 'erro' );
		}
		if ( ! $u ) {
			self::back( sprintf( 'Não há nenhuma conta no CONDU com o email %s. Se é uma empresa gestora, crie a conta em «Registar empresa». Se é condómino, peça o acesso à empresa que administra o condomínio.', $c['email'] ), 'erro' );
		}
		if ( Google::excluido( $u ) ) {
			self::back( Google::MSG_ADMIN, 'aviso' );
		}
		if ( ! Google::do_condu( $u ) ) {
			self::back( 'Esta conta não tem acesso à área CONDU.', 'erro' );
		}
		$ligou = Google::ligar( (int) $u->ID, $c );
		if ( is_wp_error( $ligou ) ) {
			self::back( $ligou->get_error_message(), 'erro' );
		}
		if ( true === $ligou ) {
			Db::log( 0, 'google_ligado', 'Utilizador #' . (int) $u->ID . ' ligado à conta Google na primeira entrada.' );
		}
		$destino = Entrada::destino_seguro( isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		// Com a verificação em dois passos ativa, pede o código da app antes da sessão.
		Entrada::entrar( $u, false, $destino );
		Db::log( 0, 'google_entrar', 'Utilizador #' . (int) $u->ID . ' entrou com a conta Google.' );
		wp_safe_redirect( $destino );
		exit;
	}

	/** Página do registo de empresa, ou a área se não existir. */
	private static function url_registo(): string {
		$reg = (int) ( condu_settings()['pagina_registo'] ?? 0 );
		return $reg ? (string) get_permalink( $reg ) : condu_url();
	}

	/**
	 * Pré-registo de empresa com o Google (RN01): guarda um registo pendente
	 * com o nome, o email confirmado pelo Google e o sub, sem criar conta, e
	 * volta ao registo, que mostra o formulário dos dados da empresa.
	 */
	private static function a_google_registo(): void {
		if ( is_user_logged_in() ) {
			self::back( 'Tem sessão iniciada. Para registar outra empresa, termine primeiro a sessão.', 'aviso', self::url_registo() );
		}
		if ( self::excede_limite( 'registo', self::LIMITE_REGISTOS ) ) {
			self::back( 'Não foi possível concluir o registo neste momento. Tente de novo mais tarde.', 'erro' );
		}
		$c = Google::do_pedido();
		if ( is_wp_error( $c ) ) {
			self::back( $c->get_error_message(), 'erro' );
		}
		$token = Registos::pedir_google( $c );
		if ( is_wp_error( $token ) ) {
			self::back( $token->get_error_message(), 'erro' );
		}
		Registos::cookie_google( $token );
		wp_safe_redirect( self::url_registo() );
		exit;
	}

	/**
	 * Conclusão do registo com o Google (RN01, RN02): valida os dados da
	 * empresa, aplica os limites do registo e cria a conta, com uma palavra-passe
	 * aleatória e ligada ao Google, já com sessão iniciada. Se o email já tiver
	 * conta, mostra o mesmo ecrã do registo normal e envia o aviso de conta
	 * existente.
	 */
	private static function a_google_registo_concluir(): void {
		$volta = self::url_registo();
		if ( is_user_logged_in() ) {
			self::back( 'Tem sessão iniciada. Para registar outra empresa, termine primeiro a sessão.', 'aviso', $volta );
		}
		$p = Registos::google_do_pedido();
		if ( ! $p ) {
			Registos::cookie_google( '' );
			self::back( 'O registo com o Google expirou ou já foi concluído. Comece de novo com o botão do Google.', 'erro', $volta );
		}
		if ( ! self::registo_humano() ) {
			self::back( 'Não foi possível concluir o registo. Confirme os dados e tente de novo.', 'erro' );
		}
		if ( self::excede_limite( 'registo', self::LIMITE_REGISTOS ) ) {
			self::back( 'Não foi possível concluir o registo neste momento. Tente de novo mais tarde.', 'erro' );
		}
		if ( ! self::bool( 'termos' ) ) {
			self::back( 'Aceite os termos e a política de privacidade para continuar.', 'erro', '', 'termos' );
		}
		// O email da conta é o confirmado pelo Google, nunca o do formulário.
		$d = Empresas::validar(
			array(
				'nome'        => self::str( 'nome' ),
				'nif'         => self::str( 'nif' ),
				'email'       => (string) $p->email,
				'telefone'    => self::str( 'telefone' ),
				'responsavel' => self::str( 'responsavel' ),
				'plano'       => self::str( 'plano' ),
			)
		);
		if ( is_wp_error( $d ) ) {
			self::back( $d->get_error_message(), 'erro', '', self::campo_de( $d ) );
		}
		$contacto = self::str( 'email_contacto' );
		if ( '' !== $contacto && ( ! is_email( $contacto ) || strlen( $contacto ) > 190 ) ) {
			self::back( 'Indique um email de contacto válido.', 'erro', '', 'email_contacto' );
		}
		$d['email_contacto'] = '' !== $contacto ? sanitize_email( $contacto ) : (string) $p->email;
		$d['morada']         = mb_substr( self::str( 'morada' ), 0, 255 );
		self::contar_limite( 'registo' );
		$quem = 'registo|' . strtolower( (string) $p->email );
		if ( self::excede_limite( 'registo_email', self::LIMITE_REGISTOS_EMAIL, $quem ) ) {
			self::back( 'Não foi possível concluir o registo neste momento. Tente de novo mais tarde.', 'erro' );
		}
		self::contar_limite( 'registo_email', $quem );
		$r = Registos::concluir_google( $p, $d );
		if ( is_wp_error( $r ) ) {
			if ( 'condu_conta' === $r->get_error_code() ) {
				// O mesmo ecrã do registo normal, com o aviso enviado para o email.
				Registos::cookie_google( '' );
				if ( ! Emails::registo_conta_existente( (string) $p->email ) ) {
					Db::log( 0, 'registo_email_falhou', 'O servidor não enviou o email do registo de empresa.' );
				}
				wp_safe_redirect( Registos::url_enviado( $volta, (string) $p->email ) );
				exit;
			}
			if ( 'condu_chave' === $r->get_error_code() ) {
				Registos::cookie_google( '' );
			}
			self::back( $r->get_error_message(), 'erro', $volta );
		}
		Registos::cookie_google( '' );
		$e = Db::get( 'empresas', (int) $r );
		$u = $e ? get_userdata( (int) $e->owner_user_id ) : false;
		if ( ! $u ) {
			self::back( 'Não foi possível concluir o registo. Tente de novo daqui a pouco.', 'erro', $volta );
		}
		Entrada::iniciar_sessao( $u );
		self::depois_do_registo( sprintf( 'Conta criada com a conta Google. Tem %d dias de experiência.', (int) condu_settings()['experiencia_dias'] ) );
	}

	/**
	 * Fim do registo de empresa, já com sessão iniciada. Quem marcou a opção da
	 * verificação em dois passos segue para o perfil, com o código QR à vista.
	 */
	private static function depois_do_registo( string $msg ): void {
		$u = wp_get_current_user();
		if ( self::bool( 'dois_passos' ) && Dois_Passos::pode_ativar( $u ) ) {
			Dois_Passos::iniciar( $u );
			self::back( $msg . ' Para ativar a verificação em dois passos, leia o código QR com a app de autenticação e escreva o código que ela mostra.', 'sucesso', Dois_Passos::url_perfil() );
		}
		self::back( $msg, 'sucesso', condu_url() );
	}

	/** Desistência do registo com o Google: apaga o pendente. Não fica nenhuma conta. */
	private static function a_google_registo_cancelar(): void {
		$p = Registos::google_do_pedido();
		if ( $p ) {
			Registos::apagar_google( $p );
		}
		Registos::cookie_google( '' );
		self::back( 'Registo com o Google cancelado. Não foi criada nenhuma conta.', 'info', self::url_registo() );
	}

	/**
	 * Aceitação do convite (ou da ligação de recuperação) com o Google: só com
	 * a conta Google do mesmo email. Liga a conta, anula a ligação e inicia a
	 * sessão sem pedir palavra-passe.
	 */
	private static function a_google_convite(): void {
		$chave = (string) preg_replace( '/[^A-Za-z0-9]/', '', self::str( '_chave' ) );
		$login = self::str( 'conta' );
		$user  = Entrada::utilizador_da_chave( $chave, $login );
		if ( is_wp_error( $user ) ) {
			self::back( 'A ligação para definir a palavra-passe expirou ou já foi usada. Peça uma nova.', 'erro', Entrada::url_recuperar() );
		}
		$volta = Entrada::url_definir( $chave, $login );
		if ( Google::excluido( $user ) ) {
			self::back( Google::MSG_ADMIN, 'aviso', $volta );
		}
		$c = Google::do_pedido();
		if ( is_wp_error( $c ) ) {
			self::back( $c->get_error_message(), 'erro', $volta );
		}
		if ( strtolower( (string) $c['email'] ) !== strtolower( (string) $user->user_email ) ) {
			self::back( sprintf( 'A conta Google que escolheu (%s) não tem o email deste convite (%s). Escolha a conta Google com o email %s ou defina uma palavra-passe.', $c['email'], $user->user_email, $user->user_email ), 'erro', $volta );
		}
		$atual = get_current_user_id();
		if ( $atual && $atual !== (int) $user->ID ) {
			self::back( 'Tem sessão iniciada com outra conta. Termine a sessão e abra de novo a ligação do email.', 'aviso', $volta );
		}
		$ligou = Google::ligar( (int) $user->ID, $c );
		if ( is_wp_error( $ligou ) ) {
			self::back( $ligou->get_error_message(), 'erro', $volta );
		}
		Entrada::anular_chave( (int) $user->ID );
		Db::log( 0, 'google_ligado', 'Utilizador #' . (int) $user->ID . ' aceitou o acesso com a conta Google.' );
		Entrada::entrar( $user, false, condu_url(), 'Conta ligada ao Google. Para entrar, escreva o código da app de autenticação.' );
		self::back( 'Conta ligada ao Google. Já tem sessão iniciada no CONDU.', 'sucesso', condu_url() );
	}

	/** Liga a conta Google à conta da sessão, no perfil. */
	private static function a_google_ligar(): void {
		$u = wp_get_current_user();
		if ( Google::excluido( $u ) ) {
			self::back( Google::MSG_ADMIN, 'aviso' );
		}
		$c = Google::do_pedido();
		if ( is_wp_error( $c ) ) {
			self::back( $c->get_error_message(), 'erro' );
		}
		$r = Google::ligar( (int) $u->ID, $c );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		if ( true === $r ) {
			Db::log( 0, 'google_ligado', 'Utilizador #' . (int) $u->ID . ' ligou a conta Google no perfil.' );
		}
		self::back( 'Conta Google ligada. Pode passar a entrar com o botão do Google.' );
	}

	/**
	 * Desliga a conta Google. Recusa enquanto a pessoa não tiver escolhido uma
	 * palavra-passe, para não ficar sem forma de entrar.
	 */
	private static function a_google_desligar(): void {
		$uid = get_current_user_id();
		if ( '' === Google::sub( $uid ) ) {
			self::back( 'A conta não está ligada ao Google.', 'info' );
		}
		if ( ! Google::password_definida( $uid ) ) {
			self::back( 'Defina primeiro uma palavra-passe, no cartão Palavra-passe. Sem ela, deixava de ter forma de entrar.', 'erro' );
		}
		Google::desligar( $uid );
		Db::log( 0, 'google_desligado', 'Utilizador #' . $uid . ' desligou a conta Google no perfil.' );
		self::back( 'Conta Google desligada. Passa a entrar com o email e a palavra-passe.' );
	}

	/* ---------------------------------------------------------------------
	 * Verificação em dois passos (Wordfence), no perfil
	 * ------------------------------------------------------------------ */

	/** Conta da sessão, se puder usar a verificação em dois passos no CONDU. */
	private static function conta_dois_passos(): \WP_User {
		$u = wp_get_current_user();
		if ( ! Dois_Passos::pode_ativar( $u ) ) {
			self::back( 'A verificação em dois passos não está disponível para esta conta.', 'erro' );
		}
		return $u;
	}

	/** Mostra o código QR para ler com a app. Nada fica ativo até ao primeiro código certo. */
	private static function a_dois_passos_iniciar(): void {
		$u = self::conta_dois_passos();
		if ( Dois_Passos::ativo( $u ) ) {
			self::back( 'A verificação em dois passos já está ativa.', 'info', Dois_Passos::url_perfil() );
		}
		Dois_Passos::iniciar( $u );
		self::back( 'Leia o código QR com a app de autenticação e escreva o código que ela mostra.', 'info', Dois_Passos::url_perfil() );
	}

	private static function a_dois_passos_ativar(): void {
		$u = self::conta_dois_passos();
		$r = Dois_Passos::ativar( $u, self::str( 'codigo' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', Dois_Passos::url_perfil(), self::campo_de( $r ) );
		}
		Db::log( 0, 'dois_passos_ativado', 'Utilizador #' . (int) $u->ID . ' ativou a verificação em dois passos.' );
		self::back( 'Verificação em dois passos ativa. Guarde já os códigos de recuperação: não voltam a aparecer.', 'sucesso', Dois_Passos::url_perfil() );
	}

	private static function a_dois_passos_cancelar(): void {
		Dois_Passos::cancelar( get_current_user_id() );
		self::back( 'Ativação cancelada. A verificação em dois passos continua desligada.', 'info', Dois_Passos::url_perfil() );
	}

	private static function a_dois_passos_desativar(): void {
		$u = self::conta_dois_passos();
		$r = Dois_Passos::desativar( $u, self::str( 'codigo' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', Dois_Passos::url_perfil(), self::campo_de( $r ) );
		}
		Db::log( 0, 'dois_passos_desativado', 'Utilizador #' . (int) $u->ID . ' desativou a verificação em dois passos.' );
		self::back( 'Verificação em dois passos desativada.', 'sucesso', Dois_Passos::url_perfil() );
	}

	private static function a_dois_passos_codigos(): void {
		$u = self::conta_dois_passos();
		$r = Dois_Passos::novos_codigos( $u, self::str( 'codigo' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', Dois_Passos::url_perfil(), self::campo_de( $r ) );
		}
		Db::log( 0, 'dois_passos_codigos', 'Utilizador #' . (int) $u->ID . ' criou códigos de recuperação novos.' );
		self::back( 'Códigos de recuperação novos criados. Os anteriores deixaram de valer.', 'sucesso', Dois_Passos::url_perfil() );
	}

	/**
	 * Código de entrada enviado por email: só com o código certo a sessão fica
	 * iniciada.
	 */
	private static function a_codigo_confirmar(): void {
		$r = Entrada::confirmar_codigo( self::str( 'codigo' ) );
		if ( is_wp_error( $r ) ) {
			if ( 'condu_codigo_fim' === $r->get_error_code() ) {
				self::back( $r->get_error_message(), 'erro', condu_url() );
			}
			self::back( $r->get_error_message(), 'erro', Entrada::url_codigo(), 'codigo' );
		}
		list( $user, $lembrar, $destino ) = $r;
		// Só tem efeito com a verificação em dois passos ativa (código da app).
		if ( self::bool( 'lembrar_dispositivo' ) ) {
			Dois_Passos::lembrar( $user );
		}
		Entrada::iniciar_sessao( $user, $lembrar );
		wp_safe_redirect( $destino );
		exit;
	}

	private static function a_codigo_reenviar(): void {
		$r = Entrada::reenviar_codigo();
		if ( is_wp_error( $r ) ) {
			if ( 'condu_codigo_fim' === $r->get_error_code() ) {
				self::back( $r->get_error_message(), 'erro', condu_url() );
			}
			self::back( $r->get_error_message(), 'aviso', Entrada::url_codigo() );
		}
		self::back( 'Enviámos um código novo. O anterior deixou de valer.', 'info', Entrada::url_codigo() );
	}

	private static function a_empresa_subscrever(): void {
		$e = Access::empresa();
		if ( ! $e || ! Access::e_titular() ) {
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

	/**
	 * Exportação de todos os dados da empresa (RN02, RN04). Só o titular: leva
	 * os dados de todos os condomínios, incluindo os que o funcionário não vê.
	 */
	private static function a_exportar(): void {
		$e = Access::empresa();
		if ( ! $e || ! Access::e_titular() ) {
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
	 * Administrador da plataforma (painel da área CONDU). dispatch() já
	 * exigiu a capacidade condu_admin. Só empresas e registos de empresas:
	 * nenhuma destas ações abre condomínios nem dados de condóminos (RN23).
	 * ------------------------------------------------------------------ */

	/**
	 * Estado da conta de uma empresa (RN02, RN04), com as mesmas regras de
	 * CONDU › Empresas no wp-admin (Empresas::mudar_estado()).
	 */
	private static function a_plataforma_empresa_estado(): void {
		$id     = self::int( 'empresa' );
		$estado = sanitize_key( self::str( 'estado' ) );
		$ficha  = condu_url( array( 'vista' => 'empresa', 'e' => $id ) );
		$e      = $id ? Db::get( 'empresas', $id ) : null;
		if ( ! $e ) {
			self::back( 'Esta empresa já não existe.', 'erro', condu_url() );
		}
		if ( ! isset( Empresas::ESTADOS[ $estado ] ) ) {
			self::back( 'Escolha um estado válido.', 'erro', $ficha, 'estado' );
		}
		if ( $estado === $e->estado && 'experiencia' !== $estado ) {
			self::back( 'A empresa já estava neste estado.', 'info', $ficha );
		}
		$r = Empresas::mudar_estado( $id, $estado );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', $ficha );
		}
		$msg = sprintf( 'Estado de %s mudado para «%s».', $e->nome, Empresas::ESTADOS[ $estado ] );
		if ( 'experiencia' === $estado ) {
			$e    = Db::get( 'empresas', $id );
			$msg .= ' A experiência termina a ' . condu_date( $e ? $e->trial_ends : '' ) . '.';
		}
		self::back( $msg, 'sucesso', $ficha );
	}

	/**
	 * Registo de empresa por confirmar (RN01): reenviar o email, ativar sem
	 * email ou apagar, como em CONDU › Empresas no wp-admin (Registos::operar()).
	 */
	private static function a_plataforma_registo(): void {
		$op = sanitize_key( self::str( 'operacao' ) );
		if ( ! in_array( $op, Registos::OPERACOES, true ) ) {
			self::back( 'Operação desconhecida.', 'erro' );
		}
		$r = Registos::operar( self::int( 'registo' ), $op );
		self::back( $r[1], $r[0], condu_url( array( 'vista' => 'registos' ) ) );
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
		// Contas criadas pelo Google ou por convite aceite com o Google: a pessoa
		// nunca escolheu uma palavra-passe, por isso não há atual a confirmar.
		$definida = Google::password_definida( (int) $u->ID );
		if ( $definida && ( '' === $atual || ! wp_check_password( $atual, $u->user_pass, $u->ID ) ) ) {
			self::back( 'A palavra-passe atual não está correta.', 'erro' );
		}
		if ( mb_strlen( $nova ) < 10 ) {
			self::back( 'A nova palavra-passe tem de ter pelo menos 10 caracteres.', 'erro' );
		}
		if ( $nova !== $conf ) {
			self::back( 'A confirmação não coincide com a nova palavra-passe.', 'erro' );
		}
		if ( $definida && $nova === $atual ) {
			self::back( 'A nova palavra-passe é igual à atual.', 'aviso' );
		}
		// Mantém a opção "lembrar-me" da sessão atual, como faz o wp_update_user().
		$cookie  = wp_parse_auth_cookie( '', 'logged_in' );
		$lembrar = $cookie && ( (int) $cookie['expiration'] - time() ) > (int) apply_filters( 'auth_cookie_expiration', 2 * DAY_IN_SECONDS, $u->ID, false );

		wp_set_password( $nova, $u->ID );
		Google::marcar_password( (int) $u->ID, true );
		\WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		wp_set_current_user( $u->ID );
		wp_set_auth_cookie( $u->ID, $lembrar );
		Db::log( 0, 'perfil_password', $definida ? 'Palavra-passe alterada pelo próprio utilizador' : 'Palavra-passe definida pela primeira vez pelo próprio utilizador' );
		self::back( $definida ? 'Palavra-passe alterada. As outras sessões abertas foram terminadas.' : 'Palavra-passe definida. Pode passar a entrar também com o email e a palavra-passe.' );
	}

	/* ---------------------------------------------------------------------
	 * Condomínios e frações
	 * ------------------------------------------------------------------ */

	private static function dados_condominio(): array {
		$fcr = self::num( 'fcr_pct', false );
		if ( $fcr < 10 ) {
			self::back( 'A percentagem do fundo comum de reserva não pode ser inferior a 10 %.', 'erro', '', 'fcr_pct' );
		}
		if ( $fcr > 100 ) {
			self::back( 'A percentagem do fundo comum de reserva não pode passar de 100 %.', 'erro', '', 'fcr_pct' );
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
	 * Cria um condomínio na empresa do utilizador. Só a própria empresa, em
	 * experiência ou ativa, cria condomínios (RN02, RN04); o administrador da
	 * plataforma não gere condomínios nem escolhe a empresa (RN23).
	 */
	private static function a_condominio_criar(): void {
		$painel = condu_url();
		$e      = Access::empresa();
		if ( ! $e ) {
			self::back( 'Esta conta não está associada a nenhuma empresa gestora.', 'erro', $painel );
		}
		if ( ! in_array( $e->estado, array( 'experiencia', 'ativa' ), true ) ) {
			self::back( 'A conta da empresa está só de consulta. Subscreva um plano para criar condomínios.', 'erro', $painel );
		}
		if ( ! Access::pode_criar_condominios() ) {
			self::back( 'A sua conta não pode criar condomínios. Fale com o titular da conta da empresa.', 'erro', $painel );
		}
		$_POST['_condu_back'] = $painel; // Os erros de dados_condominio() também regressam ao painel.
		$d = self::dados_condominio();
		if ( '' === $d['nome'] ) {
			self::back( 'Indique o nome do condomínio.', 'erro', $painel, 'nome' );
		}
		if ( mb_strlen( $d['nome'] ) > 190 ) {
			self::back( 'O nome do condomínio tem no máximo 190 caracteres.', 'erro', $painel, 'nome' );
		}
		if ( '' !== $d['nif'] && 9 !== strlen( $d['nif'] ) ) {
			self::back( 'O NIF do condomínio tem 9 algarismos.', 'erro', $painel, 'nif' );
		}
		if ( strlen( $d['iban'] ) > 34 ) {
			self::back( 'O IBAN tem no máximo 34 caracteres.', 'erro', $painel, 'iban' );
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

	/**
	 * Imagem do condomínio (fotografia do prédio ou logótipo), mostrada no lugar
	 * das iniciais. Gerir a área das definições, verificado em dispatch().
	 */
	private static function a_condominio_imagem(): void {
		$c    = self::int( 'c' );
		$file = self::file( 'imagem' );
		if ( ! $file ) {
			$code = isset( $_FILES['imagem']['error'] ) ? (int) $_FILES['imagem']['error'] : UPLOAD_ERR_NO_FILE; // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::back( UPLOAD_ERR_NO_FILE === $code ? 'Escolha uma imagem para enviar.' : 'A imagem não foi recebida pelo servidor. O limite é ' . Perfil::limite_texto() . '.', 'erro' );
		}
		$r = Condominios::guardar_imagem( $c, $file );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		Db::log( $c, 'condominio_imagem', '' );
		self::back( 'Imagem do condomínio atualizada.' );
	}

	private static function a_condominio_imagem_remover(): void {
		$c = self::int( 'c' );
		if ( ! Condominios::remover_imagem( $c ) ) {
			self::back( 'O condomínio não tem imagem para remover.', 'info' );
		}
		Db::log( $c, 'condominio_imagem_remover', '' );
		self::back( 'Imagem do condomínio removida. Passam a aparecer as iniciais do nome.' );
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
	 * Conta ligada de teste, só em modo de teste (RN12, RN13). Fica verificada
	 * logo, ou segue para a ativação no Stripe quando a plataforma tem o risco
	 * gerido pelo Stripe (ver Stripe::criar_conta_teste()).
	 */
	private static function a_stripe_conta_teste(): void {
		$c = self::int( 'c' );
		$r = Stripe::criar_conta_teste( $c );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'condu_stripe_parcial' === $r->get_error_code() ? 'aviso' : 'erro', self::url_pagamentos( $c ) );
		}
		if ( '' !== $r['ativacao'] ) {
			wp_redirect( $r['ativacao'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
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
		if ( ! Access::e_dono_fracao( (int) $q->fracao_id ) && ! Access::pode_area( 'quotas', (int) $q->condominio_id ) ) {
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
			'permilagem' => max( 0, self::num( 'permilagem', false ) ),
		);
		if ( '' === $data['designacao'] ) {
			self::back( 'Indique a designação da fração.', 'erro', '', 'designacao' );
		}
		$atual = $id ? Db::get( 'fracoes', $id ) : null;
		if ( $id && ( ! $atual || ! (int) $atual->ativa ) ) {
			self::back( 'Esta fração está desativada. Reative-a antes de a editar.', 'erro' );
		}
		$c = $atual ? (int) $atual->condominio_id : $c;
		if ( Condominios::fracao_por_designacao( $c, $data['designacao'], $id ) ) {
			self::back( sprintf( 'Já existe uma fração com a designação %s neste condomínio.', $data['designacao'] ), 'erro', '', 'designacao' );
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
	 *
	 * Procura cada fração pela designação entre as frações ativas do condomínio:
	 * se existir, atualiza a permilagem (quando a linha a traz) e associa o
	 * condómino se a fração ainda não tiver nenhum; se não existir, cria-a. Assim,
	 * importar o mesmo ficheiro duas vezes não duplica frações. Os condóminos já
	 * associados nunca são alterados por aqui: a venda e as correções têm
	 * formulário próprio (RN08).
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
		$fh = fopen( $file['tmp_name'], 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			self::back( 'Não foi possível ler o ficheiro CSV.', 'erro' );
		}
		$sep   = ';';
		$first = fgets( $fh );
		if ( $first && substr_count( $first, ',' ) > substr_count( $first, ';' ) ) {
			$sep = ',';
		}
		rewind( $fh );

		// Frações ativas e respetivos condóminos, carregados uma só vez.
		$chave      = static fn( string $d ): string => strtolower( remove_accents( trim( $d ) ) );
		$existentes = array();
		foreach ( Condominios::fracoes( $c ) as $f ) {
			$existentes[ $chave( (string) $f->designacao ) ] ??= $f;
		}
		$ocupadas = Condominios::condominos_atuais( array_map( static fn( $f ) => (int) $f->id, $existentes ) );

		$criadas   = 0;
		$alteradas = 0;
		$iguais    = 0;
		$ignoradas = array();
		$mantidos  = 0;
		$gestao    = 0;
		$linha     = 0;
		while ( ( $row = fgetcsv( $fh, 0, $sep, '"', '' ) ) !== false ) {
			++$linha;
			$row = array_map( static fn( $v ) => trim( (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $v ) ), (array) $row );
			if ( '' === implode( '', $row ) || 0 === stripos( $row[0], 'design' ) ) {
				continue; // Linha vazia ou de títulos.
			}
			$designacao = sanitize_text_field( $row[0] );
			$perm_txt   = $row[1] ?? '';
			$permilagem = '' === $perm_txt ? null : self::numero( $perm_txt, false );
			if ( '' === $designacao || mb_strlen( $designacao ) > 40 || ( '' !== $perm_txt && ( null === $permilagem || $permilagem < 0 || $permilagem >= 100000 ) ) ) {
				$ignoradas[] = $linha;
				continue;
			}
			$k     = $chave( $designacao );
			$f     = $existentes[ $k ] ?? null;
			$nova  = false;
			$mudou = false;
			if ( $f ) {
				if ( null !== $permilagem && abs( (float) $f->permilagem - $permilagem ) > 0.0005 ) {
					Db::update( 'fracoes', (int) $f->id, array( 'permilagem' => $permilagem ) );
					$f->permilagem = $permilagem;
					$mudou         = true;
				}
			} else {
				$fid = Db::insert(
					'fracoes',
					array(
						'condominio_id' => $c,
						'designacao'    => $designacao,
						'permilagem'    => (float) $permilagem,
						'canal'         => 'presencial',
					)
				);
				$f = $fid ? Db::get( 'fracoes', $fid ) : null;
				if ( ! $f ) {
					$ignoradas[] = $linha;
					continue;
				}
				$existentes[ $k ] = $f;
				$nova             = true;
			}
			$nome = sanitize_text_field( $row[2] ?? '' );
			if ( '' !== $nome ) {
				$atual = $ocupadas[ (int) $f->id ] ?? null;
				if ( $atual ) {
					if ( 0 !== strcasecmp( remove_accents( $nome ), remove_accents( (string) $atual->nome ) ) ) {
						++$mantidos;
					}
				} else {
					$email = $row[3] ?? '';
					$novo  = Condominios::criar_condomino(
						(int) $f->id,
						array(
							'nome'     => $nome,
							'email'    => $email,
							'telefone' => $row[4] ?? '',
							'nif'      => $row[5] ?? '',
						)
					);
					if ( $novo ) {
						$ocupadas[ (int) $f->id ] = (object) array( 'nome' => $nome );
						$mudou                    = true;
						if ( Condominios::email_de_gestao( $email ) ) {
							++$gestao;
						}
					}
				}
			}
			if ( $nova ) {
				++$criadas;
			} elseif ( $mudou ) {
				++$alteradas;
			} else {
				++$iguais;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ! $criadas && ! $alteradas && ! $iguais && ! $ignoradas ) {
			self::back( 'O ficheiro não tem linhas de frações. Use uma linha por fração: designação;permilagem;nome;email;telefone;NIF.', 'erro' );
		}
		if ( $criadas || $alteradas ) {
			Db::log( $c, 'fracoes_importadas', sprintf( '%d criadas, %d atualizadas, %d ignoradas.', $criadas, $alteradas, count( $ignoradas ) ) );
		}
		$partes = array(
			sprintf( '%d %s', $criadas, 1 === $criadas ? 'criada' : 'criadas' ),
			sprintf( '%d %s', $alteradas, 1 === $alteradas ? 'atualizada' : 'atualizadas' ),
		);
		if ( $iguais ) {
			$partes[] = sprintf( '%d sem alterações', $iguais );
		}
		$n_ign = count( $ignoradas );
		$ign   = sprintf( '%d %s', $n_ign, 1 === $n_ign ? 'ignorada' : 'ignoradas' );
		if ( $n_ign ) {
			$limite = 10; // Mensagem curta: as primeiras linhas chegam para encontrar o problema.
			$lista  = implode( ', ', array_slice( $ignoradas, 0, $limite ) );
			if ( $n_ign > $limite ) {
				$lista .= sprintf( ' e mais %d', $n_ign - $limite );
			}
			$ign .= sprintf( ' (%s %s)', 1 === $n_ign ? 'linha' : 'linhas', $lista );
		}
		$partes[] = $ign;
		$msg      = 'Frações: ' . implode( ', ', $partes ) . '.';
		if ( $n_ign ) {
			$msg .= ' Nessas linhas, confirme a designação (até 40 caracteres) e a permilagem.';
		}
		if ( $mantidos ) {
			$msg .= sprintf( ' %s já %s condómino e %s; para o mudar, edite a fração ou registe a venda.', 1 === $mantidos ? '1 fração' : $mantidos . ' frações', 1 === $mantidos ? 'tinha' : 'tinham', 1 === $mantidos ? 'manteve-o' : 'mantiveram-no' );
		}
		if ( $gestao ) {
			$msg .= sprintf( ' %d %s a contas de gestão da plataforma e não %s ligados às frações.', $gestao, 1 === $gestao ? 'email pertence' : 'emails pertencem', 1 === $gestao ? 'ficou' : 'ficaram' );
		}
		self::back( $msg, ( $n_ign || $mantidos || $gestao ) ? 'aviso' : 'sucesso' );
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
			self::back( 'O consentimento para convocatórias por correio eletrónico tem de ficar registado em ata.', 'erro', '', 'consent_email_ata' );
		}
		$email = sanitize_email( self::str( 'email' ) );
		if ( '' !== self::str( 'email' ) && '' === $email ) {
			self::back( 'Indique um endereço de correio eletrónico válido.', 'erro', '', 'email' );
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
		$fr = Db::get( 'fracoes', self::int( 'fracao' ) );
		if ( ! $fr || ! (int) $fr->ativa ) {
			self::back( 'Esta fração não existe ou está desativada.', 'erro' );
		}
		$cnd = Db::get( 'condominios', (int) $fr->condominio_id );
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

	/**
	 * Associa um condómino a uma fração que não tem nenhum (por exemplo, criada
	 * sem nome ou importada sem a coluna do condómino). Não é uma venda: para
	 * substituir um condómino existe a transmissão (RN08).
	 */
	private static function a_condomino_adicionar(): void {
		$f = Db::get( 'fracoes', self::int( 'fracao' ) );
		if ( ! $f || ! (int) $f->ativa ) {
			self::back( 'Esta fração não existe ou está desativada.', 'erro' );
		}
		if ( Condominios::condomino_atual( (int) $f->id ) ) {
			self::back( 'Esta fração já tem condómino. Para o substituir, registe a venda da fração.', 'erro' );
		}
		$nome = self::str( 'nome' );
		if ( '' === $nome ) {
			self::back( 'Indique o nome do condómino.', 'erro', '', 'nome' );
		}
		// O consentimento para convocatórias por correio eletrónico só vale registado em ata (RN06).
		$consent = self::bool( 'consent_email' );
		$ata     = self::str( 'consent_email_ata' );
		if ( $consent && '' === $ata ) {
			self::back( 'O consentimento para convocatórias por correio eletrónico tem de ficar registado em ata.', 'erro', '', 'consent_email_ata' );
		}
		$email = sanitize_email( self::str( 'email' ) );
		if ( '' !== self::str( 'email' ) && '' === $email ) {
			self::back( 'Indique um endereço de correio eletrónico válido.', 'erro', '', 'email' );
		}
		$id = Condominios::criar_condomino(
			(int) $f->id,
			array(
				'nome'              => $nome,
				'email'             => $email,
				'telefone'          => self::str( 'telefone' ),
				'nif'               => self::str( 'nif' ),
				'consent_email'     => $consent,
				'consent_email_ata' => $consent ? $ata : '',
				'sem_meios'         => self::bool( 'sem_meios' ),
				'convidar'          => false, // O convite segue abaixo, também para contas que já existiam.
			)
		);
		if ( ! $id ) {
			$erro = Db::last_error();
			self::back( 'Não foi possível associar o condómino.' . ( Access::is_admin() && $erro ? ' Erro da base de dados: ' . $erro : '' ), 'erro' );
		}
		if ( ! $consent && 'digital' === $f->canal ) {
			Db::update( 'fracoes', (int) $f->id, array( 'canal' => 'presencial', 'canal_pendente' => '' ) );
		}
		Db::log( (int) $f->condominio_id, 'condomino_associado', sprintf( 'Fração %s: condómino #%d.', $f->designacao, $id ) );
		$cd      = Db::get( 'condominos', $id );
		$user_id = $cd ? (int) $cd->user_id : 0;
		$avisos  = array();
		if ( Condominios::email_de_gestao( $email ) ) {
			$avisos[] = 'O email indicado pertence a uma conta de gestão da plataforma e não ficou ligado à fração. Use o email pessoal do condómino.';
		} elseif ( self::bool( 'convidar' ) ) {
			if ( $user_id ) {
				Emails::convite( $user_id );
			} else {
				$avisos[] = 'O convite de acesso não foi enviado porque falta um email válido.';
			}
		}
		$msg = sprintf( 'Condómino associado à fração %s.', $f->designacao );
		self::back( $avisos ? $msg . ' ' . implode( ' ', $avisos ) : $msg, $avisos ? 'aviso' : 'sucesso' );
	}

	/**
	 * Desativa uma fração criada por engano ou que deixou de existir. Só sem
	 * quotas por pagar, para não se perder dívida. A fração deixa de contar para
	 * as quotas, a permilagem e a subscrição (RN03), e deixa de dar acesso ao
	 * condomínio (RN23). O histórico fica guardado e a fração pode ser reativada.
	 */
	private static function a_fracao_desativar(): void {
		$f = Db::get( 'fracoes', self::int( 'fracao' ) );
		if ( ! $f ) {
			self::back( 'Esta fração não existe.', 'erro' );
		}
		if ( ! (int) $f->ativa ) {
			self::back( sprintf( 'A fração %s já está desativada.', $f->designacao ), 'info' );
		}
		$divida = Quotas::por_pagar_por_fracao( array( (int) $f->id ) )[ (int) $f->id ] ?? 0;
		if ( $divida > 0 ) {
			self::back( sprintf( 'A fração %s tem %s em quotas por pagar. Registe o pagamento ou anule essas quotas antes de a desativar.', $f->designacao, condu_money( $divida ) ), 'erro' );
		}
		$cid = (int) $f->condominio_id;
		Db::update( 'fracoes', (int) $f->id, array( 'ativa' => 0, 'canal_pendente' => '' ) );
		Db::log( $cid, 'fracao_desativada', $f->designacao );
		$msg = sprintf( 'Fração %s desativada. Deixa de contar para as quotas, a permilagem e a subscrição, e o condómino deixa de ter acesso por esta fração. O histórico fica guardado.', $f->designacao );
		$cd  = Condominios::condomino_atual( (int) $f->id );
		if ( $cd && (int) $cd->user_id && Condominios::desligar_conta( (int) $cd->user_id, $cid ) ) {
			$msg .= ' O condómino era o responsável de prédio. Designe um novo responsável em Definições.';
		}
		self::back( $msg );
	}

	/**
	 * Volta a ativar uma fração desativada, desde que não exista outra fração
	 * ativa com a mesma designação.
	 */
	private static function a_fracao_reativar(): void {
		$f = Db::get( 'fracoes', self::int( 'fracao' ) );
		if ( ! $f ) {
			self::back( 'Esta fração não existe.', 'erro' );
		}
		if ( (int) $f->ativa ) {
			self::back( sprintf( 'A fração %s já está ativa.', $f->designacao ), 'info' );
		}
		if ( Condominios::fracao_por_designacao( (int) $f->condominio_id, (string) $f->designacao, (int) $f->id ) ) {
			self::back( sprintf( 'Já existe uma fração ativa com a designação %s. Mude a designação dessa fração antes de reativar esta.', $f->designacao ), 'erro' );
		}
		Db::update( 'fracoes', (int) $f->id, array( 'ativa' => 1 ) );
		Db::log( (int) $f->condominio_id, 'fracao_reativada', $f->designacao );
		self::back( sprintf( 'Fração %s reativada. Volta a contar para as quotas, a permilagem e a subscrição.', $f->designacao ) );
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

	/**
	 * Pagamento registado pela empresa. O valor não pode passar da dívida da
	 * quota, salvo quando se marca que é um pagamento adiantado.
	 */
	private static function a_pagamento_manual(): void {
		$q = Db::get( 'quotas', self::int( 'quota' ) );
		if ( ! $q || in_array( $q->estado, array( 'paga', 'anulada' ), true ) ) {
			self::back( 'Esta quota já não aceita pagamentos.', 'erro' );
		}
		$valor = round( self::num( 'valor' ), 2 );
		if ( $valor <= 0 ) {
			self::back( 'Indique um valor válido.', 'erro' );
		}
		$divida = Quotas::em_divida( $q );
		if ( $valor - $divida > 0.004 && ! self::bool( 'adiantado' ) ) {
			self::back( sprintf( 'O valor indicado (%s) é superior à dívida da quota (%s). Corrija o valor ou marque «Pagamento adiantado» se o condómino pagou a mais.', condu_money( $valor ), condu_money( $divida ) ), 'erro' );
		}
		$id = Quotas::registar_manual( (int) $q->id, $valor, self::str( 'meio' ) );
		if ( ! $id ) {
			self::back( 'Não foi possível registar o pagamento.', 'erro' );
		}
		$q = Db::get( 'quotas', (int) $q->id );
		self::back( $q && 'paga' === $q->estado ? ( Quotas::recibos( array( (int) $q->id ) ) ? 'Pagamento registado. A quota ficou paga e o recibo foi arquivado nos documentos da fração.' : 'Pagamento registado. A quota ficou paga.' ) : 'Pagamento registado.' );
	}

	/**
	 * Anula um pagamento registado à mão por engano (o condomínio é validado em
	 * dispatch() a partir do pagamento).
	 */
	private static function a_pagamento_anular(): void {
		$r = Quotas::anular_pagamento( self::int( 'pagamento' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro' );
		}
		self::back( $r );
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
		self::exigir_participacao( $c, 'ocorrencias' );
		if ( '' === self::str( 'titulo' ) ) {
			self::back( 'Dê um título à ocorrência.', 'erro' );
		}
		$fracao = self::int( 'fracao_id' );
		if ( $fracao ) {
			// A fração tem de ser deste condomínio e estar ativa; o condómino só
			// indica as suas (RN23).
			$fr = Db::get( 'fracoes', $fracao );
			if ( ! $fr || (int) $fr->condominio_id !== $c || ! $fr->ativa || ( ! Access::pode_gerir( $c ) && ! Access::e_dono_fracao( $fracao ) ) ) {
				$fracao = 0;
			}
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
			// Com fração, o anexo fica no arquivo dessa fração, ligado ao registo de
			// condómino de quem reporta (RN08, RN23); sem fração, só se abre pela
			// ficha da ocorrência, e não no arquivo de todo o prédio.
			$cdm = $fracao ? Documentos::condomino_para( $fracao, array( get_current_user_id() ) ) : 0;
			$doc = Documentos::upload( $file, $c, 'ocorrencia', 'Ocorrência #' . $id . ' · anexo', $fracao, $fracao > 0, $id, $cdm );
			if ( is_wp_error( $doc ) ) {
				self::back( 'Ocorrência registada, mas o anexo não foi aceite: ' . $doc->get_error_message(), 'aviso', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
			}
			Ocorrencias::nota( $id, 'Anexo: documento #' . $doc );
		}
		self::back( 'Ocorrência registada.', 'sucesso', condu_url( array( 'vista' => 'ocorrencia', 'id' => $id ) ) );
	}

	private static function ocorrencia_acessivel(): object {
		$o = Db::get( 'ocorrencias', self::int( 'ocorrencia' ) );
		if ( ! $o || ! Ocorrencias::pode_ver( $o ) ) {
			Access::deny();
		}
		return $o;
	}

	/**
	 * Notas e anexos: só a empresa com escrita, quem reportou, os condóminos da
	 * fração da ocorrência e o responsável de prédio (RN09, RN23). A empresa pode
	 * marcar a nota como interna: não aparece aos condóminos nem segue por email.
	 */
	private static function a_ocorrencia_nota(): void {
		$o    = self::ocorrencia_acessivel();
		$c    = (int) $o->condominio_id;
		$area = Ocorrencias::area( $o );
		self::exigir_participacao( $c, $area );
		if ( ! Ocorrencias::pode_comentar( $o ) ) {
			self::back( 'Só quem reportou a ocorrência, os condóminos da fração, o responsável de prédio e a empresa podem acrescentar notas.', 'erro' );
		}
		// Resposta a uma nota: valida-se antes de guardar o anexo, para não ficar
		// um documento sem nota.
		$resposta_a = self::int( 'resposta_a' );
		$orig       = $resposta_a ? Ocorrencias::nota_para_resposta( $o, $resposta_a ) : null;
		if ( $resposta_a && ! $orig ) {
			self::back( 'Não é possível responder a essa nota. Pode ter sido apagada.', 'erro', self::url_regresso( '#resposta', Emails::url_ocorrencia( $o ) ) );
		}
		// As linhas de anexo só as junta o servidor.
		$texto = Ocorrencias::sem_anexos( self::text( 'texto' ) );
		$file  = self::file( 'anexo' );
		if ( '' === $texto && ! $file ) {
			self::back( 'Escreva a nota ou junte um ficheiro.', 'erro', '', 'texto' );
		}
		if ( mb_strlen( $texto ) > Comunicacao::TEXTO_MAX ) {
			self::back( 'A nota é demasiado longa. O máximo é de ' . Comunicacao::TEXTO_MAX . ' caracteres.', 'erro', '', 'texto' );
		}
		// A resposta a uma nota interna é sempre interna: uma resposta pública
		// mostraria aos condóminos a citação da nota interna.
		$interna = ( self::bool( 'interna' ) && Access::pode_escrever( $c, $area ) ) || ( $orig && (int) $orig->interna );
		if ( $file ) {
			$fracao = (int) $o->fracao_id;
			if ( $interna ) {
				// Sem fração nem ocorrência associadas e invisível: só a empresa o abre.
				$doc = Documentos::upload( $file, $c, 'ocorrencia', 'Ocorrência #' . $o->id . ' · anexo interno', 0, false );
			} else {
				// Ligado ao registo de condómino de quem envia, se for da fração; senão
				// ao de quem reportou ou ao condómino atual (RN08, RN23).
				$cdm = $fracao ? Documentos::condomino_para( $fracao, array( get_current_user_id(), (int) $o->autor_user_id ) ) : 0;
				$doc = Documentos::upload( $file, $c, 'ocorrencia', 'Ocorrência #' . $o->id . ' · anexo', $fracao, $fracao > 0, (int) $o->id, $cdm );
			}
			if ( is_wp_error( $doc ) ) {
				self::back( $doc->get_error_message(), 'erro' );
			}
			$texto .= ( $texto ? "\n" : '' ) . 'Anexo: documento #' . $doc;
		}
		// comentar() grava e envia os avisos; nota() fica só para gravar.
		$nid = Ocorrencias::comentar( (int) $o->id, $texto, $interna, $orig ? (int) $orig->id : 0 );
		if ( is_wp_error( $nid ) ) {
			self::back( $nid->get_error_message(), 'erro', '', self::campo_de( $nid ) );
		}
		if ( $interna ) {
			$msg = $orig ? 'Resposta interna guardada. Só a empresa a vê.' : 'Nota interna guardada. Só a empresa a vê.';
		} else {
			$msg = $orig ? 'Resposta acrescentada.' : 'Nota acrescentada.';
		}
		self::back( $msg, 'sucesso', self::url_regresso( '#n-' . (int) $nid, Emails::url_ocorrencia( $o ) ) );
	}

	/**
	 * Nota de ocorrência do utilizador da sessão, numa ocorrência que ainda vê
	 * e onde ainda pode escrever (Equipa::AREAS: a área da ocorrência). A
	 * ocorrência deduz-se da nota, nunca do formulário. As notas de mudança de
	 * estado não se alteram. O prazo verifica-se na gravação.
	 *
	 * @return object[] array( nota, ocorrência ).
	 */
	private static function nota_propria(): array {
		$n = Db::get( 'ocorrencia_notas', self::int( 'nota_id' ) );
		$o = $n ? Db::get( 'ocorrencias', (int) $n->ocorrencia_id ) : null;
		if ( ! $n || ! $o || ! Ocorrencias::pode_ver( $o ) ) {
			Access::deny();
		}
		$c = (int) $o->condominio_id;
		// As notas internas só as vê quem gere o condomínio.
		if ( (int) $n->interna && ! Access::pode_gerir( $c ) ) {
			Access::deny();
		}
		self::exigir_participacao( $c, Ocorrencias::area( $o ) );
		if ( ! Ocorrencias::pode_comentar( $o ) || (int) $n->user_id !== get_current_user_id() ) {
			Access::deny();
		}
		$url = self::url_regresso( '#n-' . (int) $n->id, Emails::url_ocorrencia( $o ) );
		if ( '' !== (string) $n->estado_novo ) {
			self::back( 'As notas de mudança de estado não se alteram.', 'erro', $url );
		}
		return array( $n, $o );
	}

	private static function a_ocorrencia_nota_editar(): void {
		list( $n, $o ) = self::nota_propria();
		$ok = Ocorrencias::editar_nota( (int) $n->id, self::text( 'texto' ) );
		if ( is_wp_error( $ok ) ) {
			// Os erros de texto voltam ao formulário de edição; o fim do prazo volta à nota.
			$campo = self::campo_de( $ok );
			self::back( $ok->get_error_message(), 'erro', $campo ? '' : self::url_regresso( '#n-' . (int) $n->id, Emails::url_ocorrencia( $o ) ), $campo );
		}
		self::back( 'Nota alterada.', 'sucesso', self::url_regresso( '#n-' . (int) $n->id, Emails::url_ocorrencia( $o ) ) );
	}

	private static function a_ocorrencia_nota_apagar(): void {
		list( $n, $o ) = self::nota_propria();
		$url           = self::url_regresso( '#n-' . (int) $n->id, Emails::url_ocorrencia( $o ) );
		if ( ! Ocorrencias::apagar_nota( (int) $n->id ) ) {
			self::back( 'O prazo de 5 minutos para alterar terminou.', 'erro', $url );
		}
		self::back( 'Nota apagada.', 'sucesso', $url );
	}

	/**
	 * Regresso à página de onde veio o formulário, sem a resposta em curso
	 * (parâmetro responder) e com uma âncora (por exemplo #n-12). Sem página de
	 * origem, usa $omissao.
	 */
	private static function url_regresso( string $ancora = '', string $omissao = '' ): string {
		$base = isset( $_POST['_condu_back'] ) ? esc_url_raw( wp_unslash( $_POST['_condu_back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$base = $base ? $base : ( $omissao ? $omissao : condu_url() );
		$base = (string) preg_replace( '/#.*$/', '', $base );
		return remove_query_arg( array( 'responder', 'editar' ), $base ) . $ancora;
	}

	/**
	 * A empresa muda qualquer estado permitido; o responsável de prédio só confirma
	 * no local que o trabalho foi feito (RN09).
	 */
	private static function a_ocorrencia_estado(): void {
		$o    = self::ocorrencia_acessivel();
		$novo = self::str( 'estado' );
		$c    = (int) $o->condominio_id;
		if ( ! Access::pode_escrever( $c, 'ocorrencias' ) ) {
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
		$o = self::ocorrencia_acessivel();
		// Valida antes de gravar o ficheiro, para não deixar documentos soltos no arquivo.
		if ( '' === self::str( 'fornecedor' ) ) {
			self::back( 'Indique o fornecedor.', 'erro', '', 'fornecedor' );
		}
		if ( self::num( 'valor' ) <= 0 ) {
			self::back( 'Indique o valor do orçamento.', 'erro', '', 'valor' );
		}
		$doc  = 0;
		$file = self::file( 'documento' );
		if ( $file ) {
			$doc = Documentos::upload( $file, (int) $o->condominio_id, 'orcamento', 'Orçamento · ' . self::str( 'fornecedor' ) );
			if ( is_wp_error( $doc ) ) {
				self::back( $doc->get_error_message(), 'erro', '', 'documento' );
			}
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
			// Pelo caminho normal: nota no histórico, registo e aviso a quem
			// acompanha (em_analise passa sempre a orcamentos, RN19).
			Ocorrencias::mudar_estado( (int) $o->id, 'orcamentos' );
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
				'tipo'               => self::str( 'tipo' ),
				'data'               => self::str( 'data' ),
				'local'              => self::str( 'local' ),
				'modalidade'         => self::str( 'modalidade' ),
				'meios_assegurados'  => self::bool( 'meios_assegurados' ),
				'link_reuniao'       => self::str( 'link_reuniao' ),
				'ordem_trabalhos'    => self::text( 'ordem_trabalhos' ),
				'antecedencia_curta' => self::bool( 'antecedencia_curta' ),
			)
		);
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', '', self::campo_de( $r ) );
		}
		self::back( 'Assembleia agendada. Envie as convocatórias quando estiver pronto.' );
	}

	private static function a_assembleia_convocar(): void {
		$r = Assembleias::convocar( self::int( 'assembleia' ) );
		if ( ! array_filter( $r ) ) {
			self::back( 'Não há convocatórias em falta: as de correio eletrónico já seguiram e as restantes estão na lista para imprimir.', 'info' );
		}
		$msg   = sprintf( 'Convocatórias enviadas por correio eletrónico: %d. Em papel, para imprimir e enviar por carta registada: %d.', $r['email'], $r['papel'] );
		$tipo  = 'sucesso';
		$extra = array();
		if ( $r['passaram_papel'] ) {
			$extra[] = sprintf( 'Passaram a papel depois de duas falhas de envio: %d.', $r['passaram_papel'] );
		}
		if ( $r['falhadas'] ) {
			$extra[] = sprintf( 'Falhou o envio por correio eletrónico: %d. Carregue de novo em «Enviar convocatórias em falta» para tentar outra vez; à segunda falha passam a papel.', $r['falhadas'] );
			$tipo    = 'aviso';
		}
		if ( $r['por_enviar'] ) {
			$extra[] = sprintf( 'Por enviar, para não exceder o tempo do pedido: %d. Carregue de novo em «Enviar convocatórias em falta».', $r['por_enviar'] );
			$tipo    = 'aviso';
		}
		// A antecedência mínima conta a partir do envio, não da criação da assembleia.
		$a  = Db::get( 'assembleias', self::int( 'assembleia' ) );
		$ts = $a ? strtotime( (string) $a->data ) : 0;
		if ( $ts && $ts - strtotime( condu_now() ) < Assembleias::ANTECEDENCIA_DIAS * DAY_IN_SECONDS ) {
			$extra[] = sprintf( 'Atenção: faltam menos de %d dias para a assembleia, a antecedência mínima exigida pelo Código Civil (art. 1432.º).', Assembleias::ANTECEDENCIA_DIAS );
			$tipo    = 'aviso';
		}
		self::back( trim( $msg . ' ' . implode( ' ', $extra ) ), $tipo );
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

	/**
	 * Documento arquivado pela empresa. Com fração, fica ligado ao condómino atual
	 * dela e só ele o vê; depois de uma venda, o comprador não o vê (RN08, RN20).
	 */
	private static function a_documento_enviar(): void {
		$c      = self::int( 'c' );
		$fracao = self::int( 'fracao_id' );
		if ( $fracao ) {
			// A fração tem de ser deste condomínio e estar ativa (RN23).
			$fr = Db::get( 'fracoes', $fracao );
			if ( ! $fr || (int) $fr->condominio_id !== $c || ! (int) $fr->ativa ) {
				self::back( 'Esta fração não existe ou está desativada.', 'erro', '', 'fracao_id' );
			}
		}
		$file = self::file( 'ficheiro' );
		$r    = Documentos::upload( $file ?: array(), $c, self::str( 'categoria' ), self::str( 'titulo' ), $fracao, ! self::bool( 'interno' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', '', 'ficheiro' );
		}
		if ( $fracao ) {
			Documentos::avisar_documento_fracao( (int) $r );
		}
		if ( $fracao && ! Condominios::condomino_atual( $fracao ) ) {
			self::back( 'Documento arquivado. A fração não tem condómino registado, por isso só a empresa o vê.', 'aviso' );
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
		if ( ! $fr || ( ! Access::e_dono_fracao( $f ) && ! Access::pode_escrever( (int) $fr->condominio_id, 'fracoes' ) ) ) {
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
		self::exigir_participacao( $c, 'comunicacao' );
		// A conversa aberta (com) ou, nos formulários antigos, o destinatário (para).
		$para = self::int( 'com' ) ?: self::int( 'para' );
		$id   = Comunicacao::enviar( $c, $para, self::text( 'texto' ), self::int( 'resposta_a' ) );
		if ( is_wp_error( $id ) ) {
			self::back( $id->get_error_message(), 'erro', '', self::campo_de( $id ) );
		}
		self::back( 'Mensagem enviada.', 'sucesso', self::url_conversa( $c, $para ) . '#m-' . (int) $id );
	}

	/**
	 * Mensagem do utilizador da sessão, de um condomínio que ainda vê e onde
	 * ainda pode escrever (Equipa::AREAS: comunicacao). O prazo verifica-se na
	 * gravação.
	 */
	private static function mensagem_propria(): object {
		$m = Db::get( 'mensagens', self::int( 'mensagem' ) );
		$c = $m ? (int) $m->condominio_id : 0;
		if ( ! $m || ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		self::exigir_participacao( $c, 'comunicacao' );
		if ( (int) $m->de_user_id !== get_current_user_id() ) {
			Access::deny();
		}
		return $m;
	}

	private static function a_mensagem_editar(): void {
		$m     = self::mensagem_propria();
		$texto = trim( self::text( 'texto' ) );
		if ( '' === $texto ) {
			self::back( 'Escreva a mensagem.', 'erro', '', 'texto' );
		}
		if ( mb_strlen( $texto ) > Comunicacao::TEXTO_MAX ) {
			self::back( 'A mensagem é demasiado longa. O máximo é de ' . Comunicacao::TEXTO_MAX . ' caracteres.', 'erro', '', 'texto' );
		}
		$url = self::url_conversa( (int) $m->condominio_id, (int) $m->para_user_id ) . '#m-' . (int) $m->id;
		if ( ! Comunicacao::editar_mensagem( (int) $m->id, $texto ) ) {
			self::back( 'O prazo de 5 minutos para alterar terminou.', 'erro', $url );
		}
		self::back( 'Mensagem alterada.', 'sucesso', $url );
	}

	private static function a_mensagem_apagar(): void {
		$m   = self::mensagem_propria();
		$url = self::url_conversa( (int) $m->condominio_id, (int) $m->para_user_id ) . '#m-' . (int) $m->id;
		if ( ! Comunicacao::apagar_mensagem( (int) $m->id ) ) {
			self::back( 'O prazo de 5 minutos para alterar terminou.', 'erro', $url );
		}
		self::back( 'Mensagem apagada.', 'sucesso', $url );
	}

	/**
	 * Regresso à conversa com $com: a página de onde veio o formulário, sem a
	 * resposta em curso nem a paginação, com o condomínio e a conversa.
	 */
	private static function url_conversa( int $c, int $com ): string {
		$base = isset( $_POST['_condu_back'] ) ? esc_url_raw( wp_unslash( $_POST['_condu_back'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$base = $base ? preg_replace( '/#.*$/', '', $base ) : condu_url( array( 'vista' => 'mensagens' ) );
		return add_query_arg(
			array(
				'c'   => $c,
				'com' => $com,
			),
			remove_query_arg( array( 'responder', 'antes', 'editar' ), $base )
		);
	}

	private static function a_mural_publicar(): void {
		$c = self::int( 'c' );
		if ( ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		self::exigir_participacao( $c, 'comunicacao' );
		if ( '' === self::str( 'titulo' ) ) {
			self::back( 'Dê um título à publicação.', 'erro' );
		}
		$oficial = Access::pode_escrever( $c, 'comunicacao' ) && self::bool( 'oficial' );
		Comunicacao::publicar( $c, self::str( 'titulo' ), self::text( 'texto' ), $oficial );
		self::back( 'Publicado no mural.' );
	}

	/**
	 * Remove uma publicação do mural (exclusão lógica, com registo): o autor
	 * remove a sua; a empresa com escrita remove qualquer uma. Uma empresa só de
	 * consulta não remove, nem as suas (RN02, RN04).
	 */
	private static function a_mural_apagar(): void {
		$p = Db::get( 'mural', self::int( 'publicacao' ) );
		if ( ! $p || ! Access::pode_ver( (int) $p->condominio_id ) ) {
			Access::deny();
		}
		if ( $p->removido ) {
			self::back( 'Esta publicação já tinha sido removida.', 'info' );
		}
		self::exigir_participacao( (int) $p->condominio_id, 'comunicacao' );
		if ( ! Comunicacao::pode_remover( $p ) ) {
			self::back( 'Só o autor ou a empresa podem remover esta publicação.', 'erro' );
		}
		Comunicacao::remover( (int) $p->id );
		// Volta ao mural, e não à publicação aberta, que deixou de existir.
		self::back( 'Publicação removida do mural.', 'sucesso', remove_query_arg( 'publicacao', self::url_regresso() ) );
	}

	/**
	 * Comenta uma publicação do mural, ou responde a um comentário dela. O
	 * condomínio vem da publicação, nunca do formulário. Comenta quem pode
	 * publicar (Equipa::AREAS: comunicacao); a empresa em consulta não (RN02,
	 * RN04).
	 */
	private static function a_mural_comentar(): void {
		$p = Db::get( 'mural', self::int( 'publicacao' ) );
		$c = $p ? (int) $p->condominio_id : 0;
		if ( ! $p || ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		if ( (int) $p->removido ) {
			self::back( 'Esta publicação foi removida do mural.', 'erro', remove_query_arg( 'publicacao', self::url_regresso() ) );
		}
		self::exigir_participacao( $c, 'comunicacao' );
		$resposta_a = self::int( 'resposta_a' );
		if ( $resposta_a && ! Comunicacao::comentario_para_resposta( $p, $resposta_a ) ) {
			self::back( 'Não é possível responder a esse comentário. Pode ter sido apagado.', 'erro', self::url_regresso( '#comentar-' . (int) $p->id ) );
		}
		$id = Comunicacao::comentar( (int) $p->id, self::text( 'texto' ), $resposta_a );
		if ( is_wp_error( $id ) ) {
			self::back( $id->get_error_message(), 'erro', '', self::campo_de( $id ) );
		}
		self::back( $resposta_a ? 'Resposta publicada.' : 'Comentário publicado.', 'sucesso', self::url_regresso( '#k-' . (int) $id ) );
	}

	/**
	 * Comentário do mural numa publicação que ainda está no mural, de um
	 * condomínio que o utilizador vê e onde pode escrever (Equipa::AREAS:
	 * comunicacao). O condomínio deduz-se do comentário e confirma-se na
	 * publicação.
	 *
	 * @return object[] array( comentário, publicação ).
	 */
	private static function comentario_acessivel(): array {
		$k = Db::get( 'mural_comentarios', self::int( 'comentario' ) );
		$p = $k ? Db::get( 'mural', (int) $k->publicacao_id ) : null;
		$c = $k ? (int) $k->condominio_id : 0;
		if ( ! $k || ! $p || (int) $p->condominio_id !== $c || ! Access::pode_ver( $c ) ) {
			Access::deny();
		}
		if ( (int) $p->removido ) {
			self::back( 'Esta publicação foi removida do mural.', 'erro', remove_query_arg( 'publicacao', self::url_regresso() ) );
		}
		if ( (int) $k->removido ) {
			self::back( 'Este comentário foi removido do mural.', 'info', self::url_regresso( '#p-' . (int) $p->id ) );
		}
		self::exigir_participacao( $c, 'comunicacao' );
		return array( $k, $p );
	}

	/** Edita um comentário próprio, só nos primeiros minutos (Comunicacao::PRAZO). */
	private static function a_mural_comentario_editar(): void {
		list( $k ) = self::comentario_acessivel();
		if ( (int) $k->autor_user_id !== get_current_user_id() ) {
			Access::deny();
		}
		if ( ! empty( $k->apagado_em ) ) {
			self::back( 'Este comentário foi apagado.', 'info', self::url_regresso( '#k-' . (int) $k->id ) );
		}
		$texto = trim( self::text( 'texto' ) );
		if ( '' === $texto ) {
			self::back( 'Escreva o comentário.', 'erro', '', 'texto' );
		}
		if ( mb_strlen( $texto ) > Comunicacao::TEXTO_MAX ) {
			self::back( 'O comentário é demasiado longo. O máximo é de ' . Comunicacao::TEXTO_MAX . ' caracteres.', 'erro', '', 'texto' );
		}
		$url = self::url_regresso( '#k-' . (int) $k->id );
		if ( ! Comunicacao::editar_comentario( (int) $k->id, $texto ) ) {
			self::back( 'O prazo de 5 minutos para alterar terminou.', 'erro', $url );
		}
		self::back( 'Comentário alterado.', 'sucesso', $url );
	}

	/** Apaga um comentário próprio, a qualquer momento, como as publicações. */
	private static function a_mural_comentario_apagar(): void {
		list( $k ) = self::comentario_acessivel();
		if ( (int) $k->autor_user_id !== get_current_user_id() ) {
			Access::deny();
		}
		$url = self::url_regresso( '#k-' . (int) $k->id );
		if ( ! Comunicacao::apagar_comentario( (int) $k->id ) ) {
			self::back( 'Este comentário já tinha sido apagado.', 'info', $url );
		}
		self::back( 'Comentário apagado.', 'sucesso', $url );
	}

	/**
	 * Remove um comentário (moderação): só quem gere o condomínio, com escrita
	 * na comunicação. Exclusão lógica, com registo.
	 */
	private static function a_mural_comentario_remover(): void {
		list( $k, $p ) = self::comentario_acessivel();
		if ( ! Comunicacao::pode_remover_comentario( $k ) ) {
			self::back( 'Só a empresa pode remover comentários do mural.', 'erro', self::url_regresso( '#k-' . (int) $k->id ) );
		}
		Comunicacao::remover_comentario( (int) $k->id );
		self::back( 'Comentário removido do mural.', 'sucesso', self::url_regresso( '#p-' . (int) $p->id ) );
	}

	/**
	 * Fixa ou solta um aviso oficial no topo do mural. O condomínio vem da
	 * publicação e dispatch() já confirmou que a empresa pode escrever.
	 */
	private static function a_mural_fixar(): void {
		$p = Db::get( 'mural', self::int( 'publicacao' ) );
		if ( ! $p || $p->removido ) {
			self::back( 'A publicação já não existe.', 'erro' );
		}
		if ( ! $p->oficial ) {
			self::back( 'Só os avisos oficiais podem ficar fixados no topo.', 'erro' );
		}
		$fixar = self::bool( 'fixar' );
		Comunicacao::fixar( (int) $p->id, $fixar );
		self::back( $fixar ? 'Aviso fixado no topo do mural.' : 'O aviso deixou de estar fixado.' );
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
		if ( ! $r || ( (int) $r->user_id !== get_current_user_id() && ! ( $es && Access::pode_escrever( (int) $es->condominio_id, 'comunicacao' ) ) ) ) {
			Access::deny();
		}
		Comunicacao::cancelar_reserva( (int) $r->id );
		self::back( 'Reserva cancelada.' );
	}

	/* ---------------------------------------------------------------------
	 * Equipa da empresa (só o titular)
	 * ------------------------------------------------------------------ */

	/**
	 * Empresa do titular com sessão iniciada, para as ações da equipa. Um
	 * funcionário não gere a equipa. Com $escrita, exige a empresa em
	 * experiência ou ativa (RN02, RN04); suspender e remover funcionários
	 * continua possível em consulta, para o titular poder cortar acessos.
	 */
	private static function empresa_do_titular( bool $escrita = true ): object {
		$e = Access::empresa();
		if ( ! $e || ! Access::e_titular() ) {
			Access::deny();
		}
		if ( $escrita && ! in_array( $e->estado, array( 'experiencia', 'ativa' ), true ) ) {
			self::back( 'A conta da empresa está só de consulta. Subscreva um plano para juntar funcionários ou mudar permissões.', 'erro' );
		}
		return $e;
	}

	/**
	 * Permissões e condomínios enviados pelo formulário da equipa. Com um perfil
	 * predefinido, valem os níveis desse perfil; com personalizado, os níveis
	 * escolhidos área a área.
	 */
	private static function dados_equipa(): array {
		$perfil = self::str( 'perfil' );
		if ( isset( Equipa::PERFIS[ $perfil ] ) ) {
			$perm = Equipa::PERFIS[ $perfil ]['areas'];
		} else {
			$perm = array();
			$env  = isset( $_POST['perm'] ) && is_array( $_POST['perm'] ) ? wp_unslash( $_POST['perm'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( array_keys( Equipa::AREAS ) as $a ) {
				$perm[ $a ] = sanitize_key( (string) ( $env[ $a ] ?? 'nenhum' ) );
			}
		}
		$conds = array();
		if ( 'alguns' === self::str( 'ambito' ) ) {
			$env   = isset( $_POST['condominios'] ) && is_array( $_POST['condominios'] ) ? wp_unslash( $_POST['condominios'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$conds = array_map( 'absint', $env );
			if ( ! array_filter( $conds ) ) {
				self::back( 'Escolha pelo menos um condomínio, ou dê acesso a todos.', 'erro', '', 'ambito' );
			}
		}
		return array(
			'nome'        => self::str( 'nome' ),
			'email'       => self::str( 'email' ),
			'permissoes'  => Equipa::normalizar( $perm ),
			'condominios' => $conds,
		);
	}

	private static function url_equipa(): string {
		return condu_url( array( 'vista' => 'equipa' ) );
	}

	private static function a_equipa_convidar(): void {
		$e = self::empresa_do_titular();
		$r = Equipa::convidar( $e, self::dados_equipa() );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', '', self::campo_de( $r ) );
		}
		self::back( 'Funcionário adicionado. Enviámos um email com o acesso.', 'sucesso', self::url_equipa() );
	}

	private static function a_equipa_guardar(): void {
		$e = self::empresa_do_titular();
		$r = Equipa::guardar( $e, self::int( 'membro' ), self::dados_equipa() );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', '', self::campo_de( $r ) );
		}
		self::back( 'Acesso atualizado.', 'sucesso', self::url_equipa() );
	}

	private static function a_equipa_estado(): void {
		$e      = self::empresa_do_titular( false );
		$estado = 'ativo' === self::str( 'estado' ) ? 'ativo' : 'suspenso';
		if ( 'ativo' === $estado ) {
			self::empresa_do_titular();
		}
		$r = Equipa::mudar_estado( $e, self::int( 'membro' ), $estado );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', self::url_equipa() );
		}
		self::back( 'ativo' === $estado ? 'Acesso reativado.' : 'Acesso suspenso. As sessões abertas desse funcionário terminaram.', 'sucesso', self::url_equipa() );
	}

	private static function a_equipa_remover(): void {
		$e = self::empresa_do_titular( false );
		$r = Equipa::remover( $e, self::int( 'membro' ) );
		if ( is_wp_error( $r ) ) {
			self::back( $r->get_error_message(), 'erro', self::url_equipa() );
		}
		self::back( 'Funcionário retirado da equipa. A conta deixou de ter acesso à empresa.', 'sucesso', self::url_equipa() );
	}

	/**
	 * Tutorial da primeira entrada: guarda que o utilizador o viu ou saltou,
	 * para não voltar a aparecer. Também responde a pedidos em segundo plano
	 * (navigator.sendBeacon), sem redirecionar.
	 */
	private static function a_tutorial(): void {
		Tutorial::marcar_visto( get_current_user_id(), self::str( 'perfil' ) );
		if ( self::bool( 'beacon' ) ) {
			status_header( 204 );
			exit;
		}
		self::back( 'Pode rever o tutorial nas definições da conta.', 'info' );
	}

	/**
	 * Subscrição push deste browser, pedida pelo condu.js com fetch: op
	 * subscrever (guarda), verificar (diz se é deste utilizador) ou cancelar
	 * (apaga). Responde em JSON, sem redirecionar. O teste de envio está no
	 * wp-admin (Admin::push_testar).
	 */
	private static function a_push(): void {
		// O endpoint tem de ficar tal como o browser o deu (o serviço de push não
		// aceita outro); Push::endpoint_valido() só aceita HTTPS dos serviços conhecidos.
		$endpoint = isset( $_POST['endpoint'] ) ? preg_replace( '/[\x00-\x20\x7f]/', '', (string) wp_unslash( $_POST['endpoint'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$uid      = get_current_user_id();
		switch ( self::str( 'op' ) ) {
			case 'subscrever':
				if ( ! Push::ativa() ) {
					wp_send_json( array( 'ok' => false ), 403 );
				}
				$ok = Push::guardar( $uid, $endpoint, self::str( 'p256dh' ), self::str( 'auth' ) );
				wp_send_json( array( 'ok' => $ok ), $ok ? 200 : 400 );
				break;
			case 'verificar':
				wp_send_json(
					array(
						'ok'     => true,
						'estado' => Push::verificar( $uid, $endpoint ),
					)
				);
				break;
			case 'cancelar':
				Push::apagar( $endpoint );
				wp_send_json( array( 'ok' => true ) );
				break;
		}
		wp_send_json( array( 'ok' => false ), 400 );
	}

	/** Tipos de notificação escolhidos no cartão das notificações. */
	private static function a_push_preferencias(): void {
		$mostrados = array_map( 'sanitize_key', explode( ',', self::str( 'mostrados' ) ) );
		$tipos     = array();
		foreach ( $mostrados as $t ) {
			if ( self::bool( 'push_' . $t ) ) {
				$tipos[] = $t;
			}
		}
		Push::guardar_preferencias( get_current_user_id(), $tipos, $mostrados );
		self::back( 'Preferências das notificações guardadas.' );
	}
}
