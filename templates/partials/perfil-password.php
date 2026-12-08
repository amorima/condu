<?php
/**
 * Cartão da palavra-passe. Comum à empresa e ao condómino.
 *
 * Quem nunca escolheu uma palavra-passe (conta criada com o Google ou convite
 * aceite com o Google) define uma sem a atual; só depois pode desligar o Google.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

$definida = \Condu\Google::password_definida( get_current_user_id() );
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'cadeado', 20 ); // phpcs:ignore ?>Palavra-passe</h2>
	<?php if ( $definida ) : ?>
		<p class="condu-small">Depois de mudar, esta sessão continua aberta e as sessões noutros dispositivos terminam.</p>
	<?php else : ?>
		<p class="condu-small">Esta conta ainda não tem palavra-passe: entra com a conta Google. Defina uma para poder entrar também com o email e a palavra-passe.</p>
	<?php endif; ?>
	<?php echo condu_form_open( 'perfil_password' ); // phpcs:ignore ?>
		<?php
		if ( $definida ) {
			echo condu_field( array( 'name' => 'password_atual', 'label' => 'Palavra-passe atual', 'type' => 'password', 'required' => true, 'attrs' => array( 'autocomplete' => 'current-password' ) ) ); // phpcs:ignore
		}
		echo condu_field( array( 'name' => 'password_nova', 'label' => 'Nova palavra-passe', 'type' => 'password', 'required' => true, 'help' => 'Pelo menos 10 caracteres.', 'attrs' => array( 'minlength' => 10, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'password_confirmar', 'label' => 'Confirme a nova palavra-passe', 'type' => 'password', 'required' => true, 'attrs' => array( 'minlength' => 10, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
		?>
		<div class="condu-actions"><?php echo condu_button( $definida ? 'Mudar palavra-passe' : 'Definir palavra-passe', 'secundario', array( 'icon' => 'cadeado' ) ); // phpcs:ignore ?></div>
	</form>
	<?php if ( $definida ) : ?>
		<p class="condu-small"><a href="<?php echo esc_url( \Condu\Entrada::url_recuperar() ); ?>">Não se lembra da palavra-passe atual? Peça uma ligação para a redefinir.</a></p>
	<?php endif; ?>
</div>
