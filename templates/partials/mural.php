<?php
/**
 * Mural do condomínio, partilhado entre empresa e condóminos.
 *
 * @package Condu
 * @var int  $cid
 * @var bool $oficial Pode publicar avisos oficiais (empresa com escrita).
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

// As publicações removidas ficam guardadas, mas não aparecem.
$posts = Comunicacao::mural( (int) $cid );
// Permissões calculadas uma vez, e não por publicação (mesma regra de Comunicacao::pode_remover()).
$participa = Access::pode_participar( (int) $cid, 'comunicacao' );
$gere      = $participa && Access::pode_gerir( (int) $cid );
$eu        = get_current_user_id();
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'mural', 20 ); // phpcs:ignore ?>Mural</h2>
	<?php if ( ! $posts ) : ?>
		<?php echo condu_empty( 'Ainda não há publicações.', '', 'mural', '', true ); // phpcs:ignore ?>
	<?php endif; ?>
	<ul class="condu-feed">
		<?php foreach ( $posts as $p ) : ?>
			<li class="condu-feed__item<?php echo $p->oficial ? ' condu-feed__item--oficial' : ''; ?>">
				<p class="condu-small condu-muted"><?php echo esc_html( Frontend::user_name( (int) $p->autor_user_id ) . ' · ' . condu_date( $p->criado_em, true ) ); ?> <?php echo $p->oficial ? condu_badge( 'oficial' ) : ''; // phpcs:ignore ?> <?php echo $p->fixado ? condu_badge( 'fixado' ) : ''; // phpcs:ignore ?></p>
				<h3 class="condu-h6"><?php echo esc_html( $p->titulo ); ?></h3>
				<p class="condu-pre"><?php echo esc_html( $p->texto ); ?></p>
				<?php
				$pode_fixar   = $oficial && $p->oficial;
				$pode_remover = $participa && ( $gere || ( $eu && (int) $p->autor_user_id === $eu ) );
				?>
				<?php if ( $pode_fixar || $pode_remover ) : ?>
					<div class="condu-feed__acoes">
						<?php if ( $pode_fixar ) : ?>
							<?php echo condu_form_open( 'mural_fixar', array( 'c' => (int) $cid, 'publicacao' => (int) $p->id, 'fixar' => $p->fixado ? 0 : 1 ) ); // phpcs:ignore ?>
								<?php echo condu_button( $p->fixado ? 'Soltar do topo' : 'Fixar no topo', 'fantasma', array( 'icon' => 'fixar' ) ); // phpcs:ignore ?>
							</form>
						<?php endif; ?>
						<?php if ( $pode_remover ) : ?>
							<?php echo condu_form_open( 'mural_apagar', array( 'publicacao' => (int) $p->id ) ); // phpcs:ignore ?>
								<?php echo condu_button( 'Remover', 'fantasma', array( 'icon' => 'apagar', 'data-confirm' => sprintf( 'Remover a publicação «%s» do mural? Deixa de aparecer a todos.', $p->titulo ) ) ); // phpcs:ignore ?>
							</form>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( ! $participa ) : ?>
		<p class="condu-small condu-muted">A conta está em modo de consulta. Pode ler, mas não escrever.</p>
	<?php else : ?>
	<details class="condu-disclosure condu-disclosure--inline">
		<summary>Publicar no mural</summary>
		<?php echo condu_form_open( 'mural_publicar', array( 'c' => $cid ) ); // phpcs:ignore ?>
			<?php
			echo condu_field( array( 'name' => 'titulo', 'label' => 'Título', 'required' => true ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'texto', 'label' => 'Texto', 'type' => 'textarea' ) ); // phpcs:ignore
			if ( $oficial ) {
				echo condu_field( array( 'name' => 'oficial', 'label' => 'Aviso oficial (avisa por email os condóminos digitais)', 'type' => 'checkbox' ) ); // phpcs:ignore
			}
			?>
			<div class="condu-actions"><?php echo condu_button( 'Publicar', 'secundario', array( 'icon' => 'mural' ) ); // phpcs:ignore ?></div>
		</form>
	</details>
	<?php endif; ?>
</div>
