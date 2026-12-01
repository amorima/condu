<?php
/**
 * Ilustração dos estados vazios: um prédio com um acento que muda com o contexto.
 * As cores vêm do CSS (.condu-illu__*), para acompanharem os tokens.
 *
 * @package Condu
 * @var string $nome predio, mensagens, documentos, calendario, ocorrencias, quotas, mural.
 */

defined( 'ABSPATH' ) || exit;

$illu = isset( $nome ) ? (string) $nome : 'predio';
$illu = in_array( $illu, array( 'predio', 'mensagens', 'documentos', 'calendario', 'ocorrencias', 'quotas', 'mural' ), true ) ? $illu : 'predio';
?>
<svg class="condu-illu condu-illu--<?php echo esc_attr( $illu ); ?>" viewBox="0 0 160 120" width="140" height="105" aria-hidden="true" focusable="false">
	<ellipse cx="80" cy="110" rx="62" ry="6" class="condu-illu__sombra"/>
	<rect x="40" y="22" width="56" height="88" rx="6" class="condu-illu__base"/>
	<rect x="96" y="52" width="30" height="58" rx="4" class="condu-illu__claro"/>
	<g class="condu-illu__janela">
		<rect x="50" y="34" width="12" height="12" rx="2"/>
		<rect x="74" y="34" width="12" height="12" rx="2"/>
		<rect x="50" y="56" width="12" height="12" rx="2"/>
		<rect x="74" y="56" width="12" height="12" rx="2"/>
		<rect x="104" y="62" width="14" height="10" rx="2"/>
		<rect x="104" y="80" width="14" height="10" rx="2"/>
	</g>
	<rect x="62" y="86" width="14" height="24" rx="2" class="condu-illu__porta"/>
	<?php if ( 'mensagens' === $illu ) : ?>
		<rect x="104" y="14" width="40" height="26" rx="8" class="condu-illu__acento"/>
		<path d="M114 40l-4 8 10-8" class="condu-illu__acento"/>
		<path d="M114 25h20M114 31h12" class="condu-illu__traco"/>
	<?php elseif ( 'documentos' === $illu ) : ?>
		<path d="M110 12h20l10 10v24h-30z" class="condu-illu__acento"/>
		<path d="M116 30h18M116 36h12" class="condu-illu__traco"/>
	<?php elseif ( 'calendario' === $illu ) : ?>
		<rect x="108" y="14" width="34" height="30" rx="5" class="condu-illu__acento"/>
		<path d="M108 24h34M116 10v8M134 10v8" class="condu-illu__traco"/>
		<path d="M118 34l4 4 8-8" class="condu-illu__traco"/>
	<?php elseif ( 'ocorrencias' === $illu ) : ?>
		<circle cx="126" cy="28" r="15" class="condu-illu__acento"/>
		<path d="M120 34l10-10M126 22a4 4 0 0 1 6 6" class="condu-illu__traco"/>
	<?php elseif ( 'quotas' === $illu ) : ?>
		<circle cx="126" cy="28" r="15" class="condu-illu__acento"/>
		<path d="M131 21a7 7 0 1 0 0 14M118 26h10M118 30h8" class="condu-illu__traco"/>
	<?php elseif ( 'mural' === $illu ) : ?>
		<path d="M108 22l26-8v28l-26-8z" class="condu-illu__acento"/>
		<path d="M140 22v12" class="condu-illu__traco"/>
	<?php else : ?>
		<circle cx="126" cy="28" r="13" class="condu-illu__acento"/>
		<path d="M126 21v14M119 28h14" class="condu-illu__traco"/>
	<?php endif; ?>
</svg>
