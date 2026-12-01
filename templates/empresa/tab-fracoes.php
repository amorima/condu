<?php
/**
 * Frações, condóminos, consentimentos e canais.
 *
 * @package Condu
 * @var object $cond
 * @var bool   $rw
 */

use Condu\Condominios;
use Condu\Frontend;
use Condu\Quotas;

defined( 'ABSPATH' ) || exit;

$cid       = (int) $cond->id;
$dis       = $rw ? array() : array( 'disabled' => 'disabled' ); // Modo de consulta: campos só de leitura (RN02).
$todas     = Condominios::fracoes( $cid, false );
$fracoes   = array_values( array_filter( $todas, static fn( $f ) => (bool) (int) $f->ativa ) );
$inativas  = array_values( array_filter( $todas, static fn( $f ) => ! (int) $f->ativa ) );
$soma      = array_sum( array_map( static fn( $f ) => (float) $f->permilagem, $fracoes ) ); // Só as frações ativas contam.
$cd_map    = Condominios::condominos_atuais( array_map( static fn( $f ) => (int) $f->id, $todas ) );
// Valor por pagar por fração: uma fração só se desativa sem dívida.
$por_pagar = $rw ? Quotas::por_pagar_por_fracao( array_map( static fn( $f ) => (int) $f->id, $fracoes ) ) : array();
?>
<?php if ( $fracoes && abs( $soma - 1000 ) > 0.01 && 'permilagem' === $cond->reparticao ) : ?>
	<?php echo condu_alert( 'aviso', 'A permilagem não soma 1000', sprintf( 'Soma atual: %s ‰. As quotas são repartidas pela proporção de cada fração, mas convém confirmar o título constitutivo.', number_format( $soma, 3, ',', ' ' ) ) ); // phpcs:ignore ?>
<?php endif; ?>

<div class="condu-list">
	<?php if ( ! $fracoes ) : ?>
		<div class="condu-card"><?php echo condu_empty( $inativas ? 'Não há frações ativas.' : 'Ainda não há frações.', $rw ? 'Acrescente-as à mão ou importe um ficheiro CSV.' : '', 'predio', '', true ); // phpcs:ignore ?></div>
	<?php endif; ?>
	<?php foreach ( $fracoes as $f ) : ?>
		<?php
		$c = $cd_map[ (int) $f->id ] ?? null;
		// Abre a fração cujo formulário foi recusado no pedido anterior.
		$transmitir_falhou = condu_form_falhou( 'fracao_transmitir', array( 'c' => $cid, 'fracao' => $f->id ) );
		$aberta            = $transmitir_falhou
			|| condu_form_falhou( 'fracao_guardar', array( 'c' => $cid, 'fracao' => $f->id ) )
			|| condu_form_falhou( 'condomino_adicionar', array( 'c' => $cid, 'fracao' => $f->id ) )
			|| ( $c && condu_form_falhou( 'condomino_guardar', array( 'c' => $cid, 'condomino' => $c->id ) ) );
		?>
		<details class="condu-row"<?php echo $aberta ? ' open' : ''; ?>>
			<summary>
				<span class="condu-row__main"><strong><?php echo esc_html( $f->designacao ); ?></strong> <span class="condu-muted condu-small"><?php echo esc_html( trim( $f->andar . ' · ' . number_format( (float) $f->permilagem, 3, ',', '' ) . ' ‰', ' ·' ) ); ?></span></span>
				<span class="condu-row__meta"><?php echo esc_html( $c ? $c->nome : 'Sem condómino' ); ?></span>
				<span class="condu-row__badges">
					<?php echo condu_badge( $f->canal ); // phpcs:ignore ?>
					<?php if ( $f->canal_pendente ) : ?>
						<span class="condu-small condu-muted">→ <?php echo esc_html( Condominios::CANAIS[ $f->canal_pendente ] ); ?> no próximo mês</span>
					<?php endif; ?>
				</span>
			</summary>
			<div class="condu-row__body condu-grid condu-grid--2">
				<?php if ( $c ) : ?>
					<?php echo condu_form_open( 'condomino_guardar', array( 'c' => $cid, 'condomino' => $c->id ) ); // phpcs:ignore ?>
						<h3 class="condu-h6">Condómino</h3>
						<?php
						echo condu_field( array( 'name' => 'nome', 'label' => 'Nome', 'value' => $c->nome, 'required' => true, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $c->email, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone', 'value' => $c->telefone, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'nif', 'label' => 'NIF', 'value' => $c->nif, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'consent_email', 'label' => 'Aceita convocatórias e avisos por correio eletrónico', 'type' => 'checkbox', 'value' => $c->consent_email, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'consent_email_ata', 'label' => 'Ata onde ficou registado o consentimento', 'value' => $c->consent_email_ata, 'help' => 'Código Civil, art. 1432.º. Por exemplo, Ata n.º 12, de 15/03/2026.', 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'sem_meios', 'label' => 'Não tem meios para reuniões à distância', 'type' => 'checkbox', 'value' => $c->sem_meios, 'attrs' => $dis ) ); // phpcs:ignore
						if ( $rw ) {
							echo condu_field( array( 'name' => 'convidar', 'label' => $c->user_id ? 'Reenviar o convite de acesso' : 'Enviar convite de acesso', 'type' => 'checkbox' ) ); // phpcs:ignore
						}
						?>
						<p class="condu-small condu-muted">Contactos visíveis aos vizinhos: <?php echo $c->consent_contactos ? 'sim' : 'não'; ?> (decisão do condómino).</p>
						<?php if ( $rw ) : ?>
							<div class="condu-actions"><?php echo condu_button( 'Guardar condómino', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
						<?php endif; ?>
					<?php echo condu_form_close(); // phpcs:ignore ?>
				<?php elseif ( $rw ) : ?>
					<?php echo condu_form_open( 'condomino_adicionar', array( 'c' => $cid, 'fracao' => $f->id ) ); // phpcs:ignore ?>
						<h3 class="condu-h6">Associar condómino</h3>
						<p class="condu-small condu-muted">Esta fração ainda não tem condómino.</p>
						<?php
						echo condu_field( array( 'name' => 'nome', 'label' => 'Nome', 'required' => true ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'nif', 'label' => 'NIF' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'consent_email', 'label' => 'Aceita convocatórias e avisos por correio eletrónico', 'type' => 'checkbox' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'consent_email_ata', 'label' => 'Ata onde ficou registado o consentimento', 'help' => 'Código Civil, art. 1432.º. Por exemplo, Ata n.º 12, de 15/03/2026.' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'sem_meios', 'label' => 'Não tem meios para reuniões à distância', 'type' => 'checkbox' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'convidar', 'label' => 'Enviar convite de acesso', 'type' => 'checkbox' ) ); // phpcs:ignore
						?>
						<div class="condu-actions"><?php echo condu_button( 'Associar condómino', 'secundario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
					<?php echo condu_form_close(); // phpcs:ignore ?>
				<?php else : ?>
					<div>
						<h3 class="condu-h6">Condómino</h3>
						<p class="condu-small condu-muted">Esta fração não tem condómino associado.</p>
					</div>
				<?php endif; ?>
				<div>
					<?php echo condu_form_open( 'fracao_guardar', array( 'c' => $cid, 'fracao' => $f->id ) ); // phpcs:ignore ?>
						<h3 class="condu-h6">Fração</h3>
						<?php
						echo condu_field( array( 'name' => 'designacao', 'label' => 'Designação', 'value' => $f->designacao, 'required' => true, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'andar', 'label' => 'Andar ou localização', 'value' => $f->andar, 'attrs' => $dis ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'permilagem', 'label' => 'Permilagem (‰)', 'value' => $f->permilagem, 'attrs' => array( 'inputmode' => 'decimal' ) + $dis ) ); // phpcs:ignore
						?>
						<?php if ( $rw ) : ?>
							<div class="condu-actions"><?php echo condu_button( 'Guardar fração', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
						<?php endif; ?>
					<?php echo condu_form_close(); // phpcs:ignore ?>
					<?php if ( $rw && 'hibrido' === $cond->regime ) : ?>
						<?php echo condu_form_open( 'canal_pedir', array( 'c' => $cid, 'fracao' => $f->id ) ); // phpcs:ignore ?>
							<?php echo condu_field( array( 'name' => 'canal', 'label' => 'Canal a partir do próximo mês', 'type' => 'select', 'options' => Condominios::CANAIS, 'value' => $f->canal_pendente ?: $f->canal ) ); // phpcs:ignore ?>
							<div class="condu-actions"><?php echo condu_button( 'Pedir mudança de canal', 'fantasma', array( 'icon' => 'seta' ) ); // phpcs:ignore ?></div>
						</form>
					<?php endif; ?>
					<?php if ( $rw && $c ) : ?>
						<details class="condu-disclosure condu-disclosure--inline"<?php echo $transmitir_falhou ? ' open' : ''; ?>>
							<summary>Registar venda da fração</summary>
							<?php echo condu_form_open( 'fracao_transmitir', array( 'c' => $cid, 'fracao' => $f->id ) ); // phpcs:ignore ?>
								<p class="condu-small condu-muted">O condómino atual deixa de ter acesso e a fração passa ao circuito em papel até o novo proprietário dar consentimento.</p>
								<?php
								echo condu_field( array( 'name' => 'nome', 'label' => 'Novo condómino', 'required' => true ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email' ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'nif', 'label' => 'NIF' ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'convidar', 'label' => 'Enviar convite de acesso', 'type' => 'checkbox' ) ); // phpcs:ignore
								?>
								<div class="condu-actions"><?php echo condu_button( 'Registar transmissão', 'perigo', array( 'icon' => 'chave' ) ); // phpcs:ignore ?></div>
							<?php echo condu_form_close(); // phpcs:ignore ?>
						</details>
					<?php endif; ?>
					<?php if ( $rw ) : ?>
						<details class="condu-disclosure condu-disclosure--inline">
							<summary>Desativar fração</summary>
							<?php if ( isset( $por_pagar[ (int) $f->id ] ) ) : ?>
								<p class="condu-small condu-muted"><?php echo esc_html( sprintf( 'Esta fração tem %s em quotas por pagar. Só pode ser desativada depois de essas quotas estarem pagas ou anuladas.', condu_money( $por_pagar[ (int) $f->id ] ) ) ); ?></p>
							<?php else : ?>
								<?php echo condu_form_open( 'fracao_desativar', array( 'c' => $cid, 'fracao' => $f->id ) ); // phpcs:ignore ?>
									<p class="condu-small condu-muted">Para frações criadas por engano ou que deixaram de existir. Deixa de contar para as quotas, a permilagem e a subscrição, e o condómino perde o acesso por esta fração. O histórico fica guardado e pode reativá-la mais tarde.</p>
									<div class="condu-actions"><?php echo condu_button( 'Desativar fração', 'perigo', array( 'icon' => 'fechar', 'data-confirm' => sprintf( 'Desativar a fração %s? Deixa de receber quotas e o condómino perde o acesso por esta fração.', $f->designacao ) ) ); // phpcs:ignore ?></div>
								</form>
							<?php endif; ?>
						</details>
					<?php endif; ?>
				</div>
			</div>
		</details>
	<?php endforeach; ?>
</div>

<?php if ( $inativas ) : ?>
	<details class="condu-card condu-disclosure">
		<summary class="condu-h5"><?php echo esc_html( sprintf( 'Frações desativadas (%d)', count( $inativas ) ) ); ?></summary>
		<p class="condu-small condu-muted">Não contam para as quotas, a permilagem nem a subscrição, e não dão acesso ao condomínio. As quotas e os documentos antigos continuam guardados.</p>
		<?php
		$cabecalho = array( 'Fração', 'Permilagem', 'Condómino' );
		$linhas    = array();
		foreach ( $inativas as $f ) {
			$cd    = $cd_map[ (int) $f->id ] ?? null;
			$linha = array(
				'<strong>' . esc_html( $f->designacao ) . '</strong>' . ( '' !== (string) $f->andar ? ' <span class="condu-muted condu-small">' . esc_html( $f->andar ) . '</span>' : '' ),
				esc_html( number_format( (float) $f->permilagem, 3, ',', '' ) . ' ‰' ),
				esc_html( $cd ? $cd->nome : 'Sem condómino' ),
			);
			if ( $rw ) {
				$linha[] = condu_form_open( 'fracao_reativar', array( 'c' => $cid, 'fracao' => $f->id ) ) . condu_button( 'Reativar', 'fantasma', array( 'icon' => 'seta', 'aria-label' => 'Reativar a fração ' . $f->designacao ) ) . '</form>';
			}
			$linhas[] = $linha;
		}
		if ( $rw ) {
			$cabecalho[] = 'Ações';
		}
		echo Frontend::table( $cabecalho, $linhas, '', array( 'num' => array( 1 ) ) ); // phpcs:ignore
		?>
	</details>
<?php endif; ?>

<?php if ( $rw ) : ?>
	<div class="condu-grid condu-grid--2">
		<details class="condu-card condu-disclosure"<?php echo ( $fracoes && ! condu_form_falhou( 'fracao_guardar', array( 'c' => $cid ) ) ) ? '' : ' open'; ?>>
			<summary class="condu-h5">Nova fração</summary>
			<?php echo condu_form_open( 'fracao_guardar', array( 'c' => $cid ) ); // phpcs:ignore ?>
				<div class="condu-grid condu-grid--2">
					<?php
					echo condu_field( array( 'name' => 'designacao', 'label' => 'Designação', 'required' => true, 'help' => 'Letra da fração, por exemplo A.' ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'andar', 'label' => 'Andar', 'help' => 'Por exemplo, R/C Esq.' ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'permilagem', 'label' => 'Permilagem (‰)', 'attrs' => array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'nome', 'label' => 'Condómino' ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email' ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'telefone', 'label' => 'Telefone' ) ); // phpcs:ignore
					?>
				</div>
				<?php echo condu_field( array( 'name' => 'convidar', 'label' => 'Enviar convite de acesso à área do condómino', 'type' => 'checkbox' ) ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Acrescentar fração', 'primario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
			<?php echo condu_form_close(); // phpcs:ignore ?>
		</details>
		<details class="condu-card condu-disclosure">
			<summary class="condu-h5">Importar por CSV</summary>
			<?php echo condu_form_open( 'fracoes_importar', array( 'c' => $cid ), true ); // phpcs:ignore ?>
				<p class="condu-small">Uma linha por fração, separada por ponto e vírgula: <code>designação;permilagem;nome;email;telefone;NIF</code>. A primeira linha pode ter os títulos.</p>
				<p class="condu-small condu-muted">As frações que já existem com a mesma designação não são duplicadas: a permilagem é atualizada e o condómino só é associado se a fração ainda não tiver nenhum.</p>
				<?php echo condu_field( array( 'name' => 'csv', 'label' => 'Ficheiro CSV', 'type' => 'file', 'required' => true, 'attrs' => array( 'accept' => '.csv,text/csv' ) ) ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Importar', 'secundario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
			</form>
		</details>
	</div>
<?php endif; ?>
