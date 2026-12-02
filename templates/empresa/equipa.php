<?php
/**
 * Equipa da empresa: funcionários, nível de acesso de cada um e condomínios a
 * que têm acesso. Só o titular da conta chega a esta vista
 * (templates/empresa/layout.php). Juntar funcionários e mudar permissões exige
 * a empresa em experiência ou ativa (RN02, RN04); suspender e retirar
 * funcionários é sempre possível, para o titular poder cortar acessos.
 *
 * @package Condu
 * @var object|null $empresa
 */

use Condu\Access;
use Condu\Equipa;

defined( 'ABSPATH' ) || exit;

if ( ! $empresa || ! Access::e_titular() ) {
	return;
}
$rw      = in_array( $empresa->estado, array( 'experiencia', 'ativa' ), true );
$membros = Equipa::membros( (int) $empresa->id );
$conds   = Access::condominios_geridos();
$nomes   = array();
foreach ( $conds as $c ) {
	$nomes[ (int) $c->id ] = $c->nome;
}
$abrir_novo = ! $membros || condu_form_falhou( 'equipa_convidar' );
?>
<div class="condu-head condu-head--icone">
	<span class="condu-head__icon"><?php echo condu_icon( 'utilizadores', 24 ); // phpcs:ignore ?></span>
	<h1 class="condu-h2">Equipa</h1>
</div>
<p class="condu-muted">Junte os funcionários da empresa e escolha o que cada um pode ver e fazer, condomínio a condomínio. Cada funcionário entra com a sua conta, e o que faz fica no registo de auditoria com o seu nome.</p>

<?php if ( ! $rw ) : ?>
	<?php echo condu_alert( 'aviso', 'Conta só de consulta', 'Para juntar funcionários ou mudar permissões, subscreva um plano em «Conta e subscrição». Pode sempre suspender ou retirar funcionários.' ); // phpcs:ignore ?>
<?php endif; ?>

<?php if ( $rw ) : ?>
	<details id="novo-funcionario" class="condu-card condu-disclosure"<?php echo $abrir_novo ? ' open' : ''; ?>>
		<summary class="condu-h5">Adicionar funcionário</summary>
		<?php
		echo condu_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'partials/equipa-form',
			array(
				'acao'  => 'equipa_convidar',
				'extra' => array(),
				'm'     => null,
				'conds' => $conds,
				'rw'    => $rw,
			)
		);
		?>
	</details>
<?php endif; ?>

<section class="condu-panel" aria-labelledby="condu-equipa-lista">
	<h2 class="condu-h4" id="condu-equipa-lista">Funcionários <?php echo condu_count( count( $membros ), count( $membros ) . ' funcionários' ); // phpcs:ignore ?></h2>
	<?php if ( ! $membros ) : ?>
		<div class="condu-card">
			<?php echo condu_empty( 'Ainda não há funcionários', 'O titular da conta continua a ter acesso a tudo. Junte um funcionário para lhe dar acesso só ao que precisa.', 'utilizadores', '', true ); // phpcs:ignore ?>
		</div>
	<?php else : ?>
		<div class="condu-list">
			<?php foreach ( $membros as $m ) : ?>
				<?php
				$perm   = Equipa::permissoes( $m );
				$ambito = Equipa::ambito( $m );
				$onde   = $ambito ? implode( ', ', array_map( static fn( $id ) => $nomes[ $id ] ?? ( 'condomínio #' . $id ), $ambito ) ) : 'Todos os condomínios';
				$extra  = array( 'membro' => (int) $m->id );
				$nome   = $m->display_name ? $m->display_name : ( $m->user_email ? $m->user_email : 'Conta apagada' );
				?>
				<details class="condu-row"<?php echo condu_form_falhou( 'equipa_guardar', $extra ) ? ' open' : ''; ?>>
					<summary>
						<span class="condu-row__main"><strong><?php echo esc_html( $nome ); ?></strong> <span class="condu-muted condu-small"><?php echo esc_html( (string) $m->user_email ); ?></span></span>
						<span class="condu-row__meta"><?php echo esc_html( Equipa::perfil_label( $perm ) . ' · ' . $onde ); ?></span>
						<span class="condu-row__badges">
							<?php if ( ! Equipa::ativo( $m ) ) : ?>
								<?php echo condu_badge( 'suspenso' ); // phpcs:ignore ?>
							<?php endif; ?>
						</span>
					</summary>
					<div class="condu-row__body">
						<p class="condu-small"><?php echo esc_html( Equipa::resumo( $perm ) ); ?></p>
						<?php
						echo condu_template( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							'partials/equipa-form',
							array(
								'acao'  => 'equipa_guardar',
								'extra' => $extra,
								'm'     => $m,
								'conds' => $conds,
								'rw'    => $rw,
							)
						);
						?>
						<div class="condu-actions">
							<?php if ( Equipa::ativo( $m ) ) : ?>
								<?php echo condu_form_open( 'equipa_estado', $extra + array( 'estado' => 'suspenso' ) ); // phpcs:ignore ?>
									<?php echo condu_button( 'Suspender acesso', 'secundario', array( 'icon' => 'cadeado', 'data-confirm' => 'Suspender o acesso de ' . $nome . '? As sessões abertas terminam.' ) ); // phpcs:ignore ?>
								<?php echo condu_form_close(); // phpcs:ignore ?>
							<?php elseif ( $rw ) : ?>
								<?php echo condu_form_open( 'equipa_estado', $extra + array( 'estado' => 'ativo' ) ); // phpcs:ignore ?>
									<?php echo condu_button( 'Reativar acesso', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?>
								<?php echo condu_form_close(); // phpcs:ignore ?>
							<?php endif; ?>
							<?php echo condu_form_open( 'equipa_remover', $extra ); // phpcs:ignore ?>
								<?php echo condu_button( 'Retirar da equipa', 'perigo', array( 'icon' => 'apagar', 'data-confirm' => 'Retirar ' . $nome . ' da equipa? A conta deixa de ter acesso à empresa.' ) ); // phpcs:ignore ?>
							<?php echo condu_form_close(); // phpcs:ignore ?>
						</div>
					</div>
				</details>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>
