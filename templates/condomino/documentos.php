<?php
/**
 * Arquivo do condomínio para o condómino, organizado por tipo e pesquisável.
 *
 * @package Condu
 * @var int $cid
 */

use Condu\Documentos;

defined( 'ABSPATH' ) || exit;

$cat  = isset( $_GET['cat'] ) ? sanitize_key( $_GET['cat'] ) : ''; // phpcs:ignore
$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
$docs = Documentos::lista( $cid, $cat, $q );
$by   = array();
foreach ( $docs as $d ) {
	$by[ $d->categoria ][] = $d;
}
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'documento', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Documentos</h1></div>
<form method="get" class="condu-card condu-inline" role="search">
	<input type="hidden" name="vista" value="documentos">
	<?php
	if ( ! get_option( 'permalink_structure' ) ) {
		echo '<input type="hidden" name="page_id" value="' . (int) condu_settings()['pagina_area'] . '">';
	}
	echo condu_field( array( 'name' => 'cat', 'label' => 'Tipo', 'type' => 'select', 'options' => array( '' => 'Todos' ) + Documentos::CATEGORIAS, 'value' => $cat ) ); // phpcs:ignore
	echo condu_field( array( 'name' => 'q', 'label' => 'Pesquisar', 'type' => 'search', 'value' => $q, 'attrs' => array( 'placeholder' => 'Ata, orçamento, seguro…' ) ) ); // phpcs:ignore
	echo condu_button( 'Procurar', 'secundario', array( 'icon' => 'pesquisar' ) ); // phpcs:ignore
	?>
</form>
<?php if ( ! $docs ) : ?>
	<div class="condu-card"><?php echo condu_empty( 'Não há documentos' . ( $q || $cat ? ' com estes filtros' : '' ) . '.', '', 'documentos' ); // phpcs:ignore ?></div>
<?php endif; ?>
<div class="condu-grid condu-grid--2">
	<?php foreach ( Documentos::CATEGORIAS as $k => $label ) : ?>
		<?php
		if ( empty( $by[ $k ] ) ) {
			continue;
		}
		?>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo esc_html( $label ); ?></h2>
			<ul class="condu-docs">
				<?php foreach ( $by[ $k ] as $d ) : ?>
					<?php $f = (bool) $d->fracao_id; // Documentos::lista() só devolve os documentos de fração do próprio condómino. ?>
					<li>
						<?php echo condu_ligacao_documento( $d, '', 'documentos' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="condu-small condu-muted"><?php echo esc_html( condu_date( $d->criado_em ) . ' · ' . size_format( (int) $d->tamanho ) . ( $f ? ' · só para si' : '' ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endforeach; ?>
</div>
