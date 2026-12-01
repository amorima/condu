<?php
/**
 * Acesso simples às tabelas do plugin.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Db {

	public static function insert( string $table, array $data ): int {
		global $wpdb;
		$wpdb->insert( condu_table( $table ), $data );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Último erro da base de dados. Também fica no registo do WooCommerce
	 * (WooCommerce › Estado › Registos, origem condu), porque o grupo não tem
	 * acesso ao registo de PHP do servidor.
	 */
	public static function last_error(): string {
		global $wpdb;
		$erro = (string) $wpdb->last_error;
		if ( '' !== $erro && function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->error( $erro, array( 'source' => 'condu' ) );
		}
		return $erro;
	}

	public static function update( string $table, int $id, array $data ): bool {
		global $wpdb;
		return false !== $wpdb->update( condu_table( $table ), $data, array( 'id' => $id ) );
	}

	public static function delete( string $table, int $id ): bool {
		global $wpdb;
		return false !== $wpdb->delete( condu_table( $table ), array( 'id' => $id ) );
	}

	public static function get( string $table, int $id ): ?object {
		global $wpdb;
		$t   = condu_table( $table );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * Lista linhas por igualdade de colunas.
	 *
	 * @param array  $where coluna => valor (ou array de valores para IN).
	 * @param string $order Ordenação, por exemplo "criado_em DESC".
	 */
	public static function where( string $table, array $where = array(), string $order = 'id DESC', int $limit = 0 ): array {
		global $wpdb;
		$t      = condu_table( $table );
		$sql    = "SELECT * FROM {$t}";
		$clauses = array();
		$params = array();
		foreach ( $where as $col => $val ) {
			$col = preg_replace( '/[^a-z0-9_]/', '', $col );
			if ( is_array( $val ) ) {
				if ( empty( $val ) ) {
					return array();
				}
				$clauses[] = "{$col} IN (" . implode( ',', array_fill( 0, count( $val ), is_int( reset( $val ) ) ? '%d' : '%s' ) ) . ')';
				$params    = array_merge( $params, array_values( $val ) );
			} else {
				$clauses[] = "{$col} = " . ( is_int( $val ) ? '%d' : '%s' );
				$params[]  = $val;
			}
		}
		if ( $clauses ) {
			$sql .= ' WHERE ' . implode( ' AND ', $clauses );
		}
		$order = preg_replace( '/[^a-zA-Z0-9_ ,]/', '', $order );
		if ( $order ) {
			$sql .= ' ORDER BY ' . $order;
		}
		if ( $limit > 0 ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		return $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
	}

	public static function first( string $table, array $where, string $order = 'id DESC' ): ?object {
		$rows = self::where( $table, $where, $order, 1 );
		return $rows[0] ?? null;
	}

	public static function count( string $table, array $where = array() ): int {
		return count( self::where( $table, $where, '' ) );
	}

	/**
	 * Regista uma ação para auditoria.
	 */
	public static function log( int $condominio_id, string $acao, string $detalhe = '' ): void {
		self::insert(
			'registo',
			array(
				'condominio_id' => $condominio_id,
				'user_id'       => get_current_user_id(),
				'acao'          => $acao,
				'detalhe'       => mb_substr( $detalhe, 0, 250 ),
				'criado_em'     => condu_now(),
			)
		);
	}
}
