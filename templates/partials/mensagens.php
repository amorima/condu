<?php
/**
 * Caixa de mensagens e envio.
 *
 * @package Condu
 * @var int $cid
 */

use Condu\Comunicacao;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$msgs = Comunicacao::caixa( $cid );
$dest = Comunicacao::destinatarios( $cid );
$eu   = get_current_user_id();
Comunicacao::marcar_lidas( $cid );
?>
<div class="condu-grid condu-grid--main">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'mensagem', 20 ); // phpcs:ignore ?>Conversas</h2>
		<?php if ( ! $msgs ) : ?>
			<?php echo condu_empty( 'Sem mensagens.', '', 'mensagens', '', true ); // phpcs:ignore ?>
		<?php endif; ?>
		<ul class="condu-feed">
			<?php foreach ( $msgs as $m ) : ?>
				<?php
				$minha = (int) $m->de_user_id === $eu;
				$nova  = ! $minha && ! $m->lida;
				?>
				<li class="condu-feed__item<?php echo $minha ? ' condu-feed__item--minha' : ''; ?><?php echo $nova ? ' condu-feed__item--nova' : ''; ?>">
					<p class="condu-small condu-muted"><?php echo $nova ? condu_badge( 'nova' ) . ' ' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( ( $minha ? 'Para ' . Frontend::user_name( (int) $m->para_user_id ) : 'De ' . Frontend::user_name( (int) $m->de_user_id ) ) . ' · ' . condu_date( $m->criado_em, true ) ); ?></p>
					<?php if ( $m->assunto ) : ?>
						<h3 class="condu-h6"><?php echo esc_html( $m->assunto ); ?></h3>
					<?php endif; ?>
					<p class="condu-pre"><?php echo esc_html( $m->texto ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<aside class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'editar', 20 ); // phpcs:ignore ?>Nova mensagem</h2>
		<?php if ( ! \Condu\Access::pode_participar( (int) $cid, 'comunicacao' ) ) : ?>
			<p class="condu-small condu-muted"><?php echo esc_html( \Condu\Access::pode_escrever( (int) $cid ) ? 'A sua conta pode ler as mensagens, mas não enviar.' : 'A conta está em modo de consulta. Pode ler, mas não escrever.' ); ?></p>
		<?php elseif ( $dest ) : ?>
			<?php echo condu_form_open( 'mensagem_enviar', array( 'c' => $cid ) ); // phpcs:ignore ?>
				<?php
				echo condu_field( array( 'name' => 'para', 'label' => 'Para', 'type' => 'select', 'options' => $dest ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'assunto', 'label' => 'Assunto' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'texto', 'label' => 'Mensagem', 'type' => 'textarea', 'required' => true ) ); // phpcs:ignore
				?>
				<div class="condu-actions"><?php echo condu_button( 'Enviar', 'primario', array( 'icon' => 'mensagem' ) ); // phpcs:ignore ?></div>
			</form>
			<p class="condu-small condu-muted">Entre vizinhos, só aparece quem autorizou a partilha de contactos.</p>
		<?php else : ?>
			<?php echo condu_empty( 'Não há destinatários disponíveis.', '', 'mensagens', '', true ); // phpcs:ignore ?>
		<?php endif; ?>
	</aside>
</div>
