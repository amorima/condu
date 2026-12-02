<?php
/**
 * Ficha de uma empresa no painel da plataforma: dados da empresa, totais do
 * mês, faturas e mudança de estado (RN02, RN04).
 *
 * Só dados da empresa e totais: nenhum nome, contacto, dívida ou documento de
 * condóminos (RN23).
 *
 * @package Condu
 */

use Condu\Billing;
use Condu\Db;
use Condu\Empresas;
use Condu\Frontend;
use Condu\Stripe;

defined( 'ABSPATH' ) || exit;

$id = isset( $_GET['e'] ) ? absint( $_GET['e'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$e  = $id ? Db::get( 'empresas', $id ) : null;

$voltar = condu_button( 'Empresas', 'fantasma', array( 'href' => condu_url(), 'icon' => 'seta-esquerda' ) );

if ( ! $e ) {
	echo '<div class="condu-card">' . condu_empty( 'Empresa não encontrada', 'Pode ter sido apagada ou o endereço está incompleto.', 'predio', condu_button( 'Voltar às empresas', 'secundario', array( 'href' => condu_url(), 'icon' => 'seta-esquerda' ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}

$periodo = substr( condu_today(), 0, 7 );
$mes     = Stripe::periodo_legivel( $periodo );
$t       = Billing::totais_por_empresa( array( $e ), $periodo )[ $id ];
$motivo  = Billing::sem_subscricao_motivo( $e );
$titular = $e->owner_user_id ? get_userdata( (int) $e->owner_user_id ) : null;
$faturas = Db::where( 'faturas', array( 'empresa_id' => $id ), 'periodo DESC', 36 );
$dias    = max( 0, (int) ( condu_settings()['experiencia_dias'] ?? 30 ) );
$valor   = static fn( $v ): string => esc_html( '' !== (string) $v ? (string) $v : '—' );
?>
<p><?php echo $voltar; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
<div class="condu-head condu-head--icone">
	<span class="condu-head__icon"><?php echo condu_icon( 'predio', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<h1 class="condu-h2"><?php echo esc_html( $e->nome ); ?></h1>
	<?php echo condu_badge( (string) $e->estado ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>

<div class="condu-stats">
	<?php
	echo Frontend::stat( 'Condomínios', (string) (int) $t['condominios'], '', array( 'icone' => 'predio' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo Frontend::stat( 'Frações ativas', (string) (int) $t['fracoes'], '', array( 'icone' => 'chave' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo Frontend::stat( 'Subscrição do mês', condu_money( $t['subscricao'] ), $motivo ? $motivo : 'tabela: ' . condu_money( Billing::subscricao( (int) $t['fracoes'] ) ) . ' / mês', array( 'icone' => 'cartao', 'tom' => 'marca' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo Frontend::stat( 'Comissão do mês', condu_money( $t['comissao'] ), 'quotas pagas online em ' . $mes, array( 'icone' => 'euro' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	?>
</div>

<div class="condu-grid condu-grid--2">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Dados da empresa</h2>
		<dl class="condu-dl">
			<div><dt>Nome</dt><dd><?php echo esc_html( $e->nome ); ?></dd></div>
			<div><dt>NIF</dt><dd><?php echo $valor( $e->nif ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
			<div><dt>Morada</dt><dd><?php echo $valor( $e->morada ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
			<div><dt>Email de contacto</dt><dd><?php echo $valor( $e->email ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
			<div><dt>Telefone</dt><dd><?php echo $valor( $e->telefone ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
			<div><dt>Titular da conta</dt><dd><?php echo $titular ? esc_html( $titular->display_name . ' (' . $titular->user_email . ')' ) : '—'; ?></dd></div>
			<div><dt>Estado</dt><dd><?php echo condu_badge( (string) $e->estado ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
			<div><dt>Plano</dt><dd><?php echo condu_badge( (string) $e->plano ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
			<div><dt>Fim da experiência</dt><dd><?php echo esc_html( in_array( $e->estado, array( 'experiencia', 'consulta' ), true ) ? condu_date( $e->trial_ends ) : '—' ); ?></dd></div>
			<div><dt>Registada em</dt><dd><?php echo esc_html( condu_date( $e->criado_em ) ); ?></dd></div>
		</dl>
	</div>

	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'escudo', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Estado da conta</h2>
		<p class="condu-small">Em experiência e ativa, a empresa gere os condomínios. Só consulta e cancelada deixam a conta só de leitura, e os dados continuam disponíveis para exportação. Voltar a experiência dá um período novo de <?php echo (int) $dias; ?> dias a contar de hoje.</p>
		<?php echo condu_form_open( 'plataforma_empresa_estado', array( 'empresa' => $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php
			echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array(
					'name'     => 'estado',
					'label'    => 'Estado',
					'type'     => 'select',
					'options'  => Empresas::ESTADOS,
					'value'    => (string) $e->estado,
					'required' => true,
				)
			);
			?>
			<div class="condu-actions"><?php echo condu_button( 'Mudar estado', 'primario', array( 'icon' => 'visto', 'data-confirm' => 'Mudar o estado da conta desta empresa?' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>
</div>

<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Faturas</h2>
	<?php
	$rows = array();
	foreach ( $faturas as $f ) {
		$rows[] = array(
			esc_html( Stripe::periodo_legivel( (string) $f->periodo ) ),
			(string) (int) $f->fracoes_ativas,
			esc_html( condu_money( $f->valor_subscricao ) ),
			esc_html( condu_money( $f->valor_comissao ) ),
			'<strong>' . esc_html( condu_money( $f->valor_total ) ) . '</strong>',
		);
	}
	echo Frontend::table( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array( 'Mês', 'Frações', 'Subscrição', 'Comissão', 'Total' ),
		$rows,
		'Ainda não há faturas',
		array(
			'num'        => array( 1, 2, 3, 4 ),
			'ilustracao' => 'documentos',
			'texto'      => 'A fatura de cada mês sai no início do mês seguinte.',
		)
	);
	?>
</div>
