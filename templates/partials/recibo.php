<?php
/**
 * Recibo de quota paga. Documento HTML autónomo, arquivado nos documentos da
 * fração e pronto a imprimir ou guardar em PDF. Gerado por
 * Documentos::emitir_recibo() quando a quota fica paga (RN15).
 *
 * @package Condu
 * @var object      $q      Quota.
 * @var object      $f      Fração.
 * @var object      $cond   Condomínio.
 * @var object|null $emp    Empresa gestora.
 * @var object|null $cdm    Condómino atual da fração.
 * @var object[]    $pags   Pagamentos confirmados da quota.
 * @var int         $numero Número sequencial do recibo no condomínio.
 */

use Condu\Quotas;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$recebido = 0.0;
$ultimo   = '';
foreach ( $pags as $pg ) {
	$recebido += (float) $pg->valor;
	$data      = $pg->confirmado_em ?: $pg->criado_em;
	$ultimo    = $data > $ultimo ? $data : $ultimo;
}
$recebido = round( $recebido, 2 );
?>
<!doctype html>
<html lang="pt-PT">
<head>
<meta charset="utf-8">
<title>Recibo n.º <?php echo (int) $numero; ?> · fração <?php echo esc_html( $f->designacao ); ?></title>
<style>
	body{font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#22313F;max-width:720px;margin:40px auto;padding:0 24px;font-size:14px;line-height:22px}
	h1{font-size:22px;line-height:30px;color:#173B5C;margin:0 0 4px}
	h2{font-size:16px;margin:28px 0 8px;color:#173B5C}
	.muted{color:#4E5A67}
	table{width:100%;border-collapse:collapse;margin-top:8px}
	th,td{text-align:left;padding:8px;border-bottom:1px solid #E1E6EB}
	th{font-size:13px;color:#4E5A67;font-weight:600}
	td.num,th.num{text-align:right}
	.box{border:1px solid #E1E6EB;border-radius:10px;padding:16px;margin-top:16px}
	.total{font-size:18px;line-height:26px;margin-top:16px}
	.anulado{border:1px solid #B42318;color:#B42318;border-radius:10px;padding:12px 16px;font-weight:600}
	.sign{margin-top:56px;display:flex;justify-content:space-between;gap:24px}
	.sign div{flex:1;border-top:1px solid #22313F;padding-top:8px;font-size:12px}
	@media print{body{margin:0}}
</style>
</head>
<body>
	<p class="muted"><?php echo esc_html( $emp ? $emp->nome . ( $emp->nif ? ' · NIF ' . $emp->nif : '' ) : '' ); ?></p>
	<h1>Recibo n.º <?php echo (int) $numero; ?></h1>
	<p class="muted">Quota de condomínio de <?php echo esc_html( Stripe::periodo_legivel( $q->periodo ) ); ?></p>

	<div class="box">
		<p><strong>Condomínio:</strong> <?php echo esc_html( $cond->nome ); ?><?php echo $cond->nif ? esc_html( ' · NIF ' . $cond->nif ) : ''; ?><br>
		<strong>Morada:</strong> <?php echo esc_html( $cond->morada ); ?><br>
		<strong>Fração:</strong> <?php echo esc_html( $f->designacao . ( $f->andar ? ' (' . $f->andar . ')' : '' ) ); ?><br>
		<strong>Condómino:</strong> <?php echo esc_html( $cdm ? $cdm->nome . ( $cdm->nif ? ' · NIF ' . $cdm->nif : '' ) : '—' ); ?></p>
	</div>

	<h2>Quota</h2>
	<table>
		<thead><tr><th>Descrição</th><th class="num">Valor</th></tr></thead>
		<tbody>
			<tr><td>Quota de <?php echo esc_html( Stripe::periodo_legivel( $q->periodo ) ); ?> (vencimento a <?php echo esc_html( condu_date( $q->vencimento ) ); ?>)</td><td class="num"><?php echo esc_html( condu_money( $q->valor_base ) ); ?></td></tr>
			<tr><td>Fundo comum de reserva</td><td class="num"><?php echo esc_html( condu_money( $q->valor_fcr ) ); ?></td></tr>
			<tr><td><strong>Total da quota</strong></td><td class="num"><strong><?php echo esc_html( condu_money( $q->valor_total ) ); ?></strong></td></tr>
		</tbody>
	</table>

	<h2>Pagamentos recebidos</h2>
	<table>
		<thead><tr><th>Data</th><th>Meio</th><th class="num">Valor</th></tr></thead>
		<tbody>
			<?php foreach ( $pags as $pg ) : ?>
				<tr><td><?php echo esc_html( condu_date( $pg->confirmado_em ?: $pg->criado_em ) ); ?></td><td><?php echo esc_html( Quotas::MEIOS[ $pg->meio ] ?? $pg->meio ); ?></td><td class="num"><?php echo esc_html( condu_money( $pg->valor ) ); ?></td></tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<p class="total">Recebemos de <?php echo esc_html( $cdm ? $cdm->nome : 'condómino da fração ' . $f->designacao ); ?> a quantia de <strong><?php echo esc_html( condu_money( $recebido ) ); ?></strong>, para pagamento da quota acima, que fica liquidada.</p>
	<?php if ( $recebido - (float) $q->valor_total > 0.004 ) : ?>
		<p class="muted">Inclui <?php echo esc_html( condu_money( $recebido - (float) $q->valor_total ) ); ?> pagos adiantadamente.</p>
	<?php endif; ?>

	<p class="muted" style="margin-top:24px">Pagamento recebido a <?php echo esc_html( condu_date( $ultimo ) ); ?>. Recibo emitido a <?php echo esc_html( wp_date( 'd/m/Y' ) ); ?> pela administração do condomínio<?php echo $emp ? esc_html( ', ' . $emp->nome ) : ''; ?>.</p>
	<div class="sign"><div>O administrador do condomínio</div><div>Data</div></div>
</body>
</html>
