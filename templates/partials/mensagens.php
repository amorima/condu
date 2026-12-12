<?php
/**
 * Mensagens privadas em conversas por pessoa: a lista de conversas e o fio da
 * conversa aberta (parâmetro com), em balões. Cada mensagem pode ser citada
 * numa resposta (parâmetro responder) e o autor edita-a ou apaga-a nos
 * primeiros minutos (Comunicacao::PRAZO). O servidor verifica tudo outra vez.
 *
 * Entre vizinhos, só aparece quem autorizou a partilha de contactos (RN22).
 *
 * @package Condu
 * @var int $cid
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$cid   = (int) $cid;
$eu    = get_current_user_id();
$dest  = Comunicacao::destinatarios( $cid );
$convs = Comunicacao::conversas( $cid );
$com   = isset( $_GET['com'] ) ? absint( $_GET['com'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$antes = isset( $_GET['antes'] ) ? absint( $_GET['antes'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$resp  = isset( $_GET['responder'] ) ? absint( $_GET['responder'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$outros = array();
foreach ( $convs as $cv ) {
	$outros[ $cv->outro ] = $cv;
}

// Uma conversa só abre com quem já houve mensagens ou a quem se pode escrever:
// um ID qualquer no endereço não mostra o nome de ninguém.
$fio = array(
	'mensagens' => array(),
	'mais'      => false,
);
if ( $com ) {
	$fio = Comunicacao::fio( $cid, $com, $antes );
	if ( ! $fio['mensagens'] && ! isset( $outros[ $com ] ) && ! Comunicacao::pode_conversar( $cid, $com ) ) {
		$com = 0;
	}
}
$msgs      = $fio['mensagens'];
$originais = Comunicacao::originais( 'mensagens', $msgs );
$participa = Access::pode_participar( $cid, 'comunicacao' );
$escreve   = $com && $participa && Comunicacao::pode_conversar( $cid, $com );
$original  = ( $escreve && $resp ) ? Comunicacao::mensagem_da_conversa( $resp, $cid, $com ) : null;

condu_preparar_utilizadores( array_merge( array_keys( $dest ), array_keys( $outros ), array( $com ), wp_list_pluck( $originais, 'de_user_id' ) ) );

// O fio fica lido depois de o ler: o selo «Nova» ainda aparece nesta visita.
if ( $com ) {
	Comunicacao::marcar_lidas( $cid, $com );
	if ( isset( $outros[ $com ] ) ) {
		$outros[ $com ]->por_ler = 0;
	}
}

$base = condu_url(
	array(
		'vista' => 'mensagens',
		'c'     => $cid,
	)
);
$url_com     = static fn( int $uid ): string => add_query_arg( 'com', $uid, $base );
$rotulo      = static fn( int $uid ): string => $dest[ $uid ] ?? Frontend::user_name( $uid );
// Selo da empresa gestora (ou do CONDU) ao lado do nome, calculado no servidor.
$selo        = static fn( int $uid ): string => condu_selo( $uid, $cid, $rotulo( $uid ) );
$da_conversa = static function ( ?object $o ) use ( $cid, $eu, $com ): ?object {
	if ( ! $o || (int) $o->condominio_id !== $cid ) {
		return null;
	}
	$par = array( (int) $o->de_user_id, (int) $o->para_user_id );
	return in_array( $eu, $par, true ) && in_array( $com, $par, true ) ? $o : null;
};
$novas = array_diff_key( $dest, $outros );
// Endereço da original de uma citação: a página atual, se estiver no fio
// carregado, ou a página do fio que acaba nela (antes = ID + 1).
$no_fio   = array_flip( array_map( 'intval', wp_list_pluck( $msgs, 'id' ) ) );
$url_orig = static function ( int $id ) use ( $no_fio, $url_com, $com ): string {
	return isset( $no_fio[ $id ] ) ? '' : add_query_arg( 'antes', $id + 1, $url_com( $com ) );
};
?>
<div class="condu-mensagens<?php echo $com ? ' condu-mensagens--aberta' : ''; ?>">
	<section class="condu-card condu-mensagens__lista" aria-labelledby="condu-conversas-titulo">
		<h2 class="condu-h5" id="condu-conversas-titulo"><?php echo condu_icon( 'mensagem', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Conversas</h2>
		<?php if ( ! $convs ) : ?>
			<?php echo condu_empty( 'Ainda sem conversas.', $novas && $participa ? 'Comece uma conversa nova.' : '', 'mensagens', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php else : ?>
			<ul class="condu-conversas">
				<?php foreach ( $convs as $cv ) : ?>
					<?php
					$u      = $cv->ultima;
					$minha  = (int) $u->de_user_id === $eu;
					$atual  = $cv->outro === $com;
					$resumo = ! empty( $u->apagado_em ) ? '' : wp_html_excerpt( (string) $u->texto, 90, '…' );
					?>
					<li>
						<a class="condu-conversa<?php echo $cv->por_ler ? ' condu-conversa--por-ler' : ''; ?>" href="<?php echo esc_url( $url_com( $cv->outro ) ); ?>"<?php echo $atual ? ' aria-current="page"' : ''; ?>>
							<?php echo condu_avatar_utilizador( $cv->outro, 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="condu-conversa__corpo">
								<span class="condu-conversa__topo">
									<span class="condu-conversa__nome"><span class="condu-conversa__texto"><?php echo esc_html( $rotulo( $cv->outro ) ); ?></span><?php echo $selo( $cv->outro ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									<time class="condu-conversa__data" datetime="<?php echo esc_attr( $u->criado_em ); ?>"><?php echo esc_html( condu_date( $u->criado_em ) ); ?></time>
								</span>
								<span class="condu-conversa__excerto">
									<?php echo $minha ? 'Você: ' : ''; ?>
									<?php if ( '' === $resumo ) : ?>
										<span class="condu-apagada">Mensagem apagada</span>
									<?php else : ?>
										<?php echo esc_html( $resumo ); ?>
									<?php endif; ?>
								</span>
							</span>
							<?php echo condu_count( $cv->por_ler, $cv->por_ler . ' por ler' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( $participa && $novas ) : ?>
			<details class="condu-disclosure condu-disclosure--inline condu-mensagens__nova"<?php echo $convs ? '' : ' open'; ?>>
				<summary><?php echo condu_icon( 'mais', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Nova conversa</summary>
				<ul class="condu-conversas condu-conversas--novas">
					<?php foreach ( $novas as $uid => $nome ) : ?>
						<li>
							<a class="condu-conversa" href="<?php echo esc_url( $url_com( (int) $uid ) . '#resposta' ); ?>"<?php echo (int) $uid === $com ? ' aria-current="page"' : ''; ?>>
								<?php echo condu_avatar_utilizador( (int) $uid, 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span class="condu-conversa__corpo"><span class="condu-conversa__nome"><span class="condu-conversa__texto"><?php echo esc_html( $nome ); ?></span><?php echo $selo( (int) $uid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="condu-small condu-muted">Entre vizinhos, só aparece quem autorizou a partilha de contactos.</p>
			</details>
		<?php elseif ( ! $participa ) : ?>
			<p class="condu-small condu-muted"><?php echo esc_html( Access::pode_escrever( $cid ) ? 'A sua conta pode ler as mensagens, mas não enviar.' : 'A conta está em modo de consulta. Pode ler, mas não escrever.' ); ?></p>
		<?php elseif ( ! $dest && ! $convs ) : ?>
			<p class="condu-small condu-muted">Ainda não há ninguém a quem escrever neste condomínio.</p>
		<?php endif; ?>
	</section>

	<section class="condu-card condu-mensagens__fio" aria-labelledby="condu-fio-titulo">
		<?php if ( ! $com ) : ?>
			<h2 class="condu-sr" id="condu-fio-titulo">Conversa</h2>
			<?php echo condu_empty( 'Escolha uma conversa', 'Abra uma conversa da lista ou comece uma nova.', 'mensagens' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php else : ?>
			<div class="condu-mensagens__cabeca">
				<a class="condu-mensagens__voltar" href="<?php echo esc_url( $base ); ?>"><?php echo condu_icon( 'seta-esquerda', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Voltar às conversas</a>
				<div class="condu-user">
					<?php echo condu_avatar_utilizador( $com, 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<h2 class="condu-h5" id="condu-fio-titulo"><?php echo esc_html( $rotulo( $com ) ); ?></h2>
					<?php echo $selo( $com ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>

			<?php if ( $fio['mais'] && $msgs ) : ?>
				<p class="condu-fio__mais"><a href="<?php echo esc_url( add_query_arg( 'antes', (int) $msgs[0]->id, $url_com( $com ) ) ); ?>">Mensagens anteriores</a></p>
			<?php endif; ?>

			<?php if ( ! $msgs ) : ?>
				<?php echo condu_empty( 'Ainda sem mensagens.', $escreve ? 'Escreva a primeira mensagem desta conversa.' : '', 'mensagens', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php else : ?>
				<ol class="condu-fio" data-condu-fio aria-label="Mensagens" tabindex="0">
					<?php foreach ( $msgs as $m ) : ?>
						<?php
						$mid     = (int) $m->id;
						$minha   = (int) $m->de_user_id === $eu;
						$apagada = ! empty( $m->apagado_em );
						$nova    = ! $minha && ! $m->lida && ! $apagada;
						$prazo   = $participa && Comunicacao::no_prazo( $m, 'de_user_id' );
						$extra   = array( 'mensagem' => $mid );
						?>
						<li class="condu-balao<?php echo $minha ? ' condu-balao--minha' : ''; ?>" id="<?php echo esc_attr( 'm-' . $mid ); ?>">
							<?php echo condu_avatar_utilizador( (int) $m->de_user_id, 32 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<div class="condu-balao__corpo">
								<p class="condu-balao__meta">
									<span class="condu-balao__autor"><?php echo esc_html( $minha ? 'Você' : Frontend::user_name( (int) $m->de_user_id ) ); ?></span>
									<?php echo $selo( (int) $m->de_user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<time datetime="<?php echo esc_attr( $m->criado_em ); ?>"><?php echo esc_html( condu_date( $m->criado_em, true ) ); ?></time>
									<?php if ( ! empty( $m->editado_em ) && ! $apagada ) : ?>
										<span title="<?php echo esc_attr( 'Editada a ' . condu_date( $m->editado_em, true ) ); ?>">editada</span>
									<?php endif; ?>
									<?php echo $nova ? condu_badge( 'nova' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</p>
								<?php if ( ! empty( $m->resposta_a ) ) : ?>
									<?php echo condu_citacao( $da_conversa( $originais[ (int) $m->resposta_a ] ?? null ), 'mensagem', 'de_user_id', $url_orig( (int) $m->resposta_a ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php endif; ?>
								<?php if ( $apagada ) : ?>
									<p class="condu-apagada">Mensagem apagada</p>
								<?php else : ?>
									<?php if ( '' !== (string) $m->assunto ) : ?>
										<h3 class="condu-h6"><?php echo esc_html( $m->assunto ); ?></h3>
									<?php endif; ?>
									<p class="condu-pre"><?php echo esc_html( $m->texto ); ?></p>
								<?php endif; ?>

								<?php if ( ! $apagada && ( $escreve || $prazo ) ) : ?>
									<div class="condu-balao__acoes">
										<?php if ( $escreve ) : ?>
											<a class="condu-balao__acao" href="<?php echo esc_url( add_query_arg( 'responder', $mid, $url_com( $com ) ) . '#resposta' ); ?>"><?php echo condu_icon( 'responder', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Responder<span class="condu-sr"> a esta mensagem</span></a>
										<?php endif; ?>
										<?php if ( $prazo ) : ?>
											<div class="condu-acoes-prazo" data-condu-prazo="<?php echo (int) Comunicacao::fim_prazo( $m ); ?>" data-condu-agora="<?php echo (int) time(); ?>">
												<details class="condu-acoes-prazo__editar"<?php echo condu_form_falhou( 'mensagem_editar', $extra ) ? ' open' : ''; ?>>
													<summary class="condu-balao__acao"><?php echo condu_icon( 'editar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Editar</summary>
													<?php echo condu_form_open( 'mensagem_editar', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														<?php
														echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
															array(
																'name'     => 'texto',
																'label'    => 'Mensagem',
																'type'     => 'textarea',
																'value'    => $m->texto,
																'required' => true,
																'attrs'    => array( 'maxlength' => Comunicacao::TEXTO_MAX ),
															)
														);
														?>
														<div class="condu-actions"><?php echo condu_button( 'Guardar', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
													<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												</details>
												<?php echo condu_form_open( 'mensagem_apagar', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<?php echo condu_button( 'Apagar', 'fantasma', array( 'icon' => 'apagar', 'class' => 'condu-balao__acao', 'data-confirm' => 'Apagar esta mensagem? O texto deixa de estar disponível para as duas pessoas.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											</div>
										<?php endif; ?>
									</div>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
				<?php if ( $antes ) : ?>
					<p class="condu-fio__mais"><a href="<?php echo esc_url( $url_com( $com ) ); ?>">Ver as mensagens mais recentes</a></p>
				<?php endif; ?>
			<?php endif; ?>

			<div class="condu-mensagens__resposta" id="resposta">
				<?php if ( ! $participa ) : ?>
					<p class="condu-small condu-muted"><?php echo esc_html( Access::pode_escrever( $cid ) ? 'A sua conta pode ler as mensagens, mas não enviar.' : 'A conta está em modo de consulta. Pode ler, mas não escrever.' ); ?></p>
				<?php elseif ( ! $escreve ) : ?>
					<p class="condu-small condu-muted">Já não pode escrever a esta pessoa. A conversa fica disponível só para leitura.</p>
				<?php else : ?>
					<?php
					$extra_envio = array(
						'c'   => $cid,
						'com' => $com,
					);
					if ( $original ) {
						$extra_envio['resposta_a'] = (int) $original->id;
					}
					?>
					<?php if ( $original ) : ?>
						<div class="condu-mensagens__citar">
							<p class="condu-small condu-muted">A responder a</p>
							<?php echo condu_citacao( $original, 'mensagem', 'de_user_id', $url_orig( (int) $original->id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<a class="condu-balao__acao" href="<?php echo esc_url( $url_com( $com ) . '#resposta' ); ?>"><?php echo condu_icon( 'fechar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Cancelar<span class="condu-sr"> a resposta</span></a>
						</div>
					<?php endif; ?>
					<?php echo condu_form_open( 'mensagem_enviar', $extra_envio ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php
						echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							array(
								'name'     => 'texto',
								'label'    => $original ? 'Resposta' : 'Mensagem',
								'type'     => 'textarea',
								'required' => true,
								'attrs'    => array( 'maxlength' => Comunicacao::TEXTO_MAX ),
							)
						);
						?>
						<div class="condu-actions"><?php echo condu_button( 'Enviar', 'primario', array( 'icon' => 'mensagem' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</section>
</div>
