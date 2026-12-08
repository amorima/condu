<?php
/**
 * Perfil do utilizador: imagem de perfil (avatar) guardada pelo próprio CONDU,
 * sem Gravatar. O mesmo processamento serve a imagem de cada condomínio.
 *
 * As imagens ficam em uploads/condu-avatares/, com um nome aleatório (sem dados
 * pessoais), recortadas ao centro em 256 × 256. A meta de utilizador
 * 'condu_avatar' guarda array( 'url' => …, 'file' => 'condu-avatares/<nome>' ),
 * com o caminho relativo à pasta de uploads. A imagem do condomínio guarda só
 * esse caminho, na coluna condominios.imagem.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Perfil {

	/** Limite próprio das imagens de perfil; o efetivo é o menor com o do servidor. */
	public const MAX_BYTES = 2097152;

	/** Lado da imagem final, em píxeis. */
	public const LADO = 256;

	/** Imagens maiores do que isto não são abertas, para não esgotar a memória do PHP. */
	public const MAX_PIXEIS = 16000000;

	/** Sem editor de imagem, só se aceita o original até este lado. */
	public const LADO_SEM_EDITOR = 512;

	/** Formatos aceites (extensões no formato de wp_check_filetype). */
	public const TIPOS = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
	);

	/** Extensões para o atributo data-formatos e para o accept do campo. */
	public const EXTENSOES = 'jpg,jpeg,png,webp';

	public const META  = 'condu_avatar';
	private const PASTA = 'condu-avatares';

	public static function init(): void {
		add_filter( 'pre_get_avatar_data', array( __CLASS__, 'avatar_data' ), 10, 2 );
		add_action( 'delete_user', array( __CLASS__, 'apagar_utilizador' ) );
		add_action( 'wpmu_delete_user', array( __CLASS__, 'apagar_utilizador' ) );
	}

	/**
	 * Limite efetivo de envio da imagem: 2 MB ou menos, se o servidor aceitar menos.
	 */
	public static function limite(): int {
		return min( self::MAX_BYTES, Documentos::limite() );
	}

	/**
	 * Limite efetivo em texto, por exemplo "2 MB" ou "1,5 MB".
	 */
	public static function limite_texto(): string {
		$mb = self::limite() / 1048576.0;
		return ( floor( $mb ) === $mb ? (string) (int) $mb : number_format( $mb, 1, ',', '' ) ) . ' MB';
	}

	/**
	 * Avatar guardado do utilizador, ou null.
	 */
	public static function avatar( int $user_id ): ?array {
		$meta = $user_id ? get_user_meta( $user_id, self::META, true ) : '';
		return ( is_array( $meta ) && ! empty( $meta['url'] ) ) ? $meta : null;
	}

	/**
	 * Pasta e URL das imagens de perfil.
	 *
	 * @return array{path: string, url: string, basedir: string}
	 */
	private static function pasta(): array {
		$up = wp_upload_dir( null, false );
		return array(
			'path'    => trailingslashit( $up['basedir'] ) . self::PASTA,
			'url'     => trailingslashit( $up['baseurl'] ) . self::PASTA,
			'basedir' => $up['basedir'],
		);
	}

	/**
	 * Cria a pasta, se faltar, com um index.php para impedir a listagem.
	 */
	private static function preparar_pasta(): bool {
		$dir = self::pasta()['path'];
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silêncio.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return wp_is_writable( $dir );
	}

	/**
	 * Mensagem clara para cada código de erro do envio.
	 */
	private static function erro_envio( int $code ): string {
		switch ( $code ) {
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return 'A imagem é maior do que o servidor aceita. O limite é ' . self::limite_texto() . '.';
			case UPLOAD_ERR_PARTIAL:
				return 'A imagem chegou incompleta. Tente de novo.';
			case UPLOAD_ERR_NO_FILE:
				return 'Escolha uma imagem para enviar.';
			default:
				return sprintf( 'O servidor não conseguiu receber a imagem (código %d). Se persistir, contacte o administrador da plataforma.', $code );
		}
	}

	/**
	 * Recebe, valida, recorta e grava a imagem de perfil do utilizador.
	 *
	 * @param int   $user_id Utilizador (o atual, verificado por quem chama).
	 * @param array $file    Entrada de $_FILES.
	 * @return true|\WP_Error
	 */
	public static function enviar_avatar( int $user_id, array $file ) {
		if ( ! $user_id ) {
			return new \WP_Error( 'condu', 'Inicie sessão para mudar a imagem de perfil.' );
		}
		$img = self::guardar_imagem( $file );
		if ( is_wp_error( $img ) ) {
			return $img;
		}
		$antigo = self::avatar( $user_id );
		update_user_meta( $user_id, self::META, $img );
		if ( $antigo ) {
			self::apagar_ficheiro( $antigo );
		}
		return true;
	}

	/**
	 * Recebe, valida, recorta e grava uma imagem quadrada na pasta das imagens
	 * de perfil. Serve o avatar do utilizador e a imagem do condomínio.
	 *
	 * @param array $file Entrada de $_FILES.
	 * @return array{url: string, file: string}|\WP_Error
	 */
	public static function guardar_imagem( array $file ) {
		$code = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $code ) {
			return new \WP_Error( 'condu', self::erro_envio( $code ) );
		}
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'condu', 'Não foi recebida nenhuma imagem. Escolha o ficheiro e tente de novo.' );
		}
		if ( (int) $file['size'] > self::limite() ) {
			return new \WP_Error( 'condu', sprintf( 'A imagem tem %s MB. O limite é %s.', number_format( $file['size'] / 1048576, 1, ',', '' ), self::limite_texto() ) );
		}

		// Tipo real do ficheiro, não só a extensão.
		$check = wp_check_filetype_and_ext( $file['tmp_name'], (string) $file['name'], self::TIPOS );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], self::TIPOS, true ) || empty( $check['ext'] ) ) {
			return new \WP_Error( 'condu', 'Formato não aceite. Use uma imagem JPG, PNG ou WebP.' );
		}
		$dim = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $file['tmp_name'] ) : getimagesize( $file['tmp_name'] );
		if ( ! $dim || empty( $dim[0] ) || empty( $dim[1] ) ) {
			return new \WP_Error( 'condu', 'Não foi possível ler a imagem. Experimente guardá-la de novo em JPG ou PNG.' );
		}
		if ( (int) $dim[0] * (int) $dim[1] > self::MAX_PIXEIS ) {
			return new \WP_Error( 'condu', sprintf( 'A imagem tem %d × %d píxeis. Use uma imagem com até 16 megapíxeis, por exemplo 4000 × 4000.', (int) $dim[0], (int) $dim[1] ) );
		}

		if ( ! self::preparar_pasta() ) {
			return new \WP_Error( 'condu', 'Não foi possível criar ou escrever na pasta das imagens de perfil (uploads/condu-avatares). Peça ao administrador do servidor que verifique as permissões da pasta de uploads.' );
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		// Nome aleatório, sem o nome original nem dados pessoais.
		$file['name'] = strtolower( wp_generate_password( 20, false, false ) ) . '.' . $check['ext'];

		$pasta  = self::pasta();
		$filtro = static function ( array $d ) use ( $pasta ): array {
			$d['subdir'] = '/' . self::PASTA;
			$d['path']   = $pasta['path'];
			$d['url']    = $pasta['url'];
			$d['error']  = false;
			return $d;
		};
		add_filter( 'upload_dir', $filtro );
		$r = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => self::TIPOS,
			)
		);
		remove_filter( 'upload_dir', $filtro );

		if ( ! is_array( $r ) || isset( $r['error'] ) || empty( $r['file'] ) ) {
			$msg = is_array( $r ) && isset( $r['error'] ) ? wp_strip_all_tags( (string) $r['error'] ) : '';
			return new \WP_Error( 'condu', 'Não foi possível guardar a imagem no servidor.' . ( $msg ? ' ' . $msg : '' ) );
		}

		$final = self::recortar( $r['file'], (int) $dim[0], (int) $dim[1] );
		if ( is_wp_error( $final ) ) {
			wp_delete_file( $r['file'] );
			return $final;
		}

		return array(
			'url'  => $pasta['url'] . '/' . rawurlencode( wp_basename( $final ) ),
			'file' => self::PASTA . '/' . wp_basename( $final ),
		);
	}

	/**
	 * URL público de uma imagem guardada por guardar_imagem(), a partir do
	 * caminho relativo ('condu-avatares/<nome>'). Vazio se o ficheiro não existir.
	 */
	public static function url_imagem( string $file ): string {
		if ( '' === $file ) {
			return '';
		}
		$pasta = self::pasta();
		$nome  = wp_basename( $file );
		if ( 'index.php' === $nome || ! is_file( $pasta['path'] . '/' . $nome ) ) {
			return '';
		}
		return $pasta['url'] . '/' . rawurlencode( $nome );
	}

	/**
	 * Apaga uma imagem guardada por guardar_imagem(), só dentro da pasta das
	 * imagens de perfil.
	 *
	 * @param string $file Caminho relativo ('condu-avatares/<nome>').
	 */
	public static function apagar_imagem( string $file ): void {
		if ( '' !== $file ) {
			self::apagar_ficheiro( array( 'file' => $file ) );
		}
	}

	/**
	 * Roda segundo o EXIF, recorta ao centro em quadrado e reduz a 256 × 256. Se
	 * o editor de imagem falhar, mantém o original só se for pequeno.
	 *
	 * @return string|\WP_Error Caminho do ficheiro final (o editor pode mudar a
	 *                          extensão se um filtro mudar o formato de saída).
	 */
	private static function recortar( string $path, int $w, int $h ) {
		$ed = wp_get_image_editor( $path );
		if ( ! is_wp_error( $ed ) ) {
			if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
				$ed->maybe_exif_rotate();
			}
			$tam = $ed->get_size();
			$w   = (int) ( $tam['width'] ?? $w );
			$h   = (int) ( $tam['height'] ?? $h );
			$ok  = true;
			if ( min( $w, $h ) > self::LADO ) {
				$ok = ! is_wp_error( $ed->resize( self::LADO, self::LADO, true ) );
			} elseif ( $w !== $h ) {
				$lado = min( $w, $h );
				$ok   = ! is_wp_error( $ed->crop( (int) floor( ( $w - $lado ) / 2 ), (int) floor( ( $h - $lado ) / 2 ), $lado, $lado ) );
			}
			if ( $ok ) {
				$ed->set_quality( 85 );
				$guardado = $ed->save( $path );
				if ( ! is_wp_error( $guardado ) && ! empty( $guardado['path'] ) && is_file( $guardado['path'] ) ) {
					$novo = (string) $guardado['path'];
					if ( wp_normalize_path( dirname( $novo ) ) !== wp_normalize_path( dirname( $path ) ) ) {
						// Gravado fora da pasta das imagens de perfil: não se usa essa cópia.
						wp_delete_file( $novo );
					} else {
						if ( $novo !== $path ) {
							wp_delete_file( $path );
						}
						return $novo;
					}
				}
			}
		}
		// Sem editor de imagem não se guarda o original: podia levar metadados EXIF,
		// incluindo a localização GPS, para uma pasta pública.
		wp_delete_file( $path );
		return new \WP_Error( 'condu', 'O servidor não conseguiu processar a imagem. Tente com outra imagem, em JPG ou PNG.' );
	}

	/**
	 * Remove a imagem de perfil do utilizador.
	 *
	 * @return bool false se não havia imagem.
	 */
	public static function remover_avatar( int $user_id ): bool {
		$antigo = self::avatar( $user_id );
		delete_user_meta( $user_id, self::META );
		if ( ! $antigo ) {
			return false;
		}
		self::apagar_ficheiro( $antigo );
		return true;
	}

	/**
	 * Apaga o ficheiro de um avatar, só dentro da pasta das imagens de perfil.
	 */
	private static function apagar_ficheiro( array $meta ): void {
		if ( empty( $meta['file'] ) ) {
			return;
		}
		$dir  = self::pasta()['path'];
		$path = $dir . '/' . wp_basename( (string) $meta['file'] );
		if ( 'index.php' !== wp_basename( $path ) && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Ao apagar um utilizador, apaga também a imagem de perfil.
	 */
	public static function apagar_utilizador( $user_id ): void {
		$a = self::avatar( (int) $user_id );
		if ( $a ) {
			self::apagar_ficheiro( $a );
		}
	}

	/**
	 * get_avatar() e get_avatar_url() passam a usar a imagem do CONDU, quando
	 * existe, em vez do Gravatar.
	 *
	 * @param array $args        Argumentos de get_avatar_data().
	 * @param mixed $id_or_email ID, email, WP_User, WP_Post ou WP_Comment.
	 */
	public static function avatar_data( $args, $id_or_email ) {
		if ( ! is_array( $args ) || ! empty( $args['url'] ) ) {
			return $args;
		}
		$user_id = 0;
		if ( is_numeric( $id_or_email ) ) {
			$user_id = (int) $id_or_email;
		} elseif ( $id_or_email instanceof \WP_User ) {
			$user_id = (int) $id_or_email->ID;
		} elseif ( $id_or_email instanceof \WP_Post ) {
			$user_id = (int) $id_or_email->post_author;
		} elseif ( $id_or_email instanceof \WP_Comment ) {
			$user_id = (int) $id_or_email->user_id;
		} elseif ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$u       = get_user_by( 'email', $id_or_email );
			$user_id = $u ? (int) $u->ID : 0;
		}
		$a = $user_id ? self::avatar( $user_id ) : null;
		if ( $a ) {
			$args['url']          = (string) $a['url'];
			$args['found_avatar'] = true;
		}
		return $args;
	}
}
