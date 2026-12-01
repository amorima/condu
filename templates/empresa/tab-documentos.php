<?php
/**
 * Arquivo do condomínio e declarações de encargos.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Condominios;
use Condu\Db;
use Condu\Documentos;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$cid  = (int) $cond->id;
$cat  = isset( $_GET['cat'] ) ? sanitize_key( $_GET['cat'] ) : ''; // phpcs:ignore
$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore
$docs = Documentos::lista( $cid, $cat, $q );
$decl = Db::where( 'declaracoes', array( 'condominio_id' => $cid ), 'pedido_em DESC' );

// Frações do condomínio numa só consulta, em vez de uma por documento ou declaração.
$fr_map = array();
foreach ( Condominios::fracoes( $cid, false ) as $f ) {
	$fr_map[ (int) $f->id ] = $f;
}
// Condóminos a que os documentos e as declarações estão ligados, também numa só
// consulta: cada documento de fração é de um condómino e não passa ao seguinte
// depois de uma venda (RN08, RN20).
$cdm_ids = array_merge( array_map( static fn( $d ) => (int) $d->condomino_id, $docs ), array_map( static fn( $d ) => (int) $d->condomino_id, $decl ) );
$cdm_ids = array_values( array_unique( array_filter( $cdm_ids ) ) );
$cdm_map = array();
foreach ( $cdm_ids ? Db::where( 'condominos', array( 'id' => $cdm_ids ) ) : array() as $cd ) {
	$cdm_map[ (int) $cd->id ] = $cd;
}
/**
 * Texto de quem vê um documento ou declaração de fração.
 */
$de_quem = static function ( object $d, ?object $f ) use ( $cdm_map ): string {
	$cd   = $cdm_map[ (int) $d->condomino_id ] ?? null;
	$html = esc_html( $f ? 'Fração ' . $f->designacao : 'Fração' ) . '<br><span class="condu-small condu-muted">';
	if ( ! $cd ) {
		return $html . 'Sem condómino. Só a empresa vê.</span>';
	}
	return $html . esc_html( $cd->nome . ( (int) $cd->ativo ? '' : ' (antigo condómino). Só a empresa vê.' ) ) . '</span>';
};
?>
<?php if ( $decl ) : ?>
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore ?>Declarações de encargos</h2>
		<?php
		$rows = array();
		foreach ( $decl as $d ) {
			$f      = $fr_map[ (int) $d->fracao_id ] ?? null;
			$acao   = 'pendente' === $d->estado && $rw ? condu_form_open( 'declaracao_emitir', array( 'c' => $cid, 'declaracao' => $d->id ) ) . condu_button( 'Emitir agora', 'primario', array( 'icon' => 'documento' ) ) . '</form>' : ( $d->documento_id ? '<a href="' . esc_url( Documentos::url( (int) $d->documento_id ) ) . '">Abrir</a>' : '' );
			$cd     = $cdm_map[ (int) $d->condomino_id ] ?? null;
			$rows[] = array( esc_html( $f ? $f->designacao : '—' ) . ( $cd ? '<br><span class="condu-small condu-muted">' . esc_html( $cd->nome ) . '</span>' : '' ), esc_html( condu_date( $d->pedido_em ) ), esc_html( condu_date( $d->prazo ) ), condu_badge( 'pendente' === $d->estado ? ( $d->prazo < condu_today() ? 'atraso' : 'pendente' ) : 'emitida_decl' ), $acao );
		}
		echo Frontend::table( array( 'Fração', 'Pedido', 'Prazo legal', 'Estado', 'Ações' ), $rows ); // phpcs:ignore
		?>
	</div>
<?php endif; ?>

<div class="condu-card">
	<div class="condu-card__head">
		<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore ?>Arquivo</h2>
		<form method="get" class="condu-inline" role="search">
			<?php foreach ( array( 'vista' => 'condominio', 'c' => $cid, 'tab' => 'documentos' ) as $k => $v ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $k ); ?>" value="<?php echo esc_attr( (string) $v ); ?>">
			<?php endforeach; ?>
			<?php
			if ( ! get_option( 'permalink_structure' ) ) {
				echo '<input type="hidden" name="page_id" value="' . (int) condu_settings()['pagina_area'] . '">';
			}
			echo condu_field( array( 'name' => 'cat', 'label' => 'Tipo', 'type' => 'select', 'options' => array( '' => 'Todos' ) + Documentos::CATEGORIAS, 'value' => $cat ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'q', 'label' => 'Pesquisar', 'type' => 'search', 'value' => $q ) ); // phpcs:ignore
			echo condu_button( 'Filtrar', 'secundario', array( 'icon' => 'pesquisar' ) ); // phpcs:ignore
			?>
		</form>
	</div>
	<?php
	$rows = array();
	foreach ( $docs as $d ) {
		$f      = $fr_map[ (int) $d->fracao_id ] ?? null;
		$rows[] = array(
			'<a href="' . esc_url( Documentos::url( (int) $d->id ) ) . '">' . esc_html( $d->titulo ) . '</a>',
			esc_html( Documentos::CATEGORIAS[ $d->categoria ] ?? $d->categoria ),
			( (int) $d->fracao_id > 0 ? $de_quem( $d, $f ) : esc_html( 'Todos' ) ) . ( $d->visivel ? '' : ' ' . condu_badge( 'interno' ) ),
			esc_html( size_format( (int) $d->tamanho ) ),
			esc_html( condu_date( $d->criado_em ) ),
		);
	}
	echo Frontend::table( array( 'Documento', 'Tipo', 'Visível para', 'Tamanho', 'Data' ), $rows, 'Sem documentos.', array( 'num' => array( 3 ), 'ilustracao' => 'documentos' ) ); // phpcs:ignore
	?>
</div>

<?php if ( $rw ) : ?>
	<details class="condu-card condu-disclosure">
		<summary class="condu-h5">Arquivar documento</summary>
		<?php echo condu_form_open( 'documento_enviar', array( 'c' => $cid ), true ); // phpcs:ignore ?>
			<div class="condu-grid condu-grid--2">
				<?php
				$fr = array( 0 => 'Todos os condóminos' );
				foreach ( $fr_map as $f ) {
					if ( (int) $f->ativa ) {
						$fr[ $f->id ] = 'Só o condómino atual da fração ' . $f->designacao;
					}
				}
				echo condu_field( array( 'name' => 'titulo', 'label' => 'Título', 'required' => true ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'categoria', 'label' => 'Tipo', 'type' => 'select', 'options' => Documentos::CATEGORIAS ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'fracao_id', 'label' => 'Visível para', 'type' => 'select', 'options' => $fr, 'help' => 'Com uma fração, o documento fica ligado ao condómino atual dela e só ele o vê. Se a fração for vendida, o novo condómino não o vê.' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'ficheiro', 'label' => 'Ficheiro', 'type' => 'file', 'required' => true, 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.', 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
				?>
			</div>
			<?php echo condu_field( array( 'name' => 'interno', 'label' => 'Documento interno da empresa (não aparece aos condóminos)', 'type' => 'checkbox' ) ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Arquivar', 'primario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
		</form>
	</details>
<?php endif; ?>
