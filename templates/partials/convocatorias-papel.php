<?php
/**
 * Cartas de convocatória para os condóminos sem consentimento para correio
 * eletrónico, uma por página, prontas a imprimir (RN06).
 *
 * @package Condu
 * @var object $a
 */

use Condu\Db;

defined( 'ABSPATH' ) || exit;

$cond  = Db::get( 'condominios', (int) $a->condominio_id );
$emp   = Db::get( 'empresas', (int) $cond->empresa_id );
$convs = Db::where( 'convocatorias', array( 'assembleia_id' => (int) $a->id, 'canal' => 'papel' ), 'id ASC' );
?>
<!doctype html>
<html lang="pt-PT">
<head>
<meta charset="utf-8">
<title>Convocatórias em papel · <?php echo esc_html( $cond->nome ); ?></title>
<style>
	body{font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#22313F;font-size:14px;line-height:22px;margin:0}
	.page{max-width:720px;margin:40px auto;padding:0 32px;page-break-after:always}
	.dest{margin:48px 0 48px auto;width:280px}
	h1{font-size:20px;line-height:28px;color:#173B5C}
	.pre{white-space:pre-line}
	.muted{color:#4E5A67;font-size:12px}
	.bar{position:sticky;top:0;background:#1F4E79;color:#fff;padding:12px 32px}
	.bar button{background:#fff;color:#1F4E79;border:0;border-radius:10px;padding:8px 16px;font-weight:600;cursor:pointer}
	@media print{.bar{display:none}.page{margin:0 auto}}
</style>
</head>
<body>
	<div class="bar"><?php echo count( $convs ); ?> cartas · <button type="button" onclick="window.print()">Imprimir</button></div>
	<?php foreach ( $convs as $cv ) : ?>
		<?php
		$cd = Db::get( 'condominos', (int) $cv->condomino_id );
		$f  = $cd ? Db::get( 'fracoes', (int) $cd->fracao_id ) : null;
		if ( ! $cd ) {
			continue;
		}
		?>
		<section class="page">
			<p class="muted"><?php echo esc_html( $emp ? $emp->nome : '' ); ?></p>
			<div class="dest"><?php echo esc_html( $cd->nome ); ?><br>Fração <?php echo esc_html( $f ? $f->designacao : '' ); ?><br><?php echo esc_html( $cond->morada ); ?></div>
			<h1>Convocatória de assembleia <?php echo 'extraordinaria' === $a->tipo ? 'extraordinária' : 'ordinária'; ?> de condóminos</h1>
			<p>Nos termos do artigo 1432.º do Código Civil, convoca-se V. Ex.ª para a assembleia de condóminos do <?php echo esc_html( $cond->nome ); ?>, a realizar a <?php echo esc_html( condu_date( $a->data, true ) ); ?>, <?php echo 'distancia' === $a->modalidade ? 'por videoconferência' . ( $a->link_reuniao ? ' (' . esc_html( $a->link_reuniao ) . ')' : '' ) : 'em ' . esc_html( $a->local ); ?>, com a seguinte ordem de trabalhos:</p>
			<p class="pre"><?php echo esc_html( $a->ordem_trabalhos ); ?></p>
			<p>Se à hora marcada não estiver presente o número de condóminos necessário, a assembleia reúne uma semana depois, no mesmo local e à mesma hora, podendo deliberar por maioria dos presentes, desde que representem pelo menos um quarto do valor total do prédio.</p>
			<p>Com os melhores cumprimentos,<br>A administração</p>
			<p class="muted">Enviada por carta registada. Data de expedição: ____/____/________</p>
		</section>
	<?php endforeach; ?>
</body>
</html>
