<?php
/**
 * Assembleias, convocatórias e atas.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Condominios;
use Condu\Db;
use Condu\Documentos;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$cid = (int) $cond->id;
$ass = Db::where( 'assembleias', array( 'condominio_id' => $cid ), 'data DESC' );
$sem = array_filter( Condominios::condominos( $cid ), static fn( $c ) => (bool) $c->sem_meios );

// Convocatórias, condóminos e frações carregados de uma vez, em mapas por id.
$por_assembleia = array();
$cdms           = array();
$frs            = array();
if ( $ass ) {
	$todas = Db::where( 'convocatorias', array( 'assembleia_id' => array_map( static fn( $a ) => (int) $a->id, $ass ) ), 'id ASC' );
	foreach ( $todas as $cv ) {
		$por_assembleia[ (int) $cv->assembleia_id ][] = $cv;
	}
	$ids_cd = array_values( array_unique( array_map( static fn( $cv ) => (int) $cv->condomino_id, $todas ) ) );
	foreach ( $ids_cd ? Db::where( 'condominos', array( 'id' => $ids_cd ) ) : array() as $cd ) {
		$cdms[ (int) $cd->id ] = $cd;
	}
	foreach ( Condominios::fracoes( $cid, false ) as $fr ) {
		$frs[ (int) $fr->id ] = $fr;
	}
}
?>
<div class="condu-list">
	<?php if ( ! $ass ) : ?>
		<div class="condu-card"><?php echo condu_empty( 'Sem assembleias agendadas.', $rw ? 'Agende a próxima assembleia no formulário abaixo.' : '', 'calendario', '', true ); // phpcs:ignore ?></div>
	<?php endif; ?>
	<?php foreach ( $ass as $a ) : ?>
		<?php $convs = $por_assembleia[ (int) $a->id ] ?? array(); ?>
		<details class="condu-row"<?php echo in_array( $a->estado, array( 'agendada', 'convocada' ), true ) ? ' open' : ''; ?>>
			<summary>
				<span class="condu-row__main"><strong>Assembleia <?php echo 'extraordinaria' === $a->tipo ? 'extraordinária' : 'ordinária'; ?></strong> <span class="condu-small condu-muted"><?php echo esc_html( condu_date( $a->data, true ) . ' · ' . ( 'distancia' === $a->modalidade ? 'À distância' : ( $a->local ?: 'Presencial' ) ) ); ?></span></span>
				<span class="condu-row__meta"><?php echo esc_html( count( $convs ) . ' convocatórias' ); ?></span>
				<span class="condu-row__badges"><?php echo condu_badge( $a->estado ); // phpcs:ignore ?></span>
			</summary>
			<div class="condu-row__body">
				<h3 class="condu-h6">Ordem de trabalhos</h3>
				<p class="condu-pre"><?php echo esc_html( $a->ordem_trabalhos ); ?></p>
				<?php if ( $a->link_reuniao ) : ?>
					<p class="condu-small">Videoconferência: <a href="<?php echo esc_url( $a->link_reuniao ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $a->link_reuniao ); ?></a></p>
				<?php endif; ?>

				<?php if ( $convs ) : ?>
					<?php
					$rows = array();
					foreach ( $convs as $cv ) {
						$cd     = $cdms[ (int) $cv->condomino_id ] ?? null;
						$f      = $cd ? ( $frs[ (int) $cd->fracao_id ] ?? null ) : null;
						$acao   = ( $rw && 'papel' === $cv->canal && ! $cv->recebida_em ) ? condu_form_open( 'convocatoria_entregue', array( 'c' => $cid, 'convocatoria' => $cv->id ) ) . condu_button( 'Marcar entregue', 'fantasma', array( 'icon' => 'visto' ) ) . '</form>' : '';
						// Email por enviar: falhou uma vez ou ficou para o pedido seguinte.
						if ( 'email' === $cv->canal && ! $cv->enviada_em ) {
							$enviada = condu_badge( (int) $cv->tentativas > 0 ? 'falhou_envio' : 'por_enviar' );
						} else {
							$enviada = esc_html( condu_date( $cv->enviada_em, true ) );
						}
						$canal = condu_badge( $cv->canal );
						if ( 'papel' === $cv->canal && (int) $cv->tentativas >= 2 ) {
							$canal .= '<br><span class="condu-small condu-muted">Passou a papel depois de duas falhas de envio</span>';
						}
						$rows[] = array(
							esc_html( $f ? $f->designacao : '—' ),
							esc_html( $cd ? $cd->nome : '—' ),
							$canal,
							$enviada,
							$cv->recebida_em ? condu_badge( 'confirmado' ) . ' <span class="condu-small">' . esc_html( condu_date( $cv->recebida_em, true ) ) . '</span>' : condu_badge( 'pendente' ),
							$acao,
						);
					}
					echo Frontend::table( array( 'Fração', 'Condómino', 'Canal', 'Enviada', 'Receção', 'Ações' ), $rows ); // phpcs:ignore
					?>
				<?php endif; ?>

				<div class="condu-actions">
					<?php if ( $rw && in_array( $a->estado, array( 'agendada', 'convocada' ), true ) ) : ?>
						<?php echo condu_form_open( 'assembleia_convocar', array( 'c' => $cid, 'assembleia' => $a->id ) ); // phpcs:ignore ?>
							<?php echo condu_button( $convs ? 'Enviar convocatórias em falta' : 'Enviar convocatórias', 'primario', array( 'icon' => 'email' ) ); // phpcs:ignore ?>
						</form>
					<?php endif; ?>
					<?php if ( array_filter( $convs, static fn( $cv ) => 'papel' === $cv->canal ) ) : ?>
						<?php echo condu_button( 'Imprimir cartas', 'secundario', array( 'icon' => 'imprimir', 'href' => add_query_arg( array( 'condu_imprimir' => 1, 'assembleia' => $a->id ), home_url( '/' ) ), 'target' => '_blank' ) ); // phpcs:ignore ?>
					<?php endif; ?>
					<?php if ( $a->ata_documento_id ) : ?>
						<?php echo condu_button( 'Ver ata', 'fantasma', array( 'icon' => 'documento', 'href' => Documentos::url( (int) $a->ata_documento_id ) ) ); // phpcs:ignore ?>
					<?php endif; ?>
				</div>

				<?php if ( $rw && ! $a->ata_documento_id && 'cancelada' !== $a->estado ) : ?>
					<details class="condu-disclosure condu-disclosure--inline">
						<summary>Arquivar ata</summary>
						<?php echo condu_form_open( 'ata_arquivar', array( 'c' => $cid, 'assembleia' => $a->id ), true ); // phpcs:ignore ?>
							<?php
							echo condu_field( array( 'name' => 'ata', 'label' => 'Ata (PDF digitalizado)', 'type' => 'file', 'required' => true, 'help' => 'PDF, JPG, PNG ou DOCX, até ' . \Condu\Documentos::limite_texto() . '.', 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
							echo condu_field( array( 'name' => 'assinada', 'label' => 'A ata está assinada e tem anexas as declarações de voto', 'type' => 'checkbox', 'required' => true ) ); // phpcs:ignore
							?>
							<div class="condu-actions"><?php echo condu_button( 'Arquivar ata', 'secundario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
						</form>
					</details>
				<?php endif; ?>
			</div>
		</details>
	<?php endforeach; ?>
</div>

<?php if ( $rw ) : ?>
	<details class="condu-card condu-disclosure"<?php echo condu_form_falhou( 'assembleia_criar', array( 'c' => $cid ) ) ? ' open' : ''; ?>>
		<summary class="condu-h5">Agendar assembleia</summary>
		<?php if ( $sem ) : ?>
			<?php echo condu_alert( 'aviso', count( $sem ) . ' condóminos sem meios para participar à distância', 'Só pode marcar a reunião à distância se a empresa lhes assegurar os meios (DL 268/94, art. 1.º-A).' ); // phpcs:ignore ?>
		<?php endif; ?>
		<?php echo condu_form_open( 'assembleia_criar', array( 'c' => $cid ) ); // phpcs:ignore ?>
			<div class="condu-grid condu-grid--2">
				<?php
				echo condu_field( array( 'name' => 'tipo', 'label' => 'Tipo', 'type' => 'select', 'options' => array( 'ordinaria' => 'Ordinária', 'extraordinaria' => 'Extraordinária' ) ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'data', 'label' => 'Data e hora', 'type' => 'datetime-local', 'required' => true, 'help' => 'As convocatórias têm de ser enviadas com pelo menos 10 dias de antecedência (Código Civil, art. 1432.º).', 'attrs' => array( 'min' => wp_date( 'Y-m-d\\TH:i' ) ) ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'modalidade', 'label' => 'Modalidade', 'type' => 'select', 'options' => array( 'presencial' => 'Presencial', 'distancia' => 'À distância' ) ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'local', 'label' => 'Local', 'help' => 'Para reuniões presenciais.' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'link_reuniao', 'label' => 'Ligação da videoconferência', 'type' => 'url' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'meios_assegurados', 'label' => 'A empresa assegura os meios a quem não os tem', 'type' => 'checkbox' ) ); // phpcs:ignore
				?>
			</div>
			<?php echo condu_field( array( 'name' => 'ordem_trabalhos', 'label' => 'Ordem de trabalhos', 'type' => 'textarea', 'required' => true, 'help' => 'Um ponto por linha.' ) ); // phpcs:ignore ?>
			<?php echo condu_field( array( 'name' => 'antecedencia_curta', 'label' => 'Agendar mesmo com menos de 10 dias de antecedência', 'type' => 'checkbox', 'help' => 'Só é preciso quando faltam menos de 10 dias para a data escolhida. A falta de antecedência legal pode tornar a assembleia impugnável.' ) ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Agendar', 'primario', array( 'icon' => 'calendario' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
	</details>
<?php endif; ?>
