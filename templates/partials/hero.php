<?php
/**
 * Cabeçalho de destaque das áreas: saudação, contexto, progresso, ações e indicadores.
 * Chamado por Frontend::hero(). Todas as variáveis são opcionais.
 *
 * @package Condu
 * @var string $eyebrow   HTML já escapado (por exemplo, nome e condu_badge()).
 * @var string $titulo    Texto do título; por omissão, saudação com o nome.
 * @var string $nome      Nome para a saudação; por omissão, o do utilizador.
 * @var string $texto     Texto de apoio.
 * @var array  $progresso rotulo, valor, max, texto (por exemplo, dias de experiência, RN02).
 * @var string $acoes     HTML já escapado (condu_button()).
 * @var string $stats     HTML já escapado (Frontend::stat() com o tom vidro).
 * @var string $tag       h1 ou h2.
 * @var string $classe    Classes extra.
 */

defined( 'ABSPATH' ) || exit;

$hero_tag = ( isset( $tag ) && 'h2' === $tag ) ? 'h2' : 'h1';
$hero_id  = wp_unique_id( 'condu-hero-' );

if ( empty( $titulo ) ) {
	$hora = (int) wp_date( 'G' );
	$saud = $hora < 12 ? 'Bom dia' : ( $hora < 20 ? 'Boa tarde' : 'Boa noite' );
	if ( empty( $nome ) ) {
		$u    = wp_get_current_user();
		$nome = $u && $u->exists() ? ( $u->first_name ? $u->first_name : $u->display_name ) : '';
	}
	$titulo = $nome ? $saud . ', ' . $nome : $saud;
}

$tem_progresso = ! empty( $progresso ) && is_array( $progresso );
if ( $tem_progresso ) {
	$p_max   = max( 1, (int) ( $progresso['max'] ?? 1 ) );
	$p_valor = max( 0, min( $p_max, (int) ( $progresso['valor'] ?? 0 ) ) );
	$p_texto = (string) ( $progresso['texto'] ?? '' );
	$p_rot   = (string) ( $progresso['rotulo'] ?? 'Progresso' );
}
?>
<section class="condu-hero<?php echo ! empty( $classe ) ? ' ' . esc_attr( $classe ) : ''; ?><?php echo empty( $stats ) ? ' condu-hero--simples' : ''; ?>" aria-labelledby="<?php echo esc_attr( $hero_id ); ?>">
	<div class="condu-hero__texto">
		<?php if ( ! empty( $eyebrow ) ) : ?>
			<div class="condu-hero__eyebrow"><?php echo $eyebrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
		<<?php echo $hero_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> id="<?php echo esc_attr( $hero_id ); ?>" class="condu-hero__titulo"><?php echo esc_html( $titulo ); ?></<?php echo $hero_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
		<?php if ( ! empty( $texto ) ) : ?>
			<p class="condu-hero__sub"><?php echo esc_html( $texto ); ?></p>
		<?php endif; ?>
		<?php if ( $tem_progresso ) : ?>
			<div class="condu-progress" role="progressbar" aria-label="<?php echo esc_attr( $p_rot ); ?>" aria-valuemin="0" aria-valuemax="<?php echo (int) $p_max; ?>" aria-valuenow="<?php echo (int) $p_valor; ?>"<?php echo $p_texto ? ' aria-valuetext="' . esc_attr( $p_texto ) . '"' : ''; ?> style="--p: <?php echo esc_attr( number_format( $p_valor / $p_max, 3, '.', '' ) ); ?>">
				<span class="condu-progress__bar"></span>
			</div>
			<?php if ( $p_texto ) : ?>
				<p class="condu-hero__nota"><?php echo esc_html( $p_texto ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! empty( $acoes ) ) : ?>
			<div class="condu-hero__acoes"><?php echo $acoes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php endif; ?>
	</div>
	<?php if ( ! empty( $stats ) ) : ?>
		<div class="condu-hero__stats"><?php echo $stats; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<?php endif; ?>
</section>
