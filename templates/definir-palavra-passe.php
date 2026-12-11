<?php
/**
 * Definição da palavra-passe com a ligação do email de recuperação ou do
 * convite do condómino. A chave é validada antes de mostrar o formulário.
 * Com o Google ativo, também se pode continuar com a conta Google do mesmo
 * email, sem palavra-passe (ação google_convite).
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

list( $chave, $login ) = \Condu\Entrada::chave_do_pedido();
$user                  = \Condu\Entrada::utilizador_da_chave( $chave, $login );
$min                   = \Condu\Entrada::MIN_PASSWORD;
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<?php if ( is_wp_error( $user ) ) : ?>
		<h1 class="condu-h3">A ligação já não é válida</h1>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_alert( 'aviso', 'Ligação expirada ou já usada', 'Cada ligação para definir a palavra-passe é válida durante 24 horas e só pode ser usada uma vez. Peça uma nova ligação com o email da conta.' ); // phpcs:ignore ?>
		<div class="condu-actions"><?php echo condu_button( 'Pedir nova ligação', 'primario', array( 'href' => \Condu\Entrada::url_recuperar(), 'icon' => 'email', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<p class="condu-small"><a href="<?php echo esc_url( condu_url() ); ?>">Voltar à entrada</a></p>
	<?php else : ?>
		<h1 class="condu-h3">Definir palavra-passe</h1>
		<p class="condu-muted"><?php echo esc_html( 'Conta: ' . $user->user_email ); ?></p>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_form_open( 'definir_password', array( 'conta' => $login, '_chave' => $chave ) ); // phpcs:ignore ?>
			<?php
			// Ajuda dos gestores de palavras-passe: o identificador da conta.
			echo '<input type="text" class="condu-sr" name="conta_visivel" value="' . esc_attr( $user->user_login ) . '" autocomplete="username" readonly tabindex="-1" aria-hidden="true">';
			echo condu_field( array( 'name' => 'password', 'label' => 'Nova palavra-passe', 'type' => 'password', 'required' => true, 'help' => sprintf( 'Pelo menos %d caracteres.', $min ), 'attrs' => array( 'minlength' => $min, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'password_confirmar', 'label' => 'Confirme a palavra-passe', 'type' => 'password', 'required' => true, 'attrs' => array( 'minlength' => $min, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
			if ( \Condu\Dois_Passos::pode_ativar( $user ) && ! \Condu\Dois_Passos::ativo( $user ) ) {
				echo condu_template( 'partials/dois-passos-opcao' ); // phpcs:ignore
			}
			?>
			<div class="condu-actions"><?php echo condu_button( 'Guardar palavra-passe', 'primario', array( 'icon' => 'cadeado', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
		<?php if ( \Condu\Google::ativo() && ! \Condu\Google::excluido( $user ) ) : ?>
			<p class="condu-auth__ou"><span>ou</span></p>
			<?php echo \Condu\Google::botao( 'google_convite', array( 'conta' => $login, '_chave' => $chave ), 'continue_with' ); // phpcs:ignore ?>
			<p class="condu-small condu-muted"><?php echo esc_html( 'Só com a conta Google do email ' . $user->user_email . '. Assim não precisa de palavra-passe.' ); ?></p>
		<?php endif; ?>
		<p class="condu-small"><a href="<?php echo esc_url( condu_url() ); ?>">Voltar à entrada</a></p>
	<?php endif; ?>
</div>
