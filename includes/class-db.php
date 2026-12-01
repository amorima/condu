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
		$cond = self::condicoes( $where );
		if ( null === $cond ) {
			return array();
		}
		$t     = condu_table( $table );
		$sql   = "SELECT * FROM {$t}" . $cond[0];
		$order = preg_replace( '/[^a-zA-Z0-9_ ,]/', '', $order );
		if ( $order ) {
			$sql .= ' ORDER BY ' . $order;
		}
		if ( $limit > 0 ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		return $cond[1] ? $wpdb->get_results( $wpdb->prepare( $sql, $cond[1] ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
	}

	public static function first( string $table, array $where, string $order = 'id DESC' ): ?object {
		$rows = self::where( $table, $where, $order, 1 );
		return $rows[0] ?? null;
	}

	/**
	 * Conta as linhas em SQL, sem as carregar para memória (limite de 128 MB
	 * fora do wp-admin).
	 */
	public static function count( string $table, array $where = array() ): int {
		global $wpdb;
		$cond = self::condicoes( $where );
		if ( null === $cond ) {
			return 0;
		}
		$sql = 'SELECT COUNT(*) FROM ' . condu_table( $table ) . $cond[0];
		return (int) ( $cond[1] ? $wpdb->get_var( $wpdb->prepare( $sql, $cond[1] ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore
	}

	/**
	 * Lê uma tabela por blocos, para percorrer muitas linhas sem as ter todas
	 * em memória. A ordem é sempre pelo id, para os blocos não se sobreporem.
	 *
	 * @param array    $where    coluna => valor (ou array de valores para IN).
	 * @param callable $callback Recebe cada bloco (array de objetos).
	 * @param string   $extra    Condição SQL adicional já segura (só inteiros e colunas fixas).
	 */
	public static function por_blocos( string $table, array $where, callable $callback, int $bloco = 500, string $extra = '' ): void {
		global $wpdb;
		$cond = self::condicoes( $where );
		if ( null === $cond ) {
			return;
		}
		$sql = 'SELECT * FROM ' . condu_table( $table ) . $cond[0];
		if ( '' !== $extra ) {
			$sql .= ( $cond[0] ? ' AND ' : ' WHERE ' ) . $extra;
		}
		$sql   .= ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$bloco  = max( 1, $bloco );
		$offset = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $cond[1], array( $bloco, $offset ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( $rows ) {
				$callback( $rows );
			}
			$offset += $bloco;
		} while ( count( (array) $rows ) === $bloco );
	}

	/**
	 * Cláusula WHERE e parâmetros a partir de coluna => valor. Devolve null quando
	 * um IN vazio torna o resultado vazio.
	 *
	 * @return array|null array( string $sql, array $params ).
	 */
	private static function condicoes( array $where ): ?array {
		$clauses = array();
		$params  = array();
		foreach ( $where as $col => $val ) {
			$col = preg_replace( '/[^a-z0-9_]/', '', $col );
			if ( is_array( $val ) ) {
				if ( empty( $val ) ) {
					return null;
				}
				$clauses[] = "{$col} IN (" . implode( ',', array_fill( 0, count( $val ), is_int( reset( $val ) ) ? '%d' : '%s' ) ) . ')';
				$params    = array_merge( $params, array_values( $val ) );
			} else {
				$clauses[] = "{$col} = " . ( is_int( $val ) ? '%d' : '%s' );
				$params[]  = $val;
			}
		}
		return array( $clauses ? ' WHERE ' . implode( ' AND ', $clauses ) : '', $params );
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
