<?php
/**
 * Formulário de acesso de um funcionário: perfil, níveis por área e
 * condomínios. Serve para adicionar (equipa_convidar) e para alterar
 * (equipa_guardar). Com um perfil predefinido valem os níveis desse perfil; com
 * Personalizado, os níveis escolhidos área a área. O condu.js copia os níveis do
 * perfil para a grelha quando se muda o perfil.
 *
 * @package Condu
 * @var string      $acao   equipa_convidar ou equipa_guardar.
 * @var array       $extra  Campos ocultos (membro).
 * @var object|null $m      Membro a alterar, ou null para um novo.
 * @var object[]    $conds  Condomínios da empresa.
 * @var bool        $rw     A empresa pode escrever (experiência ou ativa).
 */

use Condu\Equipa;

defined( 'ABSPATH' ) || exit;

$m      = $m ?? null;
$perm   = $m ? Equipa::permissoes( $m ) : Equipa::normalizar( Equipa::PERFIS['consulta']['areas'] );
$perfil = Equipa::perfil_de( $perm );
$ambito = $m ? Equipa::ambito( $m ) : array();
$dis    = $rw ? array() : array( 'disabled' => 'disabled' );
$uid    = $m ? 'm' . (int) $m->id : 'novo';

$opcoes = array();
foreach ( Equipa::PERFIS as $k => $p ) {
	$opcoes[ $k ] = $p['label'];
}
$opcoes['personalizado'] = 'Personalizado';
$perfis_js               = array();
foreach ( Equipa::PERFIS as $k => $p ) {
	$perfis_js[ $k ] = Equipa::normalizar( $p['areas'] );
}
$ajuda = array();
foreach ( Equipa::PERFIS as $p ) {
	$ajuda[] = $p['label'] . ': ' . $p['texto'];
}
?>
<?php echo condu_form_open( $acao, $extra ); // phpcs:ignore ?>
	<div class="condu-equipa-form" data-condu-perfis="<?php echo esc_attr( (string) wp_json_encode( $perfis_js ) ); ?>">
		<?php if ( ! $m ) : ?>
			<fieldset class="condu-fieldset">
				<legend>Funcionário</legend>
				<?php
				echo condu_field( array( 'name' => 'nome', 'label' => 'Nome', 'required' => true, 'attrs' => array( 'maxlength' => 190, 'autocomplete' => 'off' ) + $dis ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'help' => 'Recebe um email para definir a palavra-passe.', 'attrs' => array( 'maxlength' => 190, 'autocomplete' => 'off' ) + $dis ) ); // phpcs:ignore
				?>
			</fieldset>
		<?php endif; ?>

		<fieldset class="condu-fieldset">
			<legend>Nível de acesso</legend>
			<?php
			echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array(
					'name'    => 'perfil',
					'label'   => 'Perfil',
					'type'    => 'select',
					'value'   => $perfil,
					'options' => $opcoes,
					'largo'   => true,
					'help'    => implode( ' ', array_map( static fn( $t ) => rtrim( $t, '.' ) . '.', $ajuda ) ) . ' Personalizado: escolha o nível de cada área na tabela.',
					'attrs'   => array( 'data-condu-perfil' => '' ) + $dis,
				)
			);
			?>
		</fieldset>

		<div class="condu-table-wrap">
			<table class="condu-table condu-perm">
				<caption class="condu-sr">Nível de acesso por área</caption>
				<thead>
					<tr>
						<th scope="col">Área</th>
						<?php foreach ( Equipa::NIVEIS as $nome ) : ?>
							<th scope="col" class="condu-perm__nivel"><?php echo esc_html( $nome ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( Equipa::AREAS as $a => $d ) : ?>
						<tr>
							<th scope="row">
								<span class="condu-perm__area"><?php echo esc_html( $d['label'] ); ?></span>
								<span class="condu-small condu-muted"><?php echo esc_html( $d['texto'] ); ?></span>
							</th>
							<?php foreach ( Equipa::NIVEIS as $nivel => $nome ) : ?>
								<td class="condu-perm__nivel" data-label="<?php echo esc_attr( $nome ); ?>">
									<input type="radio" id="<?php echo esc_attr( 'condu-perm-' . $uid . '-' . $a . '-' . $nivel ); ?>" name="<?php echo esc_attr( 'perm[' . $a . ']' ); ?>" value="<?php echo esc_attr( $nivel ); ?>" data-condu-perm="<?php echo esc_attr( $a ); ?>"<?php checked( $perm[ $a ], $nivel ); ?><?php disabled( ! $rw ); ?>>
									<label class="condu-sr" for="<?php echo esc_attr( 'condu-perm-' . $uid . '-' . $a . '-' . $nivel ); ?>"><?php echo esc_html( $d['label'] . ': ' . $nome ); ?></label>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="condu-small condu-muted">«Ver» mostra a secção sem formulários; «Ver e gerir» deixa alterar. A equipa, a subscrição, os dados da empresa e a exportação ficam sempre só para o titular da conta.</p>

		<fieldset class="condu-fieldset condu-fieldset--1">
			<legend>Condomínios</legend>
			<div class="condu-escolha" role="radiogroup" aria-label="Condomínios a que tem acesso">
				<label><input type="radio" name="ambito" value="todos"<?php checked( ! $ambito ); ?><?php disabled( ! $rw ); ?>> Todos, incluindo os que forem criados depois</label>
				<label><input type="radio" name="ambito" value="alguns"<?php checked( (bool) $ambito ); ?><?php disabled( ! $rw ); ?>> Só os escolhidos</label>
			</div>
			<?php if ( $conds ) : ?>
				<ul class="condu-checks" aria-label="Condomínios escolhidos">
					<?php foreach ( $conds as $c ) : ?>
						<li><label><input type="checkbox" name="condominios[]" value="<?php echo (int) $c->id; ?>"<?php checked( in_array( (int) $c->id, $ambito, true ) ); ?><?php disabled( ! $rw ); ?>> <?php echo esc_html( $c->nome ); ?></label></li>
					<?php endforeach; ?>
				</ul>
				<p class="condu-small condu-muted">Os escolhidos só contam com «Só os escolhidos».</p>
			<?php else : ?>
				<p class="condu-small condu-muted">Ainda não há condomínios. Com «Todos», o funcionário passa a ver os que forem criados.</p>
			<?php endif; ?>
		</fieldset>

		<?php if ( $rw ) : ?>
			<div class="condu-actions"><?php echo condu_button( $m ? 'Guardar acesso' : 'Adicionar e enviar convite', $m ? 'secundario' : 'primario', array( 'icon' => $m ? 'visto' : 'email' ) ); // phpcs:ignore ?></div>
		<?php endif; ?>
	</div>
<?php echo condu_form_close(); // phpcs:ignore ?>
