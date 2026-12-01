<?php
/**
 * Ocorrências do prédio e registo de novas.
 *
 * @package Condu
 * @var int   $cid
 * @var array $fracoes
 */

use Condu\Db;

defined( 'ABSPATH' ) || exit;

$ocs     = Db::where( 'ocorrencias', array( 'condominio_id' => $cid ), 'atualizado_em DESC' );
$abertas = array_filter( $ocs, static fn( $o ) => 'fechada' !== $o->estado );
$fechadas = array_filter( $ocs, static fn( $o ) => 'fechada' === $o->estado );
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'ferramenta', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Ocorrências</h1></div>
<div class="condu-grid condu-grid--main">
	<div>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'ferramenta', 20 ); // phpcs:ignore ?>Em aberto</h2>
			<?php echo condu_template( 'partials/cartoes-ocorrencia', array( 'ocs' => $abertas ) ); // phpcs:ignore ?>
		</div>
		<?php if ( $fechadas ) : ?>
			<details class="condu-card condu-disclosure">
				<summary class="condu-h5">Fechadas (<?php echo count( $fechadas ); ?>)</summary>
				<?php echo condu_template( 'partials/cartoes-ocorrencia', array( 'ocs' => $fechadas ) ); // phpcs:ignore ?>
			</details>
		<?php endif; ?>
	</div>
	<aside class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'mais', 20 ); // phpcs:ignore ?>Reportar ocorrência</h2>
		<?php echo condu_template( 'partials/form-ocorrencia', array( 'cid' => $cid, 'fracoes' => $fracoes ) ); // phpcs:ignore ?>
	</aside>
</div>
