<?php
/**
 * Declaração de encargos da fração (Código Civil, art. 1424.º-A). Documento HTML
 * autónomo, arquivado e pronto a imprimir ou guardar em PDF.
 *
 * @package Condu
 * @var object      $f
 * @var object      $cond
 * @var object|null $emp
 * @var array       $cc
 * @var object|null $cdm
 * @var object      $d
 */

use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$dividas = array_filter( $cc['quotas'], static fn( $q ) => $q->divida > 0 );
$ultima  = $cc['quotas'][0] ?? null;
?>
<!doctype html>
<html lang="pt-PT">
<head>
<meta charset="utf-8">
<title>Declaração de encargos · fração <?php echo esc_html( $f->designacao ); ?></title>
<style>
	body{font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#22313F;max-width:720px;margin:40px auto;padding:0 24px;font-size:14px;line-height:22px}
	h1{font-size:22px;line-height:30px;color:#173B5C;margin:0 0 4px}
	h2{font-size:16px;margin:28px 0 8px;color:#173B5C}
	.muted{color:#4E5A67}
	table{width:100%;border-collapse:collapse;margin-top:8px}
	th,td{text-align:left;padding:8px;border-bottom:1px solid #E1E6EB}
	th{font-size:12px;text-transform:uppercase;letter-spacing:.02em;color:#4E5A67}
	td.num,th.num{text-align:right}
	.box{border:1px solid #E1E6EB;border-radius:10px;padding:16px;margin-top:16px}
	.sign{margin-top:56px;display:flex;justify-content:space-between;gap:24px}
	.sign div{flex:1;border-top:1px solid #22313F;padding-top:8px;font-size:12px}
	@media print{body{margin:0}}
</style>
</head>
<body>
	<p class="muted"><?php echo esc_html( $emp ? $emp->nome . ( $emp->nif ? ' · NIF ' . $emp->nif : '' ) : '' ); ?></p>
	<h1>Declaração de encargos</h1>
	<p class="muted">Emitida ao abrigo do artigo 1424.º-A do Código Civil</p>

	<div class="box">
		<p><strong>Condomínio:</strong> <?php echo esc_html( $cond->nome ); ?><?php echo $cond->nif ? esc_html( ' · NIF ' . $cond->nif ) : ''; ?><br>
		<strong>Morada:</strong> <?php echo esc_html( $cond->morada ); ?><br>
		<strong>Fração:</strong> <?php echo esc_html( $f->designacao . ( $f->andar ? ' (' . $f->andar . ')' : '' ) ); ?> · permilagem <?php echo esc_html( number_format( (float) $f->permilagem, 3, ',', '' ) ); ?> ‰<br>
		<strong>Condómino:</strong> <?php echo esc_html( $cdm ? $cdm->nome . ( $cdm->nif ? ' · NIF ' . $cdm->nif : '' ) : '—' ); ?></p>
	</div>

	<h2>Encargos em vigor</h2>
	<?php if ( $ultima ) : ?>
		<p>Quota mensal de <strong><?php echo esc_html( condu_money( $ultima->valor_total ) ); ?></strong>, dos quais <?php echo esc_html( condu_money( $ultima->valor_fcr ) ); ?> para o fundo comum de reserva (<?php echo esc_html( number_format( max( 10, (float) $cond->fcr_pct ), 1, ',', '' ) ); ?> %), com vencimento no dia <?php echo (int) $cond->dia_vencimento; ?> de cada mês.</p>
	<?php else : ?>
		<p>Não há quotas emitidas para esta fração.</p>
	<?php endif; ?>

	<h2>Dívidas existentes à data</h2>
	<?php if ( $dividas ) : ?>
		<table>
			<thead><tr><th>Mês</th><th>Vencimento</th><th class="num">Em dívida</th></tr></thead>
			<tbody>
				<?php foreach ( $dividas as $q ) : ?>
					<tr><td><?php echo esc_html( ucfirst( Stripe::periodo_legivel( $q->periodo ) ) ); ?></td><td><?php echo esc_html( condu_date( $q->vencimento ) ); ?></td><td class="num"><?php echo esc_html( condu_money( $q->divida ) ); ?></td></tr>
				<?php endforeach; ?>
				<tr><td colspan="2"><strong>Total</strong></td><td class="num"><strong><?php echo esc_html( condu_money( $cc['divida'] ) ); ?></strong></td></tr>
			</tbody>
		</table>
	<?php else : ?>
		<p>A fração não tem dívidas ao condomínio à data desta declaração.</p>
	<?php endif; ?>

	<p class="muted" style="margin-top:24px">Pedido recebido a <?php echo esc_html( condu_date( $d->pedido_em ) ); ?>. Declaração emitida a <?php echo esc_html( wp_date( 'd/m/Y' ) ); ?>.</p>
	<div class="sign"><div>O administrador do condomínio</div><div>Data</div></div>
</body>
</html>
