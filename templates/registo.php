<?php
/**
 * Registo de empresa gestora com 30 dias de experiência (RN01, RN02).
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
$s = condu_settings();
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<h1 class="condu-h3">Criar conta de empresa</h1>
	<p class="condu-muted"><?php echo esc_html( sprintf( '%d dias de experiência, sem cartão. Depois, paga só pelas frações ativas, a partir de %s por mês.', (int) $s['experiencia_dias'], condu_money( $s['minimo_mensal'] ) ) ); ?></p>
	<?php echo condu_form_open( 'registo_empresa' ); // phpcs:ignore ?>
		<?php
		echo condu_field( array( 'name' => 'nome', 'label' => 'Nome da empresa', 'required' => true, 'attrs' => array( 'autocomplete' => 'organization' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'nif', 'label' => 'NIF', 'attrs' => array( 'inputmode' => 'numeric', 'pattern' => '[0-9 ]{9,11}' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'responsavel', 'label' => 'O seu nome', 'required' => true, 'attrs' => array( 'autocomplete' => 'name' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'attrs' => array( 'autocomplete' => 'email' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone', 'type' => 'tel', 'attrs' => array( 'autocomplete' => 'tel' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'password', 'label' => 'Palavra-passe', 'type' => 'password', 'required' => true, 'help' => 'Pelo menos 10 caracteres.', 'attrs' => array( 'minlength' => 10, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'plano', 'label' => 'Plano depois da experiência', 'type' => 'select', 'options' => array( 'mensal' => 'Mensal', 'anual' => 'Anual (paga 10 meses)' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'termos', 'label' => 'Aceito os termos de utilização e a política de privacidade', 'type' => 'checkbox', 'required' => true ) ); // phpcs:ignore
		?>
		<div class="condu-actions"><?php echo condu_button( 'Começar experiência', 'primario', array( 'icon' => 'seta', 'icon_fim' => true ) ); // phpcs:ignore ?></div>
	</form>
	<hr class="condu-sep">
	<p class="condu-small">Já tem conta? <a href="<?php echo esc_url( condu_url() ); ?>">Entrar</a>.</p>
</div>
