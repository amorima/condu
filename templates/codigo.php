<?php
/**
 * Confirmação da entrada com o código de 6 algarismos enviado por email
 * (Condu\Entrada::segundo_fator()) ou, com a verificação em dois passos ativa,
 * com o código da app de autenticação (Condu\Dois_Passos). O pedido de entrada
 * fica num transiente, identificado por um cookie deste navegador; o endereço
 * não leva nada.
 *
 * @package Condu
 */

use Condu\Dois_Passos;
use Condu\Entrada;

defined( 'ABSPATH' ) || exit;

$p   = Entrada::pedido_codigo();
$u   = $p ? get_userdata( (int) $p['user'] ) : false;
$app = Entrada::pedido_app( $p );
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<?php if ( ! $p || ! $u ) : ?>
		<h1 class="condu-h3">O pedido de entrada expirou</h1>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_alert( 'aviso', 'Entre de novo', 'O código só vale para a entrada em que foi pedido, durante pouco tempo. Entre de novo para continuar.' ); // phpcs:ignore ?>
		<div class="condu-actions"><?php echo condu_button( 'Entrar', 'primario', array( 'href' => condu_url(), 'icon' => 'seta', 'icon_fim' => true, 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
	<?php elseif ( $app ) : ?>
		<h1 class="condu-h3">Confirme a entrada</h1>
		<p class="condu-muted">Abra a app de autenticação no telemóvel e escreva o código de 6 algarismos do CONDU.</p>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_form_open( 'codigo_confirmar' ); // phpcs:ignore ?>
			<?php
			echo condu_field( // phpcs:ignore
				array(
					'name'     => 'codigo',
					'label'    => 'Código da app',
					'required' => true,
					'help'     => sprintf( 'Sem o telemóvel? Escreva um dos códigos de recuperação que guardou ao ativar a verificação. Tem %d tentativas.', Entrada::CODIGO_TENTATIVAS ),
					'attrs'    => array(
						'autocomplete'   => 'one-time-code',
						'autocapitalize' => 'none',
						'maxlength'      => 19,
						'autofocus'      => 'autofocus',
						'spellcheck'     => 'false',
					),
				)
			);
			$dias = Dois_Passos::dias_lembrar();
			?>
			<?php if ( $dias > 0 ) : ?>
				<div class="condu-field condu-field--check"><label for="condu-lembrar-dispositivo"><input type="checkbox" id="condu-lembrar-dispositivo" name="lembrar_dispositivo" value="1"> <?php echo esc_html( 1 === $dias ? 'Lembrar este dispositivo durante 1 dia' : sprintf( 'Lembrar este dispositivo durante %d dias', $dias ) ); ?></label></div>
			<?php endif; ?>
			<div class="condu-actions"><?php echo condu_button( 'Confirmar e entrar', 'primario', array( 'icon' => 'visto', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
		<?php if ( $dias > 0 ) : ?>
			<p class="condu-small condu-muted">Com a opção marcada, as entradas seguintes neste navegador não pedem o código. Não a marque num computador partilhado.</p>
		<?php endif; ?>
		<p class="condu-small condu-muted">Perdeu o telemóvel e os códigos de recuperação? Peça ao administrador da plataforma que desative a verificação em dois passos na sua conta.</p>
		<p class="condu-small"><a href="<?php echo esc_url( condu_url() ); ?>">Voltar à entrada</a></p>
	<?php else : ?>
		<h1 class="condu-h3">Confirme a entrada</h1>
		<p class="condu-muted"><?php echo esc_html( sprintf( 'Enviámos um código de 6 algarismos para %s. O código é válido durante %d minutos.', Entrada::email_mascarado( (string) $u->user_email ), (int) ( Entrada::CODIGO_VALIDADE / MINUTE_IN_SECONDS ) ) ); ?></p>
		<?php echo condu_flash(); // phpcs:ignore ?>
		<?php echo condu_form_open( 'codigo_confirmar' ); // phpcs:ignore ?>
			<?php
			echo condu_field( // phpcs:ignore
				array(
					'name'     => 'codigo',
					'label'    => 'Código',
					'required' => true,
					'help'     => sprintf( 'Tem %d tentativas. Se não encontrar o email, veja a pasta de correio não desejado.', Entrada::CODIGO_TENTATIVAS ),
					'attrs'    => array(
						'inputmode'    => 'numeric',
						'autocomplete' => 'one-time-code',
						'pattern'      => '[0-9]{6}',
						'maxlength'    => 6,
						'minlength'    => 6,
						'autofocus'    => 'autofocus',
						'spellcheck'   => 'false',
					),
				)
			);
			?>
			<div class="condu-actions"><?php echo condu_button( 'Confirmar e entrar', 'primario', array( 'icon' => 'visto', 'class' => 'condu-btn--bloco' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
		<hr class="condu-sep">
		<?php echo condu_form_open( 'codigo_reenviar' ); // phpcs:ignore ?>
			<p class="condu-small"><?php echo esc_html( sprintf( 'Não recebeu o código? Pode pedir um novo %d segundos depois do anterior. O anterior deixa de valer.', Entrada::CODIGO_INTERVALO ) ); ?></p>
			<div class="condu-actions"><?php echo condu_button( 'Enviar novo código', 'secundario', array( 'icon' => 'email' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
		<p class="condu-small"><a href="<?php echo esc_url( condu_url() ); ?>">Voltar à entrada</a></p>
	<?php endif; ?>
</div>
