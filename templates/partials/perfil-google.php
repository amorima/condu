<?php
/**
 * Cartão da conta Google no perfil (empresa e condómino): mostra se a conta
 * está ligada ao Google e permite ligar ou desligar. Não aparece sem Client ID
 * nem às contas de administração do sítio, que não entram pelo Google.
 *
 * @package Condu
 */

use Condu\Google;

defined( 'ABSPATH' ) || exit;

$u = wp_get_current_user();
if ( ! Google::ativo() || ! $u->exists() || Google::excluido( $u ) ) {
	return;
}
$ligada   = '' !== Google::sub( (int) $u->ID );
$email_g  = (string) get_user_meta( (int) $u->ID, Google::META_EMAIL, true );
$definida = Google::password_definida( (int) $u->ID );
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'cadeado', 20 ); // phpcs:ignore ?>Conta Google</h2>
	<?php if ( $ligada ) : ?>
		<p class="condu-small"><span class="condu-badge condu-badge--sucesso">Ligada</span> <?php echo esc_html( '' !== $email_g ? 'Entra com a conta Google ' . $email_g . ', sem palavra-passe nem código.' : 'Entra com a conta Google, sem palavra-passe nem código.' ); ?></p>
		<?php if ( $definida ) : ?>
			<?php echo condu_form_open( 'google_desligar' ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Desligar a conta Google', 'fantasma', array( 'icon' => 'fechar', 'data-confirm' => 'Desligar a conta Google? Passa a entrar só com o email e a palavra-passe.' ) ); // phpcs:ignore ?></div>
			<?php echo condu_form_close(); // phpcs:ignore ?>
		<?php else : ?>
			<p class="condu-small condu-muted">Para desligar a conta Google, defina primeiro uma palavra-passe no cartão Palavra-passe. Sem ela, deixava de ter forma de entrar.</p>
		<?php endif; ?>
	<?php else : ?>
		<p class="condu-small">Ligue a sua conta Google para entrar com um clique, sem palavra-passe nem código por email. O Google passa a saber que usa o CONDU sempre que entra assim.</p>
		<?php echo Google::botao( 'google_ligar', array(), 'continue_with' ); // phpcs:ignore ?>
	<?php endif; ?>
</div>
