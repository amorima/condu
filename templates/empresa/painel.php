<?php
/**
 * Painel da empresa: carteira de condomínios.
 *
 * @package Condu
 */

use Condu\Access;
use Condu\Condominios;
use Condu\Db;
use Condu\Empresas;
use Condu\Frontend;
use Condu\Ocorrencias;
use Condu\Quotas;

defined( 'ABSPATH' ) || exit;

/*
 * Totais da carteira com três consultas agregadas, seja qual for o número de
 * condomínios (limite de 128 MB e 30 s fora do wp-admin).
 */
$conds    = Access::condominios_geridos();
$cids     = array_map( static fn( $c ) => (int) $c->id, $conds );
$n_fr     = Condominios::contar_fracoes( $cids );
$dividas  = Quotas::dividas_por_condominio( $cids );
$n_ocs    = Ocorrencias::contar_por_condominio( $cids, array( 'fechada', 'concluida' ) );
$fracoes  = 0;
$divida   = 0;
$abertas  = 0;
$cards    = array();
foreach ( $conds as $c ) {
	$id       = (int) $c->id;
	$fr       = $n_fr[ $id ] ?? 0;
	$fracoes += $fr;
	$div      = isset( $dividas[ $id ] ) ? $dividas[ $id ]->divida : 0;
	$divida  += $div;
	$oc       = $n_ocs[ $id ] ?? 0;
	$abertas += $oc;
	$cards[]  = array( $c, $fr, $div, $oc, isset( $dividas[ $id ] ) ? $dividas[ $id ]->fracoes : 0 );
}

/*
 * Quem pode criar condomínios (RN02, RN04): a empresa em experiência ou ativa e,
 * para o administrador da plataforma sem empresa própria, qualquer empresa nesses
 * estados, escolhida no formulário.
 */
$e_admin_sem_empresa = ! $empresa && Access::is_admin();
$empresas_opcoes     = array();
if ( $e_admin_sem_empresa ) {
	foreach ( Db::where( 'empresas', array( 'estado' => array( 'experiencia', 'ativa' ) ), 'nome ASC' ) as $emp ) {
		$empresas_opcoes[ (int) $emp->id ] = $emp->nome;
	}
}
$pode_criar = $e_admin_sem_empresa ? (bool) $empresas_opcoes : ( $empresa && in_array( $empresa->estado, array( 'experiencia', 'ativa' ), true ) );
$registo_id = (int) ( condu_settings()['pagina_registo'] ?? 0 );

/*
 * Hero: só usa os valores já calculados acima (sem consultas novas, por causa
 * do limite de memória do servidor).
 */
$n_conds = count( $conds );
$plural  = static fn( int $n, string $um, string $varios ): string => 1 === $n ? '1 ' . $um : $n . ' ' . $varios;
if ( $empresa ) {
	$h_eyebrow = '<span>' . esc_html( $empresa->nome ) . '</span>' . condu_badge( $empresa->estado );
} else {
	$h_eyebrow = '<span>Administração da plataforma</span>';
}
if ( $n_conds ) {
	$h_texto = sprintf( '%s %s e %s.', $empresa ? 'Tem' : 'A plataforma tem', $plural( $n_conds, 'condomínio', 'condomínios' ), $plural( (int) $fracoes, 'fração ativa', 'frações ativas' ) );
} else {
	$h_texto = $pode_criar ? 'São três passos: condomínio, frações e quotas.' : 'Ainda não há condomínios na carteira.';
}
$h_progresso = array();
if ( $empresa && 'experiencia' === $empresa->estado ) {
	// RN02: 30 dias de experiência sem cartão; depois, só consulta.
	$total_dias  = max( 1, (int) ( condu_settings()['experiencia_dias'] ?? 30 ) );
	$faltam      = min( $total_dias, Empresas::dias_experiencia( $empresa ) );
	$h_progresso = array(
		'rotulo' => 'Dias de experiência usados',
		'valor'  => $total_dias - $faltam,
		'max'    => $total_dias,
		'texto'  => sprintf( 'Experiência: %s de %d.', 1 === $faltam ? 'falta 1 dia' : 'faltam ' . $faltam . ' dias', $total_dias ),
	);
	$h_texto    .= ' Subscreva antes do fim da experiência para continuar a editar. Depois disso, a conta fica só de consulta e pode exportar os dados.';
} elseif ( $empresa && 'consulta' === $empresa->estado ) {
	$h_texto .= ' O período de experiência terminou: a conta está só de consulta. Subscreva um plano para voltar a editar.';
} elseif ( $empresa && 'cancelada' === $empresa->estado ) {
	$h_texto .= ' A subscrição foi cancelada. Os dados continuam disponíveis para consulta e exportação.';
}
$h_acoes = '';
if ( $pode_criar ) {
	$h_acoes .= condu_button( 'Novo condomínio', 'claro', array( 'href' => '#novo-condominio', 'icon' => 'mais' ) );
}
if ( $empresa && in_array( $empresa->estado, array( 'consulta', 'cancelada' ), true ) ) {
	$h_acoes .= condu_button( 'Subscrever', $pode_criar ? 'fantasma' : 'claro', array( 'href' => condu_url( array( 'vista' => 'conta' ) ), 'icon' => 'cartao' ) );
} elseif ( $empresa && 'experiencia' === $empresa->estado ) {
	$h_acoes .= condu_button( 'Ver planos', 'fantasma', array( 'href' => condu_url( array( 'vista' => 'conta' ) ), 'icon' => 'cartao' ) );
}
$h_stats = Frontend::stat( 'Condomínios', (string) $n_conds, '', array( 'tom' => 'vidro', 'icone' => 'predio' ) )
	. Frontend::stat( 'Frações ativas', (string) $fracoes, '', array( 'tom' => 'vidro', 'icone' => 'chave' ) )
	. Frontend::stat( 'Quotas em atraso', condu_money( $divida ), '', array( 'tom' => $divida > 0 ? 'vidro erro' : 'vidro', 'icone' => 'euro' ) )
	. Frontend::stat( 'Ocorrências por resolver', (string) $abertas, '', array( 'tom' => 'vidro', 'icone' => 'ferramenta' ) );

echo Frontend::hero( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'eyebrow'   => $h_eyebrow,
		'texto'     => $h_texto,
		'progresso' => $h_progresso,
		'acoes'     => $h_acoes,
		'stats'     => $h_stats,
	)
);
?>

<?php if ( $cards ) : ?>
	<section class="condu-panel" aria-labelledby="condu-carteira">
		<h2 class="condu-h4" id="condu-carteira">Condomínios</h2>
		<div class="condu-grid condu-grid--3">
			<?php foreach ( $cards as list( $c, $fr, $div, $oc, $ndev ) ) : ?>
				<article class="condu-card condu-card--link condu-cond<?php echo $div > 0 ? ' condu-cond--alerta' : ''; ?>">
					<div class="condu-cond__top">
						<?php echo condu_avatar( $c->nome ); // phpcs:ignore ?>
						<div class="condu-cond__id">
							<h3 class="condu-h5"><a href="<?php echo esc_url( condu_url( array( 'vista' => 'condominio', 'c' => $c->id ) ) ); ?>"><?php echo esc_html( $c->nome ); ?></a></h3>
							<p class="condu-cond__morada"><?php echo condu_icon( 'pin', 16 ); // phpcs:ignore ?><span><?php echo esc_html( $c->morada ?: 'Sem morada' ); ?></span></p>
						</div>
						<?php echo condu_badge( $c->regime ); // phpcs:ignore ?>
					</div>
					<ul class="condu-cond__metricas">
						<li><?php echo condu_icon( 'chave', 18 ); // phpcs:ignore ?><strong><?php echo (int) $fr; ?></strong><span><?php echo 1 === (int) $fr ? 'fração' : 'frações'; ?></span></li>
						<li<?php echo $div > 0 ? ' class="is-erro"' : ''; ?>><?php echo condu_icon( 'euro', 18 ); // phpcs:ignore ?><strong><?php echo esc_html( condu_money( $div ) ); ?></strong><span><?php echo esc_html( $ndev ? $plural( (int) $ndev, 'fração em atraso', 'frações em atraso' ) : 'em dia' ); ?></span></li>
						<li><?php echo condu_icon( 'ferramenta', 18 ); // phpcs:ignore ?><strong><?php echo (int) $oc; ?></strong><span><?php echo 1 === (int) $oc ? 'ocorrência aberta' : 'ocorrências abertas'; ?></span></li>
					</ul>
					<p class="condu-cond__abrir" aria-hidden="true">Abrir ficha <?php echo condu_icon( 'seta', 16 ); // phpcs:ignore ?></p>
				</article>
			<?php endforeach; ?>
			<?php if ( $pode_criar ) : ?>
				<a class="condu-card condu-card--novo" href="#novo-condominio">
					<span class="condu-card--novo__icon"><?php echo condu_icon( 'mais', 24 ); // phpcs:ignore ?></span>
					<span>Novo condomínio</span>
					<span class="condu-small">Acrescente as frações à mão ou por CSV.</span>
				</a>
			<?php endif; ?>
		</div>
	</section>
<?php else : ?>
	<div class="condu-card">
		<?php
		echo condu_empty( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$empresa ? 'Ainda não tem condomínios' : 'Ainda não há condomínios',
			$pode_criar ? 'Crie o primeiro, acrescente as frações à mão ou por CSV e emita as quotas do mês.' : '',
			'predio',
			$pode_criar ? condu_button( 'Criar o primeiro condomínio', 'primario', array( 'href' => '#novo-condominio', 'icon' => 'mais' ) ) : ''
		);
		?>
	</div>
<?php endif; ?>

<?php if ( ! $pode_criar ) : ?>
	<?php if ( $e_admin_sem_empresa ) : ?>
		<?php echo condu_alert( 'info', 'Ainda não há empresas gestoras ativas', 'Para criar um condomínio, registe primeiro uma empresa (numa janela anónima, na página de registo) ou reative uma empresa em CONDU › Empresas no wp-admin.' ); // phpcs:ignore ?>
		<?php if ( $registo_id ) : ?>
			<p><?php echo condu_button( 'Abrir o registo de empresa', 'secundario', array( 'href' => get_permalink( $registo_id ), 'icon' => 'externo' ) ); // phpcs:ignore ?></p>
		<?php endif; ?>
	<?php elseif ( $empresa ) : ?>
		<?php echo condu_alert( 'aviso', 'Não é possível criar condomínios', 'A conta está só de consulta. Subscreva um plano para voltar a criar e editar condomínios.' ); // phpcs:ignore ?>
		<p><?php echo condu_button( 'Ver conta e subscrição', 'secundario', array( 'href' => condu_url( array( 'vista' => 'conta' ) ), 'icon' => 'cartao' ) ); // phpcs:ignore ?></p>
	<?php endif; ?>
<?php else : ?>
<details id="novo-condominio" class="condu-card condu-card--destaque condu-disclosure"<?php echo ( $cards && ! condu_form_falhou( 'condominio_criar' ) ) ? '' : ' open'; ?>>
	<summary class="condu-h5">Novo condomínio</summary>
	<div class="condu-grid condu-grid--main">
		<div>
			<?php echo condu_form_open( 'condominio_criar' ); // phpcs:ignore ?>
				<fieldset class="condu-fieldset">
					<legend>Identificação</legend>
					<?php
					if ( $e_admin_sem_empresa ) {
						echo condu_field( array( 'name' => 'empresa_id', 'label' => 'Empresa gestora', 'type' => 'select', 'required' => true, 'options' => array( '' => 'Escolha a empresa' ) + $empresas_opcoes, 'help' => 'Como administrador da plataforma, escolha a empresa que vai gerir o condomínio.', 'largo' => true ) ); // phpcs:ignore
					}
					echo condu_field( array( 'name' => 'nome', 'label' => 'Nome', 'required' => true, 'help' => 'Por exemplo, Edifício Atlântico.', 'largo' => true, 'attrs' => array( 'maxlength' => 190 ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'morada', 'label' => 'Morada', 'attrs' => array( 'maxlength' => 255 ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'nif', 'label' => 'NIF do condomínio', 'help' => '9 algarismos.', 'attrs' => array( 'inputmode' => 'numeric', 'maxlength' => 11, 'pattern' => '[0-9 ]{9,11}' ) ) ); // phpcs:ignore
					?>
				</fieldset>
				<fieldset class="condu-fieldset">
					<legend>Finanças</legend>
					<?php
					echo condu_field( array( 'name' => 'orcamento_anual', 'label' => 'Orçamento anual aprovado (€)', 'help' => 'Por exemplo, 12 000,00.', 'sufixo' => '€', 'attrs' => array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'fcr_pct', 'label' => 'Fundo comum de reserva (%)', 'type' => 'number', 'value' => '10', 'help' => 'Mínimo legal de 10 % (DL 268/94, art. 4.º).', 'sufixo' => '%', 'attrs' => array( 'min' => 10, 'max' => 100, 'step' => '0.01' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'iban', 'label' => 'IBAN do condomínio', 'help' => 'Conta onde são liquidadas as quotas.', 'largo' => true, 'attrs' => array( 'maxlength' => 42 ) ) ); // phpcs:ignore
					?>
				</fieldset>
				<fieldset class="condu-fieldset">
					<legend>Cobrança</legend>
					<?php
					echo condu_field( array( 'name' => 'dia_vencimento', 'label' => 'Dia de vencimento', 'type' => 'number', 'value' => 8, 'attrs' => array( 'min' => 1, 'max' => 28 ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'reparticao', 'label' => 'Repartição', 'type' => 'select', 'options' => array( 'permilagem' => 'Por permilagem', 'igual' => 'Em partes iguais' ) ) ); // phpcs:ignore
					?>
				</fieldset>
				<div class="condu-actions"><?php echo condu_button( 'Criar condomínio', 'primario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
			<?php echo condu_form_close(); // phpcs:ignore ?>
		</div>
		<aside>
			<h3 class="condu-h6">Como começar</h3>
			<ol class="condu-steps">
				<li aria-current="step"><div><span class="condu-steps__title">Condomínio</span><span class="condu-steps__text">Nome, orçamento aprovado e fundo comum de reserva.</span></div></li>
				<li><div><span class="condu-steps__title">Frações</span><span class="condu-steps__text">À mão ou por CSV, com a permilagem e os condóminos.</span></div></li>
				<li><div><span class="condu-steps__title">Quotas</span><span class="condu-steps__text">Emita as quotas do mês; depois correm de forma automática.</span></div></li>
			</ol>
		</aside>
	</div>
</details>
<?php endif; ?>
