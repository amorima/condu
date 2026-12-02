<?php
/**
 * Subscrição, faturas, exportação e cancelamento.
 *
 * @package Condu
 * @var object|null $empresa
 */

use Condu\Billing;
use Condu\Db;
use Condu\Empresas;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

if ( ! $empresa ) {
	return; // Só a empresa chega a esta vista (Frontend::area()).
}
if ( ! \Condu\Access::e_titular() ) {
	// A subscrição, as faturas e a exportação são só do titular da conta (Equipa).
	echo condu_alert( 'info', 'Só o titular da conta', 'A subscrição, as faturas e a exportação dos dados são tratadas pelo titular da conta da empresa.' ); // phpcs:ignore
	return;
}
$n     = Billing::fracoes_ativas( (int) $empresa->id );
$mes   = Billing::subscricao( $n );
$com   = Billing::comissao( (int) $empresa->id, substr( condu_today(), 0, 7 ) );
$fat   = Db::where( 'faturas', array( 'empresa_id' => (int) $empresa->id ), 'periodo DESC' );
$dono  = (int) $empresa->owner_user_id === get_current_user_id();
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'cartao', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Conta e subscrição</h1></div>
<p class="condu-small condu-muted">O seu nome, a imagem de perfil, a palavra-passe e os dados da empresa (nome, NIF, morada e contactos) mudam-se em <a href="<?php echo esc_url( condu_url( array( 'vista' => 'definicoes' ) ) ); ?>">Definições</a>.</p>

<div class="condu-stats">
	<?php
	echo Frontend::stat( 'Estado', ucfirst( 'experiencia' === $empresa->estado ? 'Experiência' : ( 'consulta' === $empresa->estado ? 'Só consulta' : $empresa->estado ) ), 'experiencia' === $empresa->estado ? 'até ' . condu_date( $empresa->trial_ends ) : '', array( 'icone' => 'escudo', 'tom' => 'consulta' === $empresa->estado ? 'aviso' : '' ) ); // phpcs:ignore
	echo Frontend::stat( 'Frações ativas', (string) $n, '', array( 'icone' => 'chave' ) ); // phpcs:ignore
	echo Frontend::stat( 'Subscrição mensal', condu_money( $mes ), 'anual: ' . condu_money( Billing::anual( $n ) ), array( 'icone' => 'cartao', 'tom' => 'marca' ) ); // phpcs:ignore
	echo Frontend::stat( 'Comissão deste mês', condu_money( $com ), '0,5 % das quotas pagas online', array( 'icone' => 'grafico' ) ); // phpcs:ignore
	?>
</div>

<div class="condu-grid condu-grid--2">
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'cartao', 20 ); // phpcs:ignore ?>Plano</h2>
		<p class="condu-small">Preço por fração ativa e por mês: 0,30 € até à 500.ª, 0,20 € da 501.ª à 2 000.ª e 0,15 € a partir daí, com um mínimo de 19 € por empresa. O plano anual custa dez meses.</p>
		<?php if ( in_array( $empresa->estado, array( 'experiencia', 'consulta', 'cancelada' ), true ) ) : ?>
			<?php echo condu_form_open( 'empresa_subscrever' ); // phpcs:ignore ?>
				<?php echo condu_field( array( 'name' => 'plano', 'label' => 'Plano', 'type' => 'select', 'options' => array( 'mensal' => 'Mensal · ' . condu_money( $mes ) . ' / mês', 'anual' => 'Anual · ' . condu_money( Billing::anual( $n ) ) . ' / ano' ), 'value' => $empresa->plano ) ); // phpcs:ignore ?>
				<div class="condu-actions"><?php echo condu_button( 'Subscrever', 'primario', array( 'icon' => 'cartao' ) ); // phpcs:ignore ?></div>
			</form>
		<?php else : ?>
			<p>Plano <?php echo condu_badge( $empresa->plano ); // phpcs:ignore ?></p>
		<?php endif; ?>
	</div>
	<div class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'download', 20 ); // phpcs:ignore ?>Os seus dados</h2>
		<p class="condu-small">Descarregue tudo em CSV, com os documentos, num único ficheiro ZIP. Está disponível mesmo com a conta em modo de consulta ou cancelada.</p>
		<?php echo condu_form_open( 'exportar' ); // phpcs:ignore ?>
			<div class="condu-actions"><?php echo condu_button( 'Exportar dados', 'secundario', array( 'icon' => 'download' ) ); // phpcs:ignore ?></div>
		</form>
		<?php if ( $dono && 'cancelada' !== $empresa->estado ) : ?>
			<details class="condu-disclosure condu-disclosure--inline">
				<summary>Cancelar subscrição</summary>
				<?php echo condu_form_open( 'empresa_cancelar' ); // phpcs:ignore ?>
					<?php echo condu_field( array( 'name' => 'confirmar', 'label' => 'Escreva CANCELAR para confirmar', 'required' => true ) ); // phpcs:ignore ?>
					<div class="condu-actions"><?php echo condu_button( 'Cancelar subscrição', 'perigo', array( 'icon' => 'fechar' ) ); // phpcs:ignore ?></div>
				</form>
			</details>
		<?php endif; ?>
	</div>
</div>

<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore ?>Faturas</h2>
	<?php
	$rows = array();
	foreach ( $fat as $f ) {
		$rows[] = array( esc_html( $f->periodo ), (string) (int) $f->fracoes_ativas, esc_html( condu_money( $f->valor_subscricao ) ), esc_html( condu_money( $f->valor_comissao ) ), '<strong>' . esc_html( condu_money( $f->valor_total ) ) . '</strong>' );
	}
	echo Frontend::table( array( 'Mês', 'Frações', 'Subscrição', 'Comissão', 'Total' ), $rows, 'Ainda não há faturas.', array( 'num' => array( 1, 2, 3, 4 ), 'ilustracao' => 'documentos' ) ); // phpcs:ignore
	?>
</div>
