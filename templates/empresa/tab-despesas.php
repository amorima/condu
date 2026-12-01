<?php
/**
 * Despesas do condomínio. Cada despesa fica ligada a uma ocorrência, a um contrato
 * ou a uma rubrica do orçamento (RN18).
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Db;
use Condu\Documentos;
use Condu\Frontend;
use Condu\Ocorrencias;

defined( 'ABSPATH' ) || exit;

$cid   = (int) $cond->id;
$desp  = Db::where( 'despesas', array( 'condominio_id' => $cid ), 'data DESC' );
$total = 0;
$rows  = array();
foreach ( $desp as $d ) {
	$total += (float) $d->valor;
	if ( $d->ocorrencia_id ) {
		$o    = Db::get( 'ocorrencias', (int) $d->ocorrencia_id );
		$liga = '<a href="' . esc_url( condu_url( array( 'vista' => 'ocorrencia', 'id' => $d->ocorrencia_id ) ) ) . '">Ocorrência #' . (int) $d->ocorrencia_id . '</a>' . ( $o ? '<br><span class="condu-small condu-muted">' . esc_html( $o->titulo ) . '</span>' : '' );
	} elseif ( $d->contrato ) {
		$liga = 'Contrato: ' . esc_html( $d->contrato );
	} else {
		$liga = esc_html( Ocorrencias::RUBRICAS[ $d->rubrica ] ?? $d->rubrica );
	}
	$rows[] = array(
		esc_html( condu_date( $d->data ) ),
		esc_html( $d->descricao ) . ( $d->fornecedor ? '<br><span class="condu-small condu-muted">' . esc_html( $d->fornecedor ) . '</span>' : '' ),
		$liga,
		esc_html( 'fcr' === $d->fundo ? 'FCR' : 'Corrente' ),
		esc_html( condu_money( $d->valor ) ),
		$d->documento_id ? '<a href="' . esc_url( Documentos::url( (int) $d->documento_id ) ) . '">Fatura</a>' : '—',
	);
}
$ocs  = array( 0 => 'Nenhuma' );
foreach ( Db::where( 'ocorrencias', array( 'condominio_id' => $cid ), 'id DESC' ) as $o ) {
	$ocs[ $o->id ] = '#' . $o->id . ' · ' . $o->titulo;
}
?>
<div class="condu-card">
	<div class="condu-card__head">
		<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore ?>Despesas</h2>
		<p class="condu-small">Total: <strong><?php echo esc_html( condu_money( $total ) ); ?></strong></p>
	</div>
	<?php echo Frontend::table( array( 'Data', 'Despesa', 'Ligada a', 'Fundo', 'Valor', 'Documento' ), $rows, 'Sem despesas lançadas.', array( 'num' => array( 4 ), 'ilustracao' => 'quotas' ) ); // phpcs:ignore ?>
</div>
<?php if ( $rw ) : ?>
	<details class="condu-card condu-disclosure">
		<summary class="condu-h5">Lançar despesa</summary>
		<?php echo condu_form_open( 'despesa_adicionar', array( 'c' => $cid ), true ); // phpcs:ignore ?>
			<p class="condu-small condu-muted">Indique pelo menos uma ligação: ocorrência, contrato ou rubrica. Sem ligação a despesa não é aceite.</p>
			<div class="condu-grid condu-grid--2">
				<?php
				echo condu_field( array( 'name' => 'descricao', 'label' => 'Descrição', 'required' => true ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'fornecedor', 'label' => 'Fornecedor' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'valor', 'label' => 'Valor (€)', 'required' => true, 'sufixo' => '€', 'attrs' => array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'data', 'label' => 'Data', 'type' => 'date', 'value' => condu_today() ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'ocorrencia_id', 'label' => 'Ocorrência', 'type' => 'select', 'options' => $ocs ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'contrato', 'label' => 'Contrato', 'help' => 'Por exemplo, manutenção do elevador, 2026.' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'rubrica', 'label' => 'Rubrica do orçamento', 'type' => 'select', 'options' => array( '' => 'Nenhuma' ) + Ocorrencias::RUBRICAS ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'fundo', 'label' => 'Pago por', 'type' => 'select', 'options' => array( 'corrente' => 'Orçamento corrente', 'fcr' => 'Fundo comum de reserva' ) ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'documento', 'label' => 'Fatura', 'type' => 'file', 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.', 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
				?>
			</div>
			<div class="condu-actions"><?php echo condu_button( 'Lançar despesa', 'primario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
		</form>
	</details>
<?php endif; ?>
