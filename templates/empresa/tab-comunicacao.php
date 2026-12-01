<?php
/**
 * Mural do condomínio, espaços comuns e reservas.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Comunicacao;
use Condu\Db;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$cid = (int) $cond->id;
?>
<div class="condu-grid condu-grid--main">
	<div>
		<?php echo condu_template( 'partials/mural', array( 'cid' => $cid, 'oficial' => $rw ) ); // phpcs:ignore ?>
	</div>
	<aside>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'reserva', 20 ); // phpcs:ignore ?>Espaços comuns</h2>
			<?php
			$esp = Db::where( 'espacos', array( 'condominio_id' => $cid ), 'nome ASC' );
			if ( $esp ) {
				echo '<ul class="condu-plain">';
				foreach ( $esp as $e ) {
					echo '<li><strong>' . esc_html( $e->nome ) . '</strong>' . ( $e->regras ? '<br><span class="condu-small condu-muted">' . esc_html( $e->regras ) . '</span>' : '' ) . '</li>';
				}
				echo '</ul>';
			} else {
				echo condu_empty( 'Sem espaços para reservar.', '', 'calendario', '', true ); // phpcs:ignore
			}
			?>
			<?php if ( $rw ) : ?>
				<details class="condu-disclosure condu-disclosure--inline">
					<summary>Novo espaço</summary>
					<?php echo condu_form_open( 'espaco_guardar', array( 'c' => $cid ) ); // phpcs:ignore ?>
						<?php
						echo condu_field( array( 'name' => 'nome', 'label' => 'Nome', 'required' => true, 'help' => 'Sala de condomínio, terraço…' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'regras', 'label' => 'Regras de utilização', 'type' => 'textarea' ) ); // phpcs:ignore
						?>
						<div class="condu-actions"><?php echo condu_button( 'Criar', 'secundario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
					</form>
				</details>
			<?php endif; ?>
		</div>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'calendario', 20 ); // phpcs:ignore ?>Próximas reservas</h2>
			<?php
			$rows = array();
			foreach ( Comunicacao::reservas_futuras( $cid ) as $r ) {
				$f      = Db::get( 'fracoes', (int) $r->fracao_id );
				$rows[] = array( esc_html( $r->espaco ), esc_html( condu_date( $r->inicio, true ) ), esc_html( $f ? $f->designacao : '' ) );
			}
			echo Frontend::table( array( 'Espaço', 'Início', 'Fração' ), $rows, 'Sem reservas.', array( 'ilustracao' => 'calendario' ) ); // phpcs:ignore
			?>
		</div>
	</aside>
</div>
