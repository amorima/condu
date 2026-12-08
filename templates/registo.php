<?php
/**
 * Registo de empresa gestora com 30 dias de experiência (RN01, RN02). O envio
 * não cria a conta: o CONDU envia uma ligação para confirmar o email, onde se
 * escolhe a palavra-passe, e só depois cria a conta (ver Condu\Registos).
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
$s = condu_settings();

// Ligações legais do consentimento: política de privacidade do WordPress e
// página de termos escolhida em CONDU › Definições (só se estiverem publicadas).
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
	<h1 class="condu-h3">Criar conta de empresa</h1>
	<p class="condu-muted"><?php echo esc_html( sprintf( '%d dias de experiência, sem cartão. Depois, paga só pelas frações ativas, a partir de %s por mês.', (int) $s['experiencia_dias'], condu_money( $s['minimo_mensal'] ) ) ); ?></p>
	<?php if ( \Condu\Google::ativo() ) : ?>
		<?php // Registo com o Google (RN01): o email vem confirmado pelo Google; os dados da empresa pedem-se a seguir. ?>
		<?php echo \Condu\Google::botao( 'google_registo', array(), 'signup_with' ); // phpcs:ignore ?>
		<p class="condu-small condu-muted">Com a conta Google, o email fica logo confirmado e não precisa de palavra-passe. A seguir pedimos os dados da empresa.</p>
		<p class="condu-auth__ou"><span>ou preencha o registo</span></p>
	<?php endif; ?>
	<?php echo condu_form_open( 'registo_empresa' ); // phpcs:ignore ?>
		<?php
		echo condu_field( array( 'name' => 'nome', 'label' => 'Nome da empresa', 'required' => true, 'attrs' => array( 'autocomplete' => 'organization' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'nif', 'label' => 'NIF', 'attrs' => array( 'inputmode' => 'numeric', 'pattern' => '[0-9 ]{9,11}' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'responsavel', 'label' => 'O seu nome', 'required' => true, 'attrs' => array( 'autocomplete' => 'name' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'help' => 'Enviamos para este endereço uma ligação para confirmar o registo e escolher a palavra-passe. A conta só é criada depois disso.', 'attrs' => array( 'autocomplete' => 'email', 'maxlength' => 190 ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone', 'type' => 'tel', 'attrs' => array( 'autocomplete' => 'tel' ) ) ); // phpcs:ignore
		// Sem palavra-passe: escolhe-a quem abre a ligação do email (RN01).
		echo condu_field( array( 'name' => 'plano', 'label' => 'Plano depois da experiência', 'type' => 'select', 'options' => array( 'mensal' => 'Mensal', 'anual' => 'Anual (paga 10 meses)' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'termos', 'label' => 'Aceito os termos de utilização e a política de privacidade', 'label_html' => $rotulo_term, 'type' => 'checkbox', 'required' => true ) ); // phpcs:ignore
		?>
		<?php // Proteção contra registos automáticos: hora de abertura assinada e campo que só os robôs preenchem. ?>
		<input type="hidden" name="_condu_t" value="<?php echo esc_attr( \Condu\Actions::carimbo_registo() ); ?>">
		<div class="condu-hp" aria-hidden="true">
			<label for="condu-registo-website">Deixe este campo em branco</label>
			<input type="text" id="condu-registo-website" name="website" value="" tabindex="-1" autocomplete="off">
		</div>
		<div class="condu-actions"><?php echo condu_button( 'Criar conta', 'primario', array( 'icon' => 'seta', 'icon_fim' => true ) ); // phpcs:ignore ?></div>
	<?php echo condu_form_close(); // phpcs:ignore ?>
	<hr class="condu-sep">
	<p class="condu-small">Já tem conta? <a href="<?php echo esc_url( condu_url() ); ?>">Entrar</a> ou <a href="<?php echo esc_url( \Condu\Entrada::url_recuperar() ); ?>">recuperar a palavra-passe</a>.</p>
</div>
