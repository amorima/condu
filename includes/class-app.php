<?php
/**
 * O CONDU como webapp (PWA): manifesto, service worker e página sem ligação.
 *
 * Tudo é servido pelo PHP a partir da raiz do sítio (?condu_pwa=…), porque o
 * servidor não deixa o WordPress escrever ficheiros e porque o domínio é
 * partilhado com os sítios de outros grupos: o service worker fica preso à
 * pasta do sítio (home_url) e nunca controla o resto do domínio.
 *
 * Privacidade: a cache guarda só o CSS, o JS e as fontes do CONDU e a página
 * sem ligação. As páginas da área (quotas, condóminos, documentos) nunca ficam
 * no aparelho, porque a cache do browser é partilhada por todo o domínio.
 *
 * Com a opção «app» desligada em CONDU › Definições, o manifesto deixa de
 * aparecer e o service worker servido apaga a cache e anula o registo.
 *
 * @package Condu
 */

namespace Condu;

defined( 'ABSPATH' ) || exit;

class App {

	/** Cor de fundo do arranque da app (cinzento da página). */
	private const FUNDO = '#F6F8FA';

	/** Cor da barra do sistema: branca, como a barra superior da área. */
	private const TEMA = '#FFFFFF';

	public static function init(): void {
		add_action( 'parse_request', array( __CLASS__, 'servir' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'cabecalho' ), 2 );
	}

	/** A webapp está ligada em CONDU › Definições. */
	public static function ativa(): bool {
		return ! empty( condu_settings()['app'] );
	}

	/** Endereço de um recurso da webapp (manifest, sw ou offline). */
	public static function url( string $recurso ): string {
		return add_query_arg( 'condu_pwa', $recurso, home_url( '/' ) );
	}

	/** Caminho da pasta do sítio, que é o âmbito da app e do service worker. */
	public static function ambito(): string {
		$caminho = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		return '' !== $caminho ? trailingslashit( $caminho ) : '/';
	}

	/** Etiquetas da webapp no cabeçalho das páginas do CONDU. */
	public static function cabecalho(): void {
		if ( ! self::ativa() || ! Frontend::e_pagina_app() ) {
			return;
		}
		$img = CONDU_URL . 'assets/img/';
		echo '<link rel="manifest" href="' . esc_url( self::url( 'manifest' ) ) . '">' . "\n";
		echo '<meta name="theme-color" content="' . esc_attr( self::TEMA ) . '">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-title" content="CONDU">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";
		echo '<link rel="apple-touch-icon" href="' . esc_url( $img . 'apple-touch-icon.png' ) . '">' . "\n";
		echo '<meta name="condu-sw" content="' . esc_url( self::url( 'sw' ) ) . '" data-ambito="' . esc_attr( self::ambito() ) . '">' . "\n";
		// Notificações: o condu.js confere a subscrição deste browser em cada página.
		$uid = get_current_user_id();
		if ( $uid && Push::ativa() ) {
			$chave = Push::chave_publica();
			if ( '' !== $chave ) {
				echo '<meta name="condu-push" content="' . esc_attr( $chave ) . '" data-url="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'condu_push' ) ) . '" data-conta="' . esc_attr( substr( wp_hash( 'condu_push_' . $uid ), 0, 16 ) ) . '">' . "\n";
			}
		}
	}

	/** Responde a ?condu_pwa=manifest|sw|offline e termina o pedido. */
	public static function servir(): void {
		$recurso = isset( $_GET['condu_pwa'] ) ? sanitize_key( wp_unslash( $_GET['condu_pwa'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $recurso ) {
			return;
		}
		if ( 'sw' === $recurso ) {
			self::service_worker();
		} elseif ( 'manifest' === $recurso && self::ativa() ) {
			self::manifesto();
		} elseif ( 'offline' === $recurso && self::ativa() ) {
			self::offline();
		} else {
			status_header( 404 );
			nocache_headers();
			exit;
		}
	}

	private static function manifesto(): void {
		$img    = CONDU_URL . 'assets/img/';
		$inicio = condu_url();
		$dados  = array(
			'id'               => (string) wp_parse_url( $inicio, PHP_URL_PATH ) . ( wp_parse_url( $inicio, PHP_URL_QUERY ) ? '?' . wp_parse_url( $inicio, PHP_URL_QUERY ) : '' ),
			'name'             => 'CONDU',
			'short_name'       => 'CONDU',
			'description'      => 'Administração de condomínios: quotas, ocorrências, assembleias e documentos.',
			'lang'             => 'pt-PT',
			'dir'              => 'ltr',
			'start_url'        => $inicio,
			'scope'            => self::ambito(),
			'display'          => 'standalone',
			'background_color' => self::FUNDO,
			'theme_color'      => self::TEMA,
			'icons'            => array(
				array(
					'src'     => $img . 'icone-192.png',
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $img . 'icone-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $img . 'icone-maskable-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
			),
		);
		status_header( 200 );
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_json_encode( $dados, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/** Prefixo das caches deste sítio: o domínio tem os sítios de outros grupos. */
	private static function prefixo_cache(): string {
		return 'condu-' . substr( md5( home_url( '/' ) ), 0, 8 ) . '-';
	}

	private static function service_worker(): void {
		status_header( 200 );
		header( 'Content-Type: application/javascript; charset=utf-8' );
		// Sem cache: o browser vê logo uma versão nova do service worker.
		header( 'Cache-Control: no-cache, no-store, must-revalidate' );
		header( 'Service-Worker-Allowed: ' . self::ambito() );
		header( 'X-Content-Type-Options: nosniff' );

		$prefixo = wp_json_encode( self::prefixo_cache() );
		if ( ! self::ativa() ) {
			// App desligada: apaga as caches do CONDU e anula o registo.
			echo "'use strict';\nvar PREFIXO = " . $prefixo . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo <<<'JS'
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
	e.waitUntil(caches.keys().then(function (nomes) {
		return Promise.all(nomes.filter(function (n) { return n.indexOf(PREFIXO) === 0; }).map(function (n) { return caches.delete(n); }));
	}).then(function () { return self.registration.unregister(); }));
});
JS;
			exit;
		}

		$ver       = rawurlencode( CONDU_VERSION );
		$precache  = array(
			self::url( 'offline' ),
			CONDU_URL . 'assets/css/condu.css?ver=' . $ver,
			CONDU_URL . 'assets/js/condu.js?ver=' . $ver,
		);
		if ( ! empty( condu_settings()['carregar_fontes'] ) ) {
			$precache[] = CONDU_URL . 'assets/css/fontes.css?ver=' . $ver;
		}
		echo "'use strict';\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var PREFIXO = ' . $prefixo . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var CACHE = PREFIXO + ' . wp_json_encode( CONDU_VERSION ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var OFFLINE = ' . wp_json_encode( self::url( 'offline' ), JSON_UNESCAPED_SLASHES ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var RECURSOS = ' . wp_json_encode( CONDU_URL . 'assets/', JSON_UNESCAPED_SLASHES ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var PRECACHE = ' . wp_json_encode( $precache, JSON_UNESCAPED_SLASHES ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var INICIO = ' . wp_json_encode( condu_url(), JSON_UNESCAPED_SLASHES ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var ICONE = ' . wp_json_encode( CONDU_URL . 'assets/img/icone-192.png', JSON_UNESCAPED_SLASHES ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo 'var BADGE = ' . wp_json_encode( CONDU_URL . 'assets/img/badge-96.png', JSON_UNESCAPED_SLASHES ) . ";\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo <<<'JS'

// Cada recurso guarda-se à parte: se um pedido falhar (por exemplo, o servidor
// sem memória), o service worker novo instala-se na mesma, com os avisos push.
self.addEventListener('install', function (e) {
	e.waitUntil(caches.open(CACHE).then(function (c) {
		return Promise.all(PRECACHE.map(function (u) {
			return c.add(u).catch(function () {});
		}));
	}).catch(function () {}).then(function () {
		return self.skipWaiting();
	}));
});

// Apaga as caches das versões anteriores do CONDU deste sítio.
self.addEventListener('activate', function (e) {
	e.waitUntil(caches.keys().then(function (nomes) {
		return Promise.all(nomes.filter(function (n) {
			return n.indexOf(PREFIXO) === 0 && n !== CACHE;
		}).map(function (n) {
			return caches.delete(n);
		}));
	}).then(function () {
		return self.clients.claim();
	}));
});

self.addEventListener('fetch', function (e) {
	var pedido = e.request;
	if (pedido.method !== 'GET') {
		return;
	}
	var url = new URL(pedido.url);
	if (url.origin !== self.location.origin) {
		return;
	}
	// Páginas: sempre da rede, nunca guardadas. Sem ligação, a página própria.
	if (pedido.mode === 'navigate') {
		e.respondWith(fetch(pedido).catch(function () {
			return caches.match(OFFLINE).then(function (guardada) {
				// Se a página sem ligação não ficou guardada na instalação, uma mínima.
				return guardada || new Response('<!doctype html><html lang="pt-PT"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Sem ligação | CONDU</title><body style="font-family:system-ui,sans-serif;padding:24px;text-align:center"><h1>Sem ligação à internet</h1><p>O CONDU precisa de ligação para mostrar os dados do condomínio.</p><button type="button" onclick="location.reload()">Tentar de novo</button></body></html>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
			});
		}));
		return;
	}
	// CSS, JS, fontes e imagens do CONDU: da cache, com o número da versão no endereço.
	if (pedido.url.indexOf(RECURSOS) === 0) {
		e.respondWith(caches.match(pedido).then(function (guardado) {
			if (guardado) {
				return guardado;
			}
			return fetch(pedido).then(function (resposta) {
				if (resposta.ok) {
					var copia = resposta.clone();
					caches.open(CACHE).then(function (c) {
						c.put(pedido, copia);
					});
				}
				return resposta;
			});
		}));
	}
});

// Notificações push (Condu\Push): o conteúdo chega cifrado e o browser decifra-o.
self.addEventListener('push', function (e) {
	var d = {};
	try {
		d = e.data ? e.data.json() : {};
	} catch (erro) {
		d = {};
	}
	var url = (typeof d.url === 'string' && d.url.indexOf(self.registration.scope) === 0) ? d.url : INICIO;
	e.waitUntil(self.registration.showNotification(d.titulo || 'CONDU', {
		body: d.texto || 'Tem novidades no CONDU.',
		icon: ICONE,
		badge: BADGE,
		tag: 'condu-' + (d.tag || 'aviso'),
		renotify: true,
		lang: 'pt-PT',
		data: { url: url }
	}));
});

// No clique, usa uma janela do CONDU já aberta ou abre uma nova, sempre dentro do âmbito.
self.addEventListener('notificationclick', function (e) {
	e.notification.close();
	var url = (e.notification.data && e.notification.data.url) || INICIO;
	if (url.indexOf(self.registration.scope) !== 0) {
		url = INICIO;
	}
	e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (janelas) {
		for (var i = 0; i < janelas.length; i++) {
			var j = janelas[i];
			if (j.url.indexOf(self.registration.scope) === 0 && 'focus' in j) {
				return j.focus().then(function (focada) {
					return focada.navigate(url);
				}).catch(function () {
					// Janela fora do controlo deste service worker: abre outra.
					return self.clients.openWindow(url);
				});
			}
		}
		return self.clients.openWindow(url);
	}));
});

// O browser renovou a subscrição: cria a nova com a mesma chave. O condu.js
// envia-a ao servidor na visita seguinte.
self.addEventListener('pushsubscriptionchange', function (e) {
	var antiga = e.oldSubscription;
	if (!antiga || !antiga.options || !antiga.options.applicationServerKey) {
		return;
	}
	e.waitUntil(self.registration.pushManager.subscribe({
		userVisibleOnly: true,
		applicationServerKey: antiga.options.applicationServerKey
	}));
});
JS;
		exit;
	}

	/** Página mostrada sem ligação: autónoma, sem dados de ninguém. */
	private static function offline(): void {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: no-cache' );
		header( 'X-Content-Type-Options: nosniff' );
		?>
<!doctype html>
<html lang="pt-PT">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="<?php echo esc_attr( self::TEMA ); ?>">
<meta name="robots" content="noindex">
<title>Sem ligação | CONDU</title>
<style>
body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; box-sizing: border-box; background: <?php echo esc_html( self::FUNDO ); ?>; color: #0F2A44; font: 16px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
main { max-width: 360px; text-align: center; }
svg { width: 56px; height: 56px; color: #1F4E79; }
h1 { font-size: 22px; line-height: 1.3; margin: 16px 0 8px; }
p { margin: 0 0 24px; color: #3D4F63; }
button { font: inherit; font-weight: 600; color: #fff; background: #1F4E79; border: 0; border-radius: 10px; padding: 12px 24px; cursor: pointer; }
button:focus-visible { outline: 3px solid #3A6EA5; outline-offset: 2px; }
</style>
</head>
<body>
<main>
	<svg viewBox="0 0 40 40" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M10 0h20a10 10 0 0 1 10 10v20a10 10 0 0 1-10 10H10A10 10 0 0 1 0 30V10A10 10 0 0 1 10 0Zm10 9a5.5 5.5 0 0 0-2.6 10.35L16 30h8l-1.4-10.65A5.5 5.5 0 0 0 20 9Z"/></svg>
	<h1>Sem ligação à internet</h1>
	<p>O CONDU precisa de ligação para mostrar os dados do condomínio. Quando a ligação voltar, tente de novo.</p>
	<button type="button" onclick="location.reload()">Tentar de novo</button>
</main>
</body>
</html>
		<?php
		exit;
	}
}
