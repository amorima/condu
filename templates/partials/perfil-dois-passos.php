<?php
/**
 * Cartão da verificação em dois passos no perfil (empresa e condómino), com
 * uma app de autenticação. Os segredos ficam no Wordfence (Condu\Dois_Passos).
 * Não aparece sem o Wordfence, com a verificação desligada nele ou quando o
 * papel da conta não a pode usar.
 *
 * @package Condu
 */

use Condu\Dois_Passos;

defined( 'ABSPATH' ) || exit;

$u = wp_get_current_user();
if ( ! Dois_Passos::pode_ativar( $u ) ) {
	return;
}
$ativo     = Dois_Passos::ativo( $u );
$pendente  = $ativo ? null : Dois_Passos::pendente( (int) $u->ID );
$codigos   = $ativo ? Dois_Passos::tirar_codigos( (int) $u->ID ) : array();
$obrig     = Dois_Passos::obrigacao( $u );
$prazo     = $obrig['prazo'] ? wp_date( 'j \d\e F \d\e Y', $obrig['prazo'] ) : '';
$campo_cod = array(
	'name'     => 'codigo',
	'label'    => 'Código da app',
	'required' => true,
	'attrs'    => array(
		'autocomplete'   => 'one-time-code',
		'autocapitalize' => 'none',
		'maxlength'      => 19,
		'spellcheck'     => 'false',
	),
);
?>
<div class="condu-card" id="dois-passos">
	<h2 class="condu-h5"><?php echo condu_icon( 'escudo', 20 ); // phpcs:ignore ?>Verificação em dois passos</h2>

	<?php if ( $ativo ) : ?>
		<p class="condu-small"><span class="condu-badge condu-badge--sucesso">Ativa</span> Ao entrar com o email e a palavra-passe, ou com o Google, o CONDU pede o código da app de autenticação. Deixa de receber o código por email.</p>

		<?php if ( $codigos ) : ?>
			<?php echo condu_alert( 'aviso', 'Guarde os códigos de recuperação', 'Cada código serve uma vez, para entrar sem o telemóvel. Imprima-os ou guarde-os num gestor de palavras-passe: não voltam a aparecer.' ); // phpcs:ignore ?>
			<ol class="condu-2p__codigos">
				<?php foreach ( $codigos as $c ) : ?>
					<li><code><?php echo esc_html( Dois_Passos::formatar_codigo( (string) $c ) ); ?></code></li>
				<?php endforeach; ?>
			</ol>
		<?php else : ?>
			<?php $resta = Dois_Passos::codigos_restantes( $u ); ?>
			<p class="condu-small"><?php echo esc_html( 1 === $resta ? 'Tem 1 código de recuperação por usar.' : sprintf( 'Tem %d códigos de recuperação por usar.', $resta ) ); ?></p>
		<?php endif; ?>

		<details class="condu-2p__mais"<?php echo condu_form_falhou( 'dois_passos_codigos' ) ? ' open' : ''; ?>>
			<summary>Criar códigos de recuperação novos</summary>
			<?php echo condu_form_open( 'dois_passos_codigos' ); // phpcs:ignore ?>
				<p class="condu-small">Os códigos anteriores deixam de valer. Confirme com o código que a app mostra agora.</p>
				<?php echo condu_field( $campo_cod ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Criar códigos novos', 'secundario', array( 'icon' => 'chave' ) ); // phpcs:ignore ?></div>
			<?php echo condu_form_close(); // phpcs:ignore ?>
		</details>

		<?php if ( $obrig['obrigatoria'] || $prazo ) : ?>
			<p class="condu-small condu-muted">A verificação em dois passos é obrigatória para esta conta e não pode ser desativada.</p>
		<?php else : ?>
			<details class="condu-2p__mais"<?php echo condu_form_falhou( 'dois_passos_desativar' ) ? ' open' : ''; ?>>
				<summary>Desativar a verificação em dois passos</summary>
				<?php echo condu_form_open( 'dois_passos_desativar' ); // phpcs:ignore ?>
					<p class="condu-small">Volta a confirmar a entrada com o código enviado por email. Confirme com o código da app ou com um código de recuperação.</p>
					<?php echo condu_field( $campo_cod ); // phpcs:ignore ?>
					<div class="condu-actions"><?php echo condu_button( 'Desativar', 'perigo', array( 'icon' => 'fechar' ) ); // phpcs:ignore ?></div>
				<?php echo condu_form_close(); // phpcs:ignore ?>
			</details>
		<?php endif; ?>

	<?php elseif ( $pendente ) : ?>
		<?php
		Dois_Passos::pedir_script();
		$uri   = Dois_Passos::uri( $u, $pendente['segredo'] );
		$chave = trim( chunk_split( Dois_Passos::base32( $pendente['segredo'] ), 4, ' ' ) );
		?>
		<ol class="condu-2p__passos">
			<li>Instale no telemóvel uma app de autenticação, como o Google Authenticator, o Microsoft Authenticator ou o 2FAS.</li>
			<li>
				Na app, acrescente uma conta e leia este código QR.
				<div class="condu-2p__qr" data-condu-qr="<?php echo esc_attr( $uri ); ?>" role="img" aria-label="Código QR para a app de autenticação" hidden></div>
				<p class="condu-small">Não consegue ler o código? Escreva esta chave na app: <code class="condu-2p__chave"><?php echo esc_html( $chave ); ?></code></p>
				<p class="condu-small"><a href="<?php echo esc_url( $uri, array( 'otpauth' ) ); ?>">Abrir na app de autenticação</a> (neste telemóvel)</p>
			</li>
			<li>Escreva o código de 6 algarismos que a app mostra.</li>
		</ol>
		<?php echo condu_form_open( 'dois_passos_ativar' ); // phpcs:ignore ?>
			<?php
			$campo_ativar          = $campo_cod;
			$campo_ativar['attrs'] = array_merge(
				$campo_cod['attrs'],
				array(
					'inputmode' => 'numeric',
					'pattern'   => '[0-9 ]{6,7}',
					'maxlength' => 7,
				)
			);
			echo condu_field( $campo_ativar ); // phpcs:ignore
			?>
			<div class="condu-actions"><?php echo condu_button( 'Ativar', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
		<?php echo condu_form_open( 'dois_passos_cancelar' ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Cancelar', 'fantasma', array( 'icon' => 'fechar' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>

	<?php else : ?>
		<?php if ( $prazo ) : ?>
			<?php echo condu_alert( 'aviso', 'Obrigatória a partir de ' . $prazo, 'Depois dessa data, só entra quem tiver a verificação em dois passos ativa.' ); // phpcs:ignore ?>
		<?php endif; ?>
		<p class="condu-small">Além da palavra-passe, a entrada passa a pedir um código que muda a cada 30 segundos, gerado por uma app de autenticação no seu telemóvel. Substitui o código por email.</p>
		<?php echo condu_form_open( 'dois_passos_iniciar' ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Ativar a verificação em dois passos', 'secundario', array( 'icon' => 'escudo' ) ); // phpcs:ignore ?></div>
		<?php echo condu_form_close(); // phpcs:ignore ?>
	<?php endif; ?>
</div>
