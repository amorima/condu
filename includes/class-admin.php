<?php
/**
 * Administração da plataforma no wp-admin: definições, empresas e faturação.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Admin {

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_condu_admin_definicoes', array( __CLASS__, 'guardar' ) );
		add_action( 'admin_post_condu_admin_empresa', array( __CLASS__, 'empresa' ) );
		add_action( 'admin_post_condu_admin_registo', array( __CLASS__, 'registo' ) );
		add_action( 'admin_post_condu_admin_diario', array( __CLASS__, 'diario' ) );
		add_action( 'admin_post_condu_admin_stripe_testar', array( __CLASS__, 'stripe_testar' ) );
		add_action( 'admin_post_condu_admin_push_testar', array( __CLASS__, 'push_testar' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CONDU_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=condu' ) ) . '">Definições</a>' );
		return $links;
	}

	public static function assets( string $hook ): void {
		if ( false !== strpos( $hook, 'condu' ) ) {
			wp_enqueue_style( 'condu-admin', CONDU_URL . 'assets/css/admin.css', array(), CONDU_VERSION );
		}
	}

	public static function menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M5 1h10a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H5a4 4 0 0 1-4-4V5a4 4 0 0 1 4-4Zm5 4.5a2.5 2.5 0 0 0-1.2 4.7L8 14.5h4l-.8-4.3A2.5 2.5 0 0 0 10 5.5Z"/></svg>' );
		add_menu_page( 'CONDU', 'CONDU', 'condu_admin', 'condu', array( __CLASS__, 'page_definicoes' ), $icon, 56 );
		add_submenu_page( 'condu', 'Definições', 'Definições', 'condu_admin', 'condu', array( __CLASS__, 'page_definicoes' ) );
		add_submenu_page( 'condu', 'Empresas', 'Empresas', 'condu_admin', 'condu-empresas', array( __CLASS__, 'page_empresas' ) );
		add_submenu_page( 'condu', 'Faturação', 'Faturação', 'condu_admin', 'condu-faturacao', array( __CLASS__, 'page_faturacao' ) );
	}

	private static function check( string $action ): void {
		if ( ! current_user_can( 'condu_admin' ) || ! check_admin_referer( $action ) ) {
			Access::deny();
		}
	}

	public static function guardar(): void {
		self::check( 'condu_admin_definicoes' );
		$s    = condu_settings();
		$keys = array( 'stripe_pk_teste', 'stripe_sk_teste', 'stripe_whsec_teste', 'stripe_pk_real', 'stripe_sk_real', 'stripe_whsec_real' );
		foreach ( $keys as $k ) {
			$v = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
			if ( '' !== $v && false === strpos( $v, '•' ) ) {
				$s[ $k ] = $v;
			}
			if ( ! empty( $_POST[ $k . '_limpar' ] ) ) {
				$s[ $k ] = '';
			}
		}
		$s['stripe_modo']     = ( isset( $_POST['stripe_modo'] ) && 'real' === $_POST['stripe_modo'] ) ? 'real' : 'teste';
		$s['meios_pagamento'] = array_values( array_intersect( array_keys( Stripe::MEIOS ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['meios_pagamento'] ?? array() ) ) ) );
		foreach ( array( 'comissao_pct', 'minimo_mensal', 'preco_digital', 'preco_hibrido_digital', 'preco_presencial', 'ias' ) as $k ) {
			$s[ $k ] = isset( $_POST[ $k ] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) : $s[ $k ];
		}
		$s['experiencia_dias'] = isset( $_POST['experiencia_dias'] ) ? max( 0, absint( $_POST['experiencia_dias'] ) ) : 30;
		$s['carregar_fontes']  = empty( $_POST['carregar_fontes'] ) ? 0 : 1;
		// Página dos termos de utilização, ligada no registo de empresa (RN01).
		$termos             = isset( $_POST['pagina_termos'] ) ? absint( $_POST['pagina_termos'] ) : 0;
		$s['pagina_termos'] = $termos && 'page' === get_post_type( $termos ) ? $termos : 0;
		// Entrada: Client ID do Google (público, nunca no código) e código por email.
		$aviso  = '';
		$client = isset( $_POST['google_client_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['google_client_id'] ) ) ) : '';
		if ( '' === $client || preg_match( '/^[A-Za-z0-9\-_.]+\.apps\.googleusercontent\.com$/', $client ) ) {
			$s['google_client_id'] = $client;
		} else {
			$aviso = '&google=invalido';
		}
		$s['codigo_email'] = empty( $_POST['codigo_email'] ) ? 0 : 1;
		$s['app']          = empty( $_POST['app'] ) ? 0 : 1;
		$s['notificacoes'] = empty( $_POST['notificacoes'] ) ? 0 : 1;
		update_option( 'condu_settings', $s );
		wp_safe_redirect( admin_url( 'admin.php?page=condu&guardado=1' . $aviso ) );
		exit;
	}

	public static function empresa(): void {
		self::check( 'condu_admin_empresa' );
		$id     = isset( $_POST['empresa'] ) ? absint( $_POST['empresa'] ) : 0;
		$estado = isset( $_POST['estado'] ) ? sanitize_key( $_POST['estado'] ) : '';
		// Mesma regra do painel da plataforma na área CONDU (Empresas::mudar_estado()).
		Empresas::mudar_estado( $id, $estado );
		wp_safe_redirect( admin_url( 'admin.php?page=condu-empresas' ) );
		exit;
	}

	/**
	 * Ações sobre um registo de empresa por confirmar (RN01): reenviar o email
	 * com uma ligação nova, ativar sem email (quando o servidor não envia
	 * correio) ou apagar. O resultado fica num transiente do administrador.
	 */
	public static function registo(): void {
		$id = isset( $_POST['registo'] ) ? absint( $_POST['registo'] ) : 0;
		self::check( 'condu_admin_registo_' . $id );
		$op      = isset( $_POST['operacao'] ) ? sanitize_key( $_POST['operacao'] ) : '';
		$r       = Registos::operar( $id, $op );
		$classes = array(
			'sucesso' => 'success',
			'aviso'   => 'warning',
		);
		set_transient( 'condu_admin_registo_' . get_current_user_id(), array( $classes[ $r[0] ] ?? 'error', $r[1] ), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=condu-empresas&registo=1#condu-registos' ) );
		exit;
	}

	/**
	 * Estado das notificações push: aparelhos, fila, WP-Cron e último envio.
	 * Serve para perceber, sem acesso ao servidor, onde um aviso ficou parado.
	 */
	private static function push_diagnostico(): void {
		$d     = Push::diagnostico();
		$linha = static function ( $l ): string {
			if ( ! is_array( $l ) || empty( $l['quando'] ) ) {
				return 'nenhum';
			}
			$codigo = (int) $l['codigo'];
			$txt    = wp_date( 'd/m/Y H:i:s', (int) $l['quando'] ) . ', ' . ( $l['host'] ?: 'serviço desconhecido' ) . ', ' . ( $codigo ? 'HTTP ' . $codigo : 'sem resposta' );
			return $txt . ( '' !== (string) $l['motivo'] ? ' (' . $l['motivo'] . ')' : '' );
		};
		if ( $d['proxima'] ) {
			$atraso  = time() - $d['proxima'];
			$proxima = wp_date( 'd/m/Y H:i:s', $d['proxima'] ) . ( $atraso > 120 ? ' (atrasada ' . human_time_diff( $d['proxima'] ) . ': o WP-Cron pode não estar a correr)' : '' );
		} else {
			$proxima = 'nenhuma agendada';
		}
		echo '<ul style="margin:8px 0 0 18px;list-style:disc">';
		echo '<li>Aparelhos com notificações: <strong>' . esc_html( (string) $d['subscricoes'] ) . '</strong>, de ' . esc_html( (string) $d['contas'] ) . ' contas</li>';
		echo '<li>Avisos à espera de envio: <strong>' . esc_html( (string) $d['fila'] ) . '</strong>; próxima corrida da tarefa: ' . esc_html( $proxima ) . ( $d['sem_cron'] ? ' <strong>(DISABLE_WP_CRON está ligado)</strong>' : '' ) . '</li>';
		echo '<li>Entregues: ' . esc_html( (string) ( $d['estado']['entregues'] ?? 0 ) ) . '; recusados ou falhados: ' . esc_html( (string) ( $d['estado']['falhas'] ?? 0 ) ) . '</li>';
		echo '<li>Último envio: ' . esc_html( $linha( $d['estado']['ultimo'] ?? null ) ) . '</li>';
		echo '<li>Última falha: ' . esc_html( $linha( $d['estado']['ultimo_erro'] ?? null ) ) . '</li>';
		echo '</ul>';
		echo '<p class="description">Para confirmar os aparelhos de uma pessoa, use «Enviar notificação de teste», mais abaixo nesta página. As falhas ficam também em WooCommerce › Estado › Registos (origem condu).</p>';
	}

	/**
	 * Envia uma notificação de teste para todos os aparelhos de uma conta e
	 * guarda o resultado, aparelho a aparelho, num transiente do administrador.
	 */
	public static function push_testar(): void {
		self::check( 'condu_admin_push_testar' );
		$quem = isset( $_POST['conta'] ) ? sanitize_text_field( wp_unslash( $_POST['conta'] ) ) : '';
		$u    = is_email( $quem ) ? get_user_by( 'email', $quem ) : get_user_by( 'login', $quem );
		if ( ! $u ) {
			$r = array( 'erro' => 'Não há nenhuma conta com esse email ou nome de utilizador.' );
		} elseif ( ! Push::ativa() ) {
			$r = array( 'erro' => 'As notificações estão desligadas (ou falta o OpenSSL com curvas elípticas).' );
		} else {
			$r = array(
				'conta'     => $u->user_email,
				'aparelhos' => Push::testar_conta( (int) $u->ID ),
			);
		}
		set_transient( 'condu_push_teste_' . get_current_user_id(), $r, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=condu&push_teste=1#condu-push-teste' ) );
		exit;
	}

	/** Formulário e resultado do teste de notificações por conta. */
	private static function push_teste_html(): void {
		echo '<h2 id="condu-push-teste">Notificações push: teste</h2>';
		echo '<p>Envia já uma notificação de teste («As notificações do CONDU estão a funcionar neste aparelho.») para todos os aparelhos onde uma conta ativou as notificações, e mostra a resposta do serviço de push de cada um. O texto não tem dados de ninguém.</p>';
		if ( isset( $_GET['push_teste'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$r = get_transient( 'condu_push_teste_' . get_current_user_id() );
			delete_transient( 'condu_push_teste_' . get_current_user_id() );
			if ( is_array( $r ) && isset( $r['erro'] ) ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $r['erro'] ) . '</p></div>';
			} elseif ( is_array( $r ) && empty( $r['aparelhos'] ) ) {
				echo '<div class="notice notice-warning inline"><p>A conta ' . esc_html( (string) $r['conta'] ) . ' não tem nenhum aparelho com as notificações ativas. A pessoa tem de as ativar no cartão «Notificações» (Definições da empresa ou Perfil do condómino), dentro da app.</p></div>';
			} elseif ( is_array( $r ) ) {
				echo '<div class="notice notice-info inline"><p><strong>' . esc_html( (string) $r['conta'] ) . '</strong></p><ul style="margin-left:18px;list-style:disc">';
				foreach ( $r['aparelhos'] as $a ) {
					echo '<li>' . ( $a['ok'] ? '✓ ' : '✗ ' ) . esc_html( $a['servico'] . ', ativado ou confirmado a ' . condu_date( $a['quando'], true ) . ': ' . $a['mensagem'] ) . '</li>';
				}
				echo '</ul></div>';
			}
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'condu_admin_push_testar' );
		echo '<input type="hidden" name="action" value="condu_admin_push_testar">';
		echo '<p><label for="condu-push-conta">Email ou nome de utilizador da conta</label><br><input type="text" class="regular-text" id="condu-push-conta" name="conta" required autocomplete="off"></p>';
		submit_button( 'Enviar notificação de teste', 'secondary', 'submit', false );
		echo '</form>';
	}

	public static function diario(): void {
		self::check( 'condu_admin_diario' );
		$r = Quotas::diario();
		wp_safe_redirect( admin_url( 'admin.php?page=condu&diario=' . rawurlencode( wp_json_encode( $r ) ) ) );
		exit;
	}

	/**
	 * Testa as chaves e a ligação ao Stripe (GET balance). O resultado fica num
	 * transiente do utilizador durante 5 minutos, para não passar no URL.
	 */
	public static function stripe_testar(): void {
		self::check( 'condu_admin_stripe_testar' );
		set_transient( 'condu_stripe_teste_' . get_current_user_id(), Stripe::testar_ligacao(), 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=condu&stripe_teste=1' ) );
		exit;
	}

	private static function mask( string $v ): string {
		return $v ? substr( $v, 0, 8 ) . str_repeat( '•', 8 ) . substr( $v, -4 ) : '';
	}

	public static function page_definicoes(): void {
		$s = condu_settings();
		echo '<div class="wrap condu-admin"><h1>CONDU · definições</h1>';
		if ( isset( $_GET['guardado'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Definições guardadas.</p></div>';
		}
		if ( isset( $_GET['diario'] ) ) { // phpcs:ignore
			$r = json_decode( sanitize_text_field( wp_unslash( $_GET['diario'] ) ), true ); // phpcs:ignore
			if ( is_array( $r ) ) {
				$itens = array(
					'canais'    => 'Mudanças de canal aplicadas',
					'emitidas'  => 'Quotas emitidas',
					'atraso'    => 'Quotas marcadas em atraso',
					'alertas'   => 'Alertas de dívida perto dos 90 dias',
					'ignorados' => 'Condomínios ignorados (empresa em consulta ou cancelada)',
					'registos'  => 'Registos de empresa por confirmar apagados (ligação expirada)',
					'lembretes' => 'Lembretes por notificação postos na fila (só na primeira corrida do dia)',
					'stripe'    => 'Pagamentos online atualizados pelo Stripe',
				);
				echo '<div class="notice notice-info"><p>Tarefas diárias executadas.</p><ul>';
				foreach ( $itens as $k => $rotulo ) {
					if ( isset( $r[ $k ] ) ) {
						echo '<li>' . esc_html( $rotulo ) . ': ' . (int) $r[ $k ] . '</li>';
					}
				}
				echo '</ul></div>';
			}
		}
		if ( isset( $_GET['stripe_teste'] ) ) { // phpcs:ignore
			$teste = get_transient( 'condu_stripe_teste_' . get_current_user_id() );
			delete_transient( 'condu_stripe_teste_' . get_current_user_id() );
			if ( is_array( $teste ) && 2 === count( $teste ) ) {
				$classes = array(
					'sucesso' => 'success',
					'aviso'   => 'warning',
					'erro'    => 'error',
				);
				echo '<div class="notice notice-' . esc_attr( $classes[ $teste[0] ] ?? 'info' ) . '"><p><strong>Teste da ligação ao Stripe.</strong> ' . esc_html( (string) $teste[1] ) . '</p></div>';
			}
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'condu_admin_definicoes' );
		echo '<input type="hidden" name="action" value="condu_admin_definicoes">';

		echo '<h2>Stripe</h2><table class="form-table"><tr><th>Modo</th><td>';
		foreach ( array( 'teste' => 'Teste (sandbox)', 'real' => 'Produção' ) as $k => $l ) {
			echo '<label style="margin-right:16px"><input type="radio" name="stripe_modo" value="' . esc_attr( $k ) . '"' . checked( $s['stripe_modo'], $k, false ) . '> ' . esc_html( $l ) . '</label>';
		}
		echo '<p class="description">Em modo de teste use os cartões da documentação do Stripe, por exemplo 4242 4242 4242 4242 com qualquer data futura e qualquer CVC. Sem conta ligada, o condomínio cobra na conta da plataforma, só para testar o fluxo.</p></td></tr>';
		$campos = array(
			'stripe_pk_teste'    => 'Chave publicável de teste (pk_test_…)',
			'stripe_sk_teste'    => 'Chave secreta de teste (sk_test_…)',
			'stripe_whsec_teste' => 'Segredo do webhook de teste (whsec_…)',
			'stripe_pk_real'     => 'Chave publicável de produção (pk_live_…)',
			'stripe_sk_real'     => 'Chave secreta de produção (sk_live_…)',
			'stripe_whsec_real'  => 'Segredo do webhook de produção (whsec_…)',
		);
		foreach ( $campos as $k => $l ) {
			$secret = false === strpos( $k, '_pk_' );
			$val    = $secret ? self::mask( (string) $s[ $k ] ) : (string) $s[ $k ];
			echo '<tr><th><label for="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</label></th><td><input class="regular-text code" type="text" autocomplete="off" id="' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $val ) . '">';
			if ( $secret && $s[ $k ] ) {
				echo ' <label><input type="checkbox" name="' . esc_attr( $k ) . '_limpar" value="1"> apagar</label>';
			}
			echo '</td></tr>';
		}
		echo '<tr><th>Meios de pagamento</th><td>';
		foreach ( Stripe::MEIOS as $k => $l ) {
			list( $pct, $fixo ) = Stripe::TARIFAS[ $k ];
			echo '<label style="display:block"><input type="checkbox" name="meios_pagamento[]" value="' . esc_attr( $k ) . '"' . checked( in_array( $k, (array) $s['meios_pagamento'], true ), true, false ) . '> ' . esc_html( $l ) . ' <span class="description">(' . esc_html( ( $pct ? number_format( $pct, 2, ',', '' ) . ' % + ' : '' ) . number_format( $fixo, 2, ',', '' ) . ' €' ) . ')</span></label>';
		}
		echo '<p class="description">Multibanco e débito direto SEPA têm de estar ativos no painel do Stripe da conta onde se cobra.</p></td></tr>';
		echo '<tr><th>Endereço do webhook</th><td><code>' . esc_html( rest_url( 'condu/v1/stripe' ) ) . '</code><p class="description">Eventos: checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, checkout.session.expired. Para contas ligadas, crie o webhook como «Connected accounts».</p></td></tr>';
		echo '</table>';

		echo '<h2>Modelo de negócio</h2><table class="form-table">';
		$num = array(
			'comissao_pct'          => array( 'Comissão sobre quotas pagas online (%)', '' ),
			'minimo_mensal'         => array( 'Mínimo mensal por empresa (€)', '' ),
			'experiencia_dias'      => array( 'Dias de experiência', '' ),
			'preco_digital'         => array( 'Preço de referência, regime digital (€/fração)', 'Simulador' ),
			'preco_hibrido_digital' => array( 'Preço de referência, híbrido digital (€/fração)', 'Simulador' ),
			'preco_presencial'      => array( 'Preço de referência, presencial (€/fração)', 'Simulador' ),
			'ias'                   => array( 'Valor do IAS (€)', 'Atualize em janeiro, conforme a portaria anual.' ),
		);
		foreach ( $num as $k => $l ) {
			echo '<tr><th><label for="' . esc_attr( $k ) . '">' . esc_html( $l[0] ) . '</label></th><td><input type="text" inputmode="decimal" id="' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $s[ $k ] ) . '" class="small-text"> <span class="description">' . esc_html( $l[1] ) . '</span></td></tr>';
		}
		echo '<tr><th>Escalões</th><td>Da 1.ª à 500.ª fração: 0,30 €. Da 501.ª à 2 000.ª: 0,20 €. A partir da 2 001.ª: 0,15 €.<p class="description">Definidos no código; cada escalão aplica-se só às frações que nele cabem.</p></td></tr>';
		echo '<tr><th><label for="pagina_termos">Página dos termos de utilização</label></th><td>';
		wp_dropdown_pages(
			array(
				'name'              => 'pagina_termos',
				'id'                => 'pagina_termos',
				'selected'          => (int) $s['pagina_termos'],
				'show_option_none'  => '— Nenhuma —',
				'option_none_value' => '0',
				'post_status'       => array( 'publish' ),
			)
		);
		$priv = get_privacy_policy_url();
		echo '<p class="description">Ligada na caixa de aceitação do registo de empresa, junto da política de privacidade. ';
		if ( $priv ) {
			echo 'Política de privacidade atual: <a href="' . esc_url( $priv ) . '">' . esc_html( $priv ) . '</a>. ';
		} else {
			echo 'Ainda não há política de privacidade publicada. ';
		}
		echo 'A política escolhe-se em <a href="' . esc_url( admin_url( 'options-privacy.php' ) ) . '">Definições › Privacidade</a>.</p></td></tr>';
		echo '<tr><th>Fontes locais</th><td><label><input type="checkbox" name="carregar_fontes" value="1"' . checked( (bool) $s['carregar_fontes'], true, false ) . '> Carregar Plus Jakarta Sans e Inter a partir do plugin (sem pedidos a servidores externos)</label></td></tr>';
		echo '</table>';

		echo '<h2 id="condu-entrada">Entrada</h2><table class="form-table">';
		if ( isset( $_GET['google'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<tr><td colspan="2"><div class="notice notice-error inline"><p>O Client ID do Google não foi guardado: tem de terminar em .apps.googleusercontent.com. O valor anterior manteve-se.</p></div></td></tr>';
		}
		echo '<tr><th><label for="google_client_id">Client ID do Google</label></th><td><input class="large-text code" type="text" autocomplete="off" id="google_client_id" name="google_client_id" value="' . esc_attr( (string) $s['google_client_id'] ) . '" placeholder="…apps.googleusercontent.com">';
		echo '<p class="description">Mostra os botões do Google na entrada, no registo de empresa, no convite e no perfil. Vazio, os botões não aparecem. O Client ID é público; não há segredo do cliente a guardar. Na Google Cloud Console: ecrã de consentimento externo e publicado, com os âmbitos openid, email e profile; cliente do tipo «Aplicação Web» com a origem JavaScript <code>' . esc_html( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) . '</code>. As contas de administração do sítio nunca entram pelo Google.</p></td></tr>';
		echo '<tr><th>Código por email</th><td><label><input type="checkbox" name="codigo_email" value="1"' . checked( (bool) $s['codigo_email'], true, false ) . '> Pedir um código de 6 algarismos, enviado por email, quando uma empresa ou um condómino entra com a palavra-passe</label>';
		echo '<p class="description"><strong>O envio de email tem de estar a funcionar.</strong> Se o servidor não enviar correio, nenhuma empresa nem nenhum condómino consegue entrar com a palavra-passe (a entrada com o Google continua a funcionar). Os administradores do sítio não recebem o código.</p></td></tr>';
		echo '<tr><th>App (PWA)</th><td><label><input type="checkbox" name="app" value="1"' . checked( (bool) $s['app'], true, false ) . '> Deixar instalar o CONDU como app no telemóvel e no computador</label>';
		echo '<p class="description">A app abre a área CONDU sem a barra do browser. Guarda no aparelho só o CSS, o JavaScript e as fontes do CONDU, nunca as páginas da área. Desligada, a app deixa de se poder instalar e os browsers onde já estava instalada apagam essa cache na visita seguinte.</p></td></tr>';
		echo '<tr><th>Notificações</th><td><label><input type="checkbox" name="notificacoes" value="1"' . checked( (bool) $s['notificacoes'], true, false ) . '> Deixar ativar notificações push na app (quotas, ocorrências, convocatórias, mural e mensagens)</label>';
		echo '<p class="description">Cada pessoa ativa as notificações nas Definições ou no Perfil e escolhe os tipos. Os avisos não levam valores nem nomes, porque aparecem no ecrã bloqueado. Precisam da app ligada.';
		if ( ! Push::disponivel() ) {
			echo ' <strong>O PHP deste servidor não tem o OpenSSL com curvas elípticas: as notificações não funcionam.</strong>';
		}
		echo '</p>';
		self::push_diagnostico();
		echo '</td></tr>';
		echo '</table>';
		submit_button( 'Guardar definições' );
		echo '</form>';

		self::guia_stripe();

		echo '<h2>Tarefas diárias</h2><p>Correm uma vez por dia: aplicar mudanças de canal, emitir quotas do mês, marcar atrasos, enviar lembretes, avisar dívidas perto dos 90 dias, faturar o mês anterior, terminar experiências e apagar os registos de empresa por confirmar com a ligação expirada. A emissão, os lembretes e os alertas só correm nos condomínios de empresas em experiência ou ativas.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'condu_admin_diario' );
		echo '<input type="hidden" name="action" value="condu_admin_diario">';
		submit_button( 'Executar agora', 'secondary' );
		echo '</form>';
		if ( Push::ativa() ) {
			self::push_teste_html();
		}
		echo '<p>Páginas: <a href="' . esc_url( condu_url() ) . '">Área CONDU</a></p></div>';
	}

	/**
	 * Botão de teste da ligação e guia para preparar o Stripe em modo de teste.
	 */
	private static function guia_stripe(): void {
		$webhook = rest_url( 'condu/v1/stripe' );
		echo '<h2>Testar o Stripe</h2>';
		echo '<p>Confirma que as chaves guardadas são aceites e que o servidor consegue chegar a <code>api.stripe.com</code>. Guarde as definições antes de testar.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'condu_admin_stripe_testar' );
		echo '<input type="hidden" name="action" value="condu_admin_stripe_testar">';
		submit_button( 'Testar ligação ao Stripe', 'secondary', 'submit', false );
		echo '</form>';

		echo '<h3>Preparar o modo de teste (uma única vez)</h3><ol>';
		echo '<li>Criar uma conta Stripe gratuita com país Portugal e abrir uma sandbox. Convidar os colegas do grupo para a sandbox, em vez de partilhar as chaves.</li>';
		echo '<li>Na sandbox, iniciar o Connect como plataforma. Se, no perfil de plataforma, a plataforma aceitar a responsabilidade pelas perdas, «Criar conta de teste» cria contas já verificadas; se o risco ficar com o Stripe, o CONDU abre o formulário de ativação do Stripe, onde se usam os dados de teste.</li>';
		echo '<li>Nos métodos de pagamento da sandbox, ativar o Multibanco e o débito direto SEPA.</li>';
		echo '<li>Copiar a chave publicável (<code>pk_test_…</code>) e a chave secreta (<code>sk_test_…</code>) para os campos acima, guardar e carregar em «Testar ligação ao Stripe».</li>';
		echo '<li>No separador Definições de cada condomínio, usar «Criar conta de teste» e ativar os pagamentos online com a referência da ata.</li>';
		echo '<li>Opcional, para receber webhooks: numa máquina dentro da rede da faculdade, correr <code>' . esc_html( 'stripe listen --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired --forward-to "' . $webhook . '" --forward-connect-to "' . $webhook . '"' ) . '</code> e copiar o <code>whsec_…</code> apresentado para o segredo do webhook de teste. Sem isto, os pagamentos confirmam-se no regresso do Checkout, no botão «Verificar estado» e na tarefa diária.</li>';
		echo '</ol>';

		echo '<h3>Dados de teste</h3><ul>';
		echo '<li>Cartão aceite: <code>4242 4242 4242 4242</code>, com qualquer data futura e qualquer CVC.</li>';
		echo '<li>Cartão com autenticação 3D Secure: <code>4000 0025 0000 3155</code>.</li>';
		echo '<li>Cartão recusado: <code>4000 0000 0000 0002</code>.</li>';
		echo '<li>Débito direto SEPA: o IBAN <code>PT50000201231234567890154</code> é aceite e o <code>PT23000201231234567890155</code> falha.</li>';
		echo '<li>Multibanco: o resultado depende do email escrito no Checkout. Um email com <code>succeed_immediately</code> antes do @ (por exemplo, <code>teste.succeed_immediately@example.com</code>) fica pago em segundos; com <code>expire_immediately</code> expira; qualquer outro email fica pago ao fim de cerca de 3 minutos.</li>';
		echo '</ul>';
	}

	public static function page_empresas(): void {
		echo '<div class="wrap condu-admin"><h1>Empresas</h1><table class="widefat striped"><thead><tr><th>Empresa</th><th>NIF</th><th>Condomínios</th><th>Frações ativas</th><th>Subscrição</th><th>Estado</th><th>Experiência até</th><th><span class="screen-reader-text">Ações</span></th></tr></thead><tbody>';
		$rows = Db::where( 'empresas', array(), 'criado_em DESC' );
		if ( ! $rows ) {
			echo '<tr><td colspan="8">Ainda não há empresas registadas.</td></tr>';
		}
		// Totais com um número fixo de consultas, como no painel da plataforma.
		$totais = Billing::totais_por_empresa( $rows, substr( condu_today(), 0, 7 ) );
		foreach ( $rows as $e ) {
			$t = $totais[ (int) $e->id ];
			$n = $t['fracoes'];
			echo '<tr><td><strong>' . esc_html( $e->nome ) . '</strong><br><span class="description">' . esc_html( $e->email ) . '</span></td><td>' . esc_html( $e->nif ) . '</td><td>' . (int) $t['condominios'] . '</td><td>' . (int) $n . '</td><td>' . esc_html( condu_money( Billing::subscricao( $n ) ) ) . ' / mês</td><td>' . esc_html( $e->estado ) . '</td><td>' . esc_html( condu_date( $e->trial_ends ) ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;gap:4px">';
			wp_nonce_field( 'condu_admin_empresa' );
			echo '<input type="hidden" name="action" value="condu_admin_empresa"><input type="hidden" name="empresa" value="' . (int) $e->id . '"><select name="estado">';
			foreach ( array_keys( Empresas::ESTADOS ) as $st ) {
				echo '<option value="' . esc_attr( $st ) . '"' . selected( $e->estado, $st, false ) . '>' . esc_html( $st ) . '</option>';
			}
			echo '</select><button class="button">Alterar</button></form></td></tr>';
		}
		echo '</tbody></table>';
		self::registos_pendentes();
		echo '</div>';
	}

	/**
	 * Registos de empresa por confirmar (RN01). Sem SMTP, o mail() do servidor
	 * pode não entregar a ligação de confirmação: daqui o administrador reenvia,
	 * ativa sem email ou apaga.
	 */
	private static function registos_pendentes(): void {
		echo '<h2 id="condu-registos">Registos por confirmar</h2>';
		if ( isset( $_GET['registo'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$k   = 'condu_admin_registo_' . get_current_user_id();
			$res = get_transient( $k );
			delete_transient( $k );
			if ( is_array( $res ) && 2 === count( $res ) ) {
				echo '<div class="notice notice-' . esc_attr( in_array( $res[0], array( 'success', 'warning' ), true ) ? $res[0] : 'error' ) . '"><p>' . esc_html( (string) $res[1] ) . '</p></div>';
			}
		}
		echo '<p>Empresas que preencheram o registo mas ainda não abriram a ligação de confirmação enviada por email. A ligação vale 24 horas; a tarefa diária apaga os registos expirados. Se o servidor não enviar correio, use «Ativar sem email» depois de confirmar por outra via que o email pertence à empresa. A conta ativada assim não fica com nenhuma palavra-passe escolhida no registo: o responsável define-a com a ligação enviada para o email da empresa ou em «Recuperar a palavra-passe».</p>';
		echo '<table class="widefat striped"><thead><tr><th>Email</th><th>Empresa</th><th>NIF</th><th>Origem</th><th>Criado em</th><th>Expira em</th><th>Envios</th><th><span class="screen-reader-text">Ações</span></th></tr></thead><tbody>';
		$rows = Registos::pendentes();
		if ( ! $rows ) {
			echo '<tr><td colspan="8">Não há registos por confirmar.</td></tr>';
		}
		$agora = condu_now();
		foreach ( $rows as $p ) {
			$d        = Registos::dados( $p );
			$expirado = (string) $p->expira_em <= $agora;
			echo '<tr><td>' . esc_html( $d['email'] ) . '</td><td><strong>' . esc_html( '' !== $d['nome'] ? $d['nome'] : 'Por preencher' ) . '</strong><br><span class="description">' . esc_html( $d['responsavel'] ) . '</span></td><td>' . esc_html( $d['nif'] ) . '</td><td>' . esc_html( Registos::ORIGENS[ $d['origem'] ] ?? $d['origem'] ) . '</td><td>' . esc_html( condu_date( $p->criado_em, true ) ) . '</td><td>' . esc_html( condu_date( $p->expira_em, true ) ) . ( $expirado ? ' <span class="description">(expirado)</span>' : '' ) . '</td><td>' . (int) $p->envios . '</td><td>';
			$ops = array(
				'reenviar' => array( 'Reenviar email', 'button', '' ),
				'ativar'   => array( 'Ativar sem email', 'button', 'Criar a conta desta empresa sem confirmação do email?' ),
				'apagar'   => array( 'Apagar', 'button-link-delete', 'Apagar este registo por confirmar? A ligação enviada deixa de valer.' ),
			);
			if ( Registos::e_google( $p ) ) {
				// Começado com o Google: conclui-se no próprio registo; só se apaga.
				unset( $ops['reenviar'], $ops['ativar'] );
			}
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:flex;flex-wrap:wrap;gap:4px;align-items:center">';
			wp_nonce_field( 'condu_admin_registo_' . (int) $p->id );
			echo '<input type="hidden" name="action" value="condu_admin_registo"><input type="hidden" name="registo" value="' . (int) $p->id . '">';
			foreach ( $ops as $op => $o ) {
				$conf = $o[2] ? ' onclick="return window.confirm(' . esc_attr( wp_json_encode( $o[2] ) ) . ');"' : '';
				echo '<button type="submit" name="operacao" value="' . esc_attr( $op ) . '" class="' . esc_attr( 'button' === $o[1] ? 'button' : 'button ' . $o[1] ) . '"' . $conf . '>' . esc_html( $o[0] ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</form></td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function page_faturacao(): void {
		echo '<div class="wrap condu-admin"><h1>Faturação</h1><p>Faturas mensais emitidas a cada empresa: subscrição por frações ativas e comissão de 0,5 % sobre as quotas pagas online.</p><table class="widefat striped"><thead><tr><th>Período</th><th>Empresa</th><th>Frações</th><th>Subscrição</th><th>Comissão</th><th>Total</th><th>Estado</th></tr></thead><tbody>';
		$rows = Db::where( 'faturas', array(), 'periodo DESC, id DESC', 200 );
		if ( ! $rows ) {
			echo '<tr><td colspan="7">Sem faturas.</td></tr>';
		}
		// Nomes das empresas numa só consulta, em vez de uma por fatura.
		$ids   = array_values( array_unique( array_map( static fn( $f ) => (int) $f->empresa_id, $rows ) ) );
		$nomes = array();
		foreach ( Db::where( 'empresas', array( 'id' => $ids ) ) as $e ) {
			$nomes[ (int) $e->id ] = (string) $e->nome;
		}
		foreach ( $rows as $f ) {
			echo '<tr><td>' . esc_html( $f->periodo ) . '</td><td>' . esc_html( $nomes[ (int) $f->empresa_id ] ?? '—' ) . '</td><td>' . (int) $f->fracoes_ativas . '</td><td>' . esc_html( condu_money( $f->valor_subscricao ) ) . '</td><td>' . esc_html( condu_money( $f->valor_comissao ) ) . '</td><td><strong>' . esc_html( condu_money( $f->valor_total ) ) . '</strong></td><td>' . esc_html( $f->estado ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}
}
