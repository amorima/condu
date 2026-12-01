<?php
/**
 * Mural do condomínio, partilhado entre empresa e condóminos.
 *
 * @package Condu
 * @var int  $cid
 * @var bool $oficial Pode publicar avisos oficiais.
 */

use Condu\Db;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$posts = Db::where( 'mural', array( 'condominio_id' => $cid ), 'oficial DESC, criado_em DESC', 50 );
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'mural', 20 ); // phpcs:ignore ?>Mural</h2>
	<?php if ( ! $posts ) : ?>
		<?php echo condu_empty( 'Ainda não há publicações.', '', 'mural', '', true ); // phpcs:ignore ?>
	<?php endif; ?>
	<ul class="condu-feed">
		<?php foreach ( $posts as $p ) : ?>
			<li class="condu-feed__item<?php echo $p->oficial ? ' condu-feed__item--oficial' : ''; ?>">
				<p class="condu-small condu-muted"><?php echo esc_html( Frontend::user_name( (int) $p->autor_user_id ) . ' · ' . condu_date( $p->criado_em, true ) ); ?> <?php echo $p->oficial ? condu_badge( 'oficial' ) : ''; // phpcs:ignore ?></p>
				<h3 class="condu-h6"><?php echo esc_html( $p->titulo ); ?></h3>
				<p class="condu-pre"><?php echo esc_html( $p->texto ); ?></p>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( ! \Condu\Access::pode_participar( (int) $cid ) ) : ?>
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
