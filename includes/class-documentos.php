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
	 * @param int $ocorrencia_id Ocorrência a que o anexo pertence: abre-se também
	 *                           pela ficha dela, a quem pode intervir (RN23).
	 * @param int $condomino_id  Registo de condómino dono do documento da fração;
	 *                           -1 para o condómino atual (ver registar()).
	 * @return int|\WP_Error ID do documento.
	 */
	public static function upload( array $file, int $condominio_id, string $categoria, string $titulo = '', int $fracao_id = 0, bool $visivel = true, int $ocorrencia_id = 0, int $condomino_id = -1 ) {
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
		return self::registar( $condominio_id, $categoria, $titulo ?: pathinfo( $file['name'], PATHINFO_FILENAME ), $condominio_id . '/' . $name, $check['type'], (int) $file['size'], $fracao_id, $visivel, $ocorrencia_id, $condomino_id );
	}

	/**
	 * Arquiva um documento. O documento de uma fração fica ligado a um registo de
	 * condómino, e não só à fração: depois de uma venda, o comprador não abre os
	 * documentos do vendedor (RN08, RN20, RN23). Sem fração, fica com 0 e vale
	 * para todo o prédio.
	 *
	 * @param int $condomino_id Registo de condómino; -1 para o condómino atual da
	 *                          fração (0 se a fração não tiver nenhum).
	 */
	public static function registar( int $condominio_id, string $categoria, string $titulo, string $rel, string $mime, int $size, int $fracao_id = 0, bool $visivel = true, int $ocorrencia_id = 0, int $condomino_id = -1 ): int {
		if ( $fracao_id <= 0 ) {
			$condomino_id = 0;
		} elseif ( $condomino_id < 0 ) {
			$atual        = Condominios::condomino_atual( $fracao_id );
			$condomino_id = $atual ? (int) $atual->id : 0;
		}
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
				'ocorrencia_id' => $ocorrencia_id,
				'condomino_id'  => $condomino_id,
				'criado_em'     => condu_now(),
			)
		);
		Db::log( $condominio_id, 'documento', $titulo );
		return $id;
	}

	/**
	 * Registo de condómino a que fica ligado um documento da fração enviado por
	 * uma conta: o registo ativo dessa conta na fração; sem ele, o da conta
	 * alternativa (por exemplo, quem reportou a ocorrência); sem nenhum, o
	 * condómino atual da fração. Devolve 0 se a fração não tiver condómino.
	 *
	 * @param int[] $user_ids Contas por ordem de preferência.
	 */
	public static function condomino_para( int $fracao_id, array $user_ids ): int {
		foreach ( $user_ids as $uid ) {
			$uid = (int) $uid;
			if ( $uid > 0 ) {
				$r = Db::first( 'condominos', array( 'fracao_id' => $fracao_id, 'user_id' => $uid, 'ativo' => 1 ) );
				if ( $r ) {
					return (int) $r->id;
				}
			}
		}
		$atual = Condominios::condomino_atual( $fracao_id );
		return $atual ? (int) $atual->id : 0;
	}

	/**
	 * Quem gere vê tudo. O condómino vê os documentos visíveis gerais e os das suas
	 * frações que estão ligados ao seu registo de condómino: depois de uma venda, o
	 * comprador não abre os recibos, declarações e anexos do vendedor, nem pela
	 * ficha da ocorrência, e o vendedor deixa de os ver na área (RN08, RN20, RN23).
	 * Um documento de fração sem condómino (0) só a empresa o abre.
	 *
	 * Os anexos de uma ocorrência sem fração abrem-se também, pela ficha dela, a
	 * quem a reportou, aos condóminos da fração dela e a quem os enviou, mesmo
	 * quando não estão no arquivo do prédio (RN23). Os anexos de notas internas não
	 * têm ocorrência associada e ficam só para a empresa.
	 *
	 * lista() aplica a mesma regra em SQL.
	 */
	public static function pode_abrir( object $doc ): bool {
		$cid = (int) $doc->condominio_id;
		if ( Access::pode_gerir( $cid ) ) {
			// Na empresa, o funcionário abre os documentos das áreas que vê.
			foreach ( Equipa::areas_do_documento( $doc ) as $area ) {
				if ( Access::pode_area( $area, $cid ) ) {
					return true;
				}
			}
			return false;
		}
		if ( ! Access::e_condomino_de( $cid ) ) {
			return false;
		}
		if ( (int) $doc->fracao_id > 0 ) {
			$meus = Access::registos_no_condominio( $cid );
			if ( ( $meus[ (int) $doc->condomino_id ] ?? 0 ) !== (int) $doc->fracao_id ) {
				return false;
			}
		}
		if ( $doc->visivel ) {
			return true;
		}
		if ( empty( $doc->ocorrencia_id ) ) {
			return false;
		}
		$o = Db::get( 'ocorrencias', (int) $doc->ocorrencia_id );
		if ( ! $o || (int) $o->condominio_id !== $cid ) {
			return false;
		}
		$eu = get_current_user_id();
		return ( $eu && (int) $doc->enviado_por === $eu ) || Ocorrencias::e_interveniente( $o );
	}

	/**
	 * Endereço de um documento. O nonce é o mesmo em todos os modos; quem pede
	 * é sempre verificado em download().
	 *
	 * @param string $modo '' (abre no browser quando pode), 'mini' (miniatura
	 *                     das imagens) ou 'descarregar' (guarda o ficheiro).
	 */
	public static function url( int $id, string $modo = '' ): string {
		$args = array(
			'action' => 'condu_download',
			'doc'    => $id,
		);
		if ( in_array( $modo, array( 'mini', 'descarregar' ), true ) ) {
			$args['modo'] = $modo;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'condu_doc_' . $id );
	}

	/**
	 * Como se mostra o documento sem sair da página: 'imagem' (JPG, PNG),
	 * 'pdf' ou 'html' (recibos e declarações gerados pelo CONDU). Vazio nos
	 * outros (DOCX, XLSX), que só se descarregam.
	 */
	public static function previsao( object $doc ): string {
		$mime = (string) $doc->mime;
		if ( in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			return 'imagem';
		}
		if ( 'application/pdf' === $mime ) {
			return 'pdf';
		}
		return 'text/html' === $mime ? 'html' : '';
	}

	/** Lado maior da miniatura das imagens, em píxeis (o dobro do que se mostra, para ecrãs densos). */
	private const MINI = 480;

	/**
	 * Miniatura JPEG de uma imagem, criada no primeiro pedido e guardada na
	 * pasta privada (protegida pelo mesmo .htaccess), com o ID e o ficheiro no
	 * nome. Sem metadados (a biblioteca de imagem não os copia). Devolve o
	 * caminho, ou vazio se não for possível (fica o original).
	 */
	private static function miniatura( object $doc, string $original ): string {
		$pasta = Install::private_dir() . '/miniaturas';
		$dest  = $pasta . '/' . (int) $doc->id . '-' . md5( (string) $doc->ficheiro ) . '.jpg';
		if ( is_readable( $dest ) ) {
			return $dest;
		}
		$tam = @getimagesize( $original ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		// Pequena o suficiente: serve o original. Com mais de 25 MP, também (memória do PHP;
		// o editor do WordPress tenta subir o limite com wp_raise_memory_limit( 'image' )).
		if ( ! $tam || ( $tam[0] <= self::MINI && $tam[1] <= self::MINI ) || $tam[0] * $tam[1] > 25000000 ) {
			return '';
		}
		if ( ! wp_mkdir_p( $pasta ) ) {
			return '';
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$ed = wp_get_image_editor( $original );
		if ( is_wp_error( $ed ) ) {
			return '';
		}
		$ed->set_quality( 78 );
		if ( is_wp_error( $ed->resize( self::MINI, self::MINI, false ) ) ) {
			return '';
		}
		$r = $ed->save( $dest, 'image/jpeg' );
		return ( ! is_wp_error( $r ) && is_readable( $dest ) ) ? $dest : '';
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
		$modo = sanitize_key( wp_unslash( $_GET['modo'] ?? '' ) );
		$mime = $doc->mime ?: 'application/octet-stream';
		if ( 'mini' === $modo && 'imagem' === self::previsao( $doc ) ) {
			$mini = self::miniatura( $doc, $real );
			if ( $mini ) {
				$real = $mini;
				$mime = 'image/jpeg';
			}
			// O endereço muda com o nonce: a miniatura pode ficar no browser sem expor nada a outros.
			header( 'Cache-Control: private, max-age=86400' );
		} else {
			nocache_headers();
		}
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		$inline = 'descarregar' !== $modo && '' !== self::previsao( $doc );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . sanitize_file_name( $doc->titulo ) . '.' . pathinfo( Install::private_dir() . '/' . $doc->ficheiro, PATHINFO_EXTENSION ) . '"' );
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
		 * quem gere vê tudo; o condómino vê os visíveis gerais e os das suas frações
		 * ligados ao seu registo de condómino (RN08, RN20, RN23).
		 */
		$gestor = Access::pode_gerir( $condominio_id );
		if ( $gestor && ! Access::pode_area( 'documentos', $condominio_id ) ) {
			return array();
		}
		$meus   = array();
		if ( ! $gestor ) {
			foreach ( Access::registos_no_condominio( $condominio_id ) as $registo => $fracao ) {
				$meus[] = '( fracao_id = ' . (int) $fracao . ' AND condomino_id = ' . (int) $registo . ' )';
			}
			if ( ! $meus ) {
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
			$sql .= ' AND visivel = 1 AND ( fracao_id = 0 OR ' . implode( ' OR ', $meus ) . ' )';
		}
		return (array) $wpdb->get_results( $wpdb->prepare( $sql . ' ORDER BY criado_em DESC', $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/* ---------------------------------------------------------------------
	 * Declaração de encargos (Código Civil, art. 1424.º-A)
	 * ------------------------------------------------------------------ */

	/**
	 * Pedido da declaração pelo condómino da fração. Fica ligado ao registo de
	 * condómino de quem pede: a declaração emitida é dele, e um pedido pendente do
	 * vendedor não impede o comprador de pedir a sua (RN08, RN20).
	 */
	public static function pedir_declaracao( int $fracao_id ): int {
		$f = Db::get( 'fracoes', $fracao_id );
		if ( ! $f ) {
			return 0;
		}
		$condomino = self::condomino_para( $fracao_id, array( get_current_user_id() ) );
		$aberto    = self::declaracao_pendente( $fracao_id, $condomino );
		if ( $aberto ) {
			return (int) $aberto->id;
		}
		$id = Db::insert(
			'declaracoes',
			array(
				'fracao_id'     => $fracao_id,
				'condominio_id' => (int) $f->condominio_id,
				'condomino_id'  => $condomino,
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
	 * Pedido de declaração pendente da fração feito por este registo de condómino.
	 */
	public static function declaracao_pendente( int $fracao_id, int $condomino_id ): ?object {
		return Db::first(
			'declaracoes',
			array(
				'fracao_id'    => $fracao_id,
				'condomino_id' => $condomino_id,
				'estado'       => 'pendente',
			)
		);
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
		// A declaração é de quem a pediu, mesmo que a venda já tenha sido
		// registada; sem esse registo, do condómino atual (RN08, RN20).
		$cdm  = (int) $d->condomino_id > 0 ? Db::get( 'condominos', (int) $d->condomino_id ) : null;
		$cdm  = ( $cdm && (int) $cdm->fracao_id === (int) $f->id ) ? $cdm : Condominios::condomino_atual( (int) $f->id );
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
		$doc = self::registar( (int) $cond->id, 'declaracao', 'Declaração de encargos · fração ' . $f->designacao, $cond->id . '/' . $name, 'text/html', strlen( $html ), (int) $f->id, true, 0, $cdm ? (int) $cdm->id : 0 );
		Db::update(
			'declaracoes',
			$declaracao_id,
			array(
				'estado'       => 'emitida',
				'documento_id' => $doc,
				'emitida_em'   => condu_now(),
			)
		);
		// Aviso a quem pediu, só se ainda abrir o documento: depois de uma venda,
		// o vendedor deixa de ter o registo ativo e não o vê (RN08, RN20).
		$quem = (int) $d->pedido_por;
		if ( $doc && $quem && $cdm && isset( Access::registos_no_condominio( (int) $cond->id, $quem )[ (int) $cdm->id ] ) ) {
			Push::enviar( array( $quem ), 'documentos', 'Declaração de encargos emitida', 'A declaração que pediu já está nos seus documentos.', Emails::url_condomino( 'documentos', (int) $cond->id ), 'declaracao-' . $declaracao_id );
		}
		return $doc;
	}

	/**
	 * Aviso do documento que a empresa arquivou para uma fração: só aos
	 * documentos visíveis, e só ao condómino a que o documento ficou ligado,
	 * se o registo ainda estiver ativo (RN20, RN23). Não vai em registar(),
	 * que também serve recibos, declarações, anexos e atas.
	 */
	public static function avisar_documento_fracao( int $documento_id ): int {
		$d = $documento_id ? Db::get( 'documentos', $documento_id ) : null;
		if ( ! $d || ! (int) $d->fracao_id || ! (int) $d->visivel || ! (int) $d->condomino_id ) {
			return 0;
		}
		$cdm = Db::get( 'condominos', (int) $d->condomino_id );
		if ( ! $cdm || ! (int) $cdm->ativo || ! (int) $cdm->user_id || (int) $cdm->fracao_id !== (int) $d->fracao_id ) {
			return 0;
		}
		return Push::enviar( array( (int) $cdm->user_id ), 'documentos', 'Novo documento', 'A empresa arquivou um documento da sua fração.', Emails::url_condomino( 'documentos', (int) $d->condominio_id ), 'documento-' . $documento_id );
	}

	/* ---------------------------------------------------------------------
	 * Recibos de quotas
	 * ------------------------------------------------------------------ */

	/**
	 * Gera o recibo de uma quota paga e arquiva-o como documento da fração,
	 * visível ao condómino. O número é sequencial por condomínio e nunca se
	 * reutiliza, mesmo quando um recibo é anulado. O documento fica ligado ao
	 * pagamento que fechou a quota (RN15: só depois da confirmação do pagamento).
	 *
	 * @return int ID do documento, ou 0 se não foi possível gerar.
	 */
	public static function emitir_recibo( int $quota_id, int $pagamento_id ): int {
		global $wpdb;
		$q = Db::get( 'quotas', $quota_id );
		if ( ! $q || 'paga' !== $q->estado ) {
			return 0;
		}
		$pags = Db::where( 'pagamentos', array( 'quota_id' => $quota_id, 'estado' => 'confirmado' ), 'id ASC' );
		foreach ( $pags as $pg ) {
			if ( (int) $pg->documento_id > 0 ) {
				return (int) $pg->documento_id; // A quota já tem recibo em vigor.
			}
		}
		$p    = Db::get( 'pagamentos', $pagamento_id );
		$f    = Db::get( 'fracoes', (int) $q->fracao_id );
		$cond = Db::get( 'condominios', (int) $q->condominio_id );
		if ( ! $p || (int) $p->quota_id !== $quota_id || ! $f || ! $cond ) {
			return 0;
		}
		$emp    = Db::get( 'empresas', (int) $cond->empresa_id );
		$cdm    = Condominios::condomino_atual( (int) $f->id );
		$t      = condu_table( 'pagamentos' );
		$numero = 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(recibo_numero) FROM {$t} WHERE condominio_id = %d", (int) $cond->id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$html   = condu_template(
			'partials/recibo',
			array(
				'q'      => $q,
				'f'      => $f,
				'cond'   => $cond,
				'emp'    => $emp,
				'cdm'    => $cdm,
				'pags'   => $pags,
				'numero' => $numero,
			)
		);
		$dir = Install::private_dir() . '/' . $cond->id;
		wp_mkdir_p( $dir );
		$name = 'recibo-' . $numero . '-' . sanitize_file_name( $f->designacao ) . '-' . $q->periodo . '-' . wp_generate_password( 6, false ) . '.html';
		if ( false === file_put_contents( $dir . '/' . $name, $html ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			Db::log( (int) $cond->id, 'recibo_falhou', $q->periodo . ' · fração ' . $f->designacao );
			return 0;
		}
		$titulo = 'Recibo n.º ' . $numero . ' · fração ' . $f->designacao . ' · ' . Stripe::periodo_legivel( $q->periodo );
		// O recibo fica ligado ao condómino que nele aparece (RN08, RN20).
		$doc    = self::registar( (int) $cond->id, 'fatura', $titulo, $cond->id . '/' . $name, 'text/html', strlen( $html ), (int) $f->id, true, 0, $cdm ? (int) $cdm->id : 0 );
		if ( $doc ) {
			Db::update(
				'pagamentos',
				$pagamento_id,
				array(
					'documento_id'  => $doc,
					'recibo_numero' => $numero,
				)
			);
		}
		return $doc;
	}

	/**
	 * Marca um recibo como anulado: o documento fica no arquivo, com o título e o
	 * conteúdo a indicar a anulação e o motivo, e deixa de aparecer na conta
	 * corrente.
	 */
	public static function anular_recibo( int $documento_id, string $motivo ): void {
		$doc = Db::get( 'documentos', $documento_id );
		if ( ! $doc || 'fatura' !== $doc->categoria ) {
			return;
		}
		$path  = Install::private_dir() . '/' . $doc->ficheiro;
		$html  = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$aviso = '<p class="anulado">Recibo anulado. ' . esc_html( $motivo ) . '</p>';
		$tam   = (int) $doc->tamanho;
		if ( '' !== $html && false === strpos( $html, 'Recibo anulado.' ) ) {
			$html = preg_replace( '/<body([^>]*)>/', '<body$1>' . $aviso, $html, 1 );
			if ( false !== file_put_contents( $path, $html ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				$tam = strlen( $html );
			}
		}
		$titulo = $doc->titulo;
		if ( false === strpos( $titulo, '(anulado)' ) ) {
			$titulo = mb_substr( $titulo, 0, 178 ) . ' (anulado)';
		}
		Db::update(
			'documentos',
			$documento_id,
			array(
				'titulo'  => $titulo,
				'tamanho' => $tam,
			)
		);
		Db::log( (int) $doc->condominio_id, 'recibo_anulado', $doc->titulo );
	}
}
