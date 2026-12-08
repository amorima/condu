<?php
/**
 * Limpeza do mapa do site nativo do WordPress (wp-sitemap.xml).
 *
 * No servidor da faculdade, os mapas do Rank Math devolvem erro 500 e o módulo
 * de mapa do site do Rank Math fica desligado; usa-se o do WordPress. Este não
 * conhece as indicações de indexação do Rank Math, por isso a classe retira:
 *
 * - o mapa de autores, que mostra os nomes das contas e ajuda quem tenta
 *   adivinhar utilizadores;
 * - os tipos de conteúdo que o Rank Math marca como noindex por omissão;
 * - as páginas e os artigos marcados como noindex um a um (carrinho, finalizar
 *   compra, minha conta, loja, área CONDU, newsletter);
 * - nas taxonomias noindex por omissão (as categorias), todos os termos menos os
 *   que têm indicação própria para indexar e artigos publicados; sem nenhum, a
 *   taxonomia sai do mapa. Nas outras taxonomias, os termos marcados noindex.
 *
 * Só usa filtros do núcleo. Se o módulo de mapa do site do Rank Math voltar a
 * funcionar, o WordPress desliga o mapa nativo e estes filtros deixam de correr.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Sitemap {

	/** Opção do Rank Math com as indicações por tipo de conteúdo e taxonomia. */
	private const OPCAO_RM = 'rank-math-options-titles';

	/** Meta (de artigo e de termo) com as indicações próprias do Rank Math. */
	private const META_RM = 'rank_math_robots';

	/** IDs de artigos marcados como noindex, lidos uma vez por pedido. */
	private static ?array $posts_noindex = null;

	/** Termos por taxonomia: 'index' => IDs com indicação para indexar, 'noindex' => IDs excluídos. */
	private static array $termos = array();

	public static function init(): void {
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'fornecedor' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'tipos' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'args_posts' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'taxonomias' ) );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( __CLASS__, 'args_termos' ), 10, 2 );
	}

	/**
	 * Retira o mapa de autores (wp-sitemap-users-1.xml).
	 *
	 * @param mixed  $provider Fornecedor do mapa.
	 * @param string $name     Nome do fornecedor.
	 * @return mixed
	 */
	public static function fornecedor( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * Indicações do Rank Math por omissão, ou array vazio sem Rank Math.
	 */
	private static function opcoes_rm(): array {
		$o = get_option( self::OPCAO_RM, array() );
		return is_array( $o ) ? $o : array();
	}

	/**
	 * Diz se o Rank Math marca um tipo de conteúdo (pt) ou uma taxonomia (tax)
	 * como noindex por omissão: indicações próprias ligadas e noindex na lista.
	 */
	private static function noindex_por_omissao( string $prefixo, string $nome ): bool {
		$o      = self::opcoes_rm();
		$custom = $o[ $prefixo . '_' . $nome . '_custom_robots' ] ?? '';
		$robots = $o[ $prefixo . '_' . $nome . '_robots' ] ?? array();
		if ( empty( $custom ) || 'off' === $custom ) {
			return false;
		}
		return is_array( $robots ) && in_array( 'noindex', $robots, true );
	}

	/**
	 * Retira os tipos de conteúdo noindex por omissão.
	 *
	 * @param array $tipos WP_Post_Type por nome.
	 */
	public static function tipos( $tipos ): array {
		$tipos = is_array( $tipos ) ? $tipos : array();
		foreach ( array_keys( $tipos ) as $nome ) {
			if ( self::noindex_por_omissao( 'pt', (string) $nome ) ) {
				unset( $tipos[ $nome ] );
			}
		}
		return $tipos;
	}

	/**
	 * IDs dos artigos com noindex na meta do Rank Math. A meta é uma lista
	 * serializada, por isso procura-se o valor entre aspas. Uma consulta por pedido.
	 *
	 * @return int[]
	 */
	private static function posts_noindex(): array {
		if ( null === self::$posts_noindex ) {
			global $wpdb;
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s",
					self::META_RM,
					'%' . $wpdb->esc_like( '"noindex"' ) . '%'
				)
			);
			self::$posts_noindex = array_map( 'intval', (array) $ids );
		}
		return self::$posts_noindex;
	}

	/**
	 * Exclui das listas de artigos e páginas os marcados como noindex.
	 *
	 * @param array $args Argumentos de WP_Query.
	 */
	public static function args_posts( $args ): array {
		$args = is_array( $args ) ? $args : array();
		$ids  = self::posts_noindex();
		if ( $ids ) {
			$antes                = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = array_values( array_unique( array_merge( array_map( 'intval', $antes ), $ids ) ) );
		}
		return $args;
	}

	/**
	 * Termos de uma taxonomia com a meta do Rank Math a conter um valor. Para
	 * 'index', só os termos com artigos publicados (contagem acima de zero).
	 *
	 * @return int[]
	 */
	private static function termos( string $taxonomia, string $valor ): array {
		if ( isset( self::$termos[ $taxonomia ][ $valor ] ) ) {
			return self::$termos[ $taxonomia ][ $valor ];
		}
		global $wpdb;
		$com_artigos = 'index' === $valor ? ' AND tt.count > 0' : '';
		$ids         = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT DISTINCT tt.term_id FROM {$wpdb->term_taxonomy} tt
				INNER JOIN {$wpdb->termmeta} tm ON tm.term_id = tt.term_id AND tm.meta_key = %s
				WHERE tt.taxonomy = %s AND tm.meta_value LIKE %s{$com_artigos}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::META_RM,
				$taxonomia,
				'%' . $wpdb->esc_like( '"' . $valor . '"' ) . '%'
			)
		);
		self::$termos[ $taxonomia ][ $valor ] = array_map( 'intval', (array) $ids );
		return self::$termos[ $taxonomia ][ $valor ];
	}

	/**
	 * Retira as taxonomias noindex por omissão sem nenhum termo para indexar.
	 *
	 * @param array $taxonomias WP_Taxonomy por nome.
	 */
	public static function taxonomias( $taxonomias ): array {
		$taxonomias = is_array( $taxonomias ) ? $taxonomias : array();
		foreach ( array_keys( $taxonomias ) as $nome ) {
			if ( self::noindex_por_omissao( 'tax', (string) $nome ) && ! self::termos( (string) $nome, 'index' ) ) {
				unset( $taxonomias[ $nome ] );
			}
		}
		return $taxonomias;
	}

	/**
	 * Termos de cada taxonomia no mapa: nas noindex por omissão, só os que têm
	 * indicação para indexar; nas outras, todos menos os marcados noindex.
	 *
	 * @param array  $args      Argumentos de get_terms().
	 * @param string $taxonomia Nome da taxonomia.
	 */
	public static function args_termos( $args, $taxonomia ): array {
		$args      = is_array( $args ) ? $args : array();
		$taxonomia = (string) $taxonomia;
		if ( self::noindex_por_omissao( 'tax', $taxonomia ) ) {
			$ids = self::termos( $taxonomia, 'index' );
			// Sem termos, include vazio devolvia todos: um ID impossível não devolve nenhum.
			$args['include'] = $ids ? $ids : array( 0 );
			return $args;
		}
		$fora = self::termos( $taxonomia, 'noindex' );
		if ( $fora ) {
			$antes           = isset( $args['exclude'] ) ? wp_parse_id_list( $args['exclude'] ) : array();
			$args['exclude'] = array_values( array_unique( array_merge( $antes, $fora ) ) );
		}
		return $args;
	}
}
