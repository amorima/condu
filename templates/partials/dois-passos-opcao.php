<?php
/**
 * Opção de ativar a verificação em dois passos logo a seguir ao registo, à
 * confirmação do registo ou à aceitação do convite. Depois de criada a conta,
 * a pessoa segue para o perfil com o código QR à vista (Actions). Só aparece
 * quando o Wordfence aceita a verificação para o papel da conta.
 *
 * @package Condu
 * @var string $papel Papel da conta ainda por criar (vazio: a conta já existe e foi verificada por quem inclui).
 */

defined( 'ABSPATH' ) || exit;

$papel = isset( $papel ) ? (string) $papel : '';
if ( '' !== $papel && ! \Condu\Dois_Passos::papel_aceita( $papel ) ) {
	return;
}
echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	array(
		'name'  => 'dois_passos',
		'label' => 'Ativar a verificação em dois passos a seguir',
		'type'  => 'checkbox',
		'help'  => 'Precisa de uma app de autenticação no telemóvel, como o Google Authenticator ou o Microsoft Authenticator. A entrada passa a pedir o código da app em vez do código por email.',
	)
);
