<?php
/**
 * Exportação dos dados da empresa em CSV dentro de um ZIP (RN02, RN04).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Export {

	public static function empresa( int $empresa_id ): void {
		$e = Db::get( 'empresas', $empresa_id );
		if ( ! $e || ! class_exists( '\ZipArchive' ) ) {
			wp_die( 'Exportação indisponível neste servidor.' );
		}
		$conds = Db::where( 'condominios', array( 'empresa_id' => $empresa_id ) );
		$cids  = array_map( static fn( $c ) => (int) $c->id, $conds );
		$fracs = $cids ? Db::where( 'fracoes', array( 'condominio_id' => $cids ) ) : array();
		$fids  = array_map( static fn( $f ) => (int) $f->id, $fracs );
		$ocs   = $cids ? Db::where( 'ocorrencias', array( 'condominio_id' => $cids ) ) : array();
		$oids  = array_map( static fn( $o ) => (int) $o->id, $ocs );
		$ass   = $cids ? Db::where( 'assembleias', array( 'condominio_id' => $cids ) ) : array();

		$sets = array(
			'condominios'  => $conds,
			'fracoes'      => $fracs,
			'condominos'   => $fids ? Db::where( 'condominos', array( 'fracao_id' => $fids ) ) : array(),
			'quotas'       => $cids ? Db::where( 'quotas', array( 'condominio_id' => $cids ) ) : array(),
			'pagamentos'   => $cids ? Db::where( 'pagamentos', array( 'condominio_id' => $cids ) ) : array(),
			'ocorrencias'  => $ocs,
			'orcamentos'   => $oids ? Db::where( 'orcamentos', array( 'ocorrencia_id' => $oids ) ) : array(),
			'despesas'     => $cids ? Db::where( 'despesas', array( 'condominio_id' => $cids ) ) : array(),
			'sinistros'    => $cids ? Db::where( 'sinistros', array( 'condominio_id' => $cids ) ) : array(),
			'assembleias'  => $ass,
			'documentos'   => $cids ? Db::where( 'documentos', array( 'condominio_id' => $cids ) ) : array(),
			'declaracoes'  => $cids ? Db::where( 'declaracoes', array( 'condominio_id' => $cids ) ) : array(),
			'faturas'      => Db::where( 'faturas', array( 'empresa_id' => $empresa_id ) ),
		);

		$tmp = wp_tempnam( 'condu-export' );
		$zip = new \ZipArchive();
		$zip->open( $tmp, \ZipArchive::OVERWRITE );
		foreach ( $sets as $name => $rows ) {
			$zip->addFromString( $name . '.csv', self::csv( $rows ) );
		}
		foreach ( $sets['documentos'] as $d ) {
			$path = Install::private_dir() . '/' . $d->ficheiro;
			if ( is_readable( $path ) ) {
				$zip->addFile( $path, 'documentos/' . $d->ficheiro );
			}
		}
		$zip->close();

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
			fputcsv( $fh, array_keys( (array) $rows[0] ), ';' );
			foreach ( $rows as $r ) {
				fputcsv( $fh, array_values( (array) $r ), ';' );
			}
		}
		rewind( $fh );
		$out = stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return (string) $out;
	}
}
