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
	}

	/**
	 * A área privada nunca fica em cache. Tem de correr antes de o tema enviar a
	 * saída; dentro do shortcode já seria tarde.
	 */
	public static function sem_cache(): void {
		$id = (int) condu_settings()['pagina_area'];
		if ( $id && is_page( $id ) ) {
			nocache_headers();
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
			)
		);
		global $post;
		if ( $post instanceof \WP_Post && preg_match( '/\[condu_(area|registo|simulador)/', (string) $post->post_content ) ) {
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

	private static function wrap( string $inner, string $class = '' ): string {
		self::enqueue();
		return '<div class="' . esc_attr( trim( 'condu ' . $class ) ) . '">' . $inner . '</div>';
	}

	public static function area(): string {
		if ( ! is_user_logged_in() ) {
			return self::wrap( condu_template( 'login' ), 'condu--auth' );
		}
		$vista = isset( $_GET['vista'] ) ? sanitize_key( $_GET['vista'] ) : 'painel'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$flash = condu_flash() . self::regresso_stripe();

		if ( Access::empresa() || Access::is_admin() ) {
			return self::wrap( condu_template( 'empresa/layout', array( 'vista' => $vista, 'flash' => $flash ) ) );
		}
		if ( Access::fracoes_do_utilizador() ) {
			return self::wrap( condu_template( 'condomino/layout', array( 'vista' => $vista, 'flash' => $flash ) ) );
		}
		return self::wrap( condu_alert( 'info', 'Ainda não tem acesso a um condomínio', 'Peça à empresa que administra o seu prédio que associe este endereço de correio eletrónico à sua fração.' ), 'condu--estreito' );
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
			return condu_alert( 'sucesso', 'Pagamento confirmado', 'A quota ficou paga e o recibo está na conta corrente.' );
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
		if ( is_user_logged_in() && ! Access::empresa() && Access::is_admin() ) {
			return self::wrap( condu_alert( 'info', 'Sessão de administrador', 'Para registar uma empresa de teste, abra esta página numa janela anónima. Como administrador, pode criar condomínios na área CONDU escolhendo a empresa gestora.' ) . '<p>' . condu_button( 'Abrir o CONDU', 'primario', array( 'href' => condu_url() ) ) . '</p>', 'condu--estreito' );
		}
		if ( is_user_logged_in() && Access::empresa() ) {
			return self::wrap( condu_alert( 'info', 'Já tem uma conta de empresa', '' ) . '<p>' . condu_button( 'Abrir o CONDU', 'primario', array( 'href' => condu_url() ) ) . '</p>', 'condu--estreito' );
		}
		return self::wrap( condu_flash() . condu_template( 'registo' ), 'condu--auth' );
	}

	public static function simulador(): string {
		return self::wrap( condu_template( 'simulador' ) );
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
		if ( ! $a || ! Access::pode_gerir( (int) $a->condominio_id ) ) {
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
		$out = '<div class="condu-table-wrap"><table class="condu-table"><thead><tr>';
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
