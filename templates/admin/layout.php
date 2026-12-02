<?php
/**
 * Moldura do painel da plataforma: shell com menu lateral, para o
 * administrador sem empresa própria (Frontend::area_admin()).
 *
 * O administrador gere as empresas, as subscrições e a faturação. Nenhuma
 * vista mostra condomínios nem dados de condóminos (RN23): qualquer vista que
 * não esteja em $vistas mostra o painel.
 *
 * Para acrescentar uma vista: junta a chave a $vistas, cria
 * templates/admin/<chave>.php e acrescenta um item a $grupos[0]['itens'].
 *
 * @package Condu
 * @var string $vista
 * @var string $flash
 */

use Condu\Db;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$vistas     = array( 'painel', 'empresa', 'registos', 'definicoes' );
$vista      = in_array( $vista, $vistas, true ) ? $vista : 'painel';
$n_registos = Db::count( 'registos_pendentes' );

$grupos = array(
	array(
		'titulo' => '',
		'itens'  => array(
			array(
				'label' => 'Empresas',
				'url'   => condu_url(),
				'icone' => 'predio',
				'atual' => in_array( $vista, array( 'painel', 'empresa' ), true ),
			),
			array(
				'label' => 'Registos por confirmar',
				'url'   => condu_url( array( 'vista' => 'registos' ) ),
				'icone' => 'email',
				'atual' => 'registos' === $vista,
				'count' => $n_registos,
				'sr'    => $n_registos . ' por confirmar',
			),
			array(
				'label' => 'Definições',
				'url'   => condu_url( array( 'vista' => 'definicoes' ) ),
				'icone' => 'engrenagem',
				'atual' => 'definicoes' === $vista,
			),
		),
	),
	array(
		'titulo' => 'wp-admin',
		'itens'  => array(
			array(
				'label' => 'CONDU › Definições',
				'url'   => admin_url( 'admin.php?page=condu' ),
				'icone' => 'wp-admin',
			),
			array(
				'label' => 'Faturação',
				'url'   => admin_url( 'admin.php?page=condu-faturacao' ),
				'icone' => 'documento',
			),
		),
	),
);

$html_vista = condu_template( 'admin/' . $vista, array( 'n_registos' => $n_registos ) );

ob_start();
?>
<?php echo $flash; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

<div class="condu-main">
	<?php echo $html_vista; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
<?php
$conteudo = (string) ob_get_clean();

echo Frontend::shell( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'perfil'   => 'plataforma',
		'meta'     => 'Administração da plataforma',
		'grupos'   => $grupos,
		'conteudo' => $conteudo,
	)
);
