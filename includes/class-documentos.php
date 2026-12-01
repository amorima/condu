<?php
/**
 * Arquivo de documentos privado e declarações de encargos (RN20, RN23).
 *
 * Os ficheiros ficam fora do acesso público, em uploads/condu-private, e só são
 * servidos depois de verificar quem os pede.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Documentos {

	public const MAX_BYTES = 10485760;

	/**
	 * Limite efetivo de envio: o menor entre o do CONDU e o do servidor
	 * (upload_max_filesize e post_max_size). No servidor da faculdade são 2 MB.
	 */
	public static function limite(): int {
		$servidor = (int) wp_max_upload_size();
		return $servidor > 0 ? min( self::MAX_BYTES, $servidor ) : self::MAX_BYTES;
	}

	/**
	 * Limite efetivo em texto, por exemplo "2 MB" ou "1,5 MB".
	 */
	public static function limite_texto(): string {
		$mb = self::limite() / 1048576.0;
		return ( floor( $mb ) === $mb ? (string) (int) $mb : number_format( $mb, 1, ',', '' ) ) . ' MB';
	}

	public const TIPOS = array(
		'pdf'  => 'application/pdf',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
	);

	public const CATEGORIAS = array(
		'ata'         => 'Atas',
		'convocatoria' => 'Convocatórias',
		'orcamento'   => 'Orçamentos',
		'fatura'      => 'Faturas e recibos',
		'contrato'    => 'Contratos',
		'seguro'      => 'Seguros',
		'regulamento' => 'Regulamento',
		'contas'      => 'Relatório de contas',
		'declaracao'  => 'Declarações de encargos',
		'ocorrencia'  => 'Fotografias e anexos de ocorrências',
		'outro'       => 'Outros',
	);

	public static function init(): void {
		add_action( 'admin_post_condu_download', array( __CLASS__, 'download' ) );
	}

	/**
	 * Guarda um ficheiro enviado. Valida extensão, tipo real e tamanho e explica o erro.
	 *
	 * @return int|\WP_Error ID do documento.
	 */
	public static function upload( array $file, int $condominio_id, string $categoria, string $titulo = '', int $fracao_id = 0, bool $visivel = true ) {
		if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			$code = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
			if ( in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
				return new \WP_Error( 'condu', 'O ficheiro é maior do que o servidor aceita. O limite é ' . self::limite_texto() . '.' );
			}
			return new \WP_Error( 'condu', 'Não foi recebido nenhum ficheiro. Escolha o ficheiro e tente de novo.' );
		}
		if ( (int) $file['size'] > self::limite() ) {
			return new \WP_Error( 'condu', sprintf( 'O ficheiro tem %s MB. O limite é %s.', number_format( $file['size'] / 1048576, 1, ',', '' ), self::limite_texto() ) );
		}
		$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::TIPOS );
		$ext   = $check['ext'] ?: strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( ! isset( self::TIPOS[ $ext ] ) || ( $check['type'] && ! in_array( $check['type'], self::TIPOS, true ) ) || ! $check['type'] ) {
			return new \WP_Error( 'condu', 'Formato não aceite. Use PDF, JPG, PNG, DOCX ou XLSX.' );
		}
		$dir  = Install::private_dir() . '/' . $condominio_id;
		wp_mkdir_p( $dir );
		$name = wp_unique_filename( $dir, sanitize_file_name( wp_generate_password( 8, false ) . '-' . $file['name'] ) );
		$dest = $dir . '/' . $name;
		$ok   = is_uploaded_file( $file['tmp_name'] ) ? move_uploaded_file( $file['tmp_name'], $dest ) : copy( $file['tmp_name'], $dest );
		if ( ! $ok ) {
			return new \WP_Error( 'condu', 'Não foi possível guardar o ficheiro no servidor.' );
		}
		return self::registar( $condominio_id, $categoria, $titulo ?: pathinfo( $file['name'], PATHINFO_FILENAME ), $condominio_id . '/' . $name, $check['type'], (int) $file['size'], $fracao_id, $visivel );
	}

	public static function registar( int $condominio_id, string $categoria, string $titulo, string $rel, string $mime, int $size, int $fracao_id = 0, bool $visivel = true ): int {
		$id = Db::insert(
			'documentos',
			array(
				'condominio_id' => $condominio_id,
				'fracao_id'     => $fracao_id,
				'categoria'     => isset( self::CATEGORIAS[ $categoria ] ) ? $categoria : 'outro',
				'titulo'        => sanitize_text_field( $titulo ),
				'ficheiro'      => $rel,
				'mime'          => $mime,
				'tamanho'       => $size,
				'visivel'       => $visivel ? 1 : 0,
				'enviado_por'   => get_current_user_id(),
				'criado_em'     => condu_now(),
			)
		);
		Db::log( $condominio_id, 'documento', $titulo );
		return $id;
	}

	public static function pode_abrir( object $doc ): bool {
		if ( Access::pode_gerir( (int) $doc->condominio_id ) ) {
			return true;
		}
		if ( ! $doc->visivel || ! Access::e_condomino_de( (int) $doc->condominio_id ) ) {
			return false;
		}
		return ! $doc->fracao_id || Access::e_dono_fracao( (int) $doc->fracao_id );
	}

	public static function url( int $id ): string {
		return wp_nonce_url( add_query_arg( array( 'action' => 'condu_download', 'doc' => $id ), admin_url( 'admin-post.php' ) ), 'condu_doc_' . $id );
	}

	public static function download(): void {
		$id = isset( $_GET['doc'] ) ? absint( $_GET['doc'] ) : 0;
		if ( ! $id || ! is_user_logged_in() || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'condu_doc_' . $id ) ) {
			Access::deny();
		}
		$doc = Db::get( 'documentos', $id );
		if ( ! $doc || ! self::pode_abrir( $doc ) ) {
			Access::deny();
		}
		$path = Install::private_dir() . '/' . $doc->ficheiro;
		$real = realpath( $path );
		if ( ! $real || 0 !== strpos( $real, realpath( Install::private_dir() ) ) || ! is_readable( $real ) ) {
			wp_die( 'Ficheiro em falta.', '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( $doc->mime ?: 'application/octet-stream' ) );
		header( 'X-Content-Type-Options: nosniff' );
		$inline = in_array( $doc->mime, array( 'application/pdf', 'image/jpeg', 'image/png', 'text/html' ), true );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . sanitize_file_name( $doc->titulo ) . '.' . pathinfo( $real, PATHINFO_EXTENSION ) . '"' );
		if ( 'text/html' === $doc->mime ) {
			header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:" );
		}
		header( 'Content-Length: ' . filesize( $real ) );
		readfile( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/**
	 * Documentos visíveis para o utilizador, com pesquisa e filtro por categoria.
	 */
	public static function lista( int $condominio_id, string $categoria = '', string $q = '' ): array {
		global $wpdb;
		/*
		 * As mesmas regras de pode_abrir(), aplicadas em SQL de uma só vez em vez
		 * de várias consultas por documento (limite de 128 MB fora do wp-admin):
		 * quem gere vê tudo; o condómino vê os visíveis, gerais ou das suas frações.
		 */
		$gestor  = Access::pode_gerir( $condominio_id );
		$minhas  = array();
		if ( ! $gestor ) {
			foreach ( Access::fracoes_do_utilizador() as $f ) {
				if ( (int) $f->condominio_id === $condominio_id ) {
					$minhas[] = (int) $f->id;
				}
			}
			if ( ! $minhas ) {
				return array();
			}
		}
		$t      = condu_table( 'documentos' );
		$sql    = "SELECT * FROM {$t} WHERE condominio_id = %d";
		$params = array( $condominio_id );
		if ( $categoria && isset( self::CATEGORIAS[ $categoria ] ) ) {
			$sql     .= ' AND categoria = %s';
			$params[] = $categoria;
		}
		$q = trim( $q );
		if ( '' !== $q ) {
			$sql     .= ' AND titulo LIKE %s';
			$params[] = '%' . $wpdb->esc_like( $q ) . '%';
		}
		if ( ! $gestor ) {
			$sql .= ' AND visivel = 1 AND ( fracao_id = 0 OR fracao_id IN (' . implode( ',', $minhas ) . ') )';
		}
		return (array) $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY criado_em DESC', $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/* ---------------------------------------------------------------------
	 * Declaração de encargos (Código Civil, art. 1424.º-A)
	 * ------------------------------------------------------------------ */

	public static function pedir_declaracao( int $fracao_id ): int {
		$f = Db::get( 'fracoes', $fracao_id );
		if ( ! $f ) {
			return 0;
		}
		$aberto = Db::first( 'declaracoes', array( 'fracao_id' => $fracao_id, 'estado' => 'pendente' ) );
		if ( $aberto ) {
			return (int) $aberto->id;
		}
		$id = Db::insert(
			'declaracoes',
			array(
				'fracao_id'     => $fracao_id,
				'condominio_id' => (int) $f->condominio_id,
				'pedido_por'    => get_current_user_id(),
				'pedido_em'     => condu_now(),
				'prazo'         => wp_date( 'Y-m-d', strtotime( '+10 days', current_time( 'timestamp' ) ) ),
				'estado'        => 'pendente',
			)
		);
		Emails::pedido_declaracao( $id );
		return $id;
	}

	/**
	 * Gera a declaração a partir da conta corrente e arquiva-a como documento da fração.
	 */
	public static function emitir_declaracao( int $declaracao_id ): int {
		$d = Db::get( 'declaracoes', $declaracao_id );
		if ( ! $d || 'pendente' !== $d->estado ) {
			return 0;
		}
		$f    = Db::get( 'fracoes', (int) $d->fracao_id );
		$cond = Db::get( 'condominios', (int) $d->condominio_id );
		$emp  = Db::get( 'empresas', (int) $cond->empresa_id );
		$cc   = Quotas::conta_corrente( (int) $f->id );
		$cdm  = Condominios::condomino_atual( (int) $f->id );
		$html = condu_template(
			'partials/declaracao',
			array(
				'f'    => $f,
				'cond' => $cond,
				'emp'  => $emp,
				'cc'   => $cc,
				'cdm'  => $cdm,
				'd'    => $d,
			)
		);
		$dir  = Install::private_dir() . '/' . $cond->id;
		wp_mkdir_p( $dir );
		$name = 'declaracao-' . sanitize_file_name( $f->designacao ) . '-' . wp_date( 'Ymd' ) . '-' . wp_generate_password( 6, false ) . '.html';
		file_put_contents( $dir . '/' . $name, $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$doc = self::registar( (int) $cond->id, 'declaracao', 'Declaração de encargos · fração ' . $f->designacao, $cond->id . '/' . $name, 'text/html', strlen( $html ), (int) $f->id );
		Db::update(
			'declaracoes',
			$declaracao_id,
			array(
				'estado'       => 'emitida',
				'documento_id' => $doc,
				'emitida_em'   => condu_now(),
			)
		);
		return $doc;
	}
}
