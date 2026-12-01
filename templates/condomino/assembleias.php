<?php
/**
 * Assembleias do condomínio, convocatórias recebidas e atas.
 *
 * @package Condu
 * @var int $cid
 */

use Condu\Access;
use Condu\Db;
use Condu\Documentos;

defined( 'ABSPATH' ) || exit;

$ass = Db::where( 'assembleias', array( 'condominio_id' => $cid ), 'data DESC' );
$meu = array_map( static fn( $c ) => (int) $c->id, Access::condominos_do_utilizador() );
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'calendario', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Assembleias</h1></div>
<?php if ( ! $ass ) : ?>
	<div class="condu-card"><?php echo condu_empty( 'Ainda não há assembleias marcadas.', 'Quando a empresa convocar uma assembleia, a convocatória e a ordem de trabalhos aparecem aqui.', 'calendario' ); // phpcs:ignore ?></div>
<?php endif; ?>
<div class="condu-list">
	<?php foreach ( $ass as $a ) : ?>
		<?php
		if ( 'agendada' === $a->estado ) {
			continue; // Só aparecem depois de convocadas.
		}
		$cv = $meu ? Db::first( 'convocatorias', array( 'assembleia_id' => (int) $a->id, 'condomino_id' => $meu ) ) : null;
		?>
		<article class="condu-card">
			<div class="condu-card__head">
				<h2 class="condu-h5">Assembleia <?php echo 'extraordinaria' === $a->tipo ? 'extraordinária' : 'ordinária'; ?> · <?php echo esc_html( condu_date( $a->data, true ) ); ?></h2>
				<?php echo condu_badge( $a->estado ); // phpcs:ignore ?>
			</div>
			<p class="condu-small"><?php echo esc_html( 'distancia' === $a->modalidade ? 'Reunião à distância' : 'Local: ' . $a->local ); ?></p>
			<h3 class="condu-h6">Ordem de trabalhos</h3>
			<p class="condu-pre"><?php echo esc_html( $a->ordem_trabalhos ); ?></p>
			<div class="condu-actions">
				<?php if ( $a->link_reuniao && 'convocada' === $a->estado ) : ?>
					<?php echo condu_button( 'Entrar na videoconferência', 'primario', array( 'icon' => 'externo', 'href' => $a->link_reuniao, 'target' => '_blank', 'rel' => 'noopener' ) ); // phpcs:ignore ?>
				<?php endif; ?>
				<?php if ( $a->ata_documento_id ) : ?>
					<?php echo condu_button( 'Ler a ata', 'secundario', array( 'icon' => 'documento', 'href' => Documentos::url( (int) $a->ata_documento_id ) ) ); // phpcs:ignore ?>
				<?php endif; ?>
			</div>
			<?php if ( $cv ) : ?>
				<p class="condu-small condu-muted">Convocatória por <?php echo 'email' === $cv->canal ? 'correio eletrónico' : 'carta'; ?><?php echo $cv->recebida_em ? ', receção registada a ' . esc_html( condu_date( $cv->recebida_em, true ) ) : ''; ?>.</p>
			<?php endif; ?>
		</article>
	<?php endforeach; ?>
</div>
