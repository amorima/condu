<?php
/**
 * Documento HTML completo para respostas fora do tema, por exemplo a página de
 * permissão recusada em admin-post.php, onde não há wp_head() do tema. Liga as
 * folhas de estilo e o script do CONDU diretamente.
 *
 * @package Condu
 * @var string $titulo   Título do documento (texto simples).
 * @var string $conteudo HTML já escapado (normalmente de Frontend::shell()).
 */

defined( 'ABSPATH' ) || exit;

$titulo   = isset( $titulo ) ? (string) $titulo : 'CONDU';
$conteudo = isset( $conteudo ) ? (string) $conteudo : '';
$versao   = array( 'ver' => CONDU_VERSION );
?><!doctype html>
<html <?php language_attributes(); ?> class="condu-html">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $titulo . ' · ' . get_bloginfo( 'name' ) ); ?></title>
<?php if ( ! empty( condu_settings()['carregar_fontes'] ) ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( $versao, CONDU_URL . 'assets/css/fontes.css' ) ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
<?php endif; ?>
<link rel="stylesheet" href="<?php echo esc_url( add_query_arg( $versao, CONDU_URL . 'assets/css/condu.css' ) ); ?>"><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet ?>
<?php \Condu\Frontend::script_cabecalho(); ?>
</head>
<body class="condu-app">
<div class="condu-app__conteudo">
	<?php echo $conteudo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
<script src="<?php echo esc_url( add_query_arg( $versao, CONDU_URL . 'assets/js/condu.js' ) ); ?>"></script><?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript ?>
</body>
</html>
