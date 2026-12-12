<?php
/**
 * Conta corrente da fração e pagamento online.
 *
 * @package Condu
 * @var object $cond
 * @var array  $fracoes
 */

use Condu\Access;
use Condu\Db;
use Condu\Documentos;
use Condu\Frontend;
use Condu\Quotas;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$online = Stripe::disponivel( $cond );
// Registos de condómino do utilizador neste condomínio: os recibos de quem
// vendeu a fração não aparecem a quem a comprou (RN08, RN20).
$registos = Access::registos_no_condominio( (int) $cond->id );
$meus     = array_keys( $registos );
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'euro', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Quotas</h1></div>

<?php if ( $online ) : ?>
	<p class="condu-muted">Pode pagar com cartão, débito direto SEPA ou referência Multibanco. Paga sempre o valor exato da quota, sem acréscimos.</p>
	<?php if ( Stripe::teste() ) : ?>
		<?php echo condu_alert( 'info', 'Ambiente de teste', 'Nenhum pagamento é real. Cartão: 4242 4242 4242 4242, uma data futura e qualquer CVC. Débito direto: IBAN PT50000201231234567890154. Multibanco: escreva no Checkout um email como teste.succeed_immediately@example.com para o pagamento ficar confirmado em segundos.' ); // phpcs:ignore ?>
	<?php endif; ?>
<?php else : ?>
	<p class="condu-muted">Pague por transferência para o IBAN do condomínio<?php echo $cond->iban ? ' (' . esc_html( trim( chunk_split( $cond->iban, 4, ' ' ) ) ) . ')' : ''; ?> ou na agência da empresa. O pagamento aparece aqui quando for registado.</p>
<?php endif; ?>

<?php foreach ( $fracoes as $f ) : ?>
	<?php $cc = Quotas::conta_corrente( (int) $f->id ); ?>
	<div class="condu-card">
		<div class="condu-card__head">
			<h2 class="condu-h5"><?php echo condu_icon( 'chave', 20 ); // phpcs:ignore ?>Fração <?php echo esc_html( $f->designacao ); ?></h2>
			<p>Em dívida: <strong><?php echo esc_html( condu_money( $cc['divida'] ) ); ?></strong></p>
		</div>
		<?php
		$rows = array();
		// Pagamentos online em curso das quotas em dívida, numa só consulta.
		$em_curso = array();
		$q_divida = array_values( array_map( static fn( $q ) => (int) $q->id, array_filter( $cc['quotas'], static fn( $q ) => $q->divida > 0 ) ) );
		foreach ( $q_divida ? Db::where( 'pagamentos', array( 'quota_id' => $q_divida, 'origem' => 'stripe', 'estado' => array( 'pendente', 'processamento' ) ) ) : array() as $p ) {
			$em_curso[ (int) $p->quota_id ] = $em_curso[ (int) $p->quota_id ] ?? $p;
		}
		// Recibos das quotas pagas que são do próprio condómino, numa só consulta.
		$recibos = Quotas::recibos( array_map( static fn( $q ) => (int) $q->id, array_filter( $cc['quotas'], static fn( $q ) => 'paga' === $q->estado ) ), $meus );
		foreach ( $cc['quotas'] as $q ) {
			$acao = '';
			// Pagamento online em curso: o condómino pode pedir ao Stripe o estado
			// real, porque o webhook pode não chegar ao servidor (RN15).
			$curso     = $q->divida > 0 ? ( $em_curso[ (int) $q->id ] ?? null ) : null;
			$verificar = ( $curso && $curso->stripe_session_id ) ? condu_form_open( 'pagamento_verificar', array( 'c' => $cond->id, 'pagamento' => $curso->id ) ) . condu_button( 'Verificar estado', 'fantasma', array( 'icon' => 'relogio' ) ) . '</form>' : '';
			if ( $curso && 'processamento' === $curso->estado ) {
				$acao = condu_badge( 'processamento' ) . $verificar;
			} elseif ( $online && $q->divida > 0 ) {
				$acao = condu_form_open( 'quota_pagar', array( 'c' => $cond->id, 'quota' => $q->id ) ) . condu_button( 'Pagar ' . condu_money( $q->divida ), 'primario', array( 'icon' => 'cartao' ) ) . '</form>' . $verificar;
			} elseif ( $verificar ) {
				$acao = condu_badge( 'pendente' ) . $verificar;
			} elseif ( isset( $recibos[ (int) $q->id ] ) ) {
				$acao = condu_button( 'Recibo', 'fantasma', array( 'icon' => 'documento', 'href' => Documentos::url( $recibos[ (int) $q->id ] ), 'target' => '_blank', 'rel' => 'noopener', 'data-condu-ver' => 'html', 'data-condu-titulo' => 'Recibo' ) );
			}
			$rows[] = array(
				esc_html( ucfirst( Stripe::periodo_legivel( $q->periodo ) ) ),
				esc_html( condu_money( $q->valor_total ) ) . '<br><span class="condu-small condu-muted">inclui ' . esc_html( condu_money( $q->valor_fcr ) ) . ' para o FCR</span>',
				esc_html( condu_date( $q->vencimento ) ),
				condu_badge( $q->estado ),
				$acao,
			);
		}
		echo Frontend::table( array( 'Mês', 'Valor', 'Vencimento', 'Estado', 'Ações' ), $rows, 'Ainda não há quotas emitidas.', array( 'num' => array( 1 ), 'ilustracao' => 'quotas' ) ); // phpcs:ignore
		?>
		<details class="condu-disclosure condu-disclosure--inline">
			<summary>Declaração de encargos para venda da fração</summary>
			<p class="condu-small">A empresa emite a declaração com os encargos em vigor e as dívidas da fração no prazo máximo de dez dias (Código Civil, art. 1424.º-A).</p>
			<?php
			// Só o pedido do próprio registo de condómino: o de quem vendeu a fração não conta (RN08).
			$meu  = array_search( (int) $f->id, $registos, true );
			$pend = false !== $meu ? Documentos::declaracao_pendente( (int) $f->id, (int) $meu ) : null;
			?>
			<?php if ( $pend ) : ?>
				<p class="condu-small">Pedido feito a <?php echo esc_html( condu_date( $pend->pedido_em ) ); ?>. Prazo: <?php echo esc_html( condu_date( $pend->prazo ) ); ?>.</p>
			<?php else : ?>
				<?php echo condu_form_open( 'declaracao_pedir', array( 'c' => $cond->id, 'fracao' => $f->id ) ); // phpcs:ignore ?>
					<?php echo condu_button( 'Pedir declaração', 'secundario', array( 'icon' => 'documento' ) ); // phpcs:ignore ?>
				</form>
			<?php endif; ?>
		</details>
	</div>
<?php endforeach; ?>
