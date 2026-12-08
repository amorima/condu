<?php
/**
 * Ficha do condomínio. As secções estão no menu lateral (Frontend::seccoes_condominio()).
 *
 * @package Condu
 */

use Condu\Access;
use Condu\Db;
use Condu\Equipa;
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
// Cada separador pertence a uma área (Equipa::AREAS); o resumo verifica bloco a bloco.
$area    = Equipa::area_do_separador( $tab );
$ver     = '' === $area || Access::pode_area( $area, $cid );
$rw      = $ver && Access::pode_escrever( $cid, $area );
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
		<?php echo condu_avatar_condominio( $cond, array( 'tamanho' => 'lg' ) ); // phpcs:ignore ?>
		<div class="condu-ficha__id">
			<h1 class="condu-h2"><?php echo esc_html( $cond->nome ); ?></h1>
			<p class="condu-ficha__morada"><?php echo condu_icon( 'pin', 16 ); // phpcs:ignore ?><span><?php echo esc_html( $cond->morada ?: 'Sem morada' ); ?></span></p>
		</div>
		<div class="condu-ficha__badges">
			<span class="condu-sr">Regime: </span><?php echo condu_badge( $cond->regime ); // phpcs:ignore ?>
			<?php if ( ! Access::pode_escrever( $cid ) ) : ?>
				<?php echo condu_badge( 'consulta' ); // phpcs:ignore ?>
			<?php endif; ?>
		</div>
	</div>
</div>
<section class="condu-panel" aria-label="<?php echo esc_attr( $seccoes[ $tab ]['label'] ); ?>">
	<?php if ( $ver ) : ?>
		<?php echo condu_template( 'empresa/tab-' . $tab, array( 'cond' => $cond, 'rw' => $rw ) ); // phpcs:ignore ?>
	<?php else : ?>
		<?php echo condu_empty( 'Sem acesso a esta secção', 'A sua conta não tem acesso a ' . mb_strtolower( Equipa::AREAS[ $area ]['label'] ) . ' neste condomínio. Se precisar, peça ao titular da conta da empresa.', 'predio' ); // phpcs:ignore ?>
	<?php endif; ?>
</section>
