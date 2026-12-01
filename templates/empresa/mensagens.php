<?php
/**
 * Mensagens da empresa, por condomínio.
 *
 * @package Condu
 */

use Condu\Access;

defined( 'ABSPATH' ) || exit;

$conds = Access::condominios_geridos();
$cid   = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : ( $conds ? (int) $conds[0]->id : 0 ); // phpcs:ignore
if ( ! $cid || ! Access::pode_gerir( $cid ) ) {
	echo condu_alert( 'info', 'Sem condomínios', 'Crie um condomínio para trocar mensagens com os condóminos.' ); // phpcs:ignore
	return;
}
?>
<div class="condu-head condu-head--icone">
	<span class="condu-head__icon"><?php echo condu_icon( 'mensagem', 24 ); // phpcs:ignore ?></span>
	<h1 class="condu-h2">Mensagens</h1>
	<?php if ( count( $conds ) > 1 ) : ?>
		<nav class="condu-chips" aria-label="Condomínio">
			<?php foreach ( $conds as $c ) : ?>
				<a class="condu-chip" href="<?php echo esc_url( condu_url( array( 'vista' => 'mensagens', 'c' => $c->id ) ) ); ?>"<?php echo (int) $c->id === $cid ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $c->nome ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
</div>
<?php echo condu_template( 'partials/mensagens', array( 'cid' => $cid ) ); // phpcs:ignore ?>
