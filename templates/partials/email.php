<?php
/**
 * Modelo das mensagens de correio eletrónico. Estilos em linha, porque os
 * clientes de email ignoram folhas de estilo.
 *
 * @package Condu
 * @var string $titulo
 * @var string $corpo HTML já escapado.
 * @var string $botao
 * @var string $url
 * @var string $rodape Opcional: texto do rodapé.
 */

defined( 'ABSPATH' ) || exit;
$rodape = isset( $rodape ) && '' !== (string) $rodape ? (string) $rodape : 'Recebe esta mensagem porque aceitou comunicações por correio eletrónico do seu condomínio. Para deixar de as receber, fale com a empresa gestora.';
?>
<!doctype html>
<html lang="pt-PT">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?php echo esc_html( $titulo ); ?></title></head>
<body style="margin:0;padding:0;background:#F6F8FA;font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:#22313F">
	<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F8FA;padding:32px 16px">
		<tr><td align="center">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border:1px solid #E1E6EB;border-radius:16px">
				<tr><td style="padding:24px 32px;border-bottom:1px solid #E1E6EB">
					<span style="display:inline-block;width:24px;height:24px;border-radius:6px;background:#1F4E79;vertical-align:middle"></span>
					<span style="font-weight:800;font-size:18px;letter-spacing:.02em;color:#1F4E79;vertical-align:middle;margin-left:8px">CONDU</span>
				</td></tr>
				<tr><td style="padding:32px">
					<h1 style="margin:0 0 16px;font-size:22px;line-height:30px;color:#173B5C"><?php echo esc_html( $titulo ); ?></h1>
					<div style="font-size:16px;line-height:26px;color:#22313F"><?php echo wp_kses_post( $corpo ); ?></div>
					<?php if ( $botao && $url ) : ?>
						<p style="margin:24px 0 0"><a href="<?php echo esc_url( $url ); ?>" style="display:inline-block;background:#1F4E79;color:#FFFFFF;text-decoration:none;font-weight:600;font-size:15px;line-height:20px;padding:12px 24px;border-radius:10px"><?php echo esc_html( $botao ); ?></a></p>
					<?php endif; ?>
				</td></tr>
				<tr><td style="padding:16px 32px;border-top:1px solid #E1E6EB;font-size:12px;line-height:16px;color:#4E5A67">
					<?php echo esc_html( $rodape ); ?>
				</td></tr>
			</table>
		</td></tr>
	</table>
</body>
</html>
