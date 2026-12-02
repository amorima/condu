<?php
/**
 * Plugin Name:       CONDU
 * Plugin URI:        https://github.com/amorima/condu
 * Description:       Plataforma B2B2C de administração de condomínios: regimes de serviço, quotas, pagamentos Stripe, ocorrências, sinistros, assembleias, documentos e comunicação entre condóminos.
 * Version:           0.6.0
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

define( 'CONDU_VERSION', '0.6.0' );
define( 'CONDU_DB_VERSION', '4' );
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
