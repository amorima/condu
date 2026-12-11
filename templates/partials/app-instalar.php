<?php
/**
 * Cartão para instalar o CONDU como app (Condu\App), nas definições da empresa,
 * no perfil do condómino e nas definições da plataforma. Fica escondido até o
 * condu.js o mostrar, e não aparece dentro da app já instalada.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

if ( ! \Condu\App::ativa() ) {
	return;
}
?>
<div class="condu-card" hidden data-condu-app>
	<h2 class="condu-h5"><?php echo condu_icon( 'telemovel', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>App CONDU</h2>
	<p class="condu-small">Instale o CONDU no telemóvel ou no computador. Abre como uma app, sem a barra do browser, e precisa de ligação à internet para mostrar os dados.</p>
	<div class="condu-actions" hidden data-condu-app-instalar><?php echo condu_button( 'Instalar a app', 'secundario', array( 'type' => 'button', 'icon' => 'download' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<p class="condu-small condu-muted" hidden data-condu-app-ios>No iPhone ou no iPad, abra esta página no Safari, toque em Partilhar e depois em «Adicionar ao ecrã principal».</p>
	<p class="condu-small condu-muted" hidden data-condu-app-outros>No Android, abra o menu do Chrome e escolha «Instalar app» ou «Adicionar ao ecrã principal». No computador, use o ícone de instalação na barra de endereço do Chrome ou do Edge.</p>
</div>
