<?php
/**
 * Cartão das notificações push (Condu\Push), nas definições da empresa e no
 * perfil do condómino. O condu.js mostra o botão certo para este browser
 * (ativar ou desativar) e as explicações quando o browser não aceita
 * notificações. As preferências guardam-se num formulário normal.
 *
 * @package Condu
 * @var string $perfil empresa ou condomino.
 */

defined( 'ABSPATH' ) || exit;

use Condu\Push;

if ( ! Push::ativa() ) {
	return;
}
$perfil = isset( $perfil ) && isset( Push::TIPOS_PERFIL[ $perfil ] ) ? $perfil : 'condomino';
$tipos  = Push::TIPOS_PERFIL[ $perfil ];
$ligado = Push::preferencias( get_current_user_id() );
?>
<div class="condu-card" id="notificacoes" data-condu-push-cartao>
	<h2 class="condu-h5"><?php echo condu_icon( 'sino', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Notificações</h2>
	<p class="condu-small">Receba um aviso no telemóvel ou no computador quando houver novidades. Os avisos não mostram valores nem nomes, porque aparecem no ecrã bloqueado.</p>
	<p class="condu-small" data-condu-push-estado aria-live="polite"></p>
	<div class="condu-actions" hidden data-condu-push-ativar><?php echo condu_button( 'Ativar neste aparelho', 'secundario', array( 'type' => 'button', 'icon' => 'sino' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<div class="condu-actions" hidden data-condu-push-desativar>
		<?php echo condu_button( 'Enviar notificação de teste', 'secundario', array( 'type' => 'button', 'icon' => 'sino', 'data-condu-push-testar' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php echo condu_button( 'Desativar neste aparelho', 'fantasma', array( 'type' => 'button', 'icon' => 'fechar', 'data-condu-push-desligar' => '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
	<p class="condu-small condu-muted" hidden data-condu-push-ios>No iPhone e no iPad, as notificações só funcionam com o CONDU instalado no ecrã principal, com o iOS 16.4 ou mais recente. Instale a app pelo Safari e ative as notificações a partir dela.</p>
	<p class="condu-small condu-muted" hidden data-condu-push-sem>Este browser não aceita notificações. Experimente o Chrome, o Edge, o Firefox ou o Safari atualizados.</p>
	<p class="condu-small condu-muted" hidden data-condu-push-bloqueadas>As notificações estão bloqueadas para este sítio. Para as receber, permita-as nas definições do sítio, no browser, e volte a esta página.</p>

	<details class="condu-disclosure condu-disclosure--inline">
		<summary>Escolher os avisos</summary>
		<?php echo condu_form_open( 'push_preferencias', array( 'mostrados' => implode( ',', $tipos ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php
		foreach ( $tipos as $t ) {
			echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array(
					'name'  => 'push_' . $t,
					'label' => Push::TIPOS[ $t ],
					'type'  => 'checkbox',
					'value' => in_array( $t, $ligado, true ),
				)
			);
		}
		?>
		<div class="condu-actions"><?php echo condu_button( 'Guardar', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</details>
</div>
