<?php
/**
 * Cartão para rever o tutorial, nas definições da conta da empresa e no perfil do
 * condómino. O tutorial precisa do condu.js: o cartão fica escondido e o script
 * mostra-o quando há passos para esta área (Condu\Tutorial).
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="condu-card" hidden data-condu-tour-item>
	<h2 class="condu-h5"><?php echo condu_icon( 'info', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Tutorial</h2>
	<p class="condu-small">Uma visita guiada, em poucos passos, pelas funções principais da área.</p>
	<div class="condu-actions"><?php echo condu_button( 'Ver tutorial', 'secundario', array( 'type' => 'button', 'icon' => 'seta', 'data-condu-tour-abrir' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
</div>
