<?php
/**
 * Ecrã bloqueante (sem acesso, sem permissão, sessão de administrador): cartão
 * centrado com ilustração, título, explicação e ações. Mostra-se dentro do
 * shell com a barra superior, para haver sempre forma de sair.
 *
 * @package Condu
 * @var string $titulo     Título (texto simples).
 * @var string $texto      Explicação (texto simples; parágrafos separados por linha em branco).
 * @var string $acoes      HTML já escapado (por exemplo, de condu_button()).
 * @var string $ilustracao Nome da ilustração (ver partials/ilustracao).
 */

defined( 'ABSPATH' ) || exit;

$titulo     = isset( $titulo ) ? (string) $titulo : '';
$texto      = isset( $texto ) ? (string) $texto : '';
$acoes      = isset( $acoes ) ? (string) $acoes : '';
$ilustracao = isset( $ilustracao ) ? (string) $ilustracao : 'predio';
?>
<section class="condu-bloqueio" aria-labelledby="condu-bloqueio-titulo">
	<div class="condu-card condu-bloqueio__cartao">
		<?php echo condu_template( 'partials/ilustracao', array( 'nome' => $ilustracao ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<h1 class="condu-h3" id="condu-bloqueio-titulo"><?php echo esc_html( $titulo ); ?></h1>
		<?php foreach ( preg_split( '/\n\s*\n/', trim( $texto ), -1, PREG_SPLIT_NO_EMPTY ) as $paragrafo ) : ?>
			<p class="condu-bloqueio__texto"><?php echo esc_html( $paragrafo ); ?></p>
		<?php endforeach; ?>
		<?php if ( '' !== $acoes ) : ?>
			<div class="condu-actions"><?php echo $acoes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
	</div>
</section>
