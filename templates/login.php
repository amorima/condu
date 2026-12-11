<?php
/**
 * Entrada na área privada: painel da marca e cartão do formulário, com a
 * entrada com o Google por baixo (Condu\Google), quando há Client ID.
 *
 * O formulário envia para o wp-login.php, que inicia a sessão. O campo oculto
 * condu_login faz com que, numa falha, a pessoa volte aqui com o aviso e o
 * identificador preenchido (ver Condu\Entrada), sem ver o ecrã do WordPress.
 * O gancho login_form mostra os campos que os plugins de segurança juntam ao
 * formulário do WordPress (Cloudflare Turnstile, por exemplo).
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
$s       = condu_settings();
$chave   = condu_form_chave( 'entrar' );
$antigo  = condu_form_antigo();
$falhou  = $antigo && $antigo['form'] === $chave;
$destino = \Condu\Entrada::destino_seguro( condu_current_url() );
condu_form_escopo( $chave );
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<h1 class="condu-h3">Entrar no CONDU</h1>
	<p class="condu-muted">Área da empresa gestora e área do condómino.</p>
	<?php echo condu_flash(); // phpcs:ignore ?>
	<form class="condu-form" method="post" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>"<?php echo $falhou ? ' id="' . esc_attr( 'condu-f-' . $chave ) . '" data-condu-erro' : ''; ?>>
		<input type="hidden" name="condu_login" value="1">
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $destino ); ?>">
		<input type="hidden" name="_condu_form" value="<?php echo esc_attr( $chave ); ?>">
		<?php
		echo condu_field( array( 'name' => 'log', 'label' => 'Email ou nome de utilizador', 'required' => true, 'attrs' => array( 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'pwd', 'label' => 'Palavra-passe', 'type' => 'password', 'required' => true, 'attrs' => array( 'autocomplete' => 'current-password' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'rememberme', 'label' => 'Manter sessão iniciada', 'type' => 'checkbox' ) ); // phpcs:ignore
		?>
		<?php
		// Campos dos plugins de segurança do formulário do WordPress (por
		// exemplo, o Cloudflare Turnstile), que recusam a entrada sem eles.
		ob_start();
		do_action( 'login_form' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$extra = trim( (string) ob_get_clean() );
		// O Turnstile ocupa a largura do formulário (o tamanho normal fixa 300 px).
		$extra = str_replace( 'data-size="normal"', 'data-size="flexible"', $extra );
		?>
		<?php if ( '' !== $extra ) : ?>
			<div class="condu-auth__extra"><?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
		<div class="condu-actions"><?php echo condu_button( 'Entrar', 'primario', array( 'icon' => 'seta', 'icon_fim' => true, 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<?php if ( \Condu\Entrada::codigo_ativo() ) : ?>
			<p class="condu-small condu-muted">As contas de empresa e de condómino confirmam a entrada com um código enviado por email, ou com o código da app de autenticação, se tiverem a verificação em dois passos ativa.</p>
		<?php endif; ?>
	<?php echo condu_form_close(); // phpcs:ignore ?>
	<?php if ( \Condu\Google::ativo() ) : ?>
		<p class="condu-auth__ou"><span>ou</span></p>
		<?php echo \Condu\Google::botao( 'google_entrar', array( 'redirect_to' => $destino ), 'signin_with' ); // phpcs:ignore ?>
	<?php endif; ?>
	<p class="condu-small"><a href="<?php echo esc_url( \Condu\Entrada::url_recuperar() ); ?>">Esqueceu-se da palavra-passe?</a></p>
	<?php if ( ! empty( $s['pagina_registo'] ) ) : ?>
		<hr class="condu-sep">
		<p class="condu-small">É uma empresa gestora? <a href="<?php echo esc_url( get_permalink( (int) $s['pagina_registo'] ) ); ?>">Experimente 30 dias sem cartão</a>.</p>
	<?php endif; ?>
</div>
