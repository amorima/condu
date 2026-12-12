<?php
/**
 * Desinstalação. Por segurança, os dados dos condomínios só são apagados se o
 * wp-config.php definir CONDU_REMOVER_DADOS como true.
 *
 * @package Condu
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'condu_diario' );
wp_clear_scheduled_hook( 'condu_push_enviar' );

if ( ! defined( 'CONDU_REMOVER_DADOS' ) || true !== CONDU_REMOVER_DADOS ) {
	return;
}

global $wpdb;
$tabelas = array( 'empresas', 'empresa_membros', 'condominios', 'fracoes', 'condominos', 'quotas', 'pagamentos', 'ocorrencias', 'ocorrencia_notas', 'orcamentos', 'despesas', 'sinistros', 'assembleias', 'convocatorias', 'documentos', 'declaracoes', 'mural', 'mural_comentarios', 'mensagens', 'espacos', 'reservas', 'faturas', 'registo', 'registos_pendentes', 'push', 'push_fila' );
foreach ( $tabelas as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}condu_{$t}" ); // phpcs:ignore
}
// Imagens de perfil (uploads/condu-avatares) e respetiva meta de utilizador.
$condu_up  = wp_upload_dir( null, false );
$condu_dir = trailingslashit( $condu_up['basedir'] ) . 'condu-avatares';
if ( is_dir( $condu_dir ) ) {
	foreach ( (array) glob( $condu_dir . '/*' ) as $condu_f ) {
		if ( is_file( $condu_f ) ) {
			wp_delete_file( $condu_f );
		}
	}
	@rmdir( $condu_dir ); // phpcs:ignore
}
delete_metadata( 'user', 0, 'condu_avatar', '', true );
delete_option( 'condu_settings' );
delete_option( 'condu_db_version' );
delete_option( 'condu_docs_condomino' );
delete_option( 'condu_push_vapid' );
delete_option( 'condu_push_estado' );
delete_option( 'condu_lembretes_dia' );
delete_metadata( 'user', 0, 'condu_push_tipos', '', true );
delete_metadata( 'user', 0, 'condu_push_desligados', '', true );
remove_role( 'condu_empresa' );
remove_role( 'condu_condomino' );
