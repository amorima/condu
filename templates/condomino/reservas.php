<?php
/**
 * Reserva de espaços comuns.
 *
 * @package Condu
 * @var int   $cid
 * @var array $fracoes
 */

use Condu\Comunicacao;
use Condu\Db;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$esp = Db::where( 'espacos', array( 'condominio_id' => $cid, 'ativo' => 1 ), 'nome ASC' );
$eu  = get_current_user_id();
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'reserva', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Reservas</h1></div>
<?php if ( ! $esp ) : ?>
	<div class="condu-card"><?php echo condu_empty( 'Este condomínio não tem espaços comuns para reservar.', '', 'calendario' ); // phpcs:ignore ?></div>
	<?php return; ?>
<?php endif; ?>
<div class="condu-grid condu-grid--main">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'calendario', 20 ); // phpcs:ignore ?>Próximas reservas</h2>
		<?php
		$rows = array();
		foreach ( Comunicacao::reservas_futuras( $cid ) as $r ) {
			$f      = Db::get( 'fracoes', (int) $r->fracao_id );
			$acao   = (int) $r->user_id === $eu ? condu_form_open( 'reserva_cancelar', array( 'c' => $cid, 'reserva' => $r->id ) ) . condu_button( 'Cancelar', 'fantasma', array( 'icon' => 'fechar' ) ) . '</form>' : '';
			$rows[] = array( esc_html( $r->espaco ), esc_html( condu_date( $r->inicio, true ) ), esc_html( condu_date( $r->fim, true ) ), esc_html( 'Fração ' . $f->designacao ), $acao );
		}
		echo Frontend::table( array( 'Espaço', 'Início', 'Fim', 'Quem', 'Ações' ), $rows, 'Sem reservas marcadas.', array( 'ilustracao' => 'calendario' ) ); // phpcs:ignore
		?>
		<?php foreach ( $esp as $e ) : ?>
			<?php if ( $e->regras ) : ?>
				<p class="condu-small"><strong><?php echo esc_html( $e->nome ); ?>:</strong> <?php echo esc_html( $e->regras ); ?></p>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>
	<aside class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'reserva', 20 ); // phpcs:ignore ?>Nova reserva</h2>
		<?php echo condu_form_open( 'reserva_criar', array( 'c' => $cid ) ); // phpcs:ignore ?>
			<?php
			$eo = array();
			foreach ( $esp as $e ) {
				$eo[ $e->id ] = $e->nome;
			}
			$fo = array();
			foreach ( $fracoes as $f ) {
				$fo[ $f->id ] = 'Fração ' . $f->designacao;
			}
			echo condu_field( array( 'name' => 'espaco', 'label' => 'Espaço', 'type' => 'select', 'options' => $eo ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'fracao', 'label' => 'Em nome de', 'type' => 'select', 'options' => $fo ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'inicio', 'label' => 'Início', 'type' => 'datetime-local', 'required' => true ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'fim', 'label' => 'Fim', 'type' => 'datetime-local', 'required' => true ) ); // phpcs:ignore
			?>
			<div class="condu-actions"><?php echo condu_button( 'Reservar', 'primario', array( 'icon' => 'reserva' ) ); // phpcs:ignore ?></div>
		</form>
	</aside>
</div>
