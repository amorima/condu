<?php
/**
 * Cartão da palavra-passe. Comum à empresa e ao condómino.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'cadeado', 20 ); // phpcs:ignore ?>Palavra-passe</h2>
	<p class="condu-small">Depois de mudar, esta sessão continua aberta e as sessões noutros dispositivos terminam.</p>
	<?php echo condu_form_open( 'perfil_password' ); // phpcs:ignore ?>
		<?php
		echo condu_field( array( 'name' => 'password_atual', 'label' => 'Palavra-passe atual', 'type' => 'password', 'required' => true, 'attrs' => array( 'autocomplete' => 'current-password' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'password_nova', 'label' => 'Nova palavra-passe', 'type' => 'password', 'required' => true, 'help' => 'Pelo menos 10 caracteres.', 'attrs' => array( 'minlength' => 10, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'password_confirmar', 'label' => 'Confirme a nova palavra-passe', 'type' => 'password', 'required' => true, 'attrs' => array( 'minlength' => 10, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
		?>
		<div class="condu-actions"><?php echo condu_button( 'Mudar palavra-passe', 'secundario', array( 'icon' => 'cadeado' ) ); // phpcs:ignore ?></div>
	</form>
	<p class="condu-small"><a href="<?php echo esc_url( wp_lostpassword_url( condu_url() ) ); ?>">Não se lembra da palavra-passe atual? Peça uma ligação para a redefinir.</a></p>
</div>
