<?php
/**
 * Painel da marca nas páginas de entrada e de registo: logótipo (ligação à
 * página inicial do site) e vantagens principais (RN02: experiência sem cartão
 * e dados sempre exportáveis).
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

$s    = condu_settings();
$site = condu_url_site();
?>
<div class="condu-auth__brand">
	<?php if ( '' !== $site ) : ?>
		<a class="condu-auth__marca" href="<?php echo esc_url( $site ); ?>" aria-label="CONDU, ir para a página inicial do site"><?php echo condu_template( 'partials/marca' ); // phpcs:ignore ?></a>
	<?php else : ?>
		<?php echo condu_template( 'partials/marca' ); // phpcs:ignore ?>
	<?php endif; ?>
	<p class="condu-auth__titulo">A administração do condomínio, num só sítio</p>
	<p class="condu-auth__sub">Para empresas gestoras e para os condóminos de cada prédio.</p>
	<ul class="condu-auth__lista">
		<li>
			<span class="condu-auth__ic"><?php echo condu_icon( 'relogio', 20 ); // phpcs:ignore ?></span>
			<span><strong><?php echo esc_html( sprintf( '%d dias de experiência sem cartão', (int) $s['experiencia_dias'] ) ); ?></strong>Depois, paga só pelas frações ativas.</span>
		</li>
		<li>
			<span class="condu-auth__ic"><?php echo condu_icon( 'predio', 20 ); // phpcs:ignore ?></span>
			<span><strong>Quotas, ocorrências e assembleias num só sítio</strong>Cada condómino vê só o seu prédio.</span>
		</li>
		<li>
			<span class="condu-auth__ic"><?php echo condu_icon( 'download', 20 ); // phpcs:ignore ?></span>
			<span><strong>Dados sempre exportáveis</strong>Em CSV, mesmo com a conta só de consulta ou cancelada.</span>
		</li>
	</ul>
</div>
