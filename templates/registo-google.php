<?php
/**
 * Segundo passo do registo de empresa com o Google (RN01, RN02): o email já
 * vem confirmado pelo Google, por isso pedem-se logo os dados da empresa, sem
 * email de confirmação. A conta só é criada ao enviar este formulário
 * (ação google_registo_concluir); desistir não deixa nenhuma conta criada.
 *
 * @package Condu
 * @var object $p Registo pendente com origem google (Registos::google_do_pedido()).
 */

use Condu\Registos;

defined( 'ABSPATH' ) || exit;

$s = condu_settings();
$g = Registos::dados( $p );

// Ligações legais do consentimento, como no registo normal.
$novo_sep    = '<span class="condu-sr"> (abre num novo separador)</span>';
$url_priv    = get_privacy_policy_url();
$id_termos   = (int) ( $s['pagina_termos'] ?? 0 );
$url_termos  = $id_termos && 'publish' === get_post_status( $id_termos ) ? get_permalink( $id_termos ) : '';
$lig_termos  = $url_termos ? '<a href="' . esc_url( $url_termos ) . '" target="_blank" rel="noopener">termos de utilização' . $novo_sep . '</a>' : 'termos de utilização';
$lig_priv    = $url_priv ? '<a href="' . esc_url( $url_priv ) . '" target="_blank" rel="noopener">política de privacidade' . $novo_sep . '</a>' : 'política de privacidade';
$rotulo_term = 'Aceito os ' . $lig_termos . ' e a ' . $lig_priv;
?>
<?php echo condu_template( 'partials/auth-marca' ); // phpcs:ignore ?>
<div class="condu-card condu-auth condu-auth__card">
	<h1 class="condu-h3">Dados da empresa</h1>
	<p class="condu-muted"><?php echo esc_html( 'Conta Google: ' . $g['email'] . '. Este email fica como email da conta e já está confirmado.' ); ?></p>
	<?php echo condu_flash(); // phpcs:ignore ?>
	<?php echo condu_form_open( 'google_registo_concluir' ); // phpcs:ignore ?>
		<?php
		echo condu_field( array( 'name' => 'nome', 'label' => 'Nome da empresa', 'required' => true, 'attrs' => array( 'autocomplete' => 'organization', 'maxlength' => 190 ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'nif', 'label' => 'NIF', 'help' => '9 algarismos.', 'attrs' => array( 'inputmode' => 'numeric', 'pattern' => '[0-9 ]{9,11}' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'morada', 'label' => 'Morada', 'attrs' => array( 'autocomplete' => 'street-address', 'maxlength' => 255 ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'responsavel', 'label' => 'O seu nome', 'value' => $g['responsavel'], 'required' => true, 'attrs' => array( 'autocomplete' => 'name' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'email_contacto', 'label' => 'Email de contacto', 'type' => 'email', 'value' => $g['email'], 'help' => 'Recebe os avisos do CONDU: novas ocorrências, pedidos de declaração de encargos e alertas de dívidas. Pode ser diferente do email da conta.', 'attrs' => array( 'autocomplete' => 'email', 'maxlength' => 190 ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone', 'type' => 'tel', 'attrs' => array( 'autocomplete' => 'tel' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'plano', 'label' => 'Plano depois da experiência', 'type' => 'select', 'options' => array( 'mensal' => 'Mensal', 'anual' => 'Anual (paga 10 meses)' ) ) ); // phpcs:ignore
		echo condu_template( 'partials/dois-passos-opcao', array( 'papel' => 'condu_empresa' ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'termos', 'label' => 'Aceito os termos de utilização e a política de privacidade', 'label_html' => $rotulo_term, 'type' => 'checkbox', 'required' => true ) ); // phpcs:ignore
		?>
		<?php // Proteção contra registos automáticos, como no registo normal. ?>
		<input type="hidden" name="_condu_t" value="<?php echo esc_attr( \Condu\Actions::carimbo_registo() ); ?>">
		<div class="condu-hp" aria-hidden="true">
			<label for="condu-registo-google-website">Deixe este campo em branco</label>
			<input type="text" id="condu-registo-google-website" name="website" value="" tabindex="-1" autocomplete="off">
		</div>
		<div class="condu-actions"><?php echo condu_button( 'Criar conta', 'primario', array( 'icon' => 'seta', 'icon_fim' => true ) ); // phpcs:ignore ?></div>
	<?php echo condu_form_close(); // phpcs:ignore ?>
	<hr class="condu-sep">
	<?php echo condu_form_open( 'google_registo_cancelar' ); // phpcs:ignore ?>
		<p class="condu-small">Mudou de ideias ou escolheu a conta Google errada? Cancele: não fica nenhuma conta criada.</p>
		<div class="condu-actions"><?php echo condu_button( 'Cancelar o registo com o Google', 'fantasma', array( 'icon' => 'fechar' ) ); // phpcs:ignore ?></div>
	<?php echo condu_form_close(); // phpcs:ignore ?>
</div>
