<?php
/**
 * Registos de empresa por confirmar (RN01), no painel da plataforma. Sem SMTP,
 * o servidor pode não entregar a ligação de confirmação: daqui o
 * administrador reenvia, ativa sem email ou apaga (Registos::operar(), como
 * em CONDU › Empresas no wp-admin).
 *
 * @package Condu
 */

use Condu\Frontend;
use Condu\Registos;

defined( 'ABSPATH' ) || exit;

$pendentes = Registos::pendentes();
$agora     = condu_now();
$ops       = array(
	'reenviar' => array( 'Reenviar email', 'secundario', 'email', '' ),
	'ativar'   => array( 'Ativar sem email', 'fantasma', 'visto', 'Criar a conta desta empresa sem confirmação do email?' ),
	'apagar'   => array( 'Apagar', 'perigo', 'apagar', 'Apagar este registo por confirmar? A ligação enviada deixa de valer.' ),
);
$rows      = array();
foreach ( $pendentes as $p ) {
	$d        = Registos::dados( $p );
	$expirado = (string) $p->expira_em <= $agora;
	$acoes    = '';
	// Começado com o Google: conclui-se no próprio registo; só se apaga.
	$ops_p = Registos::e_google( $p ) ? array( 'apagar' => $ops['apagar'] ) : $ops;
	foreach ( $ops_p as $op => $o ) {
		$attrs = array(
			'icon'       => $o[2],
			'aria-label' => $o[0] . ': ' . $d['nome'],
		);
		if ( $o[3] ) {
			$attrs['data-confirm'] = $o[3];
		}
		$acoes .= condu_form_open( 'plataforma_registo', array( 'registo' => (int) $p->id, 'operacao' => $op ) )
			. condu_button( $o[0], $o[1], $attrs )
			. condu_form_close();
	}
	$rows[] = array(
		esc_html( $d['email'] ),
		'<strong>' . esc_html( '' !== $d['nome'] ? $d['nome'] : 'Por preencher' ) . '</strong>' . ( '' !== $d['responsavel'] ? '<br><span class="condu-small condu-muted">' . esc_html( $d['responsavel'] ) . '</span>' : '' ),
		esc_html( '' !== $d['nif'] ? $d['nif'] : '—' ),
		esc_html( Registos::ORIGENS[ $d['origem'] ] ?? $d['origem'] ),
		esc_html( condu_date( $p->criado_em, true ) ),
		esc_html( condu_date( $p->expira_em, true ) ) . ( $expirado ? ' ' . condu_badge( 'expirado' ) : '' ),
		(string) (int) $p->envios,
		'<div class="condu-actions">' . $acoes . '</div>',
	);
}
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'email', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span><h1 class="condu-h2">Registos por confirmar</h1></div>
<p class="condu-muted">Empresas que preencheram o registo mas ainda não abriram a ligação de confirmação enviada por email. A ligação vale 24 horas e a tarefa diária apaga os registos expirados.</p>

<?php echo condu_alert( 'info', 'Ativar sem email', 'Use esta opção só quando o servidor não enviar correio e depois de confirmar por outra via que o email pertence à empresa. A conta ativada assim não fica com nenhuma palavra-passe escolhida no registo: o responsável define-a com a ligação enviada para o email da empresa ou em «Recuperar a palavra-passe».' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

<div class="condu-card">
	<?php
	echo Frontend::table( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		array( 'Email', 'Empresa', 'NIF', 'Origem', 'Criado em', 'Expira em', 'Envios', '' ),
		$rows,
		'Não há registos por confirmar',
		array(
			'num'        => array( 6 ),
			'ilustracao' => 'mensagens',
			'texto'      => 'Quando uma empresa se registar e ainda não tiver confirmado o email, aparece aqui.',
		)
	);
	?>
</div>
