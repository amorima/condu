<?php
/**
 * Perfil do condómino: imagem de perfil, nomes, palavra-passe, canal de
 * comunicação (RN06, RN07) e partilha de contactos (RN22).
 *
 * @package Condu
 * @var object $cond
 * @var array  $fracoes
 */

use Condu\Access;
use Condu\Condominios;

defined( 'ABSPATH' ) || exit;

$registos = Access::condominos_do_utilizador();
$partilha = false;
foreach ( $registos as $r ) {
	$partilha = $partilha || (bool) $r->consent_contactos;
}
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'perfil', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Perfil</h1></div>
<div class="condu-grid condu-grid--2">
	<?php
	echo condu_template( // phpcs:ignore
		'partials/perfil-dados',
		array(
			'contacto_email' => 'a empresa gestora do condomínio',
			'nota_nome'      => 'O nome registado na fração, usado nas convocatórias e na conta corrente, é gerido pela empresa.',
		)
	);
	?>
	<div>
		<?php echo condu_template( 'partials/perfil-password' ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/perfil-google' ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/perfil-dois-passos' ); // phpcs:ignore ?>

		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'email', 20 ); // phpcs:ignore ?>Como recebe as comunicações</h2>
			<?php foreach ( $fracoes as $f ) : ?>
				<?php $c = Condominios::condomino_atual( (int) $f->id ); ?>
				<h3 class="condu-h6">Fração <?php echo esc_html( $f->designacao ); ?> <?php echo condu_badge( $f->canal ); // phpcs:ignore ?></h3>
				<?php if ( $f->canal_pendente ) : ?>
					<p class="condu-small">Pedido de mudança para <?php echo esc_html( Condominios::CANAIS[ $f->canal_pendente ] ); ?> a partir do próximo mês.</p>
				<?php endif; ?>
				<?php if ( 'hibrido' === $cond->regime ) : ?>
					<?php if ( $c && $c->consent_email ) : ?>
						<?php echo condu_form_open( 'canal_pedir', array( 'c' => $cond->id, 'fracao' => $f->id ) ); // phpcs:ignore ?>
							<?php echo condu_field( array( 'name' => 'canal', 'label' => 'Canal', 'type' => 'select', 'options' => Condominios::CANAIS, 'value' => $f->canal_pendente ?: $f->canal, 'help' => 'A mudança produz efeito no início do próximo mês.' ) ); // phpcs:ignore ?>
							<div class="condu-actions"><?php echo condu_button( 'Pedir mudança', 'secundario', array( 'icon' => 'seta' ) ); // phpcs:ignore ?></div>
						</form>
					<?php else : ?>
						<p class="condu-small">Para receber convocatórias por correio eletrónico, o consentimento tem de ficar registado em ata. Peça-o na próxima assembleia ou fale com a empresa.</p>
					<?php endif; ?>
				<?php else : ?>
					<p class="condu-small">O canal deste prédio é definido pelo regime <?php echo esc_html( Condominios::REGIMES[ $cond->regime ] ); ?>, aprovado em assembleia.</p>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'cadeado', 20 ); // phpcs:ignore ?>Contactos visíveis aos vizinhos</h2>
			<p class="condu-small">Por omissão, o seu email e telefone só são vistos pela empresa. Pode autorizar que os vizinhos os vejam e lhe escrevam pela plataforma, e retirar essa autorização quando quiser (RGPD).</p>
			<?php echo condu_form_open( 'contactos_consentimento', array( 'c' => $cond->id ) ); // phpcs:ignore ?>
				<?php echo condu_field( array( 'name' => 'consent_contactos', 'label' => 'Autorizo a partilha dos meus contactos com os vizinhos', 'type' => 'checkbox', 'value' => $partilha ) ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Guardar', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
			</form>
		</div>

		<?php echo condu_template( 'partials/app-instalar' ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/notificacoes', array( 'perfil' => 'condomino' ) ); // phpcs:ignore ?>
		<?php echo condu_template( 'partials/tutorial-rever' ); // phpcs:ignore ?>
	</div>
</div>
