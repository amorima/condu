<?php
/**
 * Mensagens do condómino.
 *
 * @package Condu
 * @var int $cid
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="condu-head condu-head--icone"><span class="condu-head__icon"><?php echo condu_icon( 'mensagem', 24 ); // phpcs:ignore ?></span><h1 class="condu-h2">Mensagens</h1></div>
<?php echo condu_template( 'partials/mensagens', array( 'cid' => $cid ) ); // phpcs:ignore ?>
