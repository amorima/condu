<?php
/**
 * Ficha de uma ocorrência: histórico, orçamentos, despesas e sinistro.
 *
 * @package Condu
 */

use Condu\Access;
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
				<div><dt>Reportada por</dt><dd><?php echo esc_html( Frontend::user_name( (int) $o->autor_user_id ) ); ?></dd></div>
				<?php if ( $o->confirmado_por ) : ?>
					<div><dt>Confirmada no local por</dt><dd><?php echo esc_html( Frontend::user_name( (int) $o->confirmado_por ) ); ?></dd></div>
				<?php endif; ?>
			</dl>
		</div>

		<div class="condu-card">
			<h2 class="condu-h5"><?php echo condu_icon( 'relogio', 20 ); // phpcs:ignore ?>Histórico</h2>
			<ol class="condu-timeline">
				<?php foreach ( $notas as $n ) : ?>
					<li<?php echo $n->interna ? ' class="condu-timeline__interna"' : ''; ?>>
						<p class="condu-small condu-muted"><?php echo esc_html( Frontend::user_name( (int) $n->user_id ) . ' · ' . condu_date( $n->criado_em, true ) ); ?> <?php echo $n->estado_novo ? condu_badge( $n->estado_novo ) : ''; // phpcs:ignore ?> <?php echo $n->interna ? condu_badge( 'nota_interna' ) : ''; // phpcs:ignore ?></p>
						<p class="condu-pre">
						<?php
						$txt = esc_html( $n->texto );
						$txt = preg_replace_callback(
							'/documento #(\d+)/',
							static function ( $m ) {
								$d = Db::get( 'documentos', (int) $m[1] );
								return $d && Documentos::pode_abrir( $d ) ? '<a href="' . esc_url( Documentos::url( (int) $d->id ) ) . '">' . esc_html( $d->titulo ) . '</a>' : $m[0];
							},
							$txt
						);
						echo $txt; // phpcs:ignore
						?>
						</p>
					</li>
				<?php endforeach; ?>
				<?php if ( ! $notas ) : ?>
					<li><p class="condu-small condu-muted">Ainda sem atualizações.</p></li>
				<?php endif; ?>
			</ol>
			<?php if ( ! Access::pode_participar( $cid, $area ) ) : ?>
				<p class="condu-small condu-muted"><?php echo esc_html( Access::pode_escrever( $cid ) ? 'A sua conta pode ler esta ocorrência, mas não escrever.' : 'A conta está em modo de consulta. Pode ler, mas não escrever.' ); ?></p>
			<?php elseif ( ! Ocorrencias::pode_comentar( $o ) ) : ?>
				<p class="condu-small condu-muted">Só quem reportou a ocorrência, os condóminos da fração, o responsável de prédio e a empresa acrescentam notas.</p>
			<?php else : ?>
			<?php echo condu_form_open( 'ocorrencia_nota', $hide, true ); // phpcs:ignore ?>
				<?php
				echo condu_field( array( 'name' => 'texto', 'label' => 'Acrescentar nota', 'type' => 'textarea' ) ); // phpcs:ignore
				echo condu_field( array( 'name' => 'anexo', 'label' => 'Fotografia ou documento', 'type' => 'file', 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.' . ( $o->fracao_id ? ' Fica também nos documentos do condómino da fração.' : ' Só se abre a partir desta ocorrência.' ), 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
				if ( $rw ) {
					echo condu_field( array( 'name' => 'interna', 'label' => 'Nota interna (só a empresa vê)', 'type' => 'checkbox', 'help' => 'Não aparece aos condóminos nem segue por email. O anexo fica só no arquivo da empresa.' ) ); // phpcs:ignore
				}
				?>
				<div class="condu-actions"><?php echo condu_button( 'Enviar nota', 'secundario', array( 'icon' => 'mensagem' ) ); // phpcs:ignore ?></div>
			</form>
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
					$doc    = $b->documento_id ? '<a href="' . esc_url( Documentos::url( (int) $b->documento_id ) ) . '">Ver</a>' : '—';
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
					$rows[] = array( esc_html( condu_date( $d->data ) ), esc_html( $d->descricao ), esc_html( $d->fornecedor ), esc_html( condu_money( $d->valor ) ), $d->documento_id ? '<a href="' . esc_url( Documentos::url( (int) $d->documento_id ) ) . '">Fatura</a>' : '—' );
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
