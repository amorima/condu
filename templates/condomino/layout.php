<?php
/**
 * Moldura da área do condómino. Só mostra o condomínio onde tem fração (RN23).
 *
 * @package Condu
 * @var string $vista
 * @var string $flash
 */

use Condu\Access;
use Condu\Comunicacao;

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
$u       = wp_get_current_user();
$nome_u  = $u->exists() ? $u->display_name : '';
$vista = 'ocorrencia' === $vista ? 'ocorrencia' : ( isset( $menu[ $vista ] ) ? $vista : 'painel' );
$vars  = array(
	'cond'    => $cond,
	'cid'     => $cid,
	'fracoes' => $fracoes,
	'resp'    => Access::e_responsavel( $cid ),
);
?>
<header class="condu-top">
	<a class="condu-top__brand" href="<?php echo esc_url( condu_url() ); ?>"><?php echo condu_template( 'partials/marca' ); // phpcs:ignore ?></a>
	<div class="condu-top__context">
		<?php echo condu_avatar( $cond->nome, array( 'tamanho' => 'sm' ) ); // phpcs:ignore ?>
		<strong><?php echo esc_html( $cond->nome ); ?></strong>
		<span class="condu-small condu-muted"><?php echo esc_html( ( count( $fracoes ) > 1 ? 'Frações ' : 'Fração ' ) . implode( ', ', array_map( static fn( $f ) => $f->designacao, $fracoes ) ) ); ?></span>
		<?php if ( $vars['resp'] ) : ?>
			<span class="condu-badge condu-badge--info"><span class="condu-badge__dot" aria-hidden="true"></span>Responsável de prédio</span>
		<?php endif; ?>
	</div>
	<div class="condu-top__user">
		<?php if ( count( $conds ) > 1 ) : ?>
			<form method="get" class="condu-inline">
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
			</form>
		<?php endif; ?>
		<span class="condu-user">
			<span class="condu-user__avatar" aria-hidden="true"><?php echo esc_html( condu_iniciais( $nome_u ) ); ?></span>
			<span class="condu-user__text">
				<span class="condu-user__name"><?php echo esc_html( $nome_u ); ?></span>
				<span class="condu-user__meta">Condómino</span>
			</span>
		</span>
		<?php echo condu_button( 'Sair', 'fantasma', array( 'href' => wp_logout_url( condu_url() ), 'icon' => 'sair' ) ); // phpcs:ignore ?>
	</div>
</header>
<nav class="condu-tabs condu-tabs--main" aria-label="Principal">
	<ul>
		<?php foreach ( $menu as $k => $label ) : ?>
			<li><a href="<?php echo esc_url( condu_url( array( 'vista' => $k ) ) ); ?>"<?php echo ( $k === $vista || ( 'ocorrencia' === $vista && 'ocorrencias' === $k ) ) ? ' aria-current="page"' : ''; ?>><?php echo condu_icon( $icones[ $k ], 18 ); // phpcs:ignore ?><span><?php echo esc_html( $label ); ?></span><?php echo 'mensagens' === $k ? condu_count( (int) $lidas, (int) $lidas . ' por ler' ) : ''; // phpcs:ignore ?></a></li>
		<?php endforeach; ?>
	</ul>
</nav>
<?php echo $flash; // phpcs:ignore ?>
<main class="condu-main">
	<?php echo condu_template( 'ocorrencia' === $vista ? 'partials/ocorrencia' : 'condomino/' . $vista, $vars ); // phpcs:ignore ?>
</main>
