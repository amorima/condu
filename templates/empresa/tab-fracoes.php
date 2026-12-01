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

defined( 'ABSPATH' ) || exit;

$cid     = (int) $cond->id;
$dis     = $rw ? array() : array( 'disabled' => 'disabled' ); // Modo de consulta: campos só de leitura (RN02).
$fracoes = Condominios::fracoes( $cid );
$soma    = array_sum( array_map( static fn( $f ) => (float) $f->permilagem, $fracoes ) );
$cd_map  = Condominios::condominos_atuais( array_map( static fn( $f ) => (int) $f->id, $fracoes ) );
?>
<?php if ( $fracoes && abs( $soma - 1000 ) > 0.01 && 'permilagem' === $cond->reparticao ) : ?>
	<?php echo condu_alert( 'aviso', 'A permilagem não soma 1000', sprintf( 'Soma atual: %s ‰. As quotas são repartidas pela proporção de cada fração, mas convém confirmar o título constitutivo.', number_format( $soma, 3, ',', ' ' ) ) ); // phpcs:ignore ?>
<?php endif; ?>

<div class="condu-list">
	<?php if ( ! $fracoes ) : ?>
		<div class="condu-card"><?php echo condu_empty( 'Ainda não há frações.', $rw ? 'Acrescente-as à mão ou importe um ficheiro CSV.' : '', 'predio', '', true ); // phpcs:ignore ?></div>
	<?php endif; ?>
	<?php foreach ( $fracoes as $f ) : ?>
		<?php $c = $cd_map[ (int) $f->id ] ?? null; ?>
		<details class="condu-row">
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
					</form>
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
					</form>
					<?php if ( $rw && 'hibrido' === $cond->regime ) : ?>
						<?php echo condu_form_open( 'canal_pedir', array( 'c' => $cid, 'fracao' => $f->id ) ); // phpcs:ignore ?>
							<?php echo condu_field( array( 'name' => 'canal', 'label' => 'Canal a partir do próximo mês', 'type' => 'select', 'options' => Condominios::CANAIS, 'value' => $f->canal_pendente ?: $f->canal ) ); // phpcs:ignore ?>
							<div class="condu-actions"><?php echo condu_button( 'Pedir mudança de canal', 'fantasma', array( 'icon' => 'seta' ) ); // phpcs:ignore ?></div>
						</form>
					<?php endif; ?>
					<?php if ( $rw ) : ?>
						<details class="condu-disclosure condu-disclosure--inline">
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
							</form>
						</details>
					<?php endif; ?>
				</div>
			</div>
		</details>
	<?php endforeach; ?>
</div>

<?php if ( $rw ) : ?>
	<div class="condu-grid condu-grid--2">
		<details class="condu-card condu-disclosure"<?php echo $fracoes ? '' : ' open'; ?>>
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
			</form>
		</details>
		<details class="condu-card condu-disclosure">
			<summary class="condu-h5">Importar por CSV</summary>
			<?php echo condu_form_open( 'fracoes_importar', array( 'c' => $cid ), true ); // phpcs:ignore ?>
				<p class="condu-small">Uma linha por fração, separada por ponto e vírgula: <code>designação;permilagem;nome;email;telefone;NIF</code>. A primeira linha pode ter os títulos.</p>
				<?php echo condu_field( array( 'name' => 'csv', 'label' => 'Ficheiro CSV', 'type' => 'file', 'required' => true, 'attrs' => array( 'accept' => '.csv,text/csv' ) ) ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Importar', 'secundario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
			</form>
		</details>
	</div>
<?php endif; ?>
