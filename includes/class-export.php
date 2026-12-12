<?php
/**
 * Exportação dos dados da empresa em CSV dentro de um ZIP (RN02, RN04).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Export {

	/**
	 * Cria o ZIP com um CSV por tabela e os ficheiros do arquivo. Cada CSV é lido
	 * por blocos e escrito num ficheiro temporário, para não ter tabelas inteiras
	 * em memória: corre no admin-post.php, que não sobe o limite de 128 MB.
	 */
	public static function empresa( int $empresa_id ): void {
		global $wpdb;
		$e = Db::get( 'empresas', $empresa_id );
		if ( ! $e || ! class_exists( '\ZipArchive' ) ) {
			wp_die( 'Exportação indisponível neste servidor.' );
		}
		$tc   = condu_table( 'condominios' );
		$cids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$tc} WHERE empresa_id = %d", $empresa_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$in   = $cids ? implode( ',', $cids ) : '0';
		$por  = array( 'condominio_id' => $cids );

		// Tabela => array( condições, condição SQL extra só com inteiros, exige condomínios ).
		$sets = array(
			'condominios' => array( array( 'empresa_id' => $empresa_id ), '', false ),
			'fracoes'     => array( $por, '', true ),
			'condominos'  => array( array(), 'fracao_id IN (SELECT id FROM ' . condu_table( 'fracoes' ) . " WHERE condominio_id IN ({$in}))", true ),
			'quotas'      => array( $por, '', true ),
			'pagamentos'  => array( $por, '', true ),
			'ocorrencias' => array( $por, '', true ),
			'orcamentos'  => array( array(), 'ocorrencia_id IN (SELECT id FROM ' . condu_table( 'ocorrencias' ) . " WHERE condominio_id IN ({$in}))", true ),
			// Notas (também as internas) e mural (também as publicações removidas): histórico completo (RN02, RN04).
			'ocorrencia_notas' => array( array(), 'ocorrencia_id IN (SELECT id FROM ' . condu_table( 'ocorrencias' ) . " WHERE condominio_id IN ({$in}))", true ),
			'mural'       => array( $por, '', true ),
			// Comentários do mural (também os removidos e apagados). As mensagens
			// privadas ficam de fora: são conversas entre pessoas, não da empresa.
			'mural_comentarios' => array( $por, '', true ),
			'despesas'    => array( $por, '', true ),
			'sinistros'   => array( $por, '', true ),
			'assembleias' => array( $por, '', true ),
			'documentos'  => array( $por, '', true ),
			'declaracoes' => array( $por, '', true ),
			'faturas'     => array( array( 'empresa_id' => $empresa_id ), '', false ),
		);

		$tmp = wp_tempnam( 'condu-export' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $tmp );
			wp_die( 'Não foi possível criar o ficheiro de exportação neste servidor.' );
		}
		$temporarios = array();
		$privada     = Install::private_dir();
		foreach ( $sets as $name => list( $where, $extra, $exige ) ) {
			$fich          = wp_tempnam( 'condu-csv-' . $name );
			$temporarios[] = $fich;
			$fh            = fopen( $fich, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! $exige || $cids ) {
				$cabecalho = false;
				Db::por_blocos(
					$name,
					$where,
					static function ( array $rows ) use ( $fh, &$cabecalho, $name, $zip, $privada ): void {
						foreach ( $rows as $r ) {
							if ( ! $cabecalho ) {
								fputcsv( $fh, array_keys( (array) $r ), ';', '"', '\\' );
								$cabecalho = true;
							}
							fputcsv( $fh, array_values( (array) $r ), ';', '"', '\\' );
							if ( 'documentos' === $name && is_readable( $privada . '/' . $r->ficheiro ) ) {
								// O ZipArchive só lê o ficheiro ao fechar, sem o carregar todo para memória.
								$zip->addFile( $privada . '/' . $r->ficheiro, 'documentos/' . $r->ficheiro );
							}
						}
					},
					500,
					$extra
				);
			}
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$zip->addFile( $fich, $name . '.csv' );
		}
		$zip->close();
		foreach ( $temporarios as $fich ) {
			wp_delete_file( $fich );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="condu-' . sanitize_file_name( $e->nome ) . '-' . wp_date( 'Ymd' ) . '.zip"' );
		header( 'Content-Length: ' . filesize( $tmp ) );
		readfile( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $tmp );
		exit;
	}

	public static function csv( array $rows ): string {
		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fwrite( $fh, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $rows ) {
			fputcsv( $fh, array_keys( (array) $rows[0] ), ';', '"', '\\' );
			foreach ( $rows as $r ) {
				fputcsv( $fh, array_values( (array) $r ), ';', '"', '\\' );
			}
		}
		rewind( $fh );
		$out = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return (string) $out;
	}
}
