<?php
/**
 * Plugin Name:       CONDU
 * Plugin URI:        https://github.com/amorima/condu
 * Description:       Plataforma B2B2C de administração de condomínios: regimes de serviço, quotas, pagamentos Stripe, ocorrências, sinistros, assembleias, documentos e comunicação entre condóminos.
 * Version:           0.12.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            António Amorim, Gabriel Paiva, Manuel Teixeira
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       condu
 * Domain Path:       /languages
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

/*
 * Outra cópia do CONDU já carregada (por exemplo, as pastas condu e condu-main,
 * quando um ZIP com outro nome de pasta é instalado ao lado do anterior). Esta
 * cópia não arranca, para não haver funções e classes repetidas. Ao ativá-la, a
 * ativação é recusada com uma explicação; se já estiver ativa, fica parada e o
 * wp-admin mostra um aviso a dizer qual das cópias apagar.
 */
if ( defined( 'CONDU_FILE' ) ) {
	$condu_copia = array(
		'ativa'        => plugin_basename( CONDU_FILE ),
		'versao_ativa' => defined( 'CONDU_VERSION' ) ? CONDU_VERSION : '?',
		'esta'         => plugin_basename( __FILE__ ),
		'versao_esta'  => get_file_data( __FILE__, array( 'v' => 'Version' ) )['v'],
	);
	if ( defined( 'WP_SANDBOX_SCRAPING' ) && WP_SANDBOX_SCRAPING ) {
		wp_die(
			sprintf(
				'<p>Já está ativo o CONDU %1$s, na pasta <code>%2$s</code>. Esta cópia (versão %3$s, pasta <code>%4$s</code>) não foi ativada, para não ficarem duas versões do plugin ao mesmo tempo.</p><p>Para atualizar: desative o CONDU ativo, ative este e apague o antigo. Os dados ficam na base de dados e não se perdem. Nas próximas versões, carregue o ficheiro <code>condu.zip</code> da página de versões do GitHub: o WordPress oferece então «Substituir a atual pelo carregado».</p>',
				esc_html( $condu_copia['versao_ativa'] ),
				esc_html( dirname( $condu_copia['ativa'] ) ),
				esc_html( $condu_copia['versao_esta'] ),
				esc_html( dirname( $condu_copia['esta'] ) )
			),
			'CONDU já está ativo',
			array( 'back_link' => true )
		);
	}
	add_action(
		'admin_notices',
		static function () use ( $condu_copia ): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p><strong>Há duas cópias do CONDU ativas.</strong> Está a funcionar a versão %1$s (pasta <code>%2$s</code>). A cópia da pasta <code>%3$s</code> (versão %4$s) está parada. Em Plugins, desative e apague a cópia que não quer manter; os dados ficam na base de dados. Se a que quer manter é a parada, desative primeiro a outra e depois ative-a.</p></div>',
				esc_html( $condu_copia['versao_ativa'] ),
				esc_html( dirname( $condu_copia['ativa'] ) ),
				esc_html( dirname( $condu_copia['esta'] ) ),
				esc_html( $condu_copia['versao_esta'] )
			);
		}
	);
	return;
}

define( 'CONDU_VERSION', '0.12.0' );
define( 'CONDU_DB_VERSION', '7' );
define( 'CONDU_FILE', __FILE__ );
define( 'CONDU_DIR', plugin_dir_path( __FILE__ ) );
define( 'CONDU_URL', plugin_dir_url( __FILE__ ) );

/**
 * Carrega automaticamente as classes do namespace Condu a partir de includes/.
 * Condu\Quotas -> includes/class-quotas.php
 */
spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'Condu\\' ) ) {
			return;
		}
		$name = strtolower( str_replace( '_', '-', substr( $class, 6 ) ) );
		$file = CONDU_DIR . 'includes/class-' . $name . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once CONDU_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( 'Condu\\Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Condu\\Install', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Condu\\Plugin', 'instance' ) );
