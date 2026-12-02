<?php
/**
 * Resumo financeiro e operacional do condomínio.
 *
 * @package Condu
 * @var object $cond
 */

use Condu\Access;
use Condu\Condominios;
use Condu\Db;
use Condu\Frontend;
use Condu\Ocorrencias;
use Condu\Quotas;

defined( 'ABSPATH' ) || exit;

// Cada bloco só aparece a quem vê a área respetiva (funcionários, Equipa::AREAS).
$v_quotas = Access::pode_area( 'quotas', (int) $cond->id );
$v_docs   = Access::pode_area( 'documentos', (int) $cond->id );
$v_ocs    = Access::pode_area( 'ocorrencias', (int) $cond->id );
$v_def    = Access::pode_area( 'definicoes', (int) $cond->id );

$r    = $v_quotas ? Quotas::resumo( (int) $cond->id ) : array();
$dev  = $v_quotas ? Quotas::devedores( (int) $cond->id ) : array();
$decl = $v_docs ? Db::where( 'declaracoes', array( 'condominio_id' => (int) $cond->id, 'estado' => 'pendente' ), 'prazo ASC' ) : array();
$ocs  = $v_ocs ? Ocorrencias::em_curso( (int) $cond->id, 6 ) : array();

// Frações e condóminos dos devedores e das declarações numa consulta cada.
$fr_ids = array_merge( array_keys( $dev ), array_map( static fn( $d ) => (int) $d->fracao_id, $decl ) );
$fr_map = array();
foreach ( $fr_ids ? Db::where( 'fracoes', array( 'id' => array_values( array_unique( $fr_ids ) ) ), '' ) : array() as $f ) {
	$fr_map[ (int) $f->id ] = $f;
}
$cd_map = Condominios::condominos_atuais( array_keys( $dev ) );
?>
<?php if ( $v_quotas ) : ?>
<div class="condu-stats">
	<?php
	echo Frontend::stat( 'Emitido em ' . $r['ano'], condu_money( $r['emitido'] ), '', array( 'icone' => 'documento' ) ); // phpcs:ignore
	echo Frontend::stat( 'Recebido', condu_money( $r['recebido'] ), $r['cobranca'] . ' % de cobrança', array( 'icone' => 'euro' ) ); // phpcs:ignore
	echo Frontend::stat( 'Despesas', condu_money( $r['despesas'] ), '', array( 'icone' => 'ferramenta' ) ); // phpcs:ignore
	echo Frontend::stat( 'Fundo comum de reserva', condu_money( $r['fcr'] ), 'parcela recebida este ano', array( 'icone' => 'escudo' ) ); // phpcs:ignore
	?>
</div>
<?php endif; ?>

<?php foreach ( $decl as $d ) : ?>
	<?php
	$f    = $fr_map[ (int) $d->fracao_id ] ?? null;
	$dias = (int) floor( ( strtotime( $d->prazo ) - strtotime( condu_today() ) ) / DAY_IN_SECONDS );
	echo condu_alert( $dias <= 3 ? 'erro' : 'aviso', 'Declaração de encargos por emitir · fração ' . ( $f ? $f->designacao : '—' ), 'Prazo legal: ' . condu_date( $d->prazo ) . ' (' . max( 0, $dias ) . ' dias). Emita-a no separador Documentos.' ); // phpcs:ignore
	?>
<?php endforeach; ?>

<?php if ( $v_quotas || $v_ocs ) : ?>
<div class="condu-grid<?php echo ( $v_quotas && $v_ocs ) ? ' condu-grid--2' : ''; ?>">
	<?php if ( $v_quotas ) : ?>
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'euro', 20 ); // phpcs:ignore ?>Devedores</h2>
		<?php
		$rows = array();
		foreach ( $dev as $d ) {
			$f      = $fr_map[ (int) $d->fracao_id ] ?? null;
			$cd     = $cd_map[ (int) $d->fracao_id ] ?? null;
			$rows[] = array(
				esc_html( $f ? $f->designacao : '—' ),
				esc_html( $cd ? $cd->nome : '—' ),
				esc_html( condu_money( $d->divida ) ),
				$d->dias >= 75 ? condu_badge( 'atraso' ) . ' ' . esc_html( $d->dias . ' dias' ) : esc_html( $d->dias . ' dias' ),
			);
		}
		echo Frontend::table( array( 'Fração', 'Condómino', 'Dívida', 'Mais antiga' ), $rows, 'Não há quotas em atraso.', array( 'num' => array( 2 ), 'ilustracao' => 'quotas' ) ); // phpcs:ignore
		?>
	</div>
	<?php endif; ?>
	<?php if ( $v_ocs ) : ?>
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'ferramenta', 20 ); // phpcs:ignore ?>Ocorrências em curso</h2>
		<?php
		$rows = array();
		foreach ( $ocs as $o ) {
			$rows[] = array(
				'<a href="' . esc_url( condu_url( array( 'vista' => 'ocorrencia', 'id' => $o->id ) ) ) . '">' . esc_html( $o->titulo ) . '</a>',
				condu_badge( $o->estado ),
				esc_html( condu_date( $o->atualizado_em ) ),
			);
		}
		echo Frontend::table( array( 'Ocorrência', 'Estado', 'Atualizada' ), $rows, 'Sem ocorrências em curso.', array( 'ilustracao' => 'ocorrencias' ) ); // phpcs:ignore
		?>
	</div>
	<?php endif; ?>
</div>
<?php endif; ?>

<?php if ( $v_def ) : ?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'predio', 20 ); // phpcs:ignore ?>Serviço de administração</h2>
	<p>Com o regime atual e os canais das frações, o preço de referência é de <strong><?php echo esc_html( condu_money( Condominios::preco_servico( (int) $cond->id ) ) ); ?></strong> por mês.</p>
</div>
<?php endif; ?>

<?php if ( ! $v_quotas && ! $v_ocs && ! $v_docs && ! $v_def ) : ?>
	<?php echo condu_empty( 'Resumo do condomínio', 'Use o menu do condomínio para abrir as secções a que tem acesso.', 'predio' ); // phpcs:ignore ?>
<?php endif; ?>
