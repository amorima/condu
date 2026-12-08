<?php
/**
 * Dados do condomínio, regime de serviço e pagamentos online.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Condominios;
use Condu\Perfil;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$cid        = (int) $cond->id;
$tem_imagem = '' !== Condominios::imagem_url( $cond );
$resp = array( 0 => 'Nenhum' );
foreach ( Condominios::condominos( $cid ) as $c ) {
	if ( $c->user_id ) {
		$resp[ $c->user_id ] = $c->nome;
	}
}
$dis = $rw ? array() : array( 'disabled' => 'disabled' );
?>
<div class="condu-grid condu-grid--2">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'predio', 20 ); // phpcs:ignore ?>Dados do condomínio</h2>

		<div class="condu-user">
			<?php echo condu_avatar_condominio( $cond, array( 'tamanho' => 'lg' ) ); // phpcs:ignore ?>
			<span class="condu-user__text">
				<span class="condu-user__name"><?php echo esc_html( $cond->nome ); ?></span>
				<span class="condu-user__meta"><?php echo esc_html( $tem_imagem ? 'Com imagem' : 'Sem imagem: aparecem as iniciais do nome' ); ?></span>
			</span>
		</div>
		<?php if ( $rw ) : ?>
			<?php echo condu_form_open( 'condominio_imagem', array( 'c' => $cid ), true ); // phpcs:ignore ?>
				<?php
				echo condu_field( // phpcs:ignore
					array(
						'name'     => 'imagem',
						'label'    => $tem_imagem ? 'Nova imagem do condomínio' : 'Imagem do condomínio',
						'type'     => 'file',
						'required' => true,
						'help'     => 'Uma fotografia do prédio ou o logótipo, que aparece no lugar das iniciais para a empresa e para os condóminos. JPG, PNG ou WebP, até ' . Perfil::limite_texto() . '. A imagem é recortada ao centro em formato quadrado.',
						'attrs'    => array(
							'accept'             => '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp',
							'data-maxbytes'      => Perfil::limite(),
							'data-formatos'      => Perfil::EXTENSOES,
							'data-formatos-erro' => 'Formato não aceite. Use uma imagem JPG, PNG ou WebP.',
						),
					)
				);
				?>
				<div class="condu-actions"><?php echo condu_button( 'Enviar imagem', 'secundario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
			</form>
			<?php if ( $tem_imagem ) : ?>
				<?php echo condu_form_open( 'condominio_imagem_remover', array( 'c' => $cid ) ); // phpcs:ignore ?>
					<div class="condu-actions"><?php echo condu_button( 'Remover imagem', 'fantasma', array( 'icon' => 'apagar', 'data-confirm' => 'Remover a imagem do condomínio? Passam a aparecer as iniciais do nome.' ) ); // phpcs:ignore ?></div>
				</form>
			<?php endif; ?>
		<?php endif; ?>

		<hr class="condu-sep">

		<?php echo condu_form_open( 'condominio_guardar', array( 'c' => $cid ) ); // phpcs:ignore ?>
			<?php
			echo condu_field( array( 'name' => 'nome', 'label' => 'Nome', 'value' => $cond->nome, 'required' => true, 'attrs' => $dis ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'morada', 'label' => 'Morada', 'value' => $cond->morada, 'attrs' => $dis ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'nif', 'label' => 'NIF', 'value' => $cond->nif, 'attrs' => $dis ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'iban', 'label' => 'IBAN', 'value' => $cond->iban, 'attrs' => $dis ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'orcamento_anual', 'label' => 'Orçamento anual aprovado (€)', 'value' => number_format( (float) $cond->orcamento_anual, 2, ',', '' ), 'attrs' => $dis + array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'fcr_pct', 'label' => 'Fundo comum de reserva (%)', 'value' => number_format( (float) $cond->fcr_pct, 2, ',', '' ), 'help' => 'Mínimo de 10 %.', 'attrs' => $dis + array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'dia_vencimento', 'label' => 'Dia de vencimento', 'type' => 'number', 'value' => $cond->dia_vencimento, 'attrs' => $dis + array( 'min' => 1, 'max' => 28 ) ) ); // phpcs:ignore
			echo condu_field( array( 'name' => 'reparticao', 'label' => 'Repartição', 'type' => 'select', 'options' => array( 'permilagem' => 'Por permilagem', 'igual' => 'Em partes iguais' ), 'value' => $cond->reparticao, 'attrs' => $dis ) ); // phpcs:ignore
			?>
			<?php if ( $rw ) : ?>
				<div class="condu-actions"><?php echo condu_button( 'Guardar', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
			<?php endif; ?>
		</form>
	</div>

	<div>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'engrenagem', 20 ); // phpcs:ignore ?>Regime de serviço</h2>
			<p class="condu-small">A mudança de regime é deliberada em assembleia. O regime 100% digital exige o consentimento de todos os condóminos para o correio eletrónico, registado em ata. Os regimes digital e híbrido exigem um responsável de prédio, que não tem poderes de administrador.</p>
			<?php echo condu_form_open( 'condominio_regime', array( 'c' => $cid ) ); // phpcs:ignore ?>
				<?php
				echo condu_field( array( 'name' => 'regime', 'label' => 'Regime', 'type' => 'select', 'options' => Condominios::REGIMES, 'value' => $cond->regime, 'attrs' => $dis ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'ata', 'label' => 'Ata da deliberação', 'value' => $cond->regime_ata, 'required' => true, 'attrs' => $dis ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'responsavel', 'label' => 'Responsável de prédio', 'type' => 'select', 'options' => $resp, 'value' => $cond->responsavel_user_id, 'help' => 'Só aparecem condóminos com conta na plataforma.', 'attrs' => $dis ) ); // phpcs:ignore
				?>
				<?php if ( $rw ) : ?>
					<div class="condu-actions"><?php echo condu_button( 'Aplicar regime', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
				<?php endif; ?>
			</form>
		</div>

		<div class="condu-card" id="pagamentos">
			<h2 class="condu-h5"><?php echo condu_icon( 'cartao', 20 ); // phpcs:ignore ?>Pagamentos online</h2>
			<p class="condu-small">O dinheiro é liquidado na conta Stripe do condomínio e o CONDU nunca o detém. A tarifa do Stripe é descontada ao condomínio; o condómino paga o valor exato da quota.</p>
			<?php if ( ! Stripe::configurado() ) : ?>
				<?php echo condu_alert( 'aviso', 'Stripe por configurar', 'O administrador da plataforma tem de introduzir as chaves do Stripe nas definições do CONDU.' ); // phpcs:ignore ?>
			<?php endif; ?>
			<?php echo condu_form_open( 'condominio_pagamentos', array( 'c' => $cid ) ); // phpcs:ignore ?>
				<?php
				echo condu_field( array( 'name' => 'pagamentos_online', 'label' => 'Aceitar pagamentos online', 'type' => 'checkbox', 'value' => $cond->pagamentos_online, 'attrs' => $dis ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'pagamentos_online_ata', 'label' => 'Ata que aprovou os pagamentos online', 'value' => $cond->pagamentos_online_ata, 'help' => 'Obrigatório.', 'attrs' => $dis ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'stripe_account_id', 'label' => 'Conta Stripe ligada', 'value' => $cond->stripe_account_id, 'help' => Stripe::teste() ? 'Opcional em modo de teste: sem conta ligada, a cobrança é feita na conta da plataforma.' : 'Obrigatória em produção.', 'attrs' => $dis + array( 'placeholder' => 'acct_…' ) ) ); // phpcs:ignore
				?>
				<?php if ( $rw ) : ?>
					<div class="condu-actions"><?php echo condu_button( 'Guardar', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
				<?php endif; ?>
			</form>
			<?php if ( $rw && Stripe::configurado() ) : ?>
				<?php echo condu_form_open( 'stripe_ligar', array( 'c' => $cid ) ); // phpcs:ignore ?>
					<div class="condu-actions"><?php echo condu_button( $cond->stripe_account_id ? 'Continuar a ativação no Stripe' : 'Criar conta Stripe do condomínio', 'fantasma', array( 'icon' => 'externo' ) ); // phpcs:ignore ?></div>
				</form>
			<?php endif; ?>

			<?php
			// O estado da conta só é pedido ao Stripe quando este separador está aberto.
			$acct         = (string) $cond->stripe_account_id;
			$modo_teste   = Stripe::configurado() && Stripe::teste() && Stripe::chave_teste();
			$estado_conta = ( '' !== $acct && Stripe::configurado() ) ? Stripe::estado_conta( $acct ) : null;
			$caps_nomes   = array(
				'card_payments'       => 'Cartão',
				'sepa_debit_payments' => 'Débito direto SEPA',
				'multibanco_payments' => 'Multibanco',
				'transfers'           => 'Transferências',
			);
			$caps_estados = array(
				'active'   => 'ativa',
				'pending'  => 'pendente',
				'inactive' => 'Inativa',
			);
			?>
			<?php if ( is_wp_error( $estado_conta ) ) : ?>
				<?php echo condu_alert( 'aviso', 'Não foi possível ler a conta Stripe', $estado_conta->get_error_message() ); // phpcs:ignore ?>
			<?php elseif ( is_array( $estado_conta ) ) : ?>
				<hr class="condu-sep">
				<h3 class="condu-h5">Conta Stripe <?php echo $estado_conta['teste'] ? condu_badge( 'Conta de teste' ) : ''; // phpcs:ignore ?></h3>
				<dl class="condu-dl condu-dl--compact">
					<div><dt>Identificador</dt><dd><code><?php echo esc_html( $estado_conta['id'] ); ?></code></dd></div>
					<div><dt>Cobranças</dt><dd><?php echo condu_badge( $estado_conta['charges_enabled'] ? 'ativa' : 'Inativa' ); // phpcs:ignore ?></dd></div>
					<div><dt>Transferências para o banco</dt><dd><?php echo condu_badge( $estado_conta['payouts_enabled'] ? 'ativa' : 'Inativa' ); // phpcs:ignore ?></dd></div>
					<?php foreach ( $caps_nomes as $cap => $nome ) : ?>
						<?php if ( isset( $estado_conta['capabilities'][ $cap ] ) ) : ?>
							<div><dt><?php echo esc_html( $nome ); ?></dt><dd><?php echo condu_badge( $caps_estados[ $estado_conta['capabilities'][ $cap ] ] ?? 'Inativa' ); // phpcs:ignore ?></dd></div>
						<?php endif; ?>
					<?php endforeach; ?>
				</dl>
				<?php if ( $estado_conta['currently_due'] ) : ?>
					<p class="condu-small condu-muted">Falta entregar ao Stripe: <?php echo esc_html( implode( ', ', $estado_conta['currently_due'] ) ); ?>.</p>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $rw && $modo_teste ) : ?>
				<hr class="condu-sep">
				<h3 class="condu-h5">Conta de teste</h3>
				<p class="condu-small">Só em modo de teste. Cria no Stripe uma conta do condomínio com dados fictícios, para experimentar cartão, Multibanco e débito direto com o dinheiro a ir para a conta do condomínio. Não serve para produção.</p>
				<p class="condu-small condu-muted">Se a plataforma Stripe aceitar a responsabilidade pelas perdas, a conta fica logo verificada. Se o risco for gerido pelo Stripe, abre-se o formulário de ativação do Stripe: preencha-o com estes dados de teste.</p>
				<?php
				// Os dados ficam à vista antes de criar a conta (o Stripe abre logo o formulário), enquanto a ativação não termina e se o estado não puder ser lido.
				$dados_teste = '' === $acct || is_wp_error( $estado_conta ) || ( is_array( $estado_conta ) && $estado_conta['teste'] && ! $estado_conta['charges_enabled'] );
				?>
				<?php if ( $dados_teste ) : ?>
					<dl class="condu-dl condu-dl--compact">
						<div><dt>Telefone</dt><dd><code>000 000 0000</code></dd></div>
						<div><dt>Código por SMS</dt><dd><code>000000</code></dd></div>
						<div><dt>Data de nascimento</dt><dd><code>01/01/1901</code></dd></div>
						<div><dt>Morada (linha 1)</dt><dd><code>address_full_match</code></dd></div>
						<div><dt>Número de identificação</dt><dd><code>000000000</code></dd></div>
						<div><dt>IBAN</dt><dd><code>PT50000201231234567890154</code></dd></div>
					</dl>
					<p class="condu-small condu-muted">Nos documentos, escolha a opção de teste que o Stripe oferece.<?php echo '' !== $acct ? ' Para retomar a ativação, use «Continuar a ativação no Stripe», acima.' : ''; ?></p>
				<?php endif; ?>
				<?php if ( '' === $acct ) : ?>
					<?php echo condu_form_open( 'stripe_conta_teste', array( 'c' => $cid ) ); // phpcs:ignore ?>
						<div class="condu-actions"><?php echo condu_button( 'Criar conta de teste', 'secundario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
					</form>
				<?php elseif ( is_wp_error( $estado_conta ) || ( is_array( $estado_conta ) && $estado_conta['teste'] ) ) : ?>
					<?php echo condu_form_open( 'stripe_conta_teste_apagar', array( 'c' => $cid ) ); // phpcs:ignore ?>
						<div class="condu-actions"><?php echo condu_button( 'Apagar conta de teste', 'perigo', array( 'icon' => 'apagar', 'data-confirm' => 'Apagar a conta de teste no Stripe e desligá-la deste condomínio? Os pagamentos de teste feitos nessa conta deixam de poder ser consultados.' ) ); // phpcs:ignore ?></div>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
</div>
