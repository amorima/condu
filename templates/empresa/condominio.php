<?php
/**
 * Ficha do condomínio. As secções estão no menu lateral (Frontend::seccoes_condominio()).
 *
 * @package Condu
 */

use Condu\Access;
use Condu\Db;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$cid  = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0; // phpcs:ignore
$cond = $cid ? Db::get( 'condominios', $cid ) : null;
if ( ! $cond || ! Access::pode_gerir( $cid ) ) {
	echo condu_alert( 'erro', 'Condomínio não encontrado', 'Escolha um condomínio da sua carteira.' ); // phpcs:ignore
	return;
}
$seccoes = Frontend::seccoes_condominio();
$tab     = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'resumo'; // phpcs:ignore
$tab     = isset( $seccoes[ $tab ] ) ? $tab : 'resumo';
$rw      = Access::pode_escrever( $cid );
?>
<div class="condu-ficha">
	<nav class="condu-crumbs" aria-label="Localização">
		<ol>
			<li><a href="<?php echo esc_url( condu_url() ); ?>">Condomínios</a></li>
			<?php if ( 'resumo' === $tab ) : ?>
				<li aria-current="page"><?php echo esc_html( $cond->nome ); ?></li>
			<?php else : ?>
				<li><a href="<?php echo esc_url( condu_url( array( 'vista' => 'condominio', 'c' => $cid ) ) ); ?>"><?php echo esc_html( $cond->nome ); ?></a></li>
				<li aria-current="page"><?php echo esc_html( $seccoes[ $tab ]['label'] ); ?></li>
			<?php endif; ?>
		</ol>
	</nav>
	<div class="condu-ficha__top">
		<?php echo condu_avatar( $cond->nome, array( 'tamanho' => 'lg' ) ); // phpcs:ignore ?>
		<div class="condu-ficha__id">
			<h1 class="condu-h2"><?php echo esc_html( $cond->nome ); ?></h1>
			<p class="condu-ficha__morada"><?php echo condu_icon( 'pin', 16 ); // phpcs:ignore ?><span><?php echo esc_html( $cond->morada ?: 'Sem morada' ); ?></span></p>
		</div>
		<div class="condu-ficha__badges">
			<span class="condu-sr">Regime: </span><?php echo condu_badge( $cond->regime ); // phpcs:ignore ?>
			<?php if ( ! $rw ) : ?>
				<?php echo condu_badge( 'consulta' ); // phpcs:ignore ?>
			<?php endif; ?>
		</div>
	</div>
</div>
<section class="condu-panel" aria-label="<?php echo esc_attr( $seccoes[ $tab ]['label'] ); ?>">
	<?php echo condu_template( 'empresa/tab-' . $tab, array( 'cond' => $cond, 'rw' => $rw ) ); // phpcs:ignore ?>
</section>
