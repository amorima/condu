<?php
/**
 * Documento próprio das páginas do CONDU (área, registo e simulador), sem o
 * cabeçalho, o rodapé nem a barra lateral do tema. Escolhido por
 * Frontend::template_app() no filtro template_include.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?> class="condu-html">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
<?php endif; ?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'condu-app' ); ?>>
<?php wp_body_open(); ?>
<div class="condu-app__conteudo">
	<?php
	while ( have_posts() ) {
		the_post();
		the_content();
	}
	?>
</div>
<?php wp_footer(); ?>
</body>
</html>
