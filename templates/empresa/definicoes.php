<?php
/**
 * Definições da conta: perfil, palavra-passe e dados da empresa gestora.
 *
 * Os dados da empresa só são editáveis pelo titular da conta e com a conta em
 * experiência ou ativa (RN02, RN04); os outros membros veem-nos só para leitura.
 * Só a empresa chega a esta vista; o administrador da plataforma sem empresa
 * tem a sua em templates/admin/definicoes.php.
 *
 * @package Condu
 * @var object|null $empresa
 */

defined( 'ABSPATH' ) || exit;

if ( ! $empresa ) {
	return; // Só a empresa chega a esta vista (Frontend::area()).
}
$dono     = $empresa && (int) $empresa->owner_user_id === get_current_user_id();
$editavel = $dono && in_array( $empresa->estado, array( 'experiencia', 'ativa' ), true );
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'engrenagem', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Definições</h1></div>

<div class="condu-grid condu-grid--2">
	<?php
	echo condu_template( 'partials/perfil-dados', array( 'contacto_email' => 'o administrador da plataforma' ) ); // phpcs:ignore
	?>
	<div>
		<?php echo condu_template( 'partials/perfil-password' ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/perfil-google' ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/perfil-dois-passos' ); // phpcs:ignore ?>

		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'predio', 20 ); // phpcs:ignore ?>Empresa</h2>
			<?php if ( $editavel ) : ?>
				<p class="condu-small">Dados de identificação da empresa gestora. O email de contacto recebe os avisos do CONDU: novas ocorrências, pedidos de declaração de encargos e alertas de dívidas.</p>
				<?php echo condu_form_open( 'empresa_dados_guardar' ); // phpcs:ignore ?>
					<?php
					echo condu_field( array( 'name' => 'nome', 'label' => 'Nome da empresa', 'value' => $empresa->nome, 'required' => true, 'attrs' => array( 'maxlength' => 190, 'autocomplete' => 'organization' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'nif', 'label' => 'NIF', 'value' => $empresa->nif, 'help' => '9 algarismos.', 'attrs' => array( 'inputmode' => 'numeric', 'maxlength' => 11, 'pattern' => '[0-9 ]{9,11}' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'morada', 'label' => 'Morada', 'value' => $empresa->morada, 'attrs' => array( 'maxlength' => 255, 'autocomplete' => 'street-address' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'email', 'label' => 'Email de contacto', 'type' => 'email', 'value' => $empresa->email, 'required' => true, 'attrs' => array( 'maxlength' => 190, 'autocomplete' => 'email' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone', 'type' => 'tel', 'value' => $empresa->telefone, 'attrs' => array( 'maxlength' => 40, 'autocomplete' => 'tel' ) ) ); // phpcs:ignore
					?>
					<div class="condu-actions"><?php echo condu_button( 'Guardar dados da empresa', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
				</form>
			<?php else : ?>
				<dl class="condu-dl">
					<div><dt>Nome</dt><dd><?php echo esc_html( $empresa->nome ); ?></dd></div>
					<div><dt>NIF</dt><dd><?php echo esc_html( $empresa->nif ? $empresa->nif : '—' ); ?></dd></div>
					<div><dt>Morada</dt><dd><?php echo esc_html( $empresa->morada ? $empresa->morada : '—' ); ?></dd></div>
					<div><dt>Email de contacto</dt><dd><?php echo esc_html( $empresa->email ? $empresa->email : '—' ); ?></dd></div>
					<div><dt>Telefone</dt><dd><?php echo esc_html( $empresa->telefone ? $empresa->telefone : '—' ); ?></dd></div>
				</dl>
				<?php if ( $dono ) : ?>
					<p class="condu-small">A conta está só de consulta. Para voltar a alterar os dados da empresa, subscreva um plano em <a href="<?php echo esc_url( condu_url( array( 'vista' => 'conta' ) ) ); ?>">Conta e subscrição</a>.</p>
				<?php else : ?>
					<p class="condu-small">Só o titular da conta da empresa pode alterar estes dados.</p>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( $dono ) : ?>
				<hr class="condu-sep">
				<p class="condu-small">Plano, faturas, exportação e cancelamento estão em <a href="<?php echo esc_url( condu_url( array( 'vista' => 'conta' ) ) ); ?>">Conta e subscrição</a>. Os funcionários e o que cada um pode fazer estão em <a href="<?php echo esc_url( condu_url( array( 'vista' => 'equipa' ) ) ); ?>">Equipa</a>.</p>
			<?php endif; ?>
		</div>

		<?php echo condu_template( 'partials/app-instalar' ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/notificacoes', array( 'perfil' => 'empresa' ) ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/tutorial-rever' ); // phpcs:ignore ?>
	</div>
</div>
