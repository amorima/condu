<?php
/**
 * Moldura da área da empresa gestora: shell com menu lateral.
 *
 * Para acrescentar uma vista: junta a chave a $vistas, cria
 * templates/empresa/<chave>.php e acrescenta um item a $grupos[0]['itens'].
 *
 * @package Condu
 * @var string $vista
 * @var string $flash
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Db;
use Condu\Empresas;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$empresa = Access::empresa();
$vistas  = array( 'painel', 'condominio', 'ocorrencia', 'conta', 'mensagens', 'definicoes' );
$vista   = in_array( $vista, $vistas, true ) ? $vista : 'painel';
$lidas   = Comunicacao::nao_lidas();

/*
 * Condomínio em contexto: na ficha (c) ou numa ocorrência (deduzido da própria
 * ocorrência, com verificação de permissão, RN23).
 */
$ctx = 0;
if ( 'condominio' === $vista ) {
	$ctx = isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
} elseif ( 'ocorrencia' === $vista ) {
	$oid = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$occ = $oid ? Db::get( 'ocorrencias', $oid ) : null;
	$ctx = $occ ? (int) $occ->condominio_id : ( isset( $_GET['c'] ) ? absint( $_GET['c'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}
$cond_ctx = ( $ctx && Access::pode_gerir( $ctx ) ) ? Db::get( 'condominios', $ctx ) : null;
$seccoes  = Frontend::seccoes_condominio();
$tab      = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'resumo'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$tab      = isset( $seccoes[ $tab ] ) ? $tab : 'resumo';

$grupos = array(
	array(
		'titulo' => '',
		'itens'  => array(
			array(
				'label' => 'Condomínios',
				'url'   => condu_url(),
				'icone' => 'predio',
				// Na ficha ou numa ocorrência, o item ativo é a secção do condomínio; sem condomínio válido, fica Condomínios.
				'atual' => 'painel' === $vista || ( ! $cond_ctx && in_array( $vista, array( 'condominio', 'ocorrencia' ), true ) ),
			),
			array(
				'label' => 'Mensagens',
				'url'   => condu_url( array( 'vista' => 'mensagens' ) ),
				'icone' => 'mensagem',
				'atual' => 'mensagens' === $vista,
				'count' => (int) $lidas,
				'sr'    => (int) $lidas . ' por ler',
			),
			array(
				'label' => 'Conta e subscrição',
				'url'   => condu_url( array( 'vista' => 'conta' ) ),
				'icone' => 'cartao',
				'atual' => 'conta' === $vista,
			),
			array(
				'label' => 'Definições',
				'url'   => condu_url( array( 'vista' => 'definicoes' ) ),
				'icone' => 'engrenagem',
				'atual' => 'definicoes' === $vista,
			),
		),
	),
);
if ( $cond_ctx ) {
	$itens = array();
	foreach ( $seccoes as $k => $s ) {
		$itens[] = array(
			'label' => $s['label'],
			'url'   => condu_url( array( 'vista' => 'condominio', 'c' => (int) $cond_ctx->id, 'tab' => $k ) ),
			'icone' => $s['icone'],
			'atual' => ( 'condominio' === $vista && $k === $tab ) || ( 'ocorrencia' === $vista && 'ocorrencias' === $k ),
		);
	}
	$grupos[] = array(
		'titulo' => $cond_ctx->nome,
		'avatar' => condu_avatar( $cond_ctx->nome, array( 'tamanho' => 'sm' ) ),
		'itens'  => $itens,
	);
}

$html_vista = condu_template( 'empresa/' . $vista, array( 'empresa' => $empresa ) );

/*
 * Estado da conta (RN02, RN04). No painel o hero já o mostra, com a barra de
 * progresso da experiência; nas outras vistas continua a aparecer aqui.
 */
$mostrar_estado = 'painel' !== $vista;
ob_start();
?>
<?php if ( $mostrar_estado && $empresa && 'experiencia' === $empresa->estado ) : ?>
	<?php echo condu_alert( 'info', sprintf( 'Experiência: faltam %d dias', Empresas::dias_experiencia( $empresa ) ), 'Subscreva antes do fim para continuar a editar. Depois disso, a conta fica só de consulta e pode exportar os dados.' ); // phpcs:ignore ?>
<?php elseif ( $mostrar_estado && $empresa && 'consulta' === $empresa->estado ) : ?>
	<?php echo condu_alert( 'aviso', 'Conta só de consulta', 'O período de experiência terminou. Subscreva um plano em «Conta e subscrição» para voltar a editar.' ); // phpcs:ignore ?>
<?php elseif ( $mostrar_estado && $empresa && 'cancelada' === $empresa->estado ) : ?>
	<?php echo condu_alert( 'aviso', 'Subscrição cancelada', 'Os dados continuam disponíveis para consulta e exportação.' ); // phpcs:ignore ?>
<?php endif; ?>

<?php echo $flash; // phpcs:ignore ?>

<div class="condu-main">
	<?php echo $html_vista; // phpcs:ignore ?>
</div>
<?php
$conteudo = (string) ob_get_clean();

echo Frontend::shell( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'perfil'   => 'empresa',
		'meta'     => $empresa ? $empresa->nome : 'Administração da plataforma',
		'grupos'   => $grupos,
		'conteudo' => $conteudo,
	)
);
