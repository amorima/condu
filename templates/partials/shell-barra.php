<?php
/**
 * Barra superior fixa: botão do menu lateral, marca e, à direita, as ligações
 * públicas ou o menu do utilizador.
 *
 * @package Condu
 * @var string $perfil  empresa, condomino, plataforma, minimo ou publico.
 * @var string $meta    Texto por baixo do nome no menu do utilizador.
 * @var bool   $com_nav Mostra o botão que recolhe o menu lateral (ou abre a gaveta).
 * @var string $atual   Na barra pública: entrar, registo ou simulador.
 */

defined( 'ABSPATH' ) || exit;

$perfil  = isset( $perfil ) ? (string) $perfil : 'minimo';
$meta    = isset( $meta ) ? (string) $meta : '';
$com_nav = ! empty( $com_nav );
$atual   = isset( $atual ) ? (string) $atual : '';
$ligacoes = 'publico' === $perfil ? \Condu\Frontend::ligacoes_publicas() : array();
if ( 'plataforma' === $perfil ) {
	// Administrador da plataforma: as definições, os preços e o Stripe ficam no wp-admin.
	$ligacoes['wp-admin'] = array( 'label' => 'CONDU › Definições', 'url' => admin_url( 'admin.php?page=condu' ), 'opcional' => true );
}
?>
<header class="condu-bar">
	<?php if ( $com_nav ) : ?>
		<button type="button" class="condu-bar__menu" aria-controls="condu-nav" aria-expanded="true" aria-label="Recolher o menu lateral" data-condu-nav-toggle>
			<?php echo condu_icon( 'painel-lateral', 20, 'condu-bar__ic-largo' ) . condu_icon( 'menu', 22, 'condu-bar__ic-estreito' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
	<?php endif; ?>
	<a class="condu-bar__marca" href="<?php echo esc_url( condu_url() ); ?>"><?php echo condu_template( 'partials/marca' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
	<div class="condu-bar__fim">
		<?php if ( $ligacoes ) : ?>
			<nav class="condu-bar__ligacoes" aria-label="Acesso">
				<?php foreach ( $ligacoes as $k => $l ) : ?>
					<a class="<?php echo esc_attr( 'condu-bar__ligacao' . ( ! empty( $l['destaque'] ) ? ' condu-bar__ligacao--destaque' : '' ) . ( ! empty( $l['opcional'] ) ? ' condu-bar__ligacao--opcional' : '' ) ); ?>" href="<?php echo esc_url( $l['url'] ); ?>"<?php echo $k === $atual ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $l['label'] ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
		<?php if ( is_user_logged_in() ) : ?>
			<?php echo condu_template( 'partials/shell-utilizador', array( 'perfil' => $perfil, 'meta' => $meta ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endif; ?>
	</div>
</header>
