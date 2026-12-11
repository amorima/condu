<?php
/**
 * Definições da conta do administrador da plataforma: perfil e palavra-passe.
 * As definições da plataforma (preços, Stripe, tarefas diárias) ficam no
 * wp-admin, em CONDU › Definições.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'engrenagem', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><h1 class="condu-h2">Definições</h1></div>
<p class="condu-small condu-muted">Os preços, as chaves do Stripe e a tarefa diária estão no wp-admin, em <a href="<?php echo esc_url( admin_url( 'admin.php?page=condu' ) ); ?>">CONDU › Definições</a>.</p>

<div class="condu-grid condu-grid--2">
	<?php echo condu_template( 'partials/perfil-dados', array( 'ajuda_email' => 'Pode alterá-lo no wp-admin, em Utilizadores › Perfil.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<div>
		<?php echo condu_template( 'partials/perfil-password' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php echo condu_template( 'partials/app-instalar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</div>
