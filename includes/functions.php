<?php
/**
 * Funções auxiliares e componentes de interface do design system.
 *
 * @package Condu
 */

defined( 'ABSPATH' ) || exit;

/**
 * Nome completo de uma tabela do plugin.
 */
function condu_table( string $name ): string {
	global $wpdb;
	return $wpdb->prefix . 'condu_' . $name;
}

/**
 * Definições do plugin, com valores por omissão.
 */
function condu_settings(): array {
	$defaults = array(
		'stripe_modo'          => 'teste',
		'stripe_pk_teste'      => '',
		'stripe_sk_teste'      => '',
		'stripe_whsec_teste'   => '',
		'stripe_pk_real'       => '',
		'stripe_sk_real'       => '',
		'stripe_whsec_real'    => '',
		'meios_pagamento'      => array( 'card', 'sepa_debit', 'multibanco' ),
		'comissao_pct'         => 0.5,
		'escaloes'             => array(
			array( 'ate' => 500, 'preco' => 0.30 ),
			array( 'ate' => 2000, 'preco' => 0.20 ),
			array( 'ate' => 0, 'preco' => 0.15 ),
		),
		'minimo_mensal'        => 19,
		'experiencia_dias'     => 30,
		'importacao_preco'     => 149,
		'preco_digital'        => 5.00,
		'preco_hibrido_digital' => 5.50,
		'preco_presencial'     => 9.00,
		'ias'                  => 0,
		'carregar_fontes'      => 1,
		'pagina_area'          => 0,
		'pagina_termos'        => 0,
		// Entrada com a conta Google: sem Client ID, os botões não aparecem.
		'google_client_id'     => '',
		// Código de 6 algarismos por email na entrada com palavra-passe.
		'codigo_email'         => 1,
		// Webapp (PWA): manifesto e service worker nas páginas do CONDU.
		'app'                  => 1,
		// Notificações push na app (Condu\Push); precisam da app ligada.
		'notificacoes'         => 1,
	);
	$saved = get_option( 'condu_settings', array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
}

/**
 * Formata um valor em euros à maneira portuguesa: 1 234,50 €.
 */
function condu_money( $value ): string {
	return number_format( (float) $value, 2, ',', ' ' ) . ' €';
}

/**
 * Formata uma data no formato dd/mm/aaaa.
 */
function condu_date( $date, bool $with_time = false ): string {
	if ( empty( $date ) || '0000-00-00' === substr( (string) $date, 0, 10 ) ) {
		return '—';
	}
	$ts = strtotime( (string) $date );
	return $ts ? wp_date( $with_time ? 'd/m/Y H:i' : 'd/m/Y', $ts ) : '—';
}

/**
 * Data atual no fuso horário do sítio.
 */
function condu_today(): string {
	return current_time( 'Y-m-d' );
}

function condu_now(): string {
	return current_time( 'mysql' );
}

/**
 * URL da página inicial do site (a landing page), para onde levam o logótipo
 * dos visitantes e a ligação «Voltar ao site». Vazio quando o pedido já é a
 * própria página inicial: nesse caso a ligação não serve de nada.
 *
 * O filtro condu_url_site permite apontar para outra página.
 */
function condu_url_site(): string {
	if ( is_front_page() ) {
		return '';
	}
	return (string) apply_filters( 'condu_url_site', home_url( '/' ) );
}

/**
 * URL da área privada com parâmetros.
 */
function condu_url( array $args = array() ): string {
	$settings = condu_settings();
	$base     = $settings['pagina_area'] ? get_permalink( (int) $settings['pagina_area'] ) : home_url( '/' );
	return add_query_arg( array_filter( $args, static fn( $v ) => null !== $v && '' !== $v && 0 !== $v ), $base );
}

/**
 * URL de envio de um formulário para admin-post.php.
 */
function condu_action_url(): string {
	return admin_url( 'admin-post.php' );
}

/**
 * Campos ocultos comuns a todos os formulários do plugin.
 */
function condu_form_fields( string $action, array $extra = array() ): string {
	$chave = condu_form_chave( $action, $extra );
	condu_form_escopo( $chave );
	$html  = '<input type="hidden" name="action" value="condu_' . esc_attr( $action ) . '">';
	$html .= wp_nonce_field( 'condu_' . $action, '_condu_nonce', true, false );
	$html .= '<input type="hidden" name="_condu_back" value="' . esc_attr( condu_current_url() ) . '">';
	$html .= '<input type="hidden" name="_condu_form" value="' . esc_attr( $chave ) . '">';
	foreach ( $extra as $k => $v ) {
		$html .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">';
	}
	return $html;
}

/**
 * URL da página atual. O REQUEST_URI já traz a subpasta do sítio
 * (por exemplo, /~tdw/26-27/nec/wp-group01/), por isso junta-se só ao esquema,
 * anfitrião e porta de home_url(), sem voltar a acrescentar o caminho.
 */
function condu_current_url(): string {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$home = wp_parse_url( home_url() );
	$base = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
	return remove_query_arg( array( 'condu_msg', 'condu_tipo', 'condu_flash', 'condu_old' ), $base . '/' . ltrim( $uri, '/' ) );
}

/* -------------------------------------------------------------------------
 * Componentes do design system (correspondem aos componentes do Figma)
 * ---------------------------------------------------------------------- */

/**
 * Ícone SVG inline do design system (decorativo, aria-hidden).
 *
 * @param string $nome   Nome ou alias (ver Condu\Icons).
 * @param int    $tam    Tamanho em píxeis.
 * @param string $classe Classes extra.
 */
function condu_icon( string $nome, int $tam = 20, string $classe = '' ): string {
	return \Condu\Icons::svg( $nome, $tam, $classe );
}

/**
 * Botão. Estilos: primario, secundario, fantasma, perigo, claro (para fundos escuros).
 *
 * Opções especiais em $attrs, que não saem como atributos HTML:
 * - icon: nome do ícone, mostrado antes do texto;
 * - icon_fim: true para mostrar o ícone depois do texto.
 * Um botão só com ícone ($label vazio) precisa de 'aria-label' em $attrs.
 */
function condu_button( string $label, string $style = 'primario', array $attrs = array() ): string {
	$tag      = isset( $attrs['href'] ) ? 'a' : 'button';
	$icon     = isset( $attrs['icon'] ) ? (string) $attrs['icon'] : '';
	$icon_fim = ! empty( $attrs['icon_fim'] );
	$class    = 'condu-btn condu-btn--' . $style . ( '' === $label && $icon ? ' condu-btn--icone' : '' ) . ( isset( $attrs['class'] ) ? ' ' . $attrs['class'] : '' );
	unset( $attrs['class'], $attrs['icon'], $attrs['icon_fim'] );
	if ( 'button' === $tag && ! isset( $attrs['type'] ) ) {
		$attrs['type'] = 'submit';
	}
	$out = '<' . $tag . ' class="' . esc_attr( $class ) . '"';
	foreach ( $attrs as $k => $v ) {
		if ( true === $v ) {
			$out .= ' ' . esc_attr( $k );
		} elseif ( false !== $v && null !== $v ) {
			$out .= ' ' . esc_attr( $k ) . '="' . ( 'href' === $k ? esc_url( $v ) : esc_attr( (string) $v ) ) . '"';
		}
	}
	$svg  = $icon ? condu_icon( $icon, 18 ) : '';
	$text = '' !== $label ? '<span class="condu-btn__label">' . esc_html( $label ) . '</span>' : '';
	if ( ! $svg ) {
		$text = esc_html( $label );
	}
	return $out . '>' . ( $icon_fim ? $text . $svg : $svg . $text ) . '</' . $tag . '>';
}

/**
 * Etiqueta de estado. Mapeia estados internos para as variantes do componente.
 */
function condu_badge( string $estado ): string {
	$map = array(
		'paga'        => array( 'sucesso', 'Paga' ),
		'emitida'     => array( 'aviso', 'Pendente' ),
		'pendente'    => array( 'aviso', 'Pendente' ),
		'atraso'      => array( 'erro', 'Em atraso' ),
		'anulada'     => array( 'neutro', 'Anulada' ),
		'aberta'      => array( 'info', 'Aberta' ),
		'em_analise'  => array( 'info', 'Em análise' ),
		'orcamentos'  => array( 'aviso', 'A aguardar orçamentos' ),
		'assembleia'  => array( 'aviso', 'Para assembleia' ),
		'aprovada'    => array( 'info', 'Aprovada' ),
		'em_curso'    => array( 'info', 'Em curso' ),
		'concluida'   => array( 'sucesso', 'Concluída' ),
		'fechada'     => array( 'neutro', 'Fechada' ),
		'confirmado'  => array( 'sucesso', 'Confirmado' ),
		'falhado'     => array( 'erro', 'Falhado' ),
		'agendada'    => array( 'info', 'Agendada' ),
		'convocada'   => array( 'aviso', 'Convocada' ),
		'realizada'   => array( 'sucesso', 'Realizada' ),
		'cancelada'   => array( 'neutro', 'Cancelada' ),
		'experiencia' => array( 'info', 'Experiência' ),
		'ativa'       => array( 'sucesso', 'Ativa' ),
		'consulta'    => array( 'aviso', 'Só consulta' ),
		'participado' => array( 'info', 'Participado' ),
		'peritagem'   => array( 'aviso', 'Peritagem' ),
		'aceite'      => array( 'sucesso', 'Aceite' ),
		'recusado'    => array( 'erro', 'Recusado' ),
		'indemnizado' => array( 'sucesso', 'Indemnizado' ),
		'emitida_decl' => array( 'sucesso', 'Emitida' ),
		'digital'     => array( 'info', 'Digital' ),
		'presencial'  => array( 'neutro', 'Papel e balcão' ),
		'hibrido'     => array( 'aviso', 'Híbrido' ),
		'tradicional' => array( 'neutro', 'Tradicional' ),
		'processamento' => array( 'aviso', 'A confirmar' ),
		'email'       => array( 'info', 'Email' ),
		'papel'       => array( 'neutro', 'Papel' ),
		'falhou_envio' => array( 'erro', 'Falhou o envio' ),
		'por_enviar'  => array( 'aviso', 'Por enviar' ),
		'anulado'     => array( 'neutro', 'Anulado' ),
		'fechado'     => array( 'neutro', 'Fechado' ),
		'mensal'      => array( 'neutro', 'Mensal' ),
		'interno'     => array( 'neutro', 'Interno' ),
		'oficial'     => array( 'info', 'Aviso oficial' ),
		'fixado'      => array( 'neutro', 'Fixado no topo' ),
		'nota_interna' => array( 'aviso', 'Nota interna' ),
		'anual'       => array( 'neutro', 'Anual' ),
		'urgente'     => array( 'erro', 'Urgente' ),
		'nova'        => array( 'info', 'Nova' ),
		'suspenso'    => array( 'aviso', 'Suspenso' ),
	);
	list( $tone, $label ) = $map[ $estado ] ?? array( 'neutro', ucfirst( str_replace( '_', ' ', $estado ) ) );
	return '<span class="condu-badge condu-badge--' . esc_attr( $tone ) . '">' . esc_html( $label ) . '</span>';
}

/**
 * Alerta. Tipos: info, sucesso, aviso, erro.
 */
function condu_alert( string $tipo, string $titulo, string $mensagem = '' ): string {
	$icones = array(
		'info'    => 'info',
		'sucesso' => 'sucesso',
		'aviso'   => 'aviso',
		'erro'    => 'erro',
	);
	$role = in_array( $tipo, array( 'erro', 'aviso' ), true ) ? 'alert' : 'status';
	$out  = '<div class="condu-alert condu-alert--' . esc_attr( $tipo ) . '" role="' . $role . '">';
	$out .= '<span class="condu-alert__icon">' . condu_icon( $icones[ $tipo ] ?? 'info', 20 ) . '</span>';
	$out .= '<div class="condu-alert__body"><p class="condu-alert__title">' . esc_html( $titulo ) . '</p>';
	if ( '' !== $mensagem ) {
		$out .= '<p class="condu-alert__text">' . esc_html( $mensagem ) . '</p>';
	}
	return $out . '</div></div>';
}

/**
 * Contador numérico (mensagens por ler, itens por tratar). O número é decorativo
 * e o texto para leitores de ecrã vai num .condu-sr.
 *
 * @param int    $n  Valor; 0 ou menos não mostra nada.
 * @param string $sr Texto para leitores de ecrã, por exemplo "3 por ler".
 */
function condu_count( int $n, string $sr = '' ): string {
	if ( $n <= 0 ) {
		return '';
	}
	return '<span class="condu-count" aria-hidden="true">' . (int) $n . '</span><span class="condu-sr"> (' . esc_html( '' !== $sr ? $sr : (string) $n ) . ')</span>';
}

/**
 * Iniciais de um nome (até duas letras, em maiúsculas), sem Gravatar.
 */
function condu_iniciais( string $nome ): string {
	$partes = preg_split( '/\s+/u', trim( $nome ), -1, PREG_SPLIT_NO_EMPTY );
	if ( ! $partes ) {
		return '?';
	}
	$letras = mb_substr( $partes[0], 0, 1 );
	if ( count( $partes ) > 1 ) {
		$letras .= mb_substr( end( $partes ), 0, 1 );
	}
	return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $letras ) : strtoupper( $letras );
}

/**
 * Avatar com iniciais e tom derivado do nome (contraste com o branco acima de 7:1).
 *
 * @param string $nome  Nome de onde saem as iniciais e o tom.
 * @param array  $o     tamanho (md|sm|lg), letras (1 para só a primeira), classe.
 */
function condu_avatar( string $nome, array $o = array() ): string {
	$o   = wp_parse_args(
		$o,
		array(
			'tamanho' => 'md',
			'letras'  => 2,
			'classe'  => '',
		)
	);
	$ini = condu_iniciais( $nome );
	if ( 1 === (int) $o['letras'] ) {
		$ini = mb_substr( $ini, 0, 1 );
	}
	$h   = 195 + ( abs( crc32( $nome ) ) % 40 );
	$cls = 'condu-avatar' . ( 'md' !== $o['tamanho'] ? ' condu-avatar--' . sanitize_html_class( $o['tamanho'] ) : '' ) . ( $o['classe'] ? ' ' . $o['classe'] : '' );
	return '<span class="' . esc_attr( $cls ) . '" aria-hidden="true" style="--h: ' . (int) $h . '">' . esc_html( $ini ) . '</span>';
}

/**
 * Avatar de um condomínio: a imagem do condomínio, se existir, ou as iniciais
 * do nome com o tom de condu_avatar(). É decorativo (alt vazio): o nome aparece
 * sempre ao lado.
 *
 * @param object $cond Linha da tabela condominios (precisa de nome e imagem).
 * @param array  $o    As mesmas opções de condu_avatar().
 */
function condu_avatar_condominio( object $cond, array $o = array() ): string {
	$url = \Condu\Condominios::imagem_url( $cond );
	if ( '' === $url ) {
		return condu_avatar( (string) $cond->nome, $o );
	}
	$tam = (string) ( $o['tamanho'] ?? 'md' );
	$px  = array( 'sm' => 32, 'md' => 44, 'lg' => 56 );
	$lad = $px[ $tam ] ?? 44;
	$cls = 'condu-avatar condu-avatar--img' . ( 'md' !== $tam ? ' condu-avatar--' . sanitize_html_class( $tam ) : '' ) . ( ! empty( $o['classe'] ) ? ' ' . $o['classe'] : '' );
	return '<img class="' . esc_attr( $cls ) . '" src="' . esc_url( $url ) . '" alt="" width="' . $lad . '" height="' . $lad . '" decoding="async">';
}

/**
 * Avatar de um utilizador, sem Gravatar.
 *
 * Usa a imagem gravada na meta de utilizador 'condu_avatar' (array com 'url' e
 * 'file'); sem imagem, mostra as iniciais do nome de apresentação. É decorativo:
 * o nome aparece sempre ao lado, por isso a imagem tem alt vazio.
 *
 * @param int $user_id Utilizador (0 para o atual).
 * @param int $tam     Largura e altura em píxeis.
 */
function condu_avatar_utilizador( int $user_id = 0, int $tam = 32 ): string {
	$user_id = $user_id ?: get_current_user_id();
	$tam     = max( 16, min( 256, $tam ) );
	$u       = $user_id ? get_userdata( $user_id ) : false;
	$meta    = $user_id ? get_user_meta( $user_id, 'condu_avatar', true ) : '';
	if ( is_array( $meta ) && ! empty( $meta['url'] ) ) {
		return '<img class="condu-user__avatar condu-user__avatar--img" src="' . esc_url( (string) $meta['url'] ) . '" alt="" width="' . $tam . '" height="' . $tam . '" style="--tam: ' . $tam . 'px" decoding="async">';
	}
	$nome = $u ? (string) $u->display_name : '';
	return '<span class="condu-user__avatar" aria-hidden="true" style="--tam: ' . $tam . 'px">' . esc_html( condu_iniciais( $nome ) ) . '</span>';
}

/**
 * Carrega de uma vez os utilizadores e as suas metas (nome, imagem de perfil)
 * antes de uma lista com autores, para condu_avatar_utilizador() e
 * Frontend::user_name() não fazerem duas consultas por autor. Chama-se uma
 * vez antes de cada lista.
 *
 * @param int[] $ids IDs de utilizador (os repetidos e os zeros são ignorados).
 */
function condu_preparar_utilizadores( array $ids ): void {
	$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ), static fn( $i ) => $i > 0 ) ) );
	if ( $ids && function_exists( 'cache_users' ) ) {
		cache_users( $ids );
	}
}

/**
 * Citação da mensagem, nota ou comentário a que uma linha responde: o nome do
 * autor e um excerto, com ligação para a original na página. Sem faixa
 * lateral (fundo subtil e borda fina, em .condu-citacao).
 *
 * @param object|null $original  Linha citada, ou null se quem vê não a pode ver.
 * @param string      $tipo      mensagem, nota ou comentario (âncoras m-, n-, k-).
 * @param string      $col_autor Coluna do autor na linha citada.
 * @param string      $url       Página da original, sem fragmento (vazio: a atual).
 */
function condu_citacao( ?object $original, string $tipo = 'mensagem', string $col_autor = 'de_user_id', string $url = '' ): string {
	$tipos = array(
		'mensagem'   => array( 'm', 'Mensagem apagada', 'Mensagem indisponível', '' ),
		'nota'       => array( 'n', 'Nota apagada', 'Nota indisponível', '' ),
		'comentario' => array( 'k', 'Comentário apagado', 'Comentário indisponível', 'Comentário removido' ),
	);
	list( $prefixo, $apagada, $indisponivel, $removida ) = $tipos[ $tipo ] ?? $tipos['mensagem'];
	$sr = '<span class="condu-sr">Em resposta a </span>';
	// Um comentário removido pela empresa (moderação) já não está na página:
	// sem o nome do autor nem ligação, como uma original indisponível.
	if ( $original && ! empty( $original->removido ) && '' !== $removida ) {
		$indisponivel = $removida;
		$original     = null;
	}
	if ( ! $original ) {
		return '<p class="condu-citacao condu-citacao--indisponivel">' . $sr . '<span class="condu-citacao__texto condu-apagada">' . esc_html( $indisponivel ) . '</span></p>';
	}
	if ( ! empty( $original->apagado_em ) ) {
		$texto = '<span class="condu-citacao__texto condu-apagada">' . esc_html( $apagada ) . '</span>';
	} else {
		$excerto = (string) $original->texto;
		if ( 'nota' === $tipo ) {
			// As linhas «Anexo: documento #N» levam o ID interno do documento.
			$excerto = \Condu\Ocorrencias::sem_anexos( $excerto );
			if ( '' === $excerto ) {
				$excerto = 'Anexo';
			}
		}
		$texto = '<span class="condu-citacao__texto">' . esc_html( wp_html_excerpt( $excerto, 140, '…' ) ) . '</span>';
	}
	$autor = \Condu\Frontend::user_name( (int) ( $original->$col_autor ?? 0 ) );
	$href  = preg_replace( '/#.*$/', '', $url ) . '#' . $prefixo . '-' . (int) $original->id;
	return '<a class="condu-citacao" href="' . esc_url( $href ) . '">' . $sr . '<span class="condu-citacao__autor">' . esc_html( $autor ) . '</span>' . $texto . '</a>';
}

/**
 * Selo ao lado do nome de quem escreve em nome da empresa gestora do
 * condomínio (titular ou funcionário) ou da plataforma CONDU, para quem lê
 * saber que a mensagem é mesmo da empresa (Access::organizacao()). Vazio para
 * os condóminos.
 *
 * @param string $nome Nome mostrado ao lado: se for o próprio nome da empresa,
 *                     o selo diz só «Empresa gestora», para não o repetir.
 */
function condu_selo( int $user_id, int $condominio_id, string $nome = '' ): string {
	$org = \Condu\Access::organizacao( $user_id, $condominio_id );
	if ( ! $org ) {
		return '';
	}
	if ( 'plataforma' === $org['tipo'] ) {
		$texto  = 'CONDU';
		$sr     = 'Equipa da plataforma ';
		$titulo = 'Equipa da plataforma CONDU';
	} else {
		$igual  = '' !== $nome && 0 === strcasecmp( trim( $nome ), trim( $org['nome'] ) );
		$texto  = $igual ? 'Empresa gestora' : $org['nome'];
		$sr     = $igual ? '' : 'Empresa gestora: ';
		$titulo = 'Escreve em nome de ' . $org['nome'] . ', a empresa que gere este condomínio';
	}
	return '<span class="condu-selo condu-selo--' . esc_attr( $org['tipo'] ) . '" title="' . esc_attr( $titulo ) . '">' . condu_icon( 'escudo', 14 ) . ( '' !== $sr ? '<span class="condu-sr">' . esc_html( $sr ) . '</span>' : '' ) . esc_html( $texto ) . '</span>';
}

/**
 * Atributos para abrir um documento na janela de pré-visualização (lightbox
 * do condu.js), sem sair da página. Vazio nos tipos que só se descarregam.
 *
 * @param string $grupo Galeria: as imagens do mesmo grupo navegam-se com as setas.
 */
function condu_atributos_previsao( object $doc, string $grupo = '' ): string {
	$tipo = \Condu\Documentos::previsao( $doc );
	if ( '' === $tipo ) {
		return '';
	}
	return ' data-condu-ver="' . esc_attr( $tipo ) . '" data-condu-titulo="' . esc_attr( (string) $doc->titulo ) . '" data-condu-descarregar="' . esc_url( \Condu\Documentos::url( (int) $doc->id, 'descarregar' ) ) . '"' . ( '' !== $grupo ? ' data-condu-galeria="' . esc_attr( $grupo ) . '"' : '' );
}

/**
 * Ligação de texto para um documento, que abre na pré-visualização quando o
 * tipo o permite. O documento já tem de ter passado por pode_abrir().
 */
function condu_ligacao_documento( object $doc, string $texto = '', string $grupo = '' ): string {
	$texto = '' !== $texto ? $texto : (string) $doc->titulo;
	return '<a href="' . esc_url( \Condu\Documentos::url( (int) $doc->id ) ) . '"' . condu_atributos_previsao( $doc, $grupo ) . '>' . esc_html( $texto ) . '</a>';
}

/**
 * Anexo com miniatura: a imagem reduzida (Documentos::url( id, 'mini' )), a
 * primeira página dos PDF (desenhada no browser pelo pdf.js, em
 * data-condu-pdf) ou um ícone com a extensão. O clique abre a pré-visualização
 * sem mudar de página; os outros tipos descarregam-se. O documento já tem de
 * ter passado por pode_abrir().
 *
 * @param string $grupo Galeria da pré-visualização (por exemplo, ocorrencia-12).
 */
function condu_anexo( object $doc, string $grupo = '' ): string {
	$id    = (int) $doc->id;
	$tipo  = \Condu\Documentos::previsao( $doc );
	$ext   = strtoupper( (string) pathinfo( (string) $doc->ficheiro, PATHINFO_EXTENSION ) );
	$ext   = 'JPEG' === $ext ? 'JPG' : $ext;
	$info  = trim( $ext . ( (int) $doc->tamanho > 0 ? ' · ' . size_format( (int) $doc->tamanho, (int) $doc->tamanho >= MB_IN_BYTES ? 1 : 0 ) : '' ), ' ·' );
	$icone = '<span class="condu-anexo__icone" aria-hidden="true">' . condu_icon( 'documento', 28 ) . '<span>' . esc_html( $ext ?: 'DOC' ) . '</span></span>';
	if ( 'imagem' === $tipo ) {
		$previa = '<img src="' . esc_url( \Condu\Documentos::url( $id, 'mini' ) ) . '" alt="" loading="lazy" decoding="async">';
	} elseif ( 'pdf' === $tipo ) {
		$previa = $icone . '<span class="condu-anexo__pdf" data-condu-pdf="' . esc_url( \Condu\Documentos::url( $id ) ) . '"></span>';
	} else {
		$previa = $icone;
	}
	$href = \Condu\Documentos::url( $id, '' === $tipo ? 'descarregar' : '' );
	return '<a class="condu-anexo condu-anexo--' . esc_attr( $tipo ?: 'ficheiro' ) . '" href="' . esc_url( $href ) . '"' . condu_atributos_previsao( $doc, $grupo ) . '>'
		. '<span class="condu-anexo__previa">' . $previa . '</span>'
		. '<span class="condu-anexo__texto"><span class="condu-anexo__nome">' . esc_html( (string) $doc->titulo ) . '</span>'
		. '<span class="condu-anexo__info">' . esc_html( $info ) . ( '' === $tipo ? '<span class="condu-sr">, descarregar</span>' : '' ) . '</span></span>'
		. '</a>';
}

/**
 * Estado vazio ilustrado.
 *
 * @param string $titulo     Frase principal.
 * @param string $texto      Explicação opcional.
 * @param string $ilustracao predio, mensagens, documentos, calendario, ocorrencias, quotas, mural.
 * @param string $acao       HTML já escapado (por exemplo, de condu_button()).
 * @param bool   $compacto   Versão mais baixa, para tabelas e colunas laterais.
 */
function condu_empty( string $titulo, string $texto = '', string $ilustracao = 'predio', string $acao = '', bool $compacto = false ): string {
	$out  = '<div class="condu-empty-state' . ( $compacto ? ' condu-empty-state--compacto' : '' ) . '">';
	$out .= condu_template( 'partials/ilustracao', array( 'nome' => $ilustracao ) );
	$out .= '<p class="condu-empty-state__title">' . esc_html( $titulo ) . '</p>';
	if ( '' !== $texto ) {
		$out .= '<p class="condu-empty-state__text">' . esc_html( $texto ) . '</p>';
	}
	if ( '' !== $acao ) {
		$out .= '<div class="condu-actions">' . $acao . '</div>';
	}
	return $out . '</div>';
}

/**
 * Campo de formulário com rótulo e ajuda.
 *
 * Depois de um erro de validação (ver condu_form_antigo()), os campos do
 * formulário recusado voltam com o que foi escrito, mesmo quando 'value' traz
 * dados da base de dados; os campos dos outros formulários não mudam. Os
 * campos de ficheiro, de palavra-passe e desativados nunca são repostos. O
 * campo indicado como errado recebe aria-invalid e a mensagem por baixo.
 *
 * @param array $args name, label, type, value, help, required, options (select), attrs,
 *                    sufixo (texto curto depois do campo, por exemplo € ou %; aria-hidden,
 *                    porque o rótulo já diz a unidade), largo (ocupa a linha toda da grelha) e
 *                    label_html (rótulo com HTML já escapado, por exemplo com ligações).
 */
function condu_field( array $args ): string {
	static $n = 0;
	$a    = wp_parse_args(
		$args,
		array(
			'name'       => '',
			'label'      => '',
			'type'       => 'text',
			'value'      => '',
			'help'       => '',
			'required'   => false,
			'options'    => array(),
			'attrs'      => array(),
			'sufixo'     => '',
			'largo'      => false,
			'label_html' => '',
		)
	);
	// Rótulo com HTML já escapado (por exemplo, ligações), em vez do texto simples.
	$rotulo = '' !== (string) $a['label_html'] ? (string) $a['label_html'] : esc_html( $a['label'] );
	// Contador por pedido: ids únicos mesmo com o mesmo nome repetido na página.
	$id = 'condu-' . sanitize_html_class( str_replace( array( '[', ']' ), '-', (string) $a['name'] ) ) . '-' . ( ++$n );

	// Valor escrito antes do erro, só nos campos do formulário recusado.
	$antigo  = condu_form_antigo();
	$no_erro = $antigo && condu_form_escopo() === $antigo['form'] && '' !== (string) $a['name'];
	if ( $no_erro && ! in_array( $a['type'], array( 'file', 'password' ), true ) && ! isset( $a['attrs']['disabled'] ) ) {
		$valor = condu_form_procurar( (array) $antigo['campos'], (string) $a['name'] );
		if ( 'checkbox' === $a['type'] ) {
			// Uma caixa desmarcada não segue no envio: ausente quer dizer desmarcada.
			$a['value'] = null !== $valor && '' !== $valor;
		} elseif ( null !== $valor && ! is_array( $valor ) ) {
			$a['value'] = $valor;
		}
	}
	$errado = $no_erro && '' !== (string) $antigo['campo'] && (string) $antigo['campo'] === (string) $a['name'];

	$cls  = 'condu-field' . ( $a['largo'] ? ' condu-field--largo' : '' ) . ( $errado ? ' condu-field--erro' : '' );
	$req  = $a['required'] ? ' required' : '';
	$attr = '';
	foreach ( $a['attrs'] as $k => $v ) {
		$attr .= ' ' . esc_attr( $k ) . '="' . esc_attr( (string) $v ) . '"';
	}
	$help_id = $a['help'] ? $id . '-ajuda' : '';
	$erro_id = $errado ? $id . '-erro' : '';
	$ids     = trim( $erro_id . ' ' . $help_id );
	$desc    = '' !== $ids ? ' aria-describedby="' . esc_attr( $ids ) . '"' : '';
	if ( $errado ) {
		$desc .= ' aria-invalid="true"';
	}
	$erro = $errado ? '<p class="condu-field__erro" id="' . esc_attr( $erro_id ) . '">' . condu_icon( 'erro', 16 ) . '<span>' . esc_html( (string) $antigo['msg'] ) . '</span></p>' : '';

	if ( 'checkbox' === $a['type'] ) {
		$out  = '<div class="' . esc_attr( $cls ) . ' condu-field--check"><label for="' . esc_attr( $id ) . '">';
		$out .= '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $a['name'] ) . '" value="1"' . checked( (bool) $a['value'], true, false ) . $req . $attr . $desc . '> ';
		$out .= $rotulo . '</label>' . $erro;
		if ( $a['help'] ) {
			$out .= '<p class="condu-field__help" id="' . esc_attr( $help_id ) . '">' . esc_html( $a['help'] ) . '</p>';
		}
		return $out . '</div>';
	}

	$out = '<div class="' . esc_attr( $cls ) . '"><label class="condu-field__label" for="' . esc_attr( $id ) . '">' . $rotulo . ( $a['required'] ? ' <span aria-hidden="true">*</span>' : '' ) . '</label>';
	if ( 'select' === $a['type'] ) {
		$out .= '<select class="condu-field__control" id="' . esc_attr( $id ) . '" name="' . esc_attr( $a['name'] ) . '"' . $req . $attr . $desc . '>';
		foreach ( $a['options'] as $val => $label ) {
			$out .= '<option value="' . esc_attr( (string) $val ) . '"' . selected( (string) $a['value'], (string) $val, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$out .= '</select>';
	} elseif ( 'textarea' === $a['type'] ) {
		$out .= '<textarea class="condu-field__control" id="' . esc_attr( $id ) . '" name="' . esc_attr( $a['name'] ) . '" rows="4"' . $req . $attr . $desc . '>' . esc_textarea( (string) $a['value'] ) . '</textarea>';
	} else {
		$control = '<input class="condu-field__control" type="' . esc_attr( $a['type'] ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $a['name'] ) . '" value="' . esc_attr( (string) $a['value'] ) . '"' . $req . $attr . $desc . '>';
		if ( '' !== (string) $a['sufixo'] && 'file' !== $a['type'] ) {
			$control = '<div class="condu-field__wrap">' . $control . '<span class="condu-field__affix" aria-hidden="true">' . esc_html( (string) $a['sufixo'] ) . '</span></div>';
		}
		$out .= $control;
	}
	$out .= $erro;
	if ( $a['help'] ) {
		$out .= '<p class="condu-field__help" id="' . esc_attr( $help_id ) . '">' . esc_html( $a['help'] ) . '</p>';
	}
	return $out . '</div>';
}

/**
 * Abre um formulário do plugin.
 *
 * O formulário recusado no pedido anterior (mesma ação e mesmos campos
 * ocultos) recebe o id da âncora do regresso e data-condu-erro, que o condu.js
 * usa para abrir o <details> à volta e pôr o foco no campo errado. Quando o
 * erro não aponta um campo, a mensagem aparece também no topo do formulário.
 */
function condu_form_open( string $action, array $extra = array(), bool $files = false ): string {
	$chave  = condu_form_chave( $action, $extra );
	$antigo = condu_form_antigo();
	$falhou = $antigo && $antigo['form'] === $chave;
	$html   = '<form class="condu-form" method="post" action="' . esc_url( condu_action_url() ) . '"' . ( $files ? ' enctype="multipart/form-data"' : '' );
	if ( $falhou ) {
		$html .= ' id="' . esc_attr( 'condu-f-' . $chave ) . '" data-condu-erro';
	}
	$html .= '>' . condu_form_fields( $action, $extra );
	if ( $falhou && '' === (string) $antigo['campo'] && '' !== (string) $antigo['msg'] ) {
		$html .= '<p class="condu-form__erro" id="' . esc_attr( 'condu-f-' . $chave . '-erro' ) . '" tabindex="-1">' . condu_icon( 'erro', 20 ) . '<span>' . esc_html( (string) $antigo['msg'] ) . '</span></p>';
	}
	return $html;
}

/**
 * Fecha um formulário aberto com condu_form_open() e termina a reposição dos
 * valores do formulário recusado, para que os campos que vêm a seguir, fora
 * dele, fiquem como estão.
 */
function condu_form_close(): string {
	condu_form_escopo( '' );
	return '</form>';
}

/**
 * Identificador de um formulário na página: a ação e os campos ocultos (por
 * exemplo, o condomínio e a fração). Distingue os vários formulários com a
 * mesma ação, como a edição de cada fração.
 */
function condu_form_chave( string $action, array $extra = array() ): string {
	return substr( md5( $action . '|' . wp_json_encode( array_map( 'strval', $extra ) ) ), 0, 12 );
}

/**
 * Formulário a que pertencem os campos escritos a seguir (a chave do último
 * condu_form_open()). Sem argumento, devolve a chave atual.
 */
function condu_form_escopo( ?string $chave = null ): string {
	static $atual = '';
	if ( null !== $chave ) {
		$atual = $chave;
	}
	return $atual;
}

/**
 * Diz se o formulário com esta ação e estes campos ocultos foi o recusado no
 * pedido anterior. Serve para abrir no servidor o <details> que o contém.
 */
function condu_form_falhou( string $action, array $extra = array() ): bool {
	$antigo = condu_form_antigo();
	return $antigo && condu_form_chave( $action, $extra ) === $antigo['form'];
}

/**
 * Dados do formulário recusado no pedido anterior, guardados por
 * Actions::back() num transiente de 5 minutos (parâmetro condu_old no URL):
 * form (chave), acao, campos (já sanitizados, sem palavras-passe), campo (o
 * campo errado, quando se sabe) e msg. Só os lê o mesmo utilizador (ou, sem
 * sessão, o mesmo endereço IP), e só uma vez.
 */
function condu_form_antigo(): ?array {
	static $dados = false;
	if ( false !== $dados ) {
		return $dados;
	}
	$dados = null;
	$id    = isset( $_GET['condu_old'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['condu_old'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( '' === $id || strlen( $id ) > 40 ) {
		return $dados;
	}
	$d = get_transient( 'condu_old_' . $id );
	if ( is_array( $d ) && isset( $d['quem'] ) && condu_form_quem() === $d['quem'] ) {
		delete_transient( 'condu_old_' . $id );
		$dados = wp_parse_args(
			$d,
			array(
				'form'   => '',
				'acao'   => '',
				'campos' => array(),
				'campo'  => '',
				'msg'    => '',
			)
		);
	}
	return $dados;
}

/**
 * Dono dos dados guardados de um formulário: o utilizador com sessão ou, sem
 * sessão (registo de empresa), um resumo do endereço IP.
 */
function condu_form_quem(): string {
	$uid = get_current_user_id();
	if ( $uid ) {
		return 'u' . $uid;
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return 'ip' . substr( wp_hash( $ip ), 0, 16 );
}

/**
 * Valor de um campo nos dados guardados, também para nomes com parênteses
 * retos (por exemplo, linhas[3][valor]). Devolve null quando não existe.
 *
 * @param array  $campos Campos guardados.
 * @param string $name   Nome do campo.
 * @return mixed
 */
function condu_form_procurar( array $campos, string $name ) {
	if ( ! preg_match( '/^([^\[\]]+)((?:\[[^\[\]]+\])*)$/', $name, $m ) ) {
		return null;
	}
	$caminho = array( $m[1] );
	if ( '' !== $m[2] && preg_match_all( '/\[([^\[\]]+)\]/', $m[2], $mm ) ) {
		$caminho = array_merge( $caminho, $mm[1] );
	}
	$v = $campos;
	foreach ( $caminho as $k ) {
		if ( ! is_array( $v ) || ! array_key_exists( $k, $v ) ) {
			return null;
		}
		$v = $v[ $k ];
	}
	return $v;
}

/**
 * Acrescenta a um URL uma mensagem para mostrar depois do redirecionamento.
 *
 * O texto nunca viaja no endereço: fica num transiente de curta duração, ligado
 * ao utilizador, e o URL leva só um identificador aleatório. Assim ninguém pode
 * fabricar uma ligação que mostre um aviso falso com o aspeto do CONDU.
 */
function condu_flash_url( string $url, string $msg, string $tipo = 'sucesso' ): string {
	$tipo = in_array( $tipo, array( 'sucesso', 'erro', 'aviso', 'info' ), true ) ? $tipo : 'info';
	$id   = wp_generate_password( 20, false );
	set_transient(
		'condu_flash_' . $id,
		array(
			'msg'  => $msg,
			'tipo' => $tipo,
			'user' => get_current_user_id(),
		),
		5 * MINUTE_IN_SECONDS
	);
	return add_query_arg( 'condu_flash', $id, remove_query_arg( array( 'condu_msg', 'condu_tipo', 'condu_flash' ), $url ) );
}

/**
 * Mostra a mensagem guardada por condu_flash_url() e apaga-a, para não se repetir
 * ao atualizar a página. Mensagens de outro utilizador são ignoradas.
 */
function condu_flash(): string {
	$id = isset( $_GET['condu_flash'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['condu_flash'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	if ( '' === $id || strlen( $id ) > 40 ) {
		return '';
	}
	$dados = get_transient( 'condu_flash_' . $id );
	if ( ! is_array( $dados ) || (int) $dados['user'] !== get_current_user_id() ) {
		return '';
	}
	delete_transient( 'condu_flash_' . $id );
	$tit = array(
		'sucesso' => 'Feito',
		'erro'    => 'Não foi possível concluir',
		'aviso'   => 'Atenção',
		'info'    => 'Informação',
	);
	return condu_alert( $dados['tipo'], $tit[ $dados['tipo'] ] ?? 'Informação', (string) $dados['msg'] );
}

/**
 * Carrega um template da pasta templates/.
 */
function condu_template( string $name, array $vars = array() ): string {
	$file = CONDU_DIR . 'templates/' . $name . '.php';
	if ( ! is_readable( $file ) ) {
		return '';
	}
	extract( $vars, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
	ob_start();
	include $file;
	return (string) ob_get_clean();
}
