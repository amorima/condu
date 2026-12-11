<?php
/**
 * Confirmação do email do registo de empresa (RN01), aberta pela ligação do
 * email. Abrir a ligação não cria a conta: os filtros de correio abrem as
 * ligações sozinhos. A conta só é criada com o formulário, que envia a ação
 * registo_confirmar com a palavra-passe escolhida aqui, por quem recebeu o
 * email. Os dados guardados (nome, NIF, responsável) aparecem para quem
 * confirma reconhecer o registo: outra pessoa pode ter enviado o formulário
 * com este email.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

$chave   = \Condu\Registos::chave_do_pedido();
$p       = '' !== $chave ? \Condu\Registos::por_chave( $chave ) : null;
$s       = condu_settings();
$reg     = (int) ( $s['pagina_registo'] ?? 0 );
$url_reg = $reg ? (string) get_permalink( $reg ) : '';
$conta   = $p && email_exists( (string) $p->email );
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<?php if ( ! $p ) : ?>
		<h1 class="condu-h3">A ligação já não é válida</h1>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_alert( 'aviso', 'Ligação expirada ou já usada', 'Cada ligação de confirmação é válida durante 24 horas e só pode ser usada uma vez. Um novo registo com o mesmo email também anula a ligação anterior. Se ainda não tem conta, registe a empresa de novo.' ); // phpcs:ignore ?>
		<?php if ( $url_reg ) : ?>
			<div class="condu-actions"><?php echo condu_button( 'Registar a empresa', 'primario', array( 'href' => $url_reg, 'icon' => 'seta', 'icon_fim' => true, 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<?php endif; ?>
		<p class="condu-small">Já confirmou o registo? <a href="<?php echo esc_url( condu_url() ); ?>">Entrar</a> ou <a href="<?php echo esc_url( \Condu\Entrada::url_recuperar() ); ?>">recuperar a palavra-passe</a>.</p>
	<?php elseif ( $conta ) : ?>
		<h1 class="condu-h3">Não é possível concluir este registo</h1>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_alert( 'aviso', 'Não foi possível criar a conta com esta ligação', 'Se já tem conta no CONDU, entre com o email e a palavra-passe ou peça uma nova palavra-passe.' ); // phpcs:ignore ?>
		<div class="condu-actions"><?php echo condu_button( 'Entrar', 'primario', array( 'href' => condu_url(), 'icon' => 'seta', 'icon_fim' => true, 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<p class="condu-small"><a href="<?php echo esc_url( \Condu\Entrada::url_recuperar() ); ?>">Recuperar a palavra-passe</a></p>
	<?php else : ?>
		<?php $d = \Condu\Registos::dados( $p ); ?>
		<h1 class="condu-h3"><?php echo esc_html( 'Confirmar o registo da empresa ' . $d['nome'] ); ?></h1>
		<p class="condu-muted"><?php echo esc_html( 'Conta: ' . $d['email'] ); ?></p>
		<dl class="condu-dl">
			<div><dt>NIF</dt><dd><?php echo esc_html( '' !== $d['nif'] ? $d['nif'] : 'Não indicado' ); ?></dd></div>
			<div><dt>Responsável</dt><dd><?php echo esc_html( $d['responsavel'] ); ?></dd></div>
		</dl>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php if ( is_user_logged_in() ) : ?>
			<?php $atual = wp_get_current_user(); ?>
			<?php echo condu_alert( 'aviso', 'Tem sessão iniciada com outra conta', 'Está a usar o CONDU como ' . $atual->user_email . '. Para criar a conta da empresa, termine primeiro esta sessão; depois volta a esta página.' ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Terminar sessão e continuar', 'primario', array( 'href' => wp_logout_url( \Condu\Registos::url_confirmar( $chave ) ), 'icon' => 'sair', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<?php else : ?>
			<p><?php echo esc_html( sprintf( 'Ao confirmar, criamos a conta com a palavra-passe que escolher agora e começam os %d dias de experiência, sem cartão. Se não reconhece estes dados, não confirme e registe a empresa de novo.', (int) $s['experiencia_dias'] ) ); ?></p>
			<?php echo condu_form_open( 'registo_confirmar', array( '_chave' => $chave ) ); // phpcs:ignore ?>
				<?php
				$min = \Condu\Entrada::MIN_PASSWORD;
				// Ajuda dos gestores de palavras-passe: o identificador da conta.
				echo '<input type="text" class="condu-sr" name="conta_visivel" value="' . esc_attr( $d['email'] ) . '" autocomplete="username" readonly tabindex="-1" aria-hidden="true">';
				echo condu_field( array( 'name' => 'password', 'label' => 'Palavra-passe', 'type' => 'password', 'required' => true, 'help' => sprintf( 'Pelo menos %d caracteres.', $min ), 'attrs' => array( 'minlength' => $min, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'password_confirmar', 'label' => 'Confirme a palavra-passe', 'type' => 'password', 'required' => true, 'attrs' => array( 'minlength' => $min, 'autocomplete' => 'new-password' ) ) ); // phpcs:ignore
				echo condu_template( 'partials/dois-passos-opcao', array( 'papel' => 'condu_empresa' ) ); // phpcs:ignore
				?>
				<div class="condu-actions"><?php echo condu_button( 'Confirmar e criar conta', 'primario', array( 'icon' => 'visto', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
			<?php echo condu_form_close(); // phpcs:ignore ?>
		<?php endif; ?>
		<p class="condu-small"><a href="<?php echo esc_url( condu_url() ); ?>">Voltar à entrada</a></p>
	<?php endif; ?>
</div>
