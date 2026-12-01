<?php
/**
 * Recuperação da palavra-passe: pede o email de recuperação sem sair do CONDU.
 * A resposta é sempre a mesma, exista ou não a conta.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<h1 class="condu-h3">Recuperar a palavra-passe</h1>
	<p class="condu-muted">Indique o email ou o nome de utilizador da conta. Enviamos uma ligação para definir uma nova palavra-passe.</p>
	<?php echo condu_flash(); // phpcs:ignore ?>
	<?php echo condu_form_open( 'recuperar_password' ); // phpcs:ignore ?>
		<?php echo condu_field( array( 'name' => 'login', 'label' => 'Email ou nome de utilizador', 'required' => true, 'attrs' => array( 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false' ) ) ); // phpcs:ignore ?>
		<div class="condu-actions"><?php echo condu_button( 'Enviar ligação', 'primario', array( 'icon' => 'email', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
	<?php echo condu_form_close(); // phpcs:ignore ?>
	<p class="condu-small"><a href="<?php echo esc_url( condu_url() ); ?>">Voltar à entrada</a></p>
</div>
