<?php
/**
 * Desinstalação. Por segurança, os dados dos condomínios só são apagados se o
 * wp-config.php definir CONDU_REMOVER_DADOS como true.
 *
 * @package Condu
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'condu_diario' );

if ( ! defined( 'CONDU_REMOVER_DADOS' ) || true !== CONDU_REMOVER_DADOS ) {
	return;
}

global $wpdb;
$tabelas = array( 'empresas', 'empresa_membros', 'condominios', 'fracoes', 'condominos', 'quotas', 'pagamentos', 'ocorrencias', 'ocorrencia_notas', 'orcamentos', 'despesas', 'sinistros', 'assembleias', 'convocatorias', 'documentos', 'declaracoes', 'mural', 'mensagens', 'espacos', 'reservas', 'faturas', 'registo' );
foreach ( $tabelas as $t ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}condu_{$t}" ); // phpcs:ignore
}
delete_option( 'condu_settings' );
delete_option( 'condu_db_version' );
remove_role( 'condu_empresa' );
remove_role( 'condu_condomino' );
