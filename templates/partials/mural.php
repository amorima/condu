<?php
/**
 * Mural do condomínio, partilhado entre empresa e condóminos.
 *
 * Cada publicação mostra o avatar do autor e os comentários mais recentes
 * (Comunicacao::COMENTARIOS_RESUMO), com «Ver os N comentários», que abre a
 * publicação sozinha com todos (parâmetro publicacao no endereço). Em cada
 * comentário: citação do comentário a que responde, «Responder» (parâmetro
 * responder, para o formulário da publicação), «Editar» nos primeiros minutos
 * (Comunicacao::PRAZO), «Apagar» do autor e «Remover» de quem gere. O
 * servidor verifica tudo outra vez.
 *
 * @package Condu
 * @var int  $cid
 * @var bool $oficial Pode publicar avisos oficiais (empresa com escrita).
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Db;
use Condu\Frontend;

defined( 'ABSPATH' ) || exit;

$cid = (int) $cid;
// Permissões calculadas uma vez, e não por publicação (mesma regra de Comunicacao::pode_remover()).
$participa = Access::pode_participar( $cid, 'comunicacao' );
$gestor    = Access::pode_gerir( $cid );
$gere      = $participa && $gestor;
$eu        = get_current_user_id();
$url_mural = Comunicacao::url_mural( $cid, 0, $gestor );

// Publicação aberta sozinha, com todos os comentários. As removidas não abrem.
$aberta = isset( $_GET['publicacao'] ) ? absint( $_GET['publicacao'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $aberta ) {
	$p_aberta = Db::get( 'mural', $aberta );
	if ( ! $p_aberta || (int) $p_aberta->condominio_id !== $cid || (int) $p_aberta->removido ) {
		$p_aberta = null;
	}
	$posts       = $p_aberta ? array( $p_aberta ) : array();
	$comentarios = $p_aberta ? array( $aberta => Comunicacao::comentarios( $aberta ) ) : array();
	$totais      = $p_aberta ? Comunicacao::contar_comentarios( array( $aberta ) ) : array();
} else {
	// As publicações removidas ficam guardadas, mas não aparecem.
	$posts       = Comunicacao::mural( $cid );
	$resumo      = Comunicacao::comentarios_resumo( wp_list_pluck( $posts, 'id' ) );
	$comentarios = $resumo['comentarios'];
	$totais      = $resumo['total'];
}

// Comentários da página, citações (numa só consulta) e autores (cache_users).
$todos = array();
foreach ( $comentarios as $lista ) {
	foreach ( $lista as $k ) {
		$todos[] = $k;
	}
}
$por_id = Comunicacao::originais( 'mural_comentarios', $todos );
condu_preparar_utilizadores( array_merge( wp_list_pluck( $posts, 'autor_user_id' ), wp_list_pluck( $por_id, 'autor_user_id' ) ) );

// Página atual sem a resposta em curso nem a âncora, para as ligações.
$url_aqui = (string) preg_replace( '/#.*$/', '', remove_query_arg( array( 'responder', 'editar' ), condu_current_url() ) );

// Resposta em curso: um comentário de uma publicação da página, nem apagado nem removido.
$resp_id   = isset( $_GET['responder'] ) ? absint( $_GET['responder'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$resp_orig = null;
if ( $resp_id && $participa ) {
	$k_resp = $por_id[ $resp_id ] ?? Db::get( 'mural_comentarios', $resp_id );
	foreach ( $posts as $p ) {
		if ( $k_resp && (int) $k_resp->publicacao_id === (int) $p->id ) {
			$resp_orig = Comunicacao::comentario_para_resposta( $p, $resp_id );
			if ( $resp_orig ) {
				condu_preparar_utilizadores( array( (int) $resp_orig->autor_user_id ) );
			}
			break;
		}
	}
}
?>
<div class="condu-card">
	<h2 class="condu-h5"><?php echo condu_icon( 'mural', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Mural</h2>
	<?php if ( $aberta ) : ?>
		<p class="condu-mural__voltar"><a class="condu-msg__acao" href="<?php echo esc_url( $url_mural ); ?>"><?php echo condu_icon( 'seta-esquerda', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Voltar ao mural</a></p>
		<?php if ( ! $posts ) : ?>
			<?php echo condu_empty( 'Publicação não encontrada.', 'Pode ter sido removida do mural.', 'mural', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php endif; ?>
	<?php elseif ( ! $posts ) : ?>
		<?php echo condu_empty( 'Ainda não há publicações.', '', 'mural', '', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	<?php endif; ?>
	<ul class="condu-feed condu-mural">
		<?php foreach ( $posts as $p ) : ?>
			<?php
			$pid          = (int) $p->id;
			$autor_p      = (int) $p->autor_user_id;
			$pode_fixar   = $oficial && $p->oficial;
			$pode_remover = $participa && ( $gere || ( $eu && $autor_p === $eu ) );
			$lista        = $comentarios[ $pid ] ?? array();
			$na_lista     = array_flip( array_map( 'intval', wp_list_pluck( $lista, 'id' ) ) );
			$total        = (int) ( $totais[ $pid ] ?? 0 );
			$a_responder  = ( $resp_orig && (int) $resp_orig->publicacao_id === $pid ) ? $resp_orig : null;
			$extra_novo   = array( 'publicacao' => $pid );
			if ( $a_responder ) {
				$extra_novo['resposta_a'] = (int) $a_responder->id;
			}
			$form_aberto = $a_responder || condu_form_falhou( 'mural_comentar', $extra_novo );
			?>
			<li class="condu-feed__item<?php echo $p->oficial ? ' condu-feed__item--oficial' : ''; ?>" id="<?php echo esc_attr( 'p-' . $pid ); ?>">
				<div class="condu-mural__autor">
					<?php echo $autor_p ? condu_avatar_utilizador( $autor_p, 32 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<p class="condu-msg__meta">
						<span class="condu-msg__autor"><?php echo esc_html( $autor_p && $autor_p === $eu ? 'Você' : Frontend::user_name( $autor_p ) ); ?></span>
						<?php echo condu_selo( $autor_p, $cid, Frontend::user_name( $autor_p ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<time datetime="<?php echo esc_attr( $p->criado_em ); ?>"><?php echo esc_html( condu_date( $p->criado_em, true ) ); ?></time>
						<?php echo $p->oficial ? condu_badge( 'oficial' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php echo $p->fixado ? condu_badge( 'fixado' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</p>
				</div>
				<h3 class="condu-h6"><?php echo esc_html( $p->titulo ); ?></h3>
				<p class="condu-pre"><?php echo esc_html( $p->texto ); ?></p>
				<?php if ( $pode_fixar || $pode_remover ) : ?>
					<div class="condu-feed__acoes">
						<?php if ( $pode_fixar ) : ?>
							<?php echo condu_form_open( 'mural_fixar', array( 'c' => $cid, 'publicacao' => $pid, 'fixar' => $p->fixado ? 0 : 1 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php echo condu_button( $p->fixado ? 'Soltar do topo' : 'Fixar no topo', 'fantasma', array( 'icon' => 'fixar' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endif; ?>
						<?php if ( $pode_remover ) : ?>
							<?php echo condu_form_open( 'mural_apagar', array( 'publicacao' => $pid ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php echo condu_button( 'Remover', 'fantasma', array( 'icon' => 'apagar', 'data-confirm' => sprintf( 'Remover a publicação «%s» do mural? Deixa de aparecer a todos.', $p->titulo ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $lista || $participa ) : ?>
				<div class="condu-comentarios">
					<?php if ( $lista ) : ?>
						<h4 class="condu-sr"><?php echo esc_html( 1 === $total ? '1 comentário' : $total . ' comentários' ); ?></h4>
						<?php if ( ! $aberta && $total > count( $lista ) ) : ?>
							<a class="condu-msg__acao condu-comentarios__todos" href="<?php echo esc_url( Comunicacao::url_mural( $cid, $pid, $gestor ) ); ?>"><?php echo condu_icon( 'mensagem', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><?php echo esc_html( 'Ver os ' . $total . ' comentários' ); ?></a>
						<?php elseif ( $aberta && $total > count( $lista ) ) : ?>
							<p class="condu-small condu-muted"><?php echo esc_html( 'Mostram-se os ' . count( $lista ) . ' comentários mais recentes, de ' . $total . '.' ); ?></p>
						<?php endif; ?>
						<ol class="condu-comentarios__lista">
							<?php foreach ( $lista as $k ) : ?>
								<?php
								$kid       = (int) $k->id;
								$autor     = (int) $k->autor_user_id;
								$apagado   = ! empty( $k->apagado_em );
								$meu       = $eu && $autor === $eu;
								$prazo     = $participa && Comunicacao::no_prazo( $k, 'autor_user_id' );
								$apagar    = $participa && $meu && ! $apagado;
								$remover   = $gere && ! $meu && ! $apagado;
								$responder = $participa && ! $apagado;
								$extra     = array( 'comentario' => $kid );
								?>
								<li class="condu-msg" id="<?php echo esc_attr( 'k-' . $kid ); ?>">
									<?php echo $autor ? condu_avatar_utilizador( $autor, 28 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<div class="condu-msg__corpo">
										<p class="condu-msg__meta">
											<span class="condu-msg__autor"><?php echo esc_html( $meu ? 'Você' : Frontend::user_name( $autor ) ); ?></span>
											<?php echo condu_selo( $autor, $cid, Frontend::user_name( $autor ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<time datetime="<?php echo esc_attr( $k->criado_em ); ?>"><?php echo esc_html( condu_date( $k->criado_em, true ) ); ?></time>
											<?php if ( ! empty( $k->editado_em ) && ! $apagado ) : ?>
												<span title="<?php echo esc_attr( 'Editado a ' . condu_date( $k->editado_em, true ) ); ?>">editado</span>
											<?php endif; ?>
										</p>
										<?php if ( ! empty( $k->resposta_a ) ) : ?>
											<?php
											// Original fora dos comentários mostrados: liga para a publicação aberta, com todos.
											$url_orig = ( $aberta || isset( $na_lista[ (int) $k->resposta_a ] ) ) ? $url_aqui : Comunicacao::url_mural( $cid, $pid, $gestor );
											echo condu_citacao( $por_id[ (int) $k->resposta_a ] ?? null, 'comentario', 'autor_user_id', $url_orig ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
											?>
										<?php endif; ?>
										<?php if ( $apagado ) : ?>
											<p class="condu-apagada">Comentário apagado</p>
										<?php else : ?>
											<p class="condu-pre"><?php echo esc_html( $k->texto ); ?></p>
										<?php endif; ?>

										<?php if ( $responder || ( $prazo && ! $apagado ) || $apagar || $remover ) : ?>
											<div class="condu-msg__acoes">
												<?php if ( $responder ) : ?>
													<a class="condu-msg__acao" href="<?php echo esc_url( add_query_arg( 'responder', $kid, $url_aqui ) . '#comentar-' . $pid ); ?>"><?php echo condu_icon( 'responder', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Responder<span class="condu-sr"> a este comentário</span></a>
												<?php endif; ?>
												<?php if ( $prazo && ! $apagado ) : ?>
													<div class="condu-acoes-prazo" data-condu-prazo="<?php echo (int) Comunicacao::fim_prazo( $k ); ?>" data-condu-agora="<?php echo (int) time(); ?>">
														<details class="condu-acoes-prazo__editar"<?php echo condu_form_falhou( 'mural_comentario_editar', $extra ) ? ' open' : ''; ?>>
															<summary class="condu-msg__acao"><?php echo condu_icon( 'editar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Editar<span class="condu-sr"> este comentário</span></summary>
															<?php echo condu_form_open( 'mural_comentario_editar', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
																<?php
																echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
																	array(
																		'name'     => 'texto',
																		'label'    => 'Comentário',
																		'type'     => 'textarea',
																		'value'    => (string) $k->texto,
																		'required' => true,
																		'attrs'    => array( 'maxlength' => Comunicacao::TEXTO_MAX ),
																	)
																);
																?>
																<div class="condu-actions"><?php echo condu_button( 'Guardar', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
															<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														</details>
													</div>
												<?php endif; ?>
												<?php if ( $apagar ) : ?>
													<?php echo condu_form_open( 'mural_comentario_apagar', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														<?php echo condu_button( 'Apagar', 'fantasma', array( 'icon' => 'apagar', 'class' => 'condu-msg__acao', 'data-confirm' => 'Apagar este comentário? O texto deixa de estar disponível.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php endif; ?>
												<?php if ( $remover ) : ?>
													<?php echo condu_form_open( 'mural_comentario_remover', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														<?php echo condu_button( 'Remover', 'fantasma', array( 'icon' => 'apagar', 'class' => 'condu-msg__acao', 'data-confirm' => 'Remover este comentário do mural? Deixa de aparecer a todos.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php endif; ?>
											</div>
										<?php endif; ?>
									</div>
								</li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>

					<?php if ( $participa ) : ?>
						<details class="condu-disclosure condu-disclosure--inline condu-comentarios__novo" id="<?php echo esc_attr( 'comentar-' . $pid ); ?>"<?php echo $form_aberto ? ' open' : ''; ?>>
							<summary>Comentar</summary>
							<?php if ( $a_responder ) : ?>
								<div class="condu-mensagens__citar">
									<p class="condu-small condu-muted">A responder a</p>
									<?php echo condu_citacao( $a_responder, 'comentario', 'autor_user_id', $url_aqui ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<a class="condu-msg__acao" href="<?php echo esc_url( $url_aqui . '#p-' . $pid ); ?>"><?php echo condu_icon( 'fechar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Cancelar<span class="condu-sr"> a resposta</span></a>
								</div>
							<?php endif; ?>
							<?php echo condu_form_open( 'mural_comentar', $extra_novo ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php echo condu_field( array( 'name' => 'texto', 'label' => $a_responder ? 'Resposta' : 'Comentário', 'type' => 'textarea', 'required' => true, 'attrs' => array( 'maxlength' => Comunicacao::TEXTO_MAX ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<div class="condu-actions"><?php echo condu_button( $a_responder ? 'Enviar resposta' : 'Comentar', 'secundario', array( 'icon' => 'mensagem' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
							<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</details>
					<?php endif; ?>
				</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<?php if ( ! $participa ) : ?>
		<p class="condu-small condu-muted">A conta está em modo de consulta. Pode ler, mas não escrever.</p>
	<?php elseif ( ! $aberta ) : ?>
	<details class="condu-disclosure condu-disclosure--inline"<?php echo condu_form_falhou( 'mural_publicar', array( 'c' => $cid ) ) ? ' open' : ''; ?>>
		<summary>Publicar no mural</summary>
		<?php echo condu_form_open( 'mural_publicar', array( 'c' => $cid ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php
			echo condu_field( array( 'name' => 'titulo', 'label' => 'Título', 'required' => true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo condu_field( array( 'name' => 'texto', 'label' => 'Texto', 'type' => 'textarea' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			if ( $oficial ) {
				echo condu_field( array( 'name' => 'oficial', 'label' => 'Aviso oficial (avisa por email os condóminos digitais)', 'type' => 'checkbox' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
			<div class="condu-actions"><?php echo condu_button( 'Publicar', 'secundario', array( 'icon' => 'mural' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</details>
	<?php endif; ?>
</div>
