<?php
/**
 * Painel da plataforma: empresas por estado, frações ativas, receita prevista
 * do mês e lista das empresas com os seus totais.
 *
 * Só totais por empresa: nenhum nome, contacto, dívida ou documento de
 * condóminos (RN23). Número fixo de consultas, seja qual for o número de
 * empresas: a lista e três consultas agregadas (Billing::totais_por_empresa()).
 *
 * @package Condu
 * @var int $n_registos Registos de empresa por confirmar.
 */

use Condu\Billing;
use Condu\Db;
use Condu\Empresas;
use Condu\Frontend;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$n_registos = isset( $n_registos ) ? (int) $n_registos : 0;
$periodo    = substr( condu_today(), 0, 7 );
$empresas   = Db::where( 'empresas', array(), 'nome ASC' );
$totais     = Billing::totais_por_empresa( $empresas, $periodo );
$s          = condu_settings();

$por_estado = array_fill_keys( array_keys( Empresas::ESTADOS ), 0 );
$fracoes    = 0;
$sub        = 0.0;
$com        = 0.0;
$rows       = array();
foreach ( $empresas as $e ) {
	$id = (int) $e->id;
	$t  = $totais[ $id ];
	if ( isset( $por_estado[ $e->estado ] ) ) {
		++$por_estado[ $e->estado ];
	}
	$fracoes += $t['fracoes'];
	$sub     += $t['subscricao'];
	$com     += $t['comissao'];
	$ficha    = condu_url( array( 'vista' => 'empresa', 'e' => $id ) );
	$motivo   = Billing::sem_subscricao_motivo( $e );
	$rows[]   = array(
		'<a href="' . esc_url( $ficha ) . '"><strong>' . esc_html( $e->nome ) . '</strong></a>',
		esc_html( $e->nif ? $e->nif : '—' ),
		condu_badge( (string) $e->estado ),
		// A data só interessa em experiência ou depois dela (consulta, RN02).
		esc_html( in_array( $e->estado, array( 'experiencia', 'consulta' ), true ) ? condu_date( $e->trial_ends ) : '—' ),
		condu_badge( (string) $e->plano ),
		(string) (int) $t['condominios'],
		(string) (int) $t['fracoes'],
		esc_html( condu_money( $t['subscricao'] ) ) . ( $motivo ? '<br><span class="condu-small condu-muted">' . esc_html( $motivo ) . '</span>' : '' ),
		esc_html( condu_money( $t['comissao'] ) ),
		condu_button(
			'Ver ficha',
			'fantasma',
			array(
				'href'       => $ficha,
				'icon'       => 'seta',
				'icon_fim'   => true,
				'aria-label' => 'Ver ficha: ' . $e->nome,
			)
		),
	);
}
$receita = round( $sub + $com, 2 );
$mes     = Stripe::periodo_legivel( $periodo );
$n_emp   = count( $empresas );
$plural  = static fn( int $n, string $um, string $varios ): string => 1 === $n ? '1 ' . $um : $n . ' ' . $varios;

$h_acoes = '';
if ( $n_registos ) {
	$h_acoes .= condu_button( $plural( $n_registos, 'registo por confirmar', 'registos por confirmar' ), 'claro', array( 'href' => condu_url( array( 'vista' => 'registos' ) ), 'icon' => 'email' ) );
}
$h_acoes .= condu_button( 'CONDU › Definições', $n_registos ? 'fantasma' : 'claro', array( 'href' => admin_url( 'admin.php?page=condu' ), 'icon' => 'wp-admin' ) );

$h_stats = Frontend::stat( 'Receita prevista', condu_money( $receita ), 'em ' . $mes, array( 'tom' => 'vidro', 'icone' => 'grafico' ) )
	. Frontend::stat( 'Frações ativas', (string) $fracoes, 'na plataforma', array( 'tom' => 'vidro', 'icone' => 'chave' ) )
	. Frontend::stat( 'Subscrições', condu_money( $sub ), 'a faturar no mês', array( 'tom' => 'vidro', 'icone' => 'cartao' ) )
	. Frontend::stat( 'Comissões', condu_money( $com ), 'quotas pagas online até hoje', array( 'tom' => 'vidro', 'icone' => 'euro' ) );

echo Frontend::hero( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'eyebrow' => '<span>Administração da plataforma</span>',
		'texto'   => sprintf(
			'%s na plataforma. A receita prevista de %s soma a subscrição a faturar a cada empresa e a comissão de %s sobre as quotas pagas online até hoje.',
			$plural( $n_emp, 'empresa registada', 'empresas registadas' ),
			$mes,
			rtrim( rtrim( number_format( (float) ( $s['comissao_pct'] ?? 0.5 ), 4, ',', '' ), '0' ), ',' ) . ' %'
		),
		'acoes'   => $h_acoes,
		'stats'   => $h_stats,
	)
);

$icones = array(
	'experiencia' => 'relogio',
	'ativa'       => 'sucesso',
	'consulta'    => 'cadeado',
	'cancelada'   => 'fechar',
);
?>
<section class="condu-panel" aria-labelledby="condu-estados">
	<h2 class="condu-h4" id="condu-estados">Empresas por estado</h2>
	<div class="condu-stats">
		<?php foreach ( Empresas::ESTADOS as $k => $rotulo ) : ?>
			<?php echo Frontend::stat( $rotulo, (string) $por_estado[ $k ], '', array( 'icone' => $icones[ $k ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endforeach; ?>
	</div>
</section>

<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'predio', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Empresas</h2>
	<p class="condu-small condu-muted">Valores de <?php echo esc_html( $mes ); ?>. A subscrição segue os escalões por fração ativa, com o mínimo de <?php echo esc_html( condu_money( $s['minimo_mensal'] ?? 19 ) ); ?> por empresa. A fatura do mês sai no início do mês seguinte, com a comissão de todo o mês.</p>
	<?php
	echo Frontend::table( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array( 'Empresa', 'NIF', 'Estado', 'Fim da experiência', 'Plano', 'Condomínios', 'Frações ativas', 'Subscrição do mês', 'Comissão do mês', '' ),
		$rows,
		'Ainda não há empresas registadas',
		array(
			'num'        => array( 5, 6, 7, 8 ),
			'ilustracao' => 'predio',
			'texto'      => 'As empresas aparecem aqui depois de confirmarem o registo.',
		)
	);
	?>
</div>
