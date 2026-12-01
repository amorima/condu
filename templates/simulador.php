<?php
/**
 * Simulador de custos para empresas e condomínios. Os cálculos correm no navegador
 * com os valores das definições.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="condu-sim" data-condu-sim>
	<div class="condu-grid condu-grid--2">
		<div class="condu-card condu-card--destaque">
			<h2 class="condu-h4"><?php echo condu_icon( 'predio', 22 ); // phpcs:ignore ?>Para a empresa gestora</h2>
			<p class="condu-muted condu-small">Subscrição mensal por frações ativas, por escalões.</p>
			<?php echo condu_field( array( 'name' => 'sim_fracoes', 'label' => 'Frações ativas na carteira', 'type' => 'number', 'value' => 120, 'attrs' => array( 'min' => 0, 'step' => 1, 'data-sim' => 'fracoes' ) ) ); // phpcs:ignore ?>
			<?php echo condu_field( array( 'name' => 'sim_online', 'label' => 'Quotas pagas online por mês (€)', 'type' => 'number', 'value' => 3000, 'attrs' => array( 'min' => 0, 'step' => 10, 'data-sim' => 'online' ) ) ); // phpcs:ignore ?>
			<dl class="condu-dl">
				<div><dt>Subscrição mensal</dt><dd data-out="mensal">—</dd></div>
				<div><dt>Comissão (0,5 % das quotas online)</dt><dd data-out="comissao">—</dd></div>
				<div class="condu-dl__total"><dt>Total por mês</dt><dd data-out="total">—</dd></div>
				<div><dt>Plano anual (10 meses)</dt><dd data-out="anual">—</dd></div>
			</dl>
		</div>
		<div class="condu-card">
			<h2 class="condu-h4"><?php echo condu_icon( 'chave', 22 ); // phpcs:ignore ?>Para o condomínio</h2>
			<p class="condu-muted condu-small">Preço de referência da administração, por regime de serviço.</p>
			<?php
			echo condu_field( array( 'name' => 'sim_regime', 'label' => 'Regime', 'type' => 'select', 'options' => \Condu\Condominios::REGIMES, 'value' => 'hibrido', 'attrs' => array( 'data-sim' => 'regime' ) ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'sim_digitais', 'label' => 'Frações com canal digital', 'type' => 'number', 'value' => 4, 'attrs' => array( 'min' => 0, 'data-sim' => 'digitais' ) ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'sim_presenciais', 'label' => 'Frações com papel e balcão', 'type' => 'number', 'value' => 2, 'attrs' => array( 'min' => 0, 'data-sim' => 'presenciais' ) ) ); // phpcs:ignore
			?>
			<dl class="condu-dl">
				<div class="condu-dl__total"><dt>Administração por mês</dt><dd data-out="servico">—</dd></div>
			</dl>
		</div>
	</div>
	<div class="condu-card">
		<h2 class="condu-h4"><?php echo condu_icon( 'euro', 22 ); // phpcs:ignore ?>Quanto chega ao condomínio</h2>
		<p class="condu-muted condu-small">A tarifa do Stripe é descontada ao condomínio. O condómino paga sempre o valor exato da quota.</p>
		<?php echo condu_field( array( 'name' => 'sim_quota', 'label' => 'Valor da quota (€)', 'type' => 'number', 'value' => 45, 'attrs' => array( 'min' => 1, 'step' => '0.01', 'data-sim' => 'quota' ) ) ); // phpcs:ignore ?>
		<div class="condu-table-wrap">
			<table class="condu-table">
				<thead><tr><th scope="col">Meio</th><th scope="col" class="condu-num">O condómino paga</th><th scope="col" class="condu-num">Tarifa</th><th scope="col" class="condu-num">O condomínio recebe</th></tr></thead>
				<tbody>
					<tr><td data-label="Meio">Cartão</td><td data-label="O condómino paga" class="condu-num" data-out="q_card">—</td><td data-label="Tarifa" class="condu-num" data-out="t_card">—</td><td data-label="O condomínio recebe" class="condu-num" data-out="r_card">—</td></tr>
					<tr><td data-label="Meio">Débito direto SEPA</td><td data-label="O condómino paga" class="condu-num" data-out="q_sepa_debit">—</td><td data-label="Tarifa" class="condu-num" data-out="t_sepa_debit">—</td><td data-label="O condomínio recebe" class="condu-num" data-out="r_sepa_debit">—</td></tr>
					<tr><td data-label="Meio">Referência Multibanco</td><td data-label="O condómino paga" class="condu-num" data-out="q_multibanco">—</td><td data-label="Tarifa" class="condu-num" data-out="t_multibanco">—</td><td data-label="O condomínio recebe" class="condu-num" data-out="r_multibanco">—</td></tr>
				</tbody>
			</table>
		</div>
	</div>
</section>
