<?php
/**
 * Tutorial da primeira entrada: balões que apontam as funções principais da
 * área da empresa e da área do condómino. Aparece sozinho na primeira vez que o
 * utilizador abre a área, pode ser saltado a qualquer momento (um só botão, no
 * canto inferior direito) e revisto nas definições da conta («Ver tutorial»,
 * partials/tutorial-rever).
 *
 * Os passos vão para a página em JSON (partials/shell) e o condu.js mostra-os.
 * Cada passo aponta um elemento com data-tour="<alvo>"; se o elemento não
 * existir na página (por exemplo, um item a que o funcionário não tem acesso),
 * o passo é saltado. Ao terminar ou saltar, o condu.js grava que o tutorial foi
 * visto (ação tutorial, Actions::a_tutorial()).
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class Tutorial {

	/** Meta de utilizador com os perfis cujo tutorial já foi visto. */
	public const META = 'condu_tutorial';

	public const PERFIS = array( 'empresa', 'condomino' );

	/**
	 * Passos de cada perfil: alvo (valor de data-tour; vazio = balão ao centro),
	 * título e texto.
	 */
	public static function passos( string $perfil ): array {
		if ( 'condomino' === $perfil ) {
			return array(
				array( '', 'Boas-vindas ao CONDU', 'Mostramos em poucos passos onde está o essencial da área do condómino. Pode saltar o tutorial quando quiser, no botão do canto inferior direito.' ),
				array( 'painel', 'Início', 'O resumo do que tem por pagar e do que se passa no prédio.' ),
				array( 'quotas', 'Quotas', 'A conta corrente da sua fração. Pague as quotas online, com cartão, Multibanco ou débito direto, e descarregue os recibos.' ),
				array( 'ocorrencias', 'Ocorrências', 'Reporte um problema no prédio, junte fotografias e acompanhe a resolução.' ),
				array( 'documentos', 'Documentos', 'Atas, regulamento, recibos e declarações da sua fração. Também pode pedir aqui a declaração de encargos.' ),
				array( 'assembleias', 'Assembleias', 'Convocatórias, ordens de trabalhos e atas das assembleias.' ),
				array( 'mural', 'Mural', 'Avisos da administração e publicações dos vizinhos.' ),
				array( 'mensagens', 'Mensagens', 'Conversas com a administração e, se o autorizarem, com os vizinhos.' ),
				array( 'reservas', 'Reservas', 'Marque os espaços comuns do prédio, como a sala do condomínio.' ),
				array( 'utilizador', 'A sua conta', 'O seu nome, a imagem de perfil e a palavra-passe ficam nas definições da conta, neste menu. É também lá que pode rever este tutorial.' ),
			);
		}
		return array(
			array( '', 'Boas-vindas ao CONDU', 'Mostramos em poucos passos onde está o essencial da gestão dos condomínios. Pode saltar o tutorial quando quiser, no botão do canto inferior direito.' ),
			array( 'condominios', 'Condomínios', 'A sua carteira. Cada cartão abre a ficha do condomínio, com frações, quotas, ocorrências, assembleias, documentos e definições.' ),
			array( 'novo-condominio', 'Criar um condomínio', 'Comece por aqui: os dados do condomínio, depois as frações (à mão ou por CSV) e, por fim, as quotas do mês.' ),
			array( 'mensagens', 'Mensagens', 'Conversas com os condóminos, prédio a prédio.' ),
			array( 'equipa', 'Equipa', 'Junte funcionários e escolha o que cada um pode ver e fazer: só visualizar, tratar dos sinistros, da cobrança e outros.' ),
			array( 'conta', 'Conta e subscrição', 'O plano, as faturas do CONDU e a exportação dos dados.' ),
			array( 'utilizador', 'A sua conta', 'O seu nome, a imagem de perfil e a palavra-passe ficam nas definições da conta, neste menu. É também lá que pode rever este tutorial.' ),
		);
	}

	/** O utilizador já viu (ou saltou) o tutorial deste perfil. */
	public static function visto( int $user_id, string $perfil ): bool {
		return in_array( $perfil, (array) get_user_meta( $user_id, self::META, true ), true );
	}

	public static function marcar_visto( int $user_id, string $perfil ): void {
		if ( ! $user_id || ! in_array( $perfil, self::PERFIS, true ) ) {
			return;
		}
		$vistos = (array) get_user_meta( $user_id, self::META, true );
		if ( ! in_array( $perfil, $vistos, true ) ) {
			$vistos[] = $perfil;
			update_user_meta( $user_id, self::META, array_values( array_filter( $vistos ) ) );
		}
	}

	/**
	 * Dados do tutorial para a página, em JSON. Abre sozinho só na primeira vez
	 * e só no painel (a vista com todos os alvos); noutras vistas fica pronto
	 * para «Ver tutorial».
	 */
	public static function html( string $perfil ): string {
		$uid = get_current_user_id();
		if ( ! $uid || ! in_array( $perfil, self::PERFIS, true ) ) {
			return '';
		}
		$vista  = isset( $_GET['vista'] ) ? sanitize_key( wp_unslash( $_GET['vista'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$passos = array();
		foreach ( self::passos( $perfil ) as list( $alvo, $titulo, $texto ) ) {
			$passos[] = array(
				'alvo'   => $alvo,
				'titulo' => $titulo,
				'texto'  => $texto,
			);
		}
		$dados = array(
			'auto'   => ! self::visto( $uid, $perfil ) && in_array( $vista, array( '', 'painel' ), true ),
			'perfil' => $perfil,
			'url'    => condu_action_url(),
			'nonce'  => wp_create_nonce( 'condu_tutorial' ),
			'passos' => $passos,
		);
		// O botão «Saltar tutorial» é um só, no canto inferior direito, e sai do design system.
		$saltar = condu_button(
			'Saltar tutorial',
			'claro',
			array(
				'type'      => 'button',
				'icon'      => 'fechar',
				'class'     => 'condu-tour__saltar',
				'data-acao' => 'saltar',
			)
		);
		return '<script type="application/json" id="condu-tour-dados">' . wp_json_encode( $dados, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>'
			. '<template id="condu-tour-saltar">' . $saltar . '</template>';
	}
}
