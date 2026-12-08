<?php
/**
 * Menu do utilizador na barra superior: avatar, nome e ligações da conta.
 * Funciona sem JavaScript (<details>); o condu.js fecha-o com Esc e ao clicar fora.
 *
 * @package Condu
 * @var string $perfil empresa, condomino, plataforma, minimo ou publico.
 * @var string $meta   Texto por baixo do nome (empresa, "Condómino", ...).
 */

defined( 'ABSPATH' ) || exit;

$u = wp_get_current_user();
if ( ! $u->exists() ) {
	return;
}
$perfil = isset( $perfil ) ? (string) $perfil : 'minimo';
$meta   = isset( $meta ) && '' !== $meta ? (string) $meta : (string) $u->user_email;
$itens  = array();
if ( 'empresa' === $perfil ) {
	$itens[] = array( 'Definições', condu_url( array( 'vista' => 'definicoes' ) ), 'engrenagem' );
	if ( \Condu\Access::e_titular() ) {
		$itens[] = array( 'Conta e subscrição', condu_url( array( 'vista' => 'conta' ) ), 'cartao' );
	}
} elseif ( 'condomino' === $perfil ) {
	$itens[] = array( 'Definições', condu_url( array( 'vista' => 'perfil' ) ), 'engrenagem' );
} elseif ( 'plataforma' === $perfil ) {
	$itens[] = array( 'Definições', condu_url( array( 'vista' => 'definicoes' ) ), 'engrenagem' );
	$itens[] = array( 'CONDU › Definições', admin_url( 'admin.php?page=condu' ), 'wp-admin' );
} elseif ( 'publico' === $perfil ) {
	// O ícone da casa fica para «Voltar ao site», que está ao lado na barra pública.
	$itens[] = array( 'Área CONDU', condu_url(), 'painel' );
}
// Na barra pública já há «Voltar ao site».
$site = 'publico' !== $perfil ? condu_url_site() : '';
if ( '' !== $site ) {
	$itens[] = array( 'Ir para o site', $site, 'seta-esquerda' );
}
if ( 'plataforma' !== $perfil && ( current_user_can( 'edit_posts' ) || current_user_can( 'condu_admin' ) ) ) {
	$itens[] = array( 'wp-admin', admin_url(), 'wp-admin' );
}
?>
<details class="condu-umenu">
	<summary class="condu-umenu__botao" data-tour="utilizador">
		<span class="condu-sr">Menu da conta: </span>
		<?php echo condu_avatar_utilizador( (int) $u->ID, 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span class="condu-umenu__nome"><?php echo esc_html( $u->display_name ); ?></span>
		<?php echo condu_icon( 'seta-baixo', 16, 'condu-umenu__seta' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</summary>
	<div class="condu-umenu__painel">
		<div class="condu-umenu__cab">
			<?php echo condu_avatar_utilizador( (int) $u->ID, 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="condu-user__text">
				<span class="condu-user__name"><?php echo esc_html( $u->display_name ); ?></span>
				<span class="condu-user__meta"><?php echo esc_html( $meta ); ?></span>
			</span>
		</div>
		<ul class="condu-umenu__lista">
			<?php foreach ( $itens as list( $label, $url, $icone ) ) : ?>
				<li><a class="condu-umenu__item" href="<?php echo esc_url( $url ); ?>"><?php echo condu_icon( $icone, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $label ); ?></span></a></li>
			<?php endforeach; ?>
			<li class="condu-umenu__sep"><a class="condu-umenu__item" href="<?php echo esc_url( wp_logout_url( condu_url() ) ); ?>"><?php echo condu_icon( 'sair', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>Sair</span></a></li>
		</ul>
	</div>
</details>
