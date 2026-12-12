<?php
/**
 * Emissão de quotas, cobrança e pagamentos registados à mão.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Condominios;
use Condu\Db;
use Condu\Documentos;
use Condu\Frontend;
use Condu\Quotas;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$cid      = (int) $cond->id;
$periodos = array();
foreach ( Quotas::periodos( $cid ) as $per ) {
	$periodos[ $per ] = Stripe::periodo_legivel( $per );
}
$atual = substr( condu_today(), 0, 7 );
$sel   = isset( $_GET['periodo'] ) && preg_match( '/^\d{4}-\d{2}$/', sanitize_text_field( wp_unslash( $_GET['periodo'] ) ) ) ? sanitize_text_field( wp_unslash( $_GET['periodo'] ) ) : ( array_key_first( $periodos ) ?: $atual ); // phpcs:ignore
$quotas = Db::where( 'quotas', array( 'condominio_id' => $cid, 'periodo' => $sel ), 'fracao_id ASC' );
$online = Stripe::disponivel( $cond );
?>
<div class="condu-grid condu-grid--2">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'euro', 20 ); // phpcs:ignore ?>Emitir quotas</h2>
		<?php if ( (float) $cond->orcamento_anual <= 0 ) : ?>
			<?php echo condu_alert( 'aviso', 'Falta o orçamento anual', 'Indique o orçamento aprovado em Definições para calcular as quotas.' ); // phpcs:ignore ?>
		<?php else : ?>
			<p class="condu-small">Orçamento anual de <?php echo esc_html( condu_money( $cond->orcamento_anual ) ); ?>, repartido <?php echo 'igual' === $cond->reparticao ? 'em partes iguais' : 'por permilagem'; ?>, mais <?php echo esc_html( number_format( max( 10, (float) $cond->fcr_pct ), 1, ',', '' ) ); ?> % para o fundo comum de reserva. Vencimento no dia <?php echo (int) $cond->dia_vencimento; ?>. A emissão do mês corre também de forma automática no dia 1.</p>
			<?php if ( $rw ) : ?>
				<?php echo condu_form_open( 'quotas_emitir', array( 'c' => $cid ) ); // phpcs:ignore ?>
					<?php echo condu_field( array( 'name' => 'periodo', 'label' => 'Mês', 'type' => 'month', 'value' => $atual, 'required' => true ) ); // phpcs:ignore ?>
					<div class="condu-actions"><?php echo condu_button( 'Emitir', 'primario', array( 'icon' => 'euro' ) ); // phpcs:ignore ?></div>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'cartao', 20 ); // phpcs:ignore ?>Pagamentos online</h2>
		<?php if ( $online ) : ?>
			<?php echo condu_alert( 'sucesso', 'Ativos', 'Aprovados na ' . $cond->pagamentos_online_ata . '. Os condóminos digitais podem pagar com cartão, débito direto ou referência Multibanco.' ); // phpcs:ignore ?>
			<?php if ( Stripe::teste() ) : ?>
				<p class="condu-small condu-muted">Modo de teste do Stripe: use o cartão 4242 4242 4242 4242, qualquer data futura e qualquer CVC.</p>
			<?php endif; ?>
		<?php else : ?>
			<p class="condu-small">Desativados. Ative-os em Definições depois de aprovados em assembleia. Até lá, registe aqui as transferências e os pagamentos ao balcão.</p>
		<?php endif; ?>
	</div>
</div>

<div class="condu-card">
	<div class="condu-card__head">
		<h2 class="condu-h5"><?php echo condu_icon( 'calendario', 20 ); // phpcs:ignore ?>Quotas de <?php echo esc_html( Stripe::periodo_legivel( $sel ) ); ?></h2>
		<?php if ( $periodos ) : ?>
			<form method="get" class="condu-inline">
				<?php foreach ( array( 'vista' => 'condominio', 'c' => $cid, 'tab' => 'quotas' ) as $k => $v ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( (string) $v ); ?>">
				<?php endforeach; ?>
				<?php
				$page_id = (int) condu_settings()['pagina_area'];
				if ( $page_id && ! get_option( 'permalink_structure' ) ) {
					echo '<input type="hidden" name="page_id" value="' . (int) $page_id . '">';
				}
				echo condu_field( array( 'name' => 'periodo', 'label' => 'Mês', 'type' => 'select', 'options' => $periodos, 'value' => $sel, 'attrs' => array( 'data-autosubmit' => '1' ) ) ); // phpcs:ignore
				?>
				<noscript><?php echo condu_button( 'Ver', 'fantasma' ); // phpcs:ignore ?></noscript>
			</form>
		<?php endif; ?>
	</div>
	<?php
	/*
	 * Frações, condóminos e pagamentos do mês carregados de uma vez, em mapas por
	 * id, em vez de várias consultas por linha (limite de 128 MB e 30 s).
	 */
	$fr_map  = array();
	foreach ( Condominios::fracoes( $cid, false ) as $f ) {
		$fr_map[ (int) $f->id ] = $f;
	}
	$cd_map  = Condominios::condominos_atuais( array_map( static fn( $q ) => (int) $q->fracao_id, $quotas ) );
	$pag_map = array();
	$pg_map  = array();
	$rec_map = array();
	$qids    = array_map( static fn( $q ) => (int) $q->id, $quotas );
	foreach ( $qids ? Db::where( 'pagamentos', array( 'quota_id' => $qids ), 'id ASC' ) : array() as $p ) {
		$pag_map[ (int) $p->quota_id ][] = $p;
		if ( 'confirmado' === $p->estado ) {
			$pg_map[ (int) $p->quota_id ] = ( $pg_map[ (int) $p->quota_id ] ?? 0 ) + (float) $p->valor;
			if ( (int) $p->documento_id > 0 ) {
				$rec_map[ (int) $p->quota_id ] = (int) $p->documento_id;
			}
		}
	}
	$rows = array();
	foreach ( $quotas as $q ) {
		$f      = $fr_map[ (int) $q->fracao_id ] ?? null;
		$cd     = $cd_map[ (int) $q->fracao_id ] ?? null;
		$pago   = round( $pg_map[ (int) $q->id ] ?? 0, 2 );
		$div    = Quotas::divida_quota( $q, $pago );
		$pags   = $pag_map[ (int) $q->id ] ?? array();
		$meios  = array();
		$anular = '';
		foreach ( $pags as $p ) {
			if ( in_array( $p->estado, array( 'confirmado', 'processamento' ), true ) ) {
				$meios[] = esc_html( Quotas::MEIOS[ $p->meio ] ?? $p->meio ) . ' <span class="condu-small condu-muted">' . esc_html( condu_money( $p->valor ) ) . '</span>' . ( 'processamento' === $p->estado ? ' ' . condu_badge( 'processamento' ) : '' );
			}
			// Só os pagamentos registados à mão se anulam aqui; os do Stripe só o Stripe confirma (RN15).
			if ( $rw && 'manual' === $p->origem && 'confirmado' === $p->estado ) {
				$anular .= condu_form_open( 'pagamento_anular', array( 'c' => $cid, 'pagamento' => $p->id ) ) . condu_button( 'Anular pagamento de ' . condu_money( $p->valor ), 'fantasma', array( 'icon' => 'fechar', 'data-confirm' => 'Anular o pagamento de ' . condu_money( $p->valor ) . ' registado a ' . condu_date( $p->criado_em ) . '? A quota volta a ficar por pagar e o recibo, se existir, fica anulado.' ) ) . '</form>';
			}
		}
		$acoes = '';
		if ( isset( $rec_map[ (int) $q->id ] ) ) {
			$acoes .= condu_button( 'Recibo', 'fantasma', array( 'icon' => 'documento', 'href' => Documentos::url( $rec_map[ (int) $q->id ] ), 'target' => '_blank', 'rel' => 'noopener', 'data-condu-ver' => 'html', 'data-condu-titulo' => 'Recibo' ) );
		}
		if ( $rw && $div > 0 && 'anulada' !== $q->estado ) {
			$acoes .= '<details class="condu-disclosure condu-disclosure--inline"><summary>Registar pagamento</summary>' . condu_form_open( 'pagamento_manual', array( 'c' => $cid, 'quota' => $q->id ) )
				. condu_field( array( 'name' => 'valor', 'label' => 'Valor (€)', 'value' => number_format( $div, 2, ',', '' ), 'sufixo' => '€', 'help' => 'No máximo ' . condu_money( $div ) . ', o valor em dívida.', 'attrs' => array( 'inputmode' => 'decimal' ) ) )
				. condu_field( array( 'name' => 'meio', 'label' => 'Meio', 'type' => 'select', 'options' => array( 'transferencia' => 'Transferência', 'balcao' => 'Balcão', 'numerario' => 'Numerário', 'cheque' => 'Cheque' ) ) )
				. condu_field( array( 'name' => 'adiantado', 'label' => 'Pagamento adiantado', 'type' => 'checkbox', 'help' => 'Marque para aceitar um valor acima da dívida da quota.' ) )
				. condu_button( 'Registar', 'secundario', array( 'icon' => 'visto' ) ) . '</form></details>';
			if ( $pago <= 0 ) {
				$acoes .= condu_form_open( 'quota_anular', array( 'c' => $cid, 'quota' => $q->id ) ) . condu_button( 'Anular', 'fantasma', array( 'icon' => 'fechar', 'data-confirm' => 'Anular esta quota?' ) ) . '</form>';
			}
		}
		$acoes .= $anular;
		$rows[] = array(
			esc_html( $f ? $f->designacao : '—' ),
			esc_html( $cd ? $cd->nome : '—' ),
			esc_html( condu_money( $q->valor_total ) ) . '<br><span class="condu-small condu-muted">FCR ' . esc_html( condu_money( $q->valor_fcr ) ) . '</span>',
			esc_html( condu_date( $q->vencimento ) ),
			condu_badge( $q->estado ),
			implode( ', ', $meios ) ?: '—',
			$acoes,
		);
	}
	echo Frontend::table( array( 'Fração', 'Condómino', 'Valor', 'Vencimento', 'Estado', 'Pagamentos', 'Ações' ), $rows, 'Não há quotas emitidas neste mês.', array( 'num' => array( 2 ), 'ilustracao' => 'quotas' ) ); // phpcs:ignore
	?>
</div>
