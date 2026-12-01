<?php
/**
 * Mural do condomínio e contactos de vizinhos que os partilharam (RN22).
 *
 * @package Condu
 * @var int $cid
 */

use Condu\Comunicacao;
use Condu\Db;

defined( 'ABSPATH' ) || exit;

$contactos = Comunicacao::contactos( $cid );
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'mural', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Mural</h1></div>
<div class="condu-grid condu-grid--main">
	<div><?php echo condu_template( 'partials/mural', array( 'cid' => $cid, 'oficial' => false ) ); // phpcs:ignore ?></div>
	<aside class="condu-card">
		<h2 class="condu-h5"><?php echo condu_icon( 'utilizadores', 20 ); // phpcs:ignore ?>Contactos de vizinhos</h2>
		<?php if ( ! $contactos ) : ?>
			<?php echo condu_empty( 'Nenhum vizinho partilhou os contactos.', '', 'mensagens', '', true ); // phpcs:ignore ?>
		<?php endif; ?>
		<ul class="condu-plain">
			<?php foreach ( $contactos as $c ) : ?>
				<?php $f = Db::get( 'fracoes', (int) $c->fracao_id ); ?>
				<li><strong><?php echo esc_html( $c->nome ); ?></strong> <span class="condu-small condu-muted">fração <?php echo esc_html( $f->designacao ); ?></span><br>
					<?php if ( $c->email ) : ?><a class="condu-small" href="mailto:<?php echo esc_attr( $c->email ); ?>"><?php echo esc_html( $c->email ); ?></a><?php endif; ?>
					<?php if ( $c->telefone ) : ?><span class="condu-small"> · <?php echo esc_html( $c->telefone ); ?></span><?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<p class="condu-small condu-muted">Os seus contactos só aparecem aqui se o autorizar no Perfil.</p>
	</aside>
</div>
