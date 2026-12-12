<?php
/**
 * Ficha de uma ocorrência: histórico, orçamentos, despesas e sinistro.
 *
 * Cada nota do histórico mostra o avatar do autor, a citação da nota a que
 * responde (parâmetro responder no endereço, para o formulário) e, ao autor,
 * Editar e Apagar nos primeiros minutos (Comunicacao::PRAZO). As notas de
 * mudança de estado não se alteram. O servidor verifica tudo outra vez.
 *
 * @package Condu
 */

use Condu\Access;
use Condu\Comunicacao;
use Condu\Db;
use Condu\Documentos;
use Condu\Frontend;
use Condu\Ocorrencias;

defined( 'ABSPATH' ) || exit;

$oid = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore
$o   = $oid ? Db::get( 'ocorrencias', $oid ) : null;
if ( ! $o || ! Ocorrencias::pode_ver( $o ) ) {
	echo condu_alert( 'erro', 'Ocorrência não encontrada', '' ); // phpcs:ignore
	return;
}
$cid    = (int) $o->condominio_id;
$cond   = Db::get( 'condominios', $cid );
$gestor = Access::pode_gerir( $cid );
// Orçamentos, despesas, classificação e estado: área das ocorrências.
$rw     = Access::pode_escrever( $cid, 'ocorrencias' );
$area   = Ocorrencias::area( $o );
$resp   = Access::e_responsavel( $cid );
// As notas internas só aparecem a quem gere o condomínio.
$notas  = Ocorrencias::notas( $oid, $gestor );
$orcs   = Db::where( 'orcamentos', array( 'ocorrencia_id' => $oid ), 'valor ASC' );
$desp   = Db::where( 'despesas', array( 'ocorrencia_id' => $oid ), 'data DESC' );
$sin    = Db::first( 'sinistros', array( 'ocorrencia_id' => $oid ) );
$ext    = in_array( $o->tipo_obra, array( 'extraordinaria', 'inovacao' ), true );
$voltar = $gestor ? condu_url( array( 'vista' => 'condominio', 'c' => $cid, 'tab' => Access::pode_area( 'ocorrencias', $cid ) ? 'ocorrencias' : 'sinistros' ) ) : condu_url( array( 'vista' => 'ocorrencias' ) );
$hide   = array( 'c' => $cid, 'ocorrencia' => $oid );

// Notas: quem escreve, quem responde e as citações, sem uma consulta por nota.
$eu        = get_current_user_id();
$participa = Access::pode_participar( $cid, $area );
$comenta   = $participa && Ocorrencias::pode_comentar( $o );
// Responder a uma nota interna dá uma nota interna: só quem as pode escrever.
$internas  = $comenta && Access::pode_escrever( $cid, $area );
$por_id    = array();
$doc_ids   = array();
foreach ( $notas as $n ) {
	$por_id[ (int) $n->id ] = $n;
	if ( preg_match_all( '/documento #(\d+)/', (string) $n->texto, $m ) ) {
		foreach ( $m[1] as $d ) {
			$doc_ids[ (int) $d ] = (int) $d;
		}
	}
}
// Orçamentos e faturas desta ocorrência, na mesma consulta dos anexos.
foreach ( array_merge( $orcs, $desp ) as $linha ) {
	if ( (int) $linha->documento_id ) {
		$doc_ids[ (int) $linha->documento_id ] = (int) $linha->documento_id;
	}
}
condu_preparar_utilizadores( array_merge( wp_list_pluck( $notas, 'user_id' ), array( (int) $o->autor_user_id, (int) $o->confirmado_por ) ) );
// Anexos das notas, orçamentos e faturas, numa só consulta; só se mostram os
// que quem vê pode abrir.
$docs = array();
if ( $doc_ids ) {
	foreach ( Db::where( 'documentos', array( 'id' => array_values( $doc_ids ) ), 'id ASC', count( $doc_ids ) ) as $d ) {
		$docs[ (int) $d->id ] = Documentos::pode_abrir( $d ) ? $d : null;
	}
}
// A original de uma resposta só se cita se estiver entre as notas que quem vê
// lê (as internas não chegam aos condóminos).
$pode_responder = static function ( object $n ) use ( $comenta, $internas ): bool {
	return $comenta && empty( $n->apagado_em ) && ( ! (int) $n->interna || $internas );
};
$resp_id  = isset( $_GET['responder'] ) ? absint( $_GET['responder'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$original = ( $resp_id && isset( $por_id[ $resp_id ] ) && $pode_responder( $por_id[ $resp_id ] ) ) ? $por_id[ $resp_id ] : null;
$url_aqui = remove_query_arg( array( 'responder' ), condu_current_url() );
$url_aqui = (string) preg_replace( '/#.*$/', '', $url_aqui );
?>
<div class="condu-ficha">
	<nav class="condu-crumbs" aria-label="Localização">
		<ol>
			<?php if ( $gestor ) : ?>
				<li><a href="<?php echo esc_url( condu_url() ); ?>">Condomínios</a></li>
				<li><a href="<?php echo esc_url( condu_url( array( 'vista' => 'condominio', 'c' => $cid ) ) ); ?>"><?php echo esc_html( $cond->nome ); ?></a></li>
			<?php endif; ?>
			<li><a href="<?php echo esc_url( $voltar ); ?>">Ocorrências</a></li>
			<li aria-current="page">#<?php echo (int) $oid; ?></li>
		</ol>
	</nav>
	<div class="condu-ficha__top">
		<div class="condu-ficha__id">
			<h1 class="condu-h2"><?php echo esc_html( $o->titulo ); ?></h1>
			<p class="condu-ficha__morada"><?php echo condu_icon( 'pin', 16 ); // phpcs:ignore ?><span><?php echo esc_html( $cond->nome . ' · ' . ( $o->local ?: 'Partes comuns' ) . ' · ' . condu_date( $o->criado_em ) ); ?></span></p>
		</div>
		<div class="condu-ficha__badges">
			<?php echo condu_badge( $o->estado ); // phpcs:ignore ?>
			<?php if ( 'urgente' === $o->prioridade ) : ?>
				<?php echo condu_badge( 'urgente' ); // phpcs:ignore ?>
			<?php endif; ?>
		</div>
	</div>
</div>

<div class="condu-grid condu-grid--main">
	<div>
		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'documento', 20 ); // phpcs:ignore ?>Descrição</h2>
			<p class="condu-pre"><?php echo esc_html( $o->descricao ?: 'Sem descrição.' ); ?></p>
			<dl class="condu-dl condu-dl--compact">
				<div><dt>Tipo de obra</dt><dd><?php echo esc_html( Ocorrencias::TIPOS[ $o->tipo_obra ] ); ?></dd></div>
				<div><dt>Prioridade</dt><dd><?php echo esc_html( Ocorrencias::PRIORIDADES[ $o->prioridade ] ?? '' ); ?></dd></div>
				<div><dt>Reportada por</dt><dd><?php echo esc_html( Frontend::user_name( (int) $o->autor_user_id ) ); ?> <?php echo condu_selo( (int) $o->autor_user_id, $cid, Frontend::user_name( (int) $o->autor_user_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd></div>
				<?php if ( $o->confirmado_por ) : ?>
					<div><dt>Confirmada no local por</dt><dd><?php echo esc_html( Frontend::user_name( (int) $o->confirmado_por ) ); ?></dd></div>
				<?php endif; ?>
			</dl>
		</div>

		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'relogio', 20 ); // phpcs:ignore ?>Histórico</h2>
			<ol class="condu-timeline condu-notas">
				<?php foreach ( $notas as $n ) : ?>
					<?php
					$nid     = (int) $n->id;
					$autor   = (int) $n->user_id;
					$apagada = ! empty( $n->apagado_em );
					// As notas de mudança de estado são histórico: não se alteram.
					$prazo   = $comenta && '' === (string) $n->estado_novo && Comunicacao::no_prazo( $n, 'user_id' );
					$extra   = array( 'nota_id' => $nid );
					$classes = 'condu-msg' . ( (int) $n->interna ? ' condu-timeline__interna' : '' );
					?>
					<li class="<?php echo esc_attr( $classes ); ?>" id="<?php echo esc_attr( 'n-' . $nid ); ?>">
						<?php echo $autor ? condu_avatar_utilizador( $autor, 32 ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div class="condu-msg__corpo">
							<p class="condu-msg__meta">
								<span class="condu-msg__autor"><?php echo esc_html( $autor === $eu ? 'Você' : Frontend::user_name( $autor ) ); ?></span>
								<?php echo condu_selo( $autor, $cid, Frontend::user_name( $autor ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<time datetime="<?php echo esc_attr( $n->criado_em ); ?>"><?php echo esc_html( condu_date( $n->criado_em, true ) ); ?></time>
								<?php if ( ! empty( $n->editado_em ) && ! $apagada ) : ?>
									<span title="<?php echo esc_attr( 'Editada a ' . condu_date( $n->editado_em, true ) ); ?>">editada</span>
								<?php endif; ?>
								<?php echo $n->estado_novo ? condu_badge( $n->estado_novo ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<?php echo (int) $n->interna ? condu_badge( 'nota_interna' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</p>
							<?php if ( ! empty( $n->resposta_a ) ) : ?>
								<?php echo condu_citacao( $por_id[ (int) $n->resposta_a ] ?? null, 'nota', 'user_id', $url_aqui ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>
							<?php if ( $apagada ) : ?>
								<p class="condu-apagada">Nota apagada</p>
							<?php else : ?>
								<?php
								$texto_nota = Ocorrencias::sem_anexos( (string) $n->texto );
								preg_match_all( '/documento #(\d+)/', implode( "\n", Ocorrencias::linhas_anexo( (string) $n->texto ) ), $m_anexos );
								?>
								<?php if ( '' !== $texto_nota ) : ?>
									<p class="condu-pre"><?php echo esc_html( $texto_nota ); ?></p>
								<?php endif; ?>
								<?php if ( $m_anexos[1] ) : ?>
									<div class="condu-anexos">
										<?php foreach ( $m_anexos[1] as $doc_id ) : ?>
											<?php $d = $docs[ (int) $doc_id ] ?? null; ?>
											<?php if ( $d ) : ?>
												<?php echo condu_anexo( $d, 'ocorrencia-' . $oid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<?php else : ?>
												<span class="condu-anexo condu-anexo--sem-acesso"><span class="condu-anexo__previa"><span class="condu-anexo__icone" aria-hidden="true"><?php echo condu_icon( 'cadeado', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span></span><span class="condu-anexo__texto"><span class="condu-anexo__nome">Anexo</span><span class="condu-anexo__info">Sem acesso a este ficheiro</span></span></span>
											<?php endif; ?>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>
							<?php endif; ?>

							<?php if ( $pode_responder( $n ) || ( $prazo && ! $apagada ) ) : ?>
								<div class="condu-msg__acoes">
									<?php if ( $pode_responder( $n ) ) : ?>
										<a class="condu-msg__acao" href="<?php echo esc_url( add_query_arg( 'responder', $nid, $url_aqui ) . '#resposta' ); ?>"><?php echo condu_icon( 'responder', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Responder<span class="condu-sr"> a esta nota</span></a>
									<?php endif; ?>
									<?php if ( $prazo && ! $apagada ) : ?>
										<?php
										$anexos = Ocorrencias::linhas_anexo( (string) $n->texto );
										?>
										<div class="condu-acoes-prazo" data-condu-prazo="<?php echo (int) Comunicacao::fim_prazo( $n ); ?>" data-condu-agora="<?php echo (int) time(); ?>">
											<details class="condu-acoes-prazo__editar"<?php echo condu_form_falhou( 'ocorrencia_nota_editar', $extra ) ? ' open' : ''; ?>>
												<summary class="condu-msg__acao"><?php echo condu_icon( 'editar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Editar<span class="condu-sr"> esta nota</span></summary>
												<?php echo condu_form_open( 'ocorrencia_nota_editar', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													<?php
													echo condu_field( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
														array(
															'name'     => 'texto',
															'label'    => 'Nota',
															'type'     => 'textarea',
															'value'    => Ocorrencias::sem_anexos( (string) $n->texto ),
															'required' => ! $anexos,
															'help'     => $anexos ? 'Os anexos ficam como estão.' : '',
															'attrs'    => array( 'maxlength' => Comunicacao::TEXTO_MAX ),
														)
													);
													?>
													<div class="condu-actions"><?php echo condu_button( 'Guardar', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
												<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											</details>
											<?php echo condu_form_open( 'ocorrencia_nota_apagar', $extra ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php echo condu_button( 'Apagar', 'fantasma', array( 'icon' => 'apagar', 'class' => 'condu-msg__acao', 'data-confirm' => $anexos ? 'Apagar esta nota? O texto deixa de estar disponível. O anexo fica no arquivo de documentos.' : 'Apagar esta nota? O texto deixa de estar disponível.' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</div>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
				<?php if ( ! $notas ) : ?>
					<li><p class="condu-small condu-muted">Ainda sem atualizações.</p></li>
				<?php endif; ?>
			</ol>
			<?php if ( ! $participa ) : ?>
				<p class="condu-small condu-muted"><?php echo esc_html( Access::pode_escrever( $cid ) ? 'A sua conta pode ler esta ocorrência, mas não escrever.' : 'A conta está em modo de consulta. Pode ler, mas não escrever.' ); ?></p>
			<?php elseif ( ! $comenta ) : ?>
				<p class="condu-small condu-muted">Só quem reportou a ocorrência, os condóminos da fração, o responsável de prédio e a empresa acrescentam notas.</p>
			<?php else : ?>
			<div class="condu-notas__nova" id="resposta">
				<?php
				$extra_nota = $hide;
				if ( $original ) {
					$extra_nota['resposta_a'] = (int) $original->id;
				}
				?>
				<?php if ( $original ) : ?>
					<div class="condu-mensagens__citar">
						<p class="condu-small condu-muted">A responder a</p>
						<?php echo condu_citacao( $original, 'nota', 'user_id', $url_aqui ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<a class="condu-msg__acao" href="<?php echo esc_url( $url_aqui . '#resposta' ); ?>"><?php echo condu_icon( 'fechar', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>Cancelar<span class="condu-sr"> a resposta</span></a>
						<?php if ( (int) $original->interna ) : ?>
							<p class="condu-small condu-muted">A resposta a uma nota interna também é interna: só a empresa a vê.</p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
				<?php echo condu_form_open( 'ocorrencia_nota', $extra_nota, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php
					echo condu_field( array( 'name' => 'texto', 'label' => $original ? 'Resposta' : 'Acrescentar nota', 'type' => 'textarea', 'attrs' => array( 'maxlength' => Comunicacao::TEXTO_MAX ) ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'anexo', 'label' => 'Fotografia ou documento', 'type' => 'file', 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.' . ( $o->fracao_id ? ' Fica também nos documentos do condómino da fração.' : ' Só se abre a partir desta ocorrência.' ), 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
					if ( $rw && ! ( $original && (int) $original->interna ) ) {
						echo condu_field( array( 'name' => 'interna', 'label' => 'Nota interna (só a empresa vê)', 'type' => 'checkbox', 'help' => 'Não aparece aos condóminos nem segue por email. O anexo fica só no arquivo da empresa.' ) ); // phpcs:ignore
					}
					?>
					<div class="condu-actions"><?php echo condu_button( $original ? 'Enviar resposta' : 'Enviar nota', 'secundario', array( 'icon' => 'mensagem' ) ); // phpcs:ignore ?></div>
				<?php echo condu_form_close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<?php endif; ?>
		</div>

		<?php if ( $gestor || $orcs ) : ?>
			<div class="condu-card">
				<h2 class="condu-h5"><?php echo condu_icon( 'euro', 20 ); // phpcs:ignore ?>Orçamentos</h2>
				<?php if ( $ext ) : ?>
					<p class="condu-small"><?php echo esc_html( sprintf( '%d de 3 orçamentos de fornecedores diferentes.', Ocorrencias::n_fornecedores( $oid ) ) ); ?><?php echo $o->dispensa_orcamentos_ref ? esc_html( ' Dispensa: ' . $o->dispensa_orcamentos_ref . '.' ) : ''; ?></p>
				<?php endif; ?>
				<?php
				$rows = array();
				foreach ( $orcs as $b ) {
					$acao = '';
					if ( $rw && ! $b->escolhido && ! in_array( $o->estado, array( 'em_curso', 'concluida', 'fechada' ), true ) ) {
						$acao = condu_form_open( 'orcamento_escolher', $hide + array( 'orcamento' => $b->id ) ) . condu_button( 'Escolher', 'fantasma', array( 'icon' => 'visto' ) ) . '</form>';
					}
					$d_orc  = $docs[ (int) $b->documento_id ] ?? null;
					$doc    = $d_orc ? condu_ligacao_documento( $d_orc, 'Ver', 'ocorrencia-' . $oid ) : '—';
					$rows[] = array( esc_html( $b->fornecedor ) . ( $b->nif ? '<br><span class="condu-small condu-muted">NIF ' . esc_html( $b->nif ) . '</span>' : '' ), esc_html( condu_money( $b->valor ) ), esc_html( $b->prazo ?: '—' ), $doc, $b->escolhido ? condu_badge( 'aprovada' ) : $acao );
				}
				echo Frontend::table( array( 'Fornecedor', 'Valor', 'Prazo', 'Documento', 'Ações' ), $rows, 'Sem orçamentos.', array( 'num' => array( 1 ), 'ilustracao' => 'documentos' ) ); // phpcs:ignore
				?>
				<?php if ( $rw && ! in_array( $o->estado, array( 'concluida', 'fechada' ), true ) ) : ?>
					<details class="condu-disclosure condu-disclosure--inline"<?php echo condu_form_falhou( 'orcamento_adicionar', $hide ) ? ' open' : ''; ?>>
						<summary>Acrescentar orçamento</summary>
						<?php echo condu_form_open( 'orcamento_adicionar', $hide, true ); // phpcs:ignore ?>
							<div class="condu-grid condu-grid--2">
								<?php
								echo condu_field( array( 'name' => 'fornecedor', 'label' => 'Fornecedor', 'required' => true ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'nif', 'label' => 'NIF do fornecedor' ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'valor', 'label' => 'Valor (€)', 'required' => true, 'sufixo' => '€', 'attrs' => array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'prazo', 'label' => 'Prazo de execução' ) ); // phpcs:ignore
								?>
							</div>
							<?php echo condu_field( array( 'name' => 'documento', 'label' => 'Orçamento (ficheiro)', 'type' => 'file', 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.', 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore ?>
							<div class="condu-actions"><?php echo condu_button( 'Guardar orçamento', 'secundario', array( 'icon' => 'upload' ) ); // phpcs:ignore ?></div>
						<?php echo condu_form_close(); // phpcs:ignore ?>
					</details>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php if ( $gestor ) : ?>
			<div class="condu-card">
				<h2 class="condu-h5"><?php echo condu_icon( 'euro', 20 ); // phpcs:ignore ?>Despesas desta ocorrência</h2>
				<?php
				$rows = array();
				foreach ( $desp as $d ) {
					$rows[] = array( esc_html( condu_date( $d->data ) ), esc_html( $d->descricao ), esc_html( $d->fornecedor ), esc_html( condu_money( $d->valor ) ), isset( $docs[ (int) $d->documento_id ] ) ? condu_ligacao_documento( $docs[ (int) $d->documento_id ], 'Fatura', 'ocorrencia-' . $oid ) : '—' );
				}
				echo Frontend::table( array( 'Data', 'Descrição', 'Fornecedor', 'Valor', 'Documento' ), $rows, 'Sem despesas lançadas.', array( 'num' => array( 3 ), 'ilustracao' => 'quotas' ) ); // phpcs:ignore
				?>
				<?php if ( $rw ) : ?>
					<details class="condu-disclosure condu-disclosure--inline">
						<summary>Lançar despesa</summary>
						<?php echo condu_form_open( 'despesa_adicionar', array( 'c' => $cid, 'ocorrencia_id' => $oid ), true ); // phpcs:ignore ?>
							<div class="condu-grid condu-grid--2">
								<?php
								$esc = Db::first( 'orcamentos', array( 'ocorrencia_id' => $oid, 'escolhido' => 1 ) );
								echo condu_field( array( 'name' => 'descricao', 'label' => 'Descrição', 'value' => $o->titulo, 'required' => true ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'fornecedor', 'label' => 'Fornecedor', 'value' => $esc ? $esc->fornecedor : '' ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'valor', 'label' => 'Valor (€)', 'value' => $esc ? number_format( (float) $esc->valor, 2, ',', '' ) : '', 'required' => true, 'attrs' => array( 'inputmode' => 'decimal' ) ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'data', 'label' => 'Data', 'type' => 'date', 'value' => condu_today() ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'fundo', 'label' => 'Pago por', 'type' => 'select', 'options' => array( 'corrente' => 'Orçamento corrente', 'fcr' => 'Fundo comum de reserva' ), 'value' => $ext ? 'fcr' : 'corrente' ) ); // phpcs:ignore
								echo condu_field( array( 'name' => 'documento', 'label' => 'Fatura', 'type' => 'file', 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.', 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
								?>
							</div>
							<div class="condu-actions"><?php echo condu_button( 'Lançar despesa', 'secundario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
						</form>
					</details>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>

	<aside>
		<?php $prox = Ocorrencias::proximos( $o ); ?>
		<?php if ( $rw && $prox ) : ?>
			<div class="condu-card">
				<h2 class="condu-h5"><?php echo condu_icon( 'seta', 20 ); // phpcs:ignore ?>Avançar</h2>
				<?php echo condu_form_open( 'ocorrencia_estado', $hide ); // phpcs:ignore ?>
					<?php
					$opts = array();
					foreach ( $prox as $p ) {
						$opts[ $p ] = Ocorrencias::ESTADOS[ $p ];
					}
					echo condu_field( array( 'name' => 'estado', 'label' => 'Novo estado', 'type' => 'select', 'options' => $opts ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'nota', 'label' => 'Nota (opcional)', 'type' => 'textarea' ) ); // phpcs:ignore
					?>
					<div class="condu-actions"><?php echo condu_button( 'Mudar estado', 'primario', array( 'icon' => 'seta', 'icon_fim' => true ) ); // phpcs:ignore ?></div>
				</form>
			</div>
		<?php elseif ( $resp && 'em_curso' === $o->estado ) : ?>
			<div class="condu-card">
				<h2 class="condu-h5"><?php echo condu_icon( 'visto', 20 ); // phpcs:ignore ?>Confirmar no local</h2>
				<p class="condu-small">Como responsável de prédio, confirme que o trabalho foi feito. A empresa fecha a ocorrência depois.</p>
				<?php echo condu_form_open( 'ocorrencia_estado', $hide + array( 'estado' => 'concluida' ) ); // phpcs:ignore ?>
					<?php echo condu_field( array( 'name' => 'nota', 'label' => 'O que verificou', 'type' => 'textarea' ) ); // phpcs:ignore ?>
					<div class="condu-actions"><?php echo condu_button( 'Confirmar conclusão', 'primario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
				</form>
			</div>
		<?php endif; ?>

		<?php if ( $rw && ! in_array( $o->estado, array( 'aprovada', 'em_curso', 'concluida', 'fechada' ), true ) ) : ?>
			<div class="condu-card">
				<h2 class="condu-h5"><?php echo condu_icon( 'engrenagem', 20 ); // phpcs:ignore ?>Classificar a obra</h2>
				<?php echo condu_form_open( 'ocorrencia_classificar', $hide ); // phpcs:ignore ?>
					<?php
					echo condu_field( array( 'name' => 'tipo_obra', 'label' => 'Tipo', 'type' => 'select', 'options' => Ocorrencias::TIPOS, 'value' => $o->tipo_obra ) ); // phpcs:ignore
					echo condu_field( array( 'name' => 'dispensa', 'label' => 'Dispensa de três orçamentos', 'value' => $o->dispensa_orcamentos_ref, 'help' => 'Só se o regulamento ou a assembleia a autorizarem. Indique o artigo ou a ata.' ) ); // phpcs:ignore
					?>
					<div class="condu-actions"><?php echo condu_button( 'Guardar', 'secundario', array( 'icon' => 'visto' ) ); // phpcs:ignore ?></div>
				</form>
			</div>
		<?php endif; ?>

		<?php if ( $gestor ) : ?>
			<div class="condu-card">
				<h2 class="condu-h5"><?php echo condu_icon( 'escudo', 20 ); // phpcs:ignore ?>Sinistro</h2>
				<?php if ( $sin ) : ?>
					<p><?php echo condu_badge( $sin->estado ); // phpcs:ignore ?></p>
					<p class="condu-small"><?php echo esc_html( $sin->seguradora . ( $sin->processo ? ' · processo ' . $sin->processo : '' ) ); ?></p>
					<p class="condu-small"><a href="<?php echo esc_url( condu_url( array( 'vista' => 'condominio', 'c' => $cid, 'tab' => 'sinistros' ) ) ); ?>">Abrir no separador Sinistros</a></p>
				<?php elseif ( $rw ) : ?>
					<p class="condu-small">Se houver danos cobertos pelo seguro, participe o sinistro. O processo segue em paralelo com a reparação.</p>
					<?php echo condu_form_open( 'sinistro_guardar', array( 'c' => $cid, 'ocorrencia_id' => $oid ) ); // phpcs:ignore ?>
						<?php
						echo condu_field( array( 'name' => 'seguradora', 'label' => 'Seguradora' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'apolice', 'label' => 'Apólice' ) ); // phpcs:ignore
						echo condu_field( array( 'name' => 'data_sinistro', 'label' => 'Data do sinistro', 'type' => 'date' ) ); // phpcs:ignore
						?>
						<input type="hidden" name="descricao" value="<?php echo esc_attr( $o->titulo . "\n" . $o->descricao ); ?>">
						<div class="condu-actions"><?php echo condu_button( 'Participar sinistro', 'secundario', array( 'icon' => 'escudo' ) ); // phpcs:ignore ?></div>
					</form>
				<?php else : ?>
					<p class="condu-small condu-muted">Sem sinistro.</p>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</aside>
</div>
