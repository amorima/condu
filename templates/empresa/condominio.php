<?php
/**
 * Ficha do condomínio, organizada por separadores.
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
$tabs = array(
	'resumo'      => 'Resumo',
	'fracoes'     => 'Frações e condóminos',
	'quotas'      => 'Quotas',
	'ocorrencias' => 'Ocorrências',
	'despesas'    => 'Despesas',
	'sinistros'   => 'Sinistros',
	'assembleias' => 'Assembleias',
	'documentos'  => 'Documentos',
	'comunicacao' => 'Mural e espaços',
	'definicoes'  => 'Definições',
);
$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'resumo'; // phpcs:ignore
$tab  = isset( $tabs[ $tab ] ) ? $tab : 'resumo';
$rw   = Access::pode_escrever( $cid );
?>
<?php
$icones = array(
	'resumo'      => 'grafico',
	'fracoes'     => 'chave',
	'quotas'      => 'euro',
	'ocorrencias' => 'ferramenta',
	'despesas'    => 'documento',
	'sinistros'   => 'escudo',
	'assembleias' => 'calendario',
	'documentos'  => 'documento',
	'comunicacao' => 'mural',
	'definicoes'  => 'engrenagem',
);
?>
<div class="condu-ficha">
	<nav class="condu-crumbs" aria-label="Localização">
		<ol>
			<li><a href="<?php echo esc_url( condu_url() ); ?>">Condomínios</a></li>
			<li aria-current="page"><?php echo esc_html( $cond->nome ); ?></li>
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
<?php echo Frontend::tabs( $tabs, $tab, array( 'vista' => 'condominio', 'c' => $cid ), $icones ); // phpcs:ignore ?>
<section class="condu-panel">
	<?php echo condu_template( 'empresa/tab-' . $tab, array( 'cond' => $cond, 'rw' => $rw ) ); // phpcs:ignore ?>
</section>
