<?php
/**
 * Moldura da área da empresa gestora.
 *
 * @package Condu
 * @var string $vista
 * @var string $flash
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Empresas;

defined( 'ABSPATH' ) || exit;

$empresa = Access::empresa();
$vistas  = array( 'painel', 'condominio', 'ocorrencia', 'conta', 'mensagens' );
$vista   = in_array( $vista, $vistas, true ) ? $vista : 'painel';
$lidas   = Comunicacao::nao_lidas();
$menu    = array(
	'painel'    => array( 'Condomínios', 'predio', 0 ),
	'mensagens' => array( 'Mensagens', 'mensagem', (int) $lidas ),
	'conta'     => array( 'Conta e subscrição', 'cartao', 0 ),
);
$u       = wp_get_current_user();
$nome_u  = $u->exists() ? $u->display_name : '';
?>
<header class="condu-top">
	<a class="condu-top__brand" href="<?php echo esc_url( condu_url() ); ?>"><?php echo condu_template( 'partials/marca' ); // phpcs:ignore ?></a>
	<nav class="condu-top__nav" aria-label="Principal">
		<?php foreach ( $menu as $k => list( $label, $icone, $n ) ) : ?>
			<a href="<?php echo esc_url( condu_url( array( 'vista' => $k ) ) ); ?>"<?php echo ( $k === $vista || ( 'painel' === $k && in_array( $vista, array( 'condominio', 'ocorrencia' ), true ) ) ) ? ' aria-current="page"' : ''; ?>><?php echo condu_icon( $icone, 18 ); // phpcs:ignore ?><span><?php echo esc_html( $label ); ?></span><?php echo condu_count( $n, $n . ' por ler' ); // phpcs:ignore ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="condu-top__user">
		<span class="condu-user">
			<span class="condu-user__avatar" aria-hidden="true"><?php echo esc_html( condu_iniciais( $nome_u ) ); ?></span>
			<span class="condu-user__text">
				<span class="condu-user__name"><?php echo esc_html( $nome_u ); ?></span>
				<span class="condu-user__meta"><?php echo esc_html( $empresa ? $empresa->nome : 'Administração da plataforma' ); ?></span>
			</span>
		</span>
		<?php echo condu_button( 'Sair', 'fantasma', array( 'href' => wp_logout_url( condu_url() ), 'icon' => 'sair' ) ); // phpcs:ignore ?>
	</div>
</header>

<?php
/*
 * Estado da conta (RN02, RN04). No painel o hero já o mostra, com a barra de
 * progresso da experiência; nas outras vistas continua a aparecer aqui.
 */
$mostrar_estado = 'painel' !== $vista;
?>
<?php if ( $mostrar_estado && $empresa && 'experiencia' === $empresa->estado ) : ?>
	<?php echo condu_alert( 'info', sprintf( 'Experiência: faltam %d dias', Empresas::dias_experiencia( $empresa ) ), 'Subscreva antes do fim para continuar a editar. Depois disso, a conta fica só de consulta e pode exportar os dados.' ); // phpcs:ignore ?>
<?php elseif ( $mostrar_estado && $empresa && 'consulta' === $empresa->estado ) : ?>
	<?php echo condu_alert( 'aviso', 'Conta só de consulta', 'O período de experiência terminou. Subscreva um plano em «Conta e subscrição» para voltar a editar.' ); // phpcs:ignore ?>
<?php elseif ( $mostrar_estado && $empresa && 'cancelada' === $empresa->estado ) : ?>
	<?php echo condu_alert( 'aviso', 'Subscrição cancelada', 'Os dados continuam disponíveis para consulta e exportação.' ); // phpcs:ignore ?>
<?php endif; ?>

<?php echo $flash; // phpcs:ignore ?>

<main class="condu-main">
	<?php echo condu_template( 'empresa/' . $vista, array( 'empresa' => $empresa ) ); // phpcs:ignore ?>
</main>
