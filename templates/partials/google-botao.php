<?php
/**
 * Formulário com o botão oficial do Google (Google Identity Services). O
 * condu.js desenha o botão com renderButton, escreve o cookie g_csrf_token,
 * põe o ID token no campo credential e envia o formulário para a ação indicada.
 * Usado por Condu\Google::botao(), que também carrega a biblioteca do Google.
 *
 * @package Condu
 * @var string $acao  Ação do CONDU.
 * @var array  $extra Campos ocultos.
 * @var string $texto signin_with, signup_with ou continue_with.
 */

use Condu\Google;

defined( 'ABSPATH' ) || exit;

echo condu_form_open( $acao, $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>
	<input type="hidden" name="credential" value="">
	<input type="hidden" name="<?php echo esc_attr( Google::CSRF ); ?>" value="">
	<div class="condu-google" data-condu-google data-client="<?php echo esc_attr( Google::client_id() ); ?>" data-texto="<?php echo esc_attr( $texto ); ?>" data-caminho="<?php echo esc_attr( COOKIEPATH ); ?>"></div>
	<p class="condu-small condu-muted condu-google__falhou" hidden>O botão do Google não carregou. Verifique a ligação à internet ou se há um bloqueador de conteúdos, ou use o email e a palavra-passe.</p>
	<noscript><p class="condu-small condu-muted">Para usar a conta Google, ative o JavaScript no navegador.</p></noscript>
<?php
echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
