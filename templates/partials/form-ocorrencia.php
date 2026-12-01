<?php
/**
 * Formulário de nova ocorrência, usado pela empresa e pelos condóminos.
 *
 * @package Condu
 * @var int   $cid
 * @var array $fracoes Opcional: frações do condómino.
 */

use Condu\Ocorrencias;

defined( 'ABSPATH' ) || exit;

$fracoes = $fracoes ?? array();
echo condu_form_open( 'ocorrencia_criar', array( 'c' => $cid ), true ); // phpcs:ignore
echo condu_field( array( 'name' => 'titulo', 'label' => 'O que se passa?', 'required' => true, 'help' => 'Por exemplo, lâmpada fundida no patamar do 2.º andar.' ) ); // phpcs:ignore
echo condu_field( array( 'name' => 'descricao', 'label' => 'Descrição', 'type' => 'textarea' ) ); // phpcs:ignore
?>
<div class="condu-grid condu-grid--2">
	<?php
	echo condu_field( array( 'name' => 'local', 'label' => 'Local', 'help' => 'Garagem, escada, cobertura…' ) ); // phpcs:ignore
	echo condu_field( array( 'name' => 'prioridade', 'label' => 'Prioridade', 'type' => 'select', 'options' => Ocorrencias::PRIORIDADES, 'value' => 'normal' ) ); // phpcs:ignore
	if ( $fracoes ) {
		$opts = array( 0 => 'Partes comuns' );
		foreach ( $fracoes as $f ) {
			$opts[ $f->id ] = 'Fração ' . $f->designacao;
		}
		echo condu_field( array( 'name' => 'fracao_id', 'label' => 'Afeta', 'type' => 'select', 'options' => $opts ) ); // phpcs:ignore
	}
	echo condu_field( array( 'name' => 'anexo', 'label' => 'Fotografia ou documento', 'type' => 'file', 'help' => 'PDF, JPG, PNG, DOCX ou XLSX, até ' . \Condu\Documentos::limite_texto() . '.', 'attrs' => array( 'accept' => '.pdf,.jpg,.jpeg,.png,.docx,.xlsx', 'data-maxbytes' => \Condu\Documentos::limite() ) ) ); // phpcs:ignore
	?>
</div>
<div class="condu-actions"><?php echo condu_button( 'Registar ocorrência', 'primario', array( 'icon' => 'mais' ) ); // phpcs:ignore ?></div>
</form>
