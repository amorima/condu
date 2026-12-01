<?php
/**
 * Cartões de ocorrência (componente «Cartão de ocorrência» do design system).
 *
 * @package Condu
 * @var array $ocs
 */

use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

if ( ! $ocs ) {
	echo condu_empty( 'Sem ocorrências.', '', 'ocorrencias', '', true ); // phpcs:ignore
	return;
}
?>
<ul class="condu-occ-list">
	<?php foreach ( $ocs as $o ) : ?>
		<li class="condu-occ">
			<div class="condu-occ__head">
				<span class="condu-occ__id">#<?php echo (int) $o->id; ?></span>
				<?php echo condu_badge( $o->estado ); // phpcs:ignore ?>
			</div>
			<h3 class="condu-occ__title"><a href="<?php echo esc_url( condu_url( array( 'vista' => 'ocorrencia', 'id' => $o->id ) ) ); ?>"><?php echo esc_html( $o->titulo ); ?></a></h3>
			<p class="condu-occ__meta"><?php echo esc_html( ( $o->local ?: 'Partes comuns' ) . ' · ' . Frontend::user_name( (int) $o->autor_user_id ) . ' · ' . condu_date( $o->atualizado_em ) ); ?></p>
		</li>
	<?php endforeach; ?>
</ul>
