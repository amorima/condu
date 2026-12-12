<?php
/**
 * Área privada, registo e simulador no frontend, com o design system do CONDU.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Frontend {

	public static function init(): void {
		add_shortcode( 'condu_area', array( __CLASS__, 'area' ) );
		add_shortcode( 'condu_registo', array( __CLASS__, 'registo' ) );
		add_shortcode( 'condu_simulador', array( __CLASS__, 'simulador' ) );
		// Prioridade 20: a folha do CONDU imprime-se depois da do tema e ganha nos empates.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'impressao' ) );
		add_action( 'template_redirect', array( __CLASS__, 'sem_cache' ) );
		add_action( 'template_redirect', array( __CLASS__, 'preparar_app' ), 20 );
		// Prioridade alta: ganha aos filtros do tema e do WooCommerce (10).
		add_filter( 'template_include', array( __CLASS__, 'template_app' ), 99 );
	}

	/** Shortcodes que transformam a página numa página da aplicação. */
	private const SHORTCODES = array( 'condu_area', 'condu_registo', 'condu_simulador' );

	private static ?bool $e_app = null;

	/**
	 * Indica se o pedido é uma página do CONDU (área, registo ou simulador), que
	 * se mostra com o documento próprio templates/app.php, sem a moldura do tema.
	 * Só é fiável depois de a consulta principal correr (ação wp).
	 */
	public static function e_pagina_app(): bool {
		if ( null !== self::$e_app ) {
			return self::$e_app;
		}
		if ( is_admin() || ! did_action( 'wp' ) ) {
			return false;
		}
		$e = false;
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				foreach ( self::SHORTCODES as $sc ) {
					$e = $e || has_shortcode( (string) $post->post_content, $sc );
				}
			}
		}
		/**
		 * Permite desligar o documento próprio e voltar à moldura do tema.
		 *
		 * @param bool $e Verdadeiro nas páginas com os shortcodes do CONDU.
		 */
		self::$e_app = (bool) apply_filters( 'condu_pagina_app', $e );
		return self::$e_app;
	}

	/**
	 * Filtro template_include: documento próprio nas páginas do CONDU.
	 *
	 * @param string $template Template escolhido pelo tema.
	 */
	public static function template_app( $template ) {
		if ( self::e_pagina_app() ) {
			$app = CONDU_DIR . 'templates/app.php';
			if ( is_readable( $app ) ) {
				return $app;
			}
		}
		return $template;
	}

	/**
	 * Nas páginas do CONDU: script do estado do menu antes da pintura, sem CSS
	 * adicional do personalizador e só com as folhas de estilo do CONDU.
	 */
	public static function preparar_app(): void {
		if ( ! self::e_pagina_app() ) {
			return;
		}
		add_action( 'wp_head', array( __CLASS__, 'script_cabecalho' ), 1 );
		remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'limpar_estilos' ), 9999 );
		// Estilos acrescentados durante a página (blocos, estilos globais) saem no rodapé.
		add_action( 'wp_print_footer_scripts', array( __CLASS__, 'limpar_estilos' ), 1 );
	}

	/**
	 * Retira as folhas de estilo que não são do CONDU (handles sem o prefixo
	 * condu). Os scripts ficam. Exceções pelo filtro condu_estilos_permitidos.
	 */
	public static function limpar_estilos(): void {
		if ( ! self::e_pagina_app() ) {
			return;
		}
		/**
		 * Handles de folhas de estilo de terceiros que se mantêm nas páginas do CONDU.
		 *
		 * @param string[] $permitidos Handles permitidos.
		 */
		$permitidos = (array) apply_filters( 'condu_estilos_permitidos', array() );
		foreach ( (array) wp_styles()->queue as $handle ) {
			if ( 0 === strpos( (string) $handle, 'condu' ) || in_array( $handle, $permitidos, true ) ) {
				continue;
			}
			wp_dequeue_style( $handle );
		}
	}

	/**
	 * JavaScript do cabeçalho: marca o documento com condu-js e aplica o estado
	 * guardado do menu lateral (localStorage condu-nav) antes da pintura.
	 */
	public static function js_cabecalho(): string {
		return "(function(h){h.classList.add('condu-js');try{if('recolhido'===window.localStorage.getItem('condu-nav')){h.classList.add('condu-nav-recolhido');}}catch(e){}}(document.documentElement));";
	}

	public static function script_cabecalho(): void {
		if ( function_exists( 'wp_print_inline_script_tag' ) ) {
			wp_print_inline_script_tag( self::js_cabecalho() );
			return;
		}
		echo '<script>' . self::js_cabecalho() . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * A área privada e o registo nunca ficam em cache (o registo leva um carimbo
	 * temporal e, depois do envio, mostra o email indicado). Tem de correr antes
	 * de o tema enviar a saída; dentro do shortcode já seria tarde.
	 */
	public static function sem_cache(): void {
		$s   = condu_settings();
		$id  = (int) $s['pagina_area'];
		$reg = (int) ( $s['pagina_registo'] ?? 0 );
		if ( $reg && is_page( $reg ) ) {
			nocache_headers();
		}
		if ( $id && is_page( $id ) ) {
			nocache_headers();
			// As chaves da definição da palavra-passe e da confirmação do registo
			// vão no endereço: não podem seguir no Referer para outros sítios.
			$vista = isset( $_GET['vista'] ) ? sanitize_key( $_GET['vista'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $vista, array( 'definir-palavra-passe', 'confirmar-registo' ), true ) && ! headers_sent() ) {
				// Com o botão do Google, o Google precisa de saber a origem da página:
				// strict-origin envia só a origem, sem o caminho nem a chave.
				header( 'Referrer-Policy: ' . ( 'definir-palavra-passe' === $vista && Google::ativo() ? 'strict-origin' : 'no-referrer' ) );
			}
		}
	}

	public static function assets(): void {
		$s = condu_settings();
		wp_register_style( 'condu', CONDU_URL . 'assets/css/condu.css', array(), CONDU_VERSION );
		if ( $s['carregar_fontes'] ) {
			wp_register_style( 'condu-fontes', CONDU_URL . 'assets/css/fontes.css', array(), CONDU_VERSION );
		}
		wp_register_script( 'condu', CONDU_URL . 'assets/js/condu.js', array(), CONDU_VERSION, true );
		wp_localize_script(
			'condu',
			'conduCfg',
			array(
				'escaloes'  => $s['escaloes'],
				'minimo'    => (float) $s['minimo_mensal'],
				'comissao'  => (float) $s['comissao_pct'],
				'precos'    => array(
					'digital'        => (float) $s['preco_digital'],
					'hibridoDigital' => (float) $s['preco_hibrido_digital'],
					'presencial'     => (float) $s['preco_presencial'],
				),
				'tarifas'   => Stripe::TARIFAS,
				// pdf.js (assets/lib/pdfjs): miniaturas e páginas dos PDF, carregado só quando há um PDF no ecrã.
				'pdfjs'     => array(
					'lib'    => CONDU_URL . 'assets/lib/pdfjs/pdf.min.js?ver=6.5.438',
					'worker' => CONDU_URL . 'assets/lib/pdfjs/pdf.worker.min.js?ver=6.5.438',
				),
			)
		);
		global $post;
		if ( self::e_pagina_app() || ( $post instanceof \WP_Post && preg_match( '/\[condu_(area|registo|simulador)/', (string) $post->post_content ) ) ) {
			self::enqueue();
		}
	}

	public static function enqueue(): void {
		wp_enqueue_style( 'condu' );
		if ( wp_style_is( 'condu-fontes', 'registered' ) ) {
			wp_enqueue_style( 'condu-fontes' );
		}
		wp_enqueue_script( 'condu' );
	}

	/**
	 * Moldura da aplicação (barra superior, menu lateral e conteúdo).
	 *
	 * @param array $a Variáveis de templates/partials/shell.php: perfil (empresa,
	 *                 condomino, minimo, publico), meta, grupos, topo_nav,
	 *                 conteudo, atual e classe.
	 */
	public static function shell( array $a ): string {
		if ( did_action( 'wp_enqueue_scripts' ) ) {
			self::enqueue();
		}
		return condu_template( 'partials/shell', $a );
	}

	/**
	 * Ecrã bloqueante com a barra superior (marca e menu do utilizador com Sair)
	 * e sem menu lateral.
	 *
	 * @param string $titulo     Título.
	 * @param string $texto      Explicação (parágrafos separados por linha em branco).
	 * @param string $acoes      HTML já escapado dos botões.
	 * @param string $ilustracao Nome da ilustração.
	 */
	public static function bloqueio( string $titulo, string $texto, string $acoes = '', string $ilustracao = 'predio' ): string {
		return self::shell(
			array(
				'perfil'   => is_user_logged_in() ? 'minimo' : 'publico',
				'classe'   => 'condu-shell--centrado',
				'conteudo' => condu_template(
					'partials/bloqueio',
					array(
						'titulo'     => $titulo,
						'texto'      => $texto,
						'acoes'      => $acoes,
						'ilustracao' => $ilustracao,
					)
				),
			)
		);
	}

	/**
	 * Páginas públicas (entrada, registo, simulador) com a barra simples.
	 *
	 * @param string $conteudo HTML já escapado.
	 * @param string $atual    entrar, registo ou simulador.
	 */
	private static function publico( string $conteudo, string $atual ): string {
		return self::shell(
			array(
				'perfil'   => 'publico',
				'atual'    => $atual,
				'conteudo' => $conteudo,
				'classe'   => 'condu-shell--publico',
			)
		);
	}

	/**
	 * Ligações da barra pública: Entrar (ou Abrir o CONDU com sessão iniciada),
	 * Simulador e Registar empresa, conforme as páginas que existem.
	 *
	 * @return array Chave => array( label, url, destaque, opcional ).
	 */
	public static function ligacoes_publicas(): array {
		$s   = condu_settings();
		$out = array();
		$sim = ! empty( $s['pagina_simulador'] ) ? get_permalink( (int) $s['pagina_simulador'] ) : '';
		$reg = ! empty( $s['pagina_registo'] ) ? get_permalink( (int) $s['pagina_registo'] ) : '';
		if ( $sim ) {
			$out['simulador'] = array( 'label' => 'Simulador', 'url' => $sim, 'opcional' => true );
		}
		if ( is_user_logged_in() ) {
			$out['area'] = array( 'label' => 'Abrir o CONDU', 'url' => condu_url(), 'destaque' => true );
			return $out;
		}
		$out['entrar'] = array( 'label' => 'Entrar', 'url' => condu_url() );
		if ( $reg ) {
			$out['registo'] = array( 'label' => 'Registar empresa', 'url' => $reg, 'destaque' => true );
		}
		return $out;
	}

	/**
	 * Secções da ficha do condomínio, pela ordem do menu lateral.
	 *
	 * @return array Chave do separador => array( label, icone ).
	 */
	public static function seccoes_condominio(): array {
		return array(
			'resumo'      => array( 'label' => 'Resumo', 'icone' => 'grafico' ),
			'fracoes'     => array( 'label' => 'Frações e condóminos', 'icone' => 'chave' ),
			'quotas'      => array( 'label' => 'Quotas', 'icone' => 'euro' ),
			'ocorrencias' => array( 'label' => 'Ocorrências', 'icone' => 'ferramenta' ),
			'despesas'    => array( 'label' => 'Despesas', 'icone' => 'documento' ),
			'sinistros'   => array( 'label' => 'Sinistros', 'icone' => 'escudo' ),
			'assembleias' => array( 'label' => 'Assembleias', 'icone' => 'calendario' ),
			'documentos'  => array( 'label' => 'Documentos', 'icone' => 'documento' ),
			'comunicacao' => array( 'label' => 'Mural e espaços', 'icone' => 'mural' ),
			'definicoes'  => array( 'label' => 'Definições', 'icone' => 'engrenagem' ),
		);
	}

	/**
	 * Página completa de permissão recusada (403) fora do wp-admin, por exemplo em
	 * admin-post.php, com a barra superior e forma de voltar ou sair.
	 */
	public static function pagina_negada(): void {
		if ( ! headers_sent() ) {
			status_header( 403 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		}
		if ( is_user_logged_in() ) {
			$acoes = condu_button( 'Voltar à área CONDU', 'primario', array( 'href' => condu_url(), 'icon' => 'seta-esquerda' ) )
				. condu_button( 'Sair', 'secundario', array( 'href' => wp_logout_url( condu_url() ), 'icon' => 'sair' ) );
			$texto = 'A sua conta não tem acesso a este pedido. Se acha que devia ter, fale com a empresa que administra o condomínio.';
		} else {
			$acoes = condu_button( 'Entrar', 'primario', array( 'href' => condu_url(), 'icon' => 'seta', 'icon_fim' => true ) );
			$texto = 'A sessão terminou ou ainda não entrou. Entre e tente de novo.';
		}
		echo condu_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'documento',
			array(
				'titulo'   => 'Sem permissão',
				'conteudo' => self::bloqueio( 'Não tem permissão para esta operação', $texto, $acoes, 'predio' ),
			)
		);
	}

	public static function area(): string {
		$vista = isset( $_GET['vista'] ) ? sanitize_key( $_GET['vista'] ) : 'painel'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Recuperação e definição da palavra-passe: páginas públicas, com ou sem
		// sessão iniciada (a ligação do email pode abrir-se noutra sessão).
		if ( in_array( $vista, Entrada::VISTAS, true ) ) {
			return self::publico( '<div class="condu--auth">' . condu_template( $vista ) . '</div>', 'confirmar-registo' === $vista ? 'registo' : 'entrar' );
		}
		if ( ! is_user_logged_in() ) {
			return self::publico( '<div class="condu--auth">' . condu_template( 'login' ) . '</div>', 'entrar' );
		}
		$flash = condu_flash() . self::regresso_stripe();

		// O acesso a condomínios depende só da empresa do utilizador ou das suas
		// frações, nunca do papel de administrador (RN23).
		if ( Access::empresa() ) {
			self::enqueue();
			return condu_template( 'empresa/layout', array( 'vista' => $vista, 'flash' => $flash ) );
		}
		if ( Access::fracoes_do_utilizador() ) {
			self::enqueue();
			return condu_template( 'condomino/layout', array( 'vista' => $vista, 'flash' => $flash ) );
		}
		// Antes do ramo condu_gerir: o papel de administrador também tem essa
		// capacidade, mas não é uma conta de gestor por associar.
		if ( Access::is_admin() ) {
			return self::area_admin( $vista, $flash );
		}
		$membro = Equipa::membro();
		if ( $membro && ! Equipa::ativo( $membro ) ) {
			return self::bloqueio(
				'O seu acesso está suspenso',
				'O titular da conta da empresa suspendeu o acesso desta conta aos condomínios. Se acha que é um engano, fale com a sua empresa.',
				condu_button( 'Sair', 'secundario', array( 'href' => wp_logout_url( condu_url() ), 'icon' => 'sair' ) ),
				'predio'
			);
		}
		if ( current_user_can( 'condu_gerir' ) ) {
			$reg   = (int) ( condu_settings()['pagina_registo'] ?? 0 );
			$link  = $reg ? get_permalink( $reg ) : '';
			$acoes = $link ? condu_button( 'Registar a empresa', 'primario', array( 'href' => $link, 'icon' => 'seta', 'icon_fim' => true ) ) : '';
			return self::bloqueio(
				'A conta de gestor ainda não está associada a uma empresa',
				"Para gerir condomínios, a conta tem de pertencer a uma empresa gestora.\n\nRegiste a empresa na página de registo ou peça ao administrador da plataforma que associe esta conta a uma empresa.",
				$acoes,
				'predio'
			);
		}
		return self::bloqueio(
			'Ainda não tem acesso a um condomínio',
			'Peça à empresa que administra o seu prédio que associe este endereço de correio eletrónico à sua fração.',
			'',
			'predio'
		);
	}

	/**
	 * Painel da plataforma, para o administrador sem empresa própria nem frações
	 * (templates/admin/layout.php): empresas e os seus totais, ficha de cada
	 * empresa com faturas e mudança de estado, e registos por confirmar. O
	 * administrador gere as empresas, as subscrições e a faturação e não entra
	 * em condomínios: nenhuma vista mostra dados de condóminos (RN23).
	 *
	 * @param string $vista Vista pedida (painel, empresa, registos ou definicoes;
	 *                      qualquer outra mostra o painel).
	 * @param string $flash Mensagens já preparadas (HTML).
	 */
	public static function area_admin( string $vista, string $flash ): string {
		self::enqueue();
		return condu_template(
			'admin/layout',
			array(
				'vista' => $vista,
				'flash' => $flash,
			)
		);
	}

	/**
	 * Mensagem ao regressar do Checkout do Stripe.
	 */
	private static function regresso_stripe(): string {
		$estado = isset( $_GET['condu_stripe'] ) ? sanitize_key( $_GET['condu_stripe'] ) : ''; // phpcs:ignore
		if ( ! $estado ) {
			return '';
		}
		$pid = isset( $_GET['condu_pg'] ) ? absint( $_GET['condu_pg'] ) : 0; // phpcs:ignore
		$p   = $pid ? Db::get( 'pagamentos', $pid ) : null;
		if ( ! $p || (int) $p->registado_por !== get_current_user_id() ) {
			return '';
		}
		if ( 'cancelado' === $estado ) {
			if ( 'pendente' === $p->estado ) {
				// Fecha a sessão no Stripe, para não ficarem duas sessões pagáveis da mesma quota.
				if ( $p->stripe_session_id && Stripe::configurado() ) {
					Stripe::expirar_sessao( $p );
					$p = Db::get( 'pagamentos', $pid );
				}
				if ( $p && 'pendente' === $p->estado ) {
					Db::update( 'pagamentos', $pid, array( 'estado' => 'falhado' ) );
				}
			}
			return condu_alert( 'info', 'Pagamento cancelado', 'Não foi cobrado nenhum valor. Pode tentar de novo quando quiser.' );
		}
		$sid = isset( $_GET['session_id'] ) ? sanitize_text_field( wp_unslash( $_GET['session_id'] ) ) : ''; // phpcs:ignore
		$r   = Stripe::regresso( $pid, $sid );
		if ( 'confirmado' === $r ) {
			$p = Db::get( 'pagamentos', $pid );
			$q = $p ? Db::get( 'quotas', (int) $p->quota_id ) : null;
			// Só promete o recibo se for do próprio condómino (RN08, RN20).
			if ( $q && 'paga' === $q->estado && Quotas::recibos( array( (int) $q->id ), array_keys( Access::registos_no_condominio( (int) $q->condominio_id ) ) ) ) {
				return condu_alert( 'sucesso', 'Pagamento confirmado', 'A quota ficou paga e o recibo está na conta corrente.' );
			}
			return condu_alert( 'sucesso', 'Pagamento confirmado', 'O pagamento ficou registado na conta corrente.' );
		}
		if ( 'processamento' === $r ) {
			$p = Db::get( 'pagamentos', $pid );
			if ( 'multibanco' === $p->meio ) {
				return condu_alert( 'aviso', 'Referência Multibanco gerada', 'Pague a referência no multibanco ou no homebanking nos próximos 7 dias. A quota só fica paga quando o Stripe confirmar o pagamento.' );
			}
			return condu_alert( 'aviso', 'Débito direto submetido', 'O débito direto SEPA é confirmado cerca de 5 dias úteis depois. Até lá a quota aparece como pendente.' );
		}
		return condu_alert( 'aviso', 'A aguardar confirmação', 'O pagamento ainda não foi confirmado pelo Stripe. Atualize a página daqui a pouco.' );
	}

	public static function registo(): string {
		$abrir = condu_button( 'Abrir o CONDU', 'primario', array( 'href' => condu_url(), 'icon' => 'seta', 'icon_fim' => true ) );
		if ( is_user_logged_in() && ! Access::empresa() && Access::is_admin() ) {
			return self::bloqueio( 'Sessão de administrador', 'Para registar uma empresa de teste, abra esta página numa janela anónima. A conta de administrador gere as empresas, as subscrições e a faturação, mas não gere condomínios: cada condomínio é criado e gerido pela própria empresa.', $abrir );
		}
		if ( is_user_logged_in() && Access::empresa() ) {
			return self::bloqueio( 'Já tem uma conta de empresa', 'A sua empresa já está registada. Continue na área CONDU.', $abrir );
		}
		// Depois do envio do formulário: o mesmo ecrã exista ou não conta com o
		// email (RN01). A conta só é criada com a ligação de confirmação.
		$enviado = Registos::enviado_do_pedido();
		if ( null !== $enviado ) {
			$reg    = (int) ( condu_settings()['pagina_registo'] ?? 0 );
			$voltar = $reg ? (string) get_permalink( $reg ) : remove_query_arg( 'condu_enviado', condu_current_url() );
			return self::bloqueio(
				'Confirme o seu email',
				'Enviámos uma ligação de confirmação para ' . $enviado . '. Abra-a nas próximas 24 horas para escolher a palavra-passe e criar a conta. Se não a receber, verifique o correio não desejado.'
					. "\n\nSe o endereço estiver errado, volte ao registo e escreva-o de novo.",
				condu_button( 'Voltar ao registo', 'secundario', array( 'href' => $voltar, 'icon' => 'seta-esquerda' ) )
					. condu_button( 'Entrar', 'fantasma', array( 'href' => condu_url() ) ),
				'mensagens'
			);
		}
		// Registo começado com o Google neste navegador: formulário dos dados da
		// empresa, sem email de confirmação (RN01).
		$google = Registos::google_do_pedido();
		if ( $google ) {
			return self::publico( '<div class="condu--auth">' . condu_template( 'registo-google', array( 'p' => $google ) ) . '</div>', 'registo' );
		}
		return self::publico( '<div class="condu--auth">' . condu_flash() . condu_template( 'registo' ) . '</div>', 'registo' );
	}

	public static function simulador(): string {
		$cab = '<div class="condu-head"><h1 class="condu-h2">Simulador de custos</h1><p class="condu-muted">Quanto custa o CONDU à empresa gestora e quanto chega ao condomínio em cada pagamento.</p></div>';
		return self::publico( $cab . condu_template( 'simulador' ), 'simulador' );
	}

	/**
	 * Vistas para imprimir: convocatórias em papel e etiquetas de envio.
	 */
	public static function impressao(): void {
		if ( empty( $_GET['condu_imprimir'] ) || ! is_user_logged_in() ) { // phpcs:ignore
			return;
		}
		$id = absint( $_GET['assembleia'] ?? 0 ); // phpcs:ignore
		$a  = $id ? Db::get( 'assembleias', $id ) : null;
		if ( ! $a || ! Access::pode_area( 'assembleias', (int) $a->condominio_id ) ) {
			Access::deny();
		}
		echo condu_template( 'partials/convocatorias-papel', array( 'a' => $a ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Abas de navegação.
	 *
	 * Cada item pode ser só o rótulo (string) ou um array com:
	 * - label: rótulo;
	 * - count: número a mostrar num .condu-count (0 não mostra);
	 * - sr: texto da contagem para leitores de ecrã, por exemplo "3 por tratar";
	 * - icone: nome do ícone (sobrepõe-se a $icones).
	 *
	 * @param array  $items  Chave do separador => rótulo ou array.
	 * @param string $atual  Chave do separador ativo (aria-current="page").
	 * @param array  $base   Parâmetros de condu_url() comuns.
	 * @param array  $icones Opcional: chave do separador => nome do ícone.
	 */
	public static function tabs( array $items, string $atual, array $base, array $icones = array() ): string {
		$out = '<nav class="condu-tabs" aria-label="Secções"><ul>';
		foreach ( $items as $k => $item ) {
			$label = is_array( $item ) ? (string) ( $item['label'] ?? $k ) : (string) $item;
			$count = is_array( $item ) ? (int) ( $item['count'] ?? 0 ) : 0;
			$sr    = is_array( $item ) ? (string) ( $item['sr'] ?? '' ) : '';
			$icone = is_array( $item ) && ! empty( $item['icone'] ) ? (string) $item['icone'] : (string) ( $icones[ $k ] ?? '' );
			$url   = condu_url( $base + array( 'tab' => $k ) );
			$out  .= '<li><a href="' . esc_url( $url ) . '"' . ( (string) $k === $atual ? ' aria-current="page"' : '' ) . '>'
				. ( $icone ? condu_icon( $icone, 18 ) : '' )
				. '<span>' . esc_html( $label ) . '</span>'
				. condu_count( $count, $sr )
				. '</a></li>';
		}
		return $out . '</ul></nav>';
	}

	/**
	 * Tabela simples. Os valores já vêm escapados.
	 *
	 * @param array  $head  Cabeçalhos.
	 * @param array  $rows  Linhas (arrays de HTML já escapado).
	 * @param string $vazio Título do estado vazio.
	 * @param array  $o     Opcional: num (índices das colunas numéricas, alinhadas à
	 *                      direita), ilustracao (do estado vazio), texto (do estado vazio).
	 */
	public static function table( array $head, array $rows, string $vazio = 'Sem registos.', array $o = array() ): string {
		$o = wp_parse_args(
			$o,
			array(
				'num'        => array(),
				'ilustracao' => 'predio',
				'texto'      => '',
			)
		);
		if ( ! $rows ) {
			return condu_empty( $vazio, (string) $o['texto'], (string) $o['ilustracao'], '', true );
		}
		$num = array_map( 'intval', (array) $o['num'] );
		// Uma coluna sem título é a dos botões: recebe o cabeçalho Ações, também
		// como rótulo das linhas na vista em cartões dos ecrãs estreitos.
		$head = array_map( static fn( $h ) => '' === trim( (string) $h ) ? 'Ações' : (string) $h, $head );
		$out  = '<div class="condu-table-wrap"><table class="condu-table"><thead><tr>';
		foreach ( array_values( $head ) as $i => $h ) {
			$out .= '<th scope="col"' . ( in_array( $i, $num, true ) ? ' class="condu-num"' : '' ) . '>' . esc_html( $h ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$out .= '<tr>';
			foreach ( $r as $i => $cell ) {
				$cls  = is_int( $i ) && in_array( $i, $num, true ) ? ' class="condu-num"' : '';
				$out .= '<td data-label="' . esc_attr( $head[ $i ] ?? '' ) . '"' . $cls . '>' . $cell . '</td>';
			}
			$out .= '</tr>';
		}
		return $out . '</tbody></table></div>';
	}

	/**
	 * Indicador.
	 *
	 * @param string $label Rótulo.
	 * @param string $valor Valor (texto simples).
	 * @param string $nota  Nota opcional.
	 * @param array  $o     Opcional: icone (nome do ícone) e tom (marca, sucesso, aviso,
	 *                      erro, vidro; aceita vários separados por espaço, por exemplo
	 *                      "vidro sucesso").
	 */
	public static function stat( string $label, string $valor, string $nota = '', array $o = array() ): string {
		$o   = wp_parse_args(
			$o,
			array(
				'icone' => '',
				'tom'   => '',
			)
		);
		$cls = 'condu-stat';
		foreach ( preg_split( '/\s+/', trim( (string) $o['tom'] ), -1, PREG_SPLIT_NO_EMPTY ) as $tom ) {
			$cls .= ' condu-stat--' . sanitize_html_class( $tom );
		}
		return '<div class="' . esc_attr( $cls ) . '">'
			. ( $o['icone'] ? '<span class="condu-stat__icon">' . condu_icon( (string) $o['icone'], 20 ) . '</span>' : '' )
			. '<p class="condu-stat__label">' . esc_html( $label ) . '</p><p class="condu-stat__value">' . esc_html( $valor ) . '</p>'
			. ( $nota ? '<p class="condu-stat__note">' . esc_html( $nota ) . '</p>' : '' )
			. '</div>';
	}

	/**
	 * Cabeçalho de destaque das áreas (gradiente da marca, saudação, progresso,
	 * ações e indicadores). Só usa dados já calculados pelo template.
	 *
	 * @param array $a eyebrow (HTML já escapado), titulo (texto; por omissão
	 *                 "Bom dia, Nome"), nome (texto, para a saudação), texto (texto),
	 *                 progresso (array rotulo, valor, max, texto), acoes (HTML já
	 *                 escapado), stats (HTML já escapado, de Frontend::stat com tom vidro),
	 *                 tag (h1 ou h2; h1 por omissão), classe (classes extra).
	 */
	public static function hero( array $a ): string {
		return condu_template( 'partials/hero', $a );
	}

	public static function user_name( int $user_id ): string {
		$u = $user_id ? get_userdata( $user_id ) : null;
		return $u ? $u->display_name : '—';
	}
}
