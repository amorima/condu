<?php
/**
 * Lista de ocorrências do condomínio.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Db;
use Condu\Frontend;
use Condu\Ocorrencias;

defined( 'ABSPATH' ) || exit;

$cid  = (int) $cond->id;
$ocs  = Db::where( 'ocorrencias', array( 'condominio_id' => $cid ), 'atualizado_em DESC' );
$rows = array();
foreach ( $ocs as $o ) {
	$f      = $o->fracao_id ? Db::get( 'fracoes', (int) $o->fracao_id ) : null;
	$rows[] = array(
		'<a href="' . esc_url( condu_url( array( 'vista' => 'ocorrencia', 'id' => $o->id ) ) ) . '"><strong>' . esc_html( $o->titulo ) . '</strong></a><br><span class="condu-small condu-muted">#' . (int) $o->id . ' · ' . esc_html( $o->local ?: ( $f ? 'Fração ' . $f->designacao : 'Partes comuns' ) ) . '</span>',
		esc_html( Ocorrencias::TIPOS[ $o->tipo_obra ] ?? '' ),
		'urgente' === $o->prioridade ? condu_badge( 'urgente' ) : esc_html( Ocorrencias::PRIORIDADES[ $o->prioridade ] ?? '' ),
		condu_badge( $o->estado ),
		esc_html( Frontend::user_name( (int) $o->autor_user_id ) ),
		esc_html( condu_date( $o->atualizado_em ) ),
	);
}
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'ferramenta', 20 ); // phpcs:ignore ?>Ocorrências</h2>
	<?php echo Frontend::table( array( 'Ocorrência', 'Tipo de obra', 'Prioridade', 'Estado', 'Reportada por', 'Atualizada' ), $rows, 'Sem ocorrências registadas.', array( 'ilustracao' => 'ocorrencias' ) ); // phpcs:ignore ?>
</div>
<?php if ( $rw ) : ?>
	<details class="condu-card condu-disclosure">
		<summary class="condu-h5">Registar ocorrência</summary>
		<?php echo condu_template( 'partials/form-ocorrencia', array( 'cid' => $cid ) ); // phpcs:ignore ?>
	</details>
<?php endif; ?>
