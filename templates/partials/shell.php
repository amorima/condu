<?php
/**
 * Moldura da aplicação: barra superior, menu lateral recolhível e área de
 * conteúdo. Usada por todas as vistas do CONDU através de Frontend::shell().
 *
 * @package Condu
 * @var string $perfil   empresa, condomino, plataforma (administrador da
 *                       plataforma), minimo (ecrãs bloqueantes, só Sair) ou
 *                       publico (entrada, registo e simulador).
 * @var string $meta     Texto por baixo do nome no menu do utilizador.
 * @var array  $grupos   Grupos do menu lateral (ver partials/shell-nav). Vazio: sem menu lateral.
 * @var string $topo_nav HTML já escapado para o topo do menu lateral.
 * @var string $conteudo HTML já escapado da vista.
 * @var string $atual    Na barra pública: entrar, registo ou simulador.
 * @var string $classe   Classes extra do contentor (por exemplo condu-shell--centrado).
 */

defined( 'ABSPATH' ) || exit;

$perfil   = isset( $perfil ) ? (string) $perfil : 'minimo';
$meta     = isset( $meta ) ? (string) $meta : '';
$grupos   = isset( $grupos ) && is_array( $grupos ) ? $grupos : array();
$topo_nav = isset( $topo_nav ) ? (string) $topo_nav : '';
$conteudo = isset( $conteudo ) ? (string) $conteudo : '';
$atual    = isset( $atual ) ? (string) $atual : '';
$classe   = isset( $classe ) ? (string) $classe : '';
$com_nav  = $grupos || '' !== $topo_nav;
$cls      = 'condu condu-shell' . ( $com_nav ? ' condu-shell--com-nav' : ' condu-shell--sem-nav' ) . ( $classe ? ' ' . $classe : '' );
?>
<div class="<?php echo esc_attr( $cls ); ?>">
	<a class="condu-saltar" href="#condu-conteudo">Saltar para o conteúdo</a>
	<?php
	echo condu_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		'partials/shell-barra',
		array(
			'perfil'  => $perfil,
			'meta'    => $meta,
			'com_nav' => $com_nav,
			'atual'   => $atual,
		)
	);
	?>
	<div class="condu-shell__corpo">
		<?php if ( $com_nav ) : ?>
			<?php echo condu_template( 'partials/shell-nav', array( 'grupos' => $grupos, 'topo' => $topo_nav ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="condu-nav__veu" data-condu-nav-veu hidden></div>
		<?php endif; ?>
		<main class="condu-conteudo" id="condu-conteudo" tabindex="-1">
			<div class="condu-conteudo__inner">
				<?php echo in_array( $perfil, array( 'empresa', 'condomino' ), true ) ? \Condu\Dois_Passos::aviso() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php echo $conteudo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</main>
	</div>
	<?php echo \Condu\Tutorial::html( $perfil ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
