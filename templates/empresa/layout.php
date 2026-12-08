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
use Condu\Equipa;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$empresa = Access::empresa();
$titular = Access::e_titular();
$vistas  = array( 'painel', 'condominio', 'ocorrencia', 'conta', 'mensagens', 'definicoes', 'equipa' );
$vista   = in_array( $vista, $vistas, true ) ? $vista : 'painel';
// A equipa é só do titular da conta.
if ( 'equipa' === $vista && ! $titular ) {
	$vista = 'painel';
}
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
				'tour'  => 'condominios',
				// Na ficha ou numa ocorrência, o item ativo é a secção do condomínio; sem condomínio válido, fica Condomínios.
				'atual' => 'painel' === $vista || ( ! $cond_ctx && in_array( $vista, array( 'condominio', 'ocorrencia' ), true ) ),
			),
			array(
				'label' => 'Mensagens',
				'url'   => condu_url( array( 'vista' => 'mensagens' ) ),
				'icone' => 'mensagem',
				'tour'  => 'mensagens',
				'atual' => 'mensagens' === $vista,
				'count' => (int) $lidas,
				'sr'    => (int) $lidas . ' por ler',
			),
			array(
				'label' => 'Equipa',
				'url'   => condu_url( array( 'vista' => 'equipa' ) ),
				'icone' => 'utilizadores',
				'tour'  => 'equipa',
				'atual' => 'equipa' === $vista,
				'so'    => $titular,
			),
			array(
				'label' => 'Conta e subscrição',
				'url'   => condu_url( array( 'vista' => 'conta' ) ),
				'icone' => 'cartao',
				'tour'  => 'conta',
				'atual' => 'conta' === $vista,
				'so'    => $titular,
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
// Itens só para o titular (Equipa, Conta e subscrição).
$grupos[0]['itens'] = array_values(
	array_map(
		static function ( $i ) {
			unset( $i['so'] );
			return $i;
		},
		array_filter( $grupos[0]['itens'], static fn( $i ) => $i['so'] ?? true )
	)
);
if ( $cond_ctx ) {
	$itens = array();
	foreach ( $seccoes as $k => $s ) {
		// O funcionário só vê as secções das áreas a que tem acesso (Equipa::AREAS).
		$area = Equipa::area_do_separador( $k );
		if ( '' !== $area && ! Access::pode_area( $area, (int) $cond_ctx->id ) ) {
			continue;
		}
		$itens[] = array(
			'label' => $s['label'],
			'url'   => condu_url( array( 'vista' => 'condominio', 'c' => (int) $cond_ctx->id, 'tab' => $k ) ),
			'icone' => $s['icone'],
			'atual' => ( 'condominio' === $vista && $k === $tab ) || ( 'ocorrencia' === $vista && 'ocorrencias' === $k ),
		);
	}
	$grupos[] = array(
		'titulo' => $cond_ctx->nome,
		'avatar' => condu_avatar_condominio( $cond_ctx, array( 'tamanho' => 'sm' ) ),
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
		'meta'     => $empresa ? $empresa->nome : '',
		'grupos'   => $grupos,
		'conteudo' => $conteudo,
	)
);
