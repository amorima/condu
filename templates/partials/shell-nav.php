<?php
/**
 * Menu lateral: largo (ícone e texto) ou recolhido (só ícones). Em ecrãs
 * estreitos passa a gaveta, aberta pelo botão da barra superior.
 *
 * Cada grupo é um array com:
 * - titulo: texto do título do grupo (opcional; vazio no grupo principal);
 * - avatar: HTML já escapado mostrado antes do título (opcional);
 * - itens: lista de arrays com label, url, icone, atual (bool), count (int),
 *   sr (texto da contagem para leitores de ecrã, por exemplo "3 por ler") e
 *   tour (alvo dos balões do tutorial, ver Condu\Tutorial).
 *
 * @package Condu
 * @var array  $grupos Grupos do menu.
 * @var string $topo   HTML já escapado para o topo do menu (contexto, seletor).
 */

defined( 'ABSPATH' ) || exit;

$grupos = isset( $grupos ) && is_array( $grupos ) ? $grupos : array();
$topo   = isset( $topo ) ? (string) $topo : '';
?>
<nav class="condu-nav" id="condu-nav" aria-label="Menu principal">
	<?php if ( '' !== $topo ) : ?>
		<div class="condu-nav__topo"><?php echo $topo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<?php endif; ?>
	<?php foreach ( $grupos as $i => $g ) : ?>
		<?php
		$titulo = (string) ( $g['titulo'] ?? '' );
		$tid    = 'condu-nav-grupo-' . (int) $i;
		?>
		<div class="condu-nav__grupo<?php echo '' !== $titulo ? ' condu-nav__grupo--titulo' : ''; ?>">
			<?php if ( '' !== $titulo ) : ?>
				<p class="condu-nav__titulo" id="<?php echo esc_attr( $tid ); ?>" data-rotulo="<?php echo esc_attr( $titulo ); ?>">
					<?php echo isset( $g['avatar'] ) ? $g['avatar'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span class="condu-nav__rotulo"><?php echo esc_html( $titulo ); ?></span>
				</p>
			<?php endif; ?>
			<ul class="condu-nav__lista"<?php echo '' !== $titulo ? ' aria-labelledby="' . esc_attr( $tid ) . '"' : ''; ?>>
				<?php foreach ( (array) ( $g['itens'] ?? array() ) as $it ) : ?>
					<?php
					$label = (string) ( $it['label'] ?? '' );
					$count = (int) ( $it['count'] ?? 0 );
					?>
					<li>
						<a class="condu-nav__item" href="<?php echo esc_url( (string) ( $it['url'] ?? '' ) ); ?>" data-rotulo="<?php echo esc_attr( $label ); ?>"<?php echo ! empty( $it['tour'] ) ? ' data-tour="' . esc_attr( (string) $it['tour'] ) . '"' : ''; ?><?php echo ! empty( $it['atual'] ) ? ' aria-current="page"' : ''; ?>>
							<?php echo condu_icon( (string) ( $it['icone'] ?? '' ), 20, 'condu-nav__icone' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="condu-nav__rotulo"><?php echo esc_html( $label ); ?></span>
							<?php echo condu_count( $count, (string) ( $it['sr'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endforeach; ?>
</nav>
