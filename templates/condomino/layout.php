<?php
/**
 * Moldura da área do condómino: shell com menu lateral. Só mostra o condomínio
 * onde tem fração (RN23).
 *
 * Para acrescentar uma vista: junta a chave a $menu (com ícone em $icones) e cria
 * templates/condomino/<chave>.php.
 *
 * @package Condu
 * @var string $vista
 * @var string $flash
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$conds = Access::condominios_do_condomino();
$cid   = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0; // phpcs:ignore
$ids   = array_map( static fn( $c ) => (int) $c->id, $conds );
if ( ! in_array( $cid, $ids, true ) ) {
	$cid = (int) ( get_user_meta( get_current_user_id(), 'condu_condominio', true ) ?: $ids[0] );
	$cid = in_array( $cid, $ids, true ) ? $cid : $ids[0];
}
update_user_meta( get_current_user_id(), 'condu_condominio', $cid );
$cond    = null;
foreach ( $conds as $c ) {
	if ( (int) $c->id === $cid ) {
		$cond = $c;
	}
}
$fracoes = array_values( array_filter( Access::fracoes_do_utilizador(), static fn( $f ) => (int) $f->condominio_id === $cid ) );
$lidas   = Comunicacao::nao_lidas();
$menu    = array(
	'painel'      => 'Início',
	'quotas'      => 'Quotas',
	'ocorrencias' => 'Ocorrências',
	'documentos'  => 'Documentos',
	'assembleias' => 'Assembleias',
	'mural'       => 'Mural',
	'mensagens'   => 'Mensagens',
	'reservas'    => 'Reservas',
	'perfil'      => 'Perfil',
);
$icones  = array(
	'painel'      => 'inicio',
	'quotas'      => 'euro',
	'ocorrencias' => 'ferramenta',
	'documentos'  => 'documento',
	'assembleias' => 'calendario',
	'mural'       => 'mural',
	'mensagens'   => 'mensagem',
	'reservas'    => 'reserva',
	'perfil'      => 'perfil',
);
$vista = 'ocorrencia' === $vista ? 'ocorrencia' : ( isset( $menu[ $vista ] ) ? $vista : 'painel' );
$vars  = array(
	'cond'    => $cond,
	'cid'     => $cid,
	'fracoes' => $fracoes,
	'resp'    => Access::e_responsavel( $cid ),
);

$itens = array();
foreach ( $menu as $k => $label ) {
	$itens[] = array(
		'label' => $label,
		'url'   => condu_url( array( 'vista' => $k ) ),
		'icone' => $icones[ $k ],
		'atual' => $k === $vista || ( 'ocorrencia' === $vista && 'ocorrencias' === $k ),
		'count' => 'mensagens' === $k ? (int) $lidas : 0,
		'sr'    => 'mensagens' === $k ? (int) $lidas . ' por ler' : '',
		'tour'  => $k,
	);
}

/*
 * Topo do menu lateral: condomínio e frações em contexto, e o seletor de
 * condomínio. Com o menu recolhido, o seletor fica escondido e o avatar passa a
 * botão que expande o menu e põe o foco no seletor.
 */
$varios = count( $conds ) > 1;
ob_start();
?>
<div class="condu-nav__contexto<?php echo $varios ? ' condu-nav__contexto--seletor' : ''; ?>" data-rotulo="<?php echo esc_attr( $cond->nome ); ?>">
	<?php echo condu_avatar_condominio( $cond, array( 'tamanho' => 'sm' ) ); // phpcs:ignore ?>
	<span class="condu-nav__rotulo condu-nav__contexto-texto">
		<strong><?php echo esc_html( $cond->nome ); ?></strong>
		<span><?php echo esc_html( ( count( $fracoes ) > 1 ? 'Frações ' : 'Fração ' ) . implode( ', ', array_map( static fn( $f ) => $f->designacao, $fracoes ) ) ); ?></span>
		<?php if ( $vars['resp'] ) : ?>
			<span class="condu-badge condu-badge--info">Responsável de prédio</span>
		<?php endif; ?>
	</span>
</div>
<?php if ( $varios ) : ?>
	<button type="button" class="condu-nav__expandir" data-condu-nav-expandir data-rotulo="Mudar de condomínio" aria-label="<?php echo esc_attr( sprintf( 'Mudar de condomínio (atual: %s)', $cond->nome ) ); ?>" aria-controls="condu-nav">
		<?php echo condu_avatar_condominio( $cond, array( 'tamanho' => 'sm' ) ); // phpcs:ignore ?>
	</button>
	<form method="get" class="condu-inline condu-nav__trocar">
		<?php
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<input type="hidden" name="page_id" value="' . (int) condu_settings()['pagina_area'] . '">';
		}
		$opts = array();
		foreach ( $conds as $c ) {
			$opts[ $c->id ] = $c->nome;
		}
		echo condu_field( array( 'name' => 'c', 'label' => 'Condomínio', 'type' => 'select', 'options' => $opts, 'value' => $cid, 'attrs' => array( 'data-autosubmit' => '1' ) ) ); // phpcs:ignore
		?>
		<noscript><?php echo condu_button( 'Mudar', 'secundario' ); // phpcs:ignore ?></noscript>
	</form>
<?php endif; ?>
<?php
$topo = (string) ob_get_clean();

ob_start();
?>
<?php echo $flash; // phpcs:ignore ?>
<div class="condu-main">
	<?php echo condu_template( 'ocorrencia' === $vista ? 'partials/ocorrencia' : 'condomino/' . $vista, $vars ); // phpcs:ignore ?>
</div>
<?php
$conteudo = (string) ob_get_clean();

echo Frontend::shell( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'perfil'   => 'condomino',
		'meta'     => 'Condómino',
		'grupos'   => array( array( 'titulo' => '', 'itens' => $itens ) ),
		'topo_nav' => $topo,
		'conteudo' => $conteudo,
	)
);
