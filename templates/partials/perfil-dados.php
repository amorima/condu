<?php
/**
 * Cartão do perfil: imagem de perfil e nomes. Comum à empresa e ao condómino.
 *
 * @package Condu
 * @var string $contacto_email Quem altera o email da conta (texto da ajuda).
 * @var string $nota_nome      Nota opcional por baixo do nome a apresentar.
 * @var string $ajuda_email    Texto opcional que substitui "Para o alterar, contacte …".
 */

use Condu\Perfil;

defined( 'ABSPATH' ) || exit;

$u              = wp_get_current_user();
$tem_avatar     = (bool) Perfil::avatar( (int) $u->ID );
$contacto_email = isset( $contacto_email ) ? (string) $contacto_email : 'o administrador da plataforma';
$nota_nome      = isset( $nota_nome ) ? (string) $nota_nome : '';
$ajuda_email    = isset( $ajuda_email ) ? (string) $ajuda_email : 'Para o alterar, contacte ' . $contacto_email . '.';
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'perfil', 20 ); // phpcs:ignore ?>Perfil</h2>

	<div class="condu-user">
		<?php echo condu_avatar_utilizador( (int) $u->ID, 72 ); // phpcs:ignore ?>
		<span class="condu-user__text">
			<span class="condu-user__name"><?php echo esc_html( $u->display_name ); ?></span>
			<span class="condu-user__meta"><?php echo esc_html( $tem_avatar ? 'Com imagem de perfil' : 'Sem imagem: aparecem as iniciais' ); ?></span>
		</span>
	</div>

	<?php echo condu_form_open( 'perfil_avatar', array(), true ); // phpcs:ignore ?>
		<?php
		echo condu_field( // phpcs:ignore
			array(
				'name'     => 'avatar',
				'label'    => $tem_avatar ? 'Nova imagem de perfil' : 'Imagem de perfil',
				'type'     => 'file',
				'required' => true,
				'help'     => 'JPG, PNG ou WebP, até ' . Perfil::limite_texto() . '. A imagem é recortada ao centro em formato quadrado.',
				'attrs'    => array(
					'accept'             => '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp',
					'data-maxbytes'      => Perfil::limite(),
					'data-formatos'      => Perfil::EXTENSOES,
					'data-formatos-erro' => 'Formato não aceite. Use uma imagem JPG, PNG ou WebP.',
				),
			)
		);
		?>
		<div class="condu-actions"><?php echo condu_button( 'Enviar imagem', 'secundario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
	</form>
	<?php if ( $tem_avatar ) : ?>
		<?php echo condu_form_open( 'perfil_avatar_remover' ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Remover imagem', 'fantasma', array( 'icon' => 'apagar', 'data-confirm' => 'Remover a imagem de perfil? Passam a aparecer as iniciais do seu nome.' ) ); // phpcs:ignore ?></div>
		</form>
	<?php endif; ?>

	<hr class="condu-sep">

	<?php echo condu_form_open( 'perfil_guardar' ); // phpcs:ignore ?>
		<?php
		echo condu_field( array( 'name' => 'display_name', 'label' => 'Nome a apresentar', 'value' => $u->display_name, 'required' => true, 'help' => 'Aparece na barra superior e nas mensagens.' . ( '' !== $nota_nome ? ' ' . $nota_nome : '' ), 'attrs' => array( 'maxlength' => 100, 'autocomplete' => 'name' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'first_name', 'label' => 'Nome próprio', 'value' => $u->first_name, 'attrs' => array( 'maxlength' => 100, 'autocomplete' => 'given-name' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'last_name', 'label' => 'Apelido', 'value' => $u->last_name, 'attrs' => array( 'maxlength' => 100, 'autocomplete' => 'family-name' ) ) ); // phpcs:ignore
		echo condu_field( array( 'name' => 'email_conta', 'label' => 'Email da conta', 'type' => 'email', 'value' => $u->user_email, 'help' => 'O email identifica a conta: serve para entrar e para recuperar a palavra-passe. ' . $ajuda_email, 'attrs' => array( 'readonly' => 'readonly', 'autocomplete' => 'email' ) ) ); // phpcs:ignore
		?>
		<div class="condu-actions"><?php echo condu_button( 'Guardar perfil', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
	</form>
</div>
