<?php
/**
 * Início do condómino: dívida à data, ocorrências abertas e avisos.
 *
 * @package Condu
 * @var object $cond
 * @var int    $cid
 * @var array  $fracoes
 */

use Condu\Db;
use Condu\Frontend;
use Condu\Quotas;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$divida  = 0;
$proxima = null;
foreach ( $fracoes as $f ) {
	$cc      = Quotas::conta_corrente( (int) $f->id );
	$divida += $cc['divida'];
	foreach ( $cc['quotas'] as $q ) {
		if ( $q->divida > 0 && ( ! $proxima || $q->vencimento < $proxima->vencimento ) ) {
			$proxima = $q;
		}
	}
}
$r      = Quotas::resumo( $cid );
$ocs    = array_filter( Db::where( 'ocorrencias', array( 'condominio_id' => $cid ), 'atualizado_em DESC' ), static fn( $o ) => ! in_array( $o->estado, array( 'fechada' ), true ) );
$avisos = Db::where( 'mural', array( 'condominio_id' => $cid, 'oficial' => 1 ), 'criado_em DESC', 3 );
$prox_a = null;
foreach ( Db::where( 'assembleias', array( 'condominio_id' => $cid ), 'data ASC' ) as $a ) {
	if ( $a->data >= condu_now() && 'cancelada' !== $a->estado ) {
		$prox_a = $a;
		break;
	}
}
?>
<?php
$designacoes = implode( ', ', array_map( static fn( $f ) => $f->designacao, $fracoes ) );
$h_eyebrow   = '<span>' . esc_html( $cond->nome ) . '</span><span aria-hidden="true">·</span><span>' . esc_html( ( count( $fracoes ) > 1 ? 'Frações ' : 'Fração ' ) . $designacoes ) . '</span>';
if ( $divida > 0 ) {
	$h_texto = $proxima ? 'Tem quotas por pagar desde ' . Stripe::periodo_legivel( $proxima->periodo ) . '.' : 'Tem quotas por pagar.';
	$h_stat  = Frontend::stat( 'Em dívida à data', condu_money( $divida ), $proxima ? 'mais antiga: ' . Stripe::periodo_legivel( $proxima->periodo ) : '', array( 'tom' => 'vidro', 'icone' => 'euro' ) );
} else {
	$h_texto = 'Não tem quotas por pagar.';
	$h_stat  = Frontend::stat( 'Em dívida à data', 'Tudo pago', condu_money( 0 ) . ' em dívida', array( 'tom' => 'vidro sucesso', 'icone' => 'sucesso' ) );
}
$h_acoes = condu_button( $divida > 0 ? 'Ver quotas e pagar' : 'Ver quotas', 'claro', array( 'href' => condu_url( array( 'vista' => 'quotas' ) ), 'icon' => 'euro' ) )
	. condu_button( 'Reportar ocorrência', 'fantasma', array( 'href' => condu_url( array( 'vista' => 'ocorrencias' ) ), 'icon' => 'ferramenta' ) );

echo Frontend::hero( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'eyebrow' => $h_eyebrow,
		'texto'   => $h_texto,
		'acoes'   => $h_acoes,
		'stats'   => $h_stat,
		'classe'  => 'condu-hero--um',
	)
);
?>

<div class="condu-stats">
	<?php
	echo Frontend::stat( 'Cobrança do prédio em ' . $r['ano'], $r['cobranca'] . ' %', 'das quotas emitidas', array( 'icone' => 'grafico' ) ); // phpcs:ignore
	echo Frontend::stat( 'Despesas do ano', condu_money( $r['despesas'] ), '', array( 'icone' => 'documento' ) ); // phpcs:ignore
	echo Frontend::stat( 'Ocorrências abertas', (string) count( $ocs ), '', array( 'icone' => 'ferramenta' ) ); // phpcs:ignore
	?>
</div>

<div class="condu-grid condu-grid--2">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'mural', 20 ); // phpcs:ignore ?>Avisos da administração</h2>
		<?php if ( $prox_a ) : ?>
			<?php echo condu_alert( 'info', 'Próxima assembleia: ' . condu_date( $prox_a->data, true ), 'distancia' === $prox_a->modalidade ? 'Reunião à distância.' : $prox_a->local ); // phpcs:ignore ?>
		<?php endif; ?>
		<?php if ( ! $avisos && ! $prox_a ) : ?>
			<?php echo condu_empty( 'Sem avisos.', '', 'mensagens', '', true ); // phpcs:ignore ?>
		<?php endif; ?>
		<ul class="condu-feed">
			<?php foreach ( $avisos as $p ) : ?>
				<li class="condu-feed__item condu-feed__item--oficial">
					<p class="condu-small condu-muted"><?php echo esc_html( condu_date( $p->criado_em ) ); ?></p>
					<h3 class="condu-h6"><?php echo esc_html( $p->titulo ); ?></h3>
					<p class="condu-pre"><?php echo esc_html( wp_trim_words( $p->texto, 40 ) ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'ferramenta', 20 ); // phpcs:ignore ?>Ocorrências no prédio</h2>
		<?php echo condu_template( 'partials/cartoes-ocorrencia', array( 'ocs' => array_slice( $ocs, 0, 5 ) ) ); // phpcs:ignore ?>
	</div>
</div>
