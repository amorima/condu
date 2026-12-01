<?php
/**
 * Entrada na área privada: painel da marca e cartão do formulário.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
$s = condu_settings();
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<h1 class="condu-h3">Entrar no CONDU</h1>
	<p class="condu-muted">Área da empresa gestora e área do condómino.</p>
	<?php echo condu_flash(); // phpcs:ignore ?>
	<?php
	wp_login_form(
		array(
			'redirect'       => condu_url(),
			'label_username' => 'Email ou nome de utilizador',
			'label_password' => 'Palavra-passe',
			'label_remember' => 'Manter sessão iniciada',
			'label_log_in'   => 'Entrar',
			'form_id'        => 'condu-login',
		)
	);
	?>
	<p class="condu-small"><a href="<?php echo esc_url( wp_lostpassword_url( condu_url() ) ); ?>">Esqueceu-se da palavra-passe?</a></p>
	<?php if ( ! empty( $s['pagina_registo'] ) ) : ?>
		<hr class="condu-sep">
		<p class="condu-small">É uma empresa gestora? <a href="<?php echo esc_url( get_permalink( (int) $s['pagina_registo'] ) ); ?>">Experimente 30 dias sem cartão</a>.</p>
	<?php endif; ?>
</div>
