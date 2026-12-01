<?php
/**
 * Separador de sinistros: participação à seguradora e estado do processo.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Db;
use Condu\Ocorrencias;

defined( 'ABSPATH' ) || exit;

$cid  = (int) $cond->id;
$sins = Db::where( 'sinistros', array( 'condominio_id' => $cid ), 'criado_em DESC' );
$ocs  = array( 0 => 'Nenhuma' );
foreach ( Db::where( 'ocorrencias', array( 'condominio_id' => $cid ), 'id DESC' ) as $o ) {
	$ocs[ $o->id ] = '#' . $o->id . ' · ' . $o->titulo;
}
$campos = static function ( $s = null ) use ( $ocs ) {
	$out  = '<div class="condu-grid condu-grid--2">';
	$out .= condu_field( array( 'name' => 'seguradora', 'label' => 'Seguradora', 'value' => $s->seguradora ?? '' ) );
	$out .= condu_field( array( 'name' => 'apolice', 'label' => 'Apólice', 'value' => $s->apolice ?? '' ) );
	$out .= condu_field( array( 'name' => 'processo', 'label' => 'N.º do processo', 'value' => $s->processo ?? '' ) );
	$out .= condu_field( array( 'name' => 'data_sinistro', 'label' => 'Data do sinistro', 'type' => 'date', 'value' => $s->data_sinistro ?? '' ) );
	$out .= condu_field( array( 'name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => Ocorrencias::SINISTRO_ESTADOS, 'value' => $s->estado ?? 'participado' ) );
	$out .= condu_field( array( 'name' => 'valor_indemnizacao', 'label' => 'Indemnização (€)', 'value' => isset( $s->valor_indemnizacao ) ? number_format( (float) $s->valor_indemnizacao, 2, ',', '' ) : '', 'attrs' => array( 'inputmode' => 'decimal' ) ) );
	$out .= condu_field( array( 'name' => 'ocorrencia_id', 'label' => 'Ocorrência', 'type' => 'select', 'options' => $ocs, 'value' => $s->ocorrencia_id ?? 0 ) );
	$out .= '</div>';
	$out .= condu_field( array( 'name' => 'descricao', 'label' => 'Descrição dos danos', 'type' => 'textarea', 'value' => $s->descricao ?? '' ) );
	return $out;
};
?>
<div class="condu-list">
	<?php if ( ! $sins ) : ?>
		<div class="condu-card"><?php echo condu_empty( 'Sem sinistros participados.', '', 'documentos', '', true ); // phpcs:ignore ?></div>
	<?php endif; ?>
	<?php foreach ( $sins as $s ) : ?>
		<details class="condu-row">
			<summary>
				<span class="condu-row__main"><strong><?php echo esc_html( $s->seguradora ?: 'Seguradora por indicar' ); ?></strong> <span class="condu-small condu-muted"><?php echo esc_html( ( $s->processo ? 'Processo ' . $s->processo . ' · ' : '' ) . condu_date( $s->data_sinistro ) ); ?></span></span>
				<span class="condu-row__meta"><?php echo $s->ocorrencia_id ? 'Ocorrência #' . (int) $s->ocorrencia_id : ''; ?></span>
				<span class="condu-row__badges"><?php echo condu_badge( $s->estado ); // phpcs:ignore ?></span>
			</summary>
			<div class="condu-row__body">
				<?php echo condu_form_open( 'sinistro_guardar', array( 'c' => $cid, 'sinistro' => $s->id ) ); // phpcs:ignore ?>
					<?php echo $campos( $s ); // phpcs:ignore ?>
					<?php if ( $rw ) : ?>
						<div class="condu-actions"><?php echo condu_button( 'Guardar', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
					<?php endif; ?>
				</form>
			</div>
		</details>
	<?php endforeach; ?>
</div>
<?php if ( $rw ) : ?>
	<details class="condu-card condu-disclosure">
		<summary class="condu-h5">Participar sinistro</summary>
		<?php echo condu_form_open( 'sinistro_guardar', array( 'c' => $cid ) ); // phpcs:ignore ?>
			<?php echo $campos(); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Participar', 'primario', array( 'icon' => 'escudo' ) ); // phpcs:ignore ?></div>
		</form>
	</details>
<?php endif; ?>
