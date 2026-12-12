/**
 * CONDU · comportamentos da área privada e do simulador. Sem dependências.
 */
( function () {
	'use strict';

	var cfg = window.conduCfg || {};
	var eur = new Intl.NumberFormat( 'pt-PT', { style: 'currency', currency: 'EUR' } );

	/* Confirmação antes de ações destrutivas. */
	document.addEventListener( 'click', function ( e ) {
		var el = e.target.closest( '[data-confirm]' );
		if ( el && ! window.confirm( el.getAttribute( 'data-confirm' ) ) ) {
			e.preventDefault();
		}
	} );

	/* Filtros que se aplicam ao escolher a opção. */
	document.addEventListener( 'change', function ( e ) {
		if ( e.target.matches( '[data-autosubmit]' ) && e.target.form ) {
			e.target.form.submit();
		}
	} );

	/* Validação do tamanho dos ficheiros antes do envio, com mensagem clara. */
	document.addEventListener( 'change', function ( e ) {
		var input = e.target;
		if ( ! input.matches( 'input[type="file"][data-maxbytes]' ) || ! input.files.length ) {
			return;
		}
		var max = parseInt( input.getAttribute( 'data-maxbytes' ), 10 );
		var field = input.closest( '.condu-field' );
		var help = field && field.querySelector( '.condu-field__help' );
		var file = input.files[ 0 ];
		var ok = /\.(pdf|jpe?g|png|docx|xlsx)$/i.test( file.name );
		var msg = '';
		if ( ! ok ) {
			msg = 'Formato não aceite. Use PDF, JPG, PNG, DOCX ou XLSX.';
		} else if ( file.size > max ) {
			msg = 'O ficheiro tem ' + ( file.size / 1048576 ).toFixed( 1 ).replace( '.', ',' ) + ' MB. O limite é ' + ( max / 1048576 ).toFixed( max % 1048576 ? 1 : 0 ).replace( '.', ',' ) + ' MB.';
		}
		if ( field ) {
			field.classList.toggle( 'condu-field--erro', !! msg );
		}
		if ( help ) {
			help.dataset.original = help.dataset.original || help.textContent;
			help.textContent = msg || help.dataset.original;
		}
		input.setCustomValidity( msg );
	} );

	/* Evita envios duplicados. */
	document.addEventListener( 'submit', function ( e ) {
		var form = e.target;
		if ( ! form.classList.contains( 'condu-form' ) ) {
			return;
		}
		if ( form.dataset.enviado ) {
			e.preventDefault();
			return;
		}
		form.dataset.enviado = '1';
		var btn = form.querySelector( 'button[type="submit"]' );
		if ( btn ) {
			btn.setAttribute( 'aria-disabled', 'true' );
		}
	} );

	/* Ao voltar atrás, o browser pode restaurar a página com os formulários marcados como enviados. */
	window.addEventListener( 'pageshow', function () {
		document.querySelectorAll( 'form.condu-form[data-enviado]' ).forEach( function ( f ) {
			delete f.dataset.enviado;
			var b = f.querySelector( 'button[type="submit"]' );
			if ( b ) {
				b.removeAttribute( 'aria-disabled' );
			}
		} );
	} );

	/*
	 * Abre o <details> apontado pelo endereço (por exemplo, #novo-condominio), ou os
	 * <details> que contêm o alvo, e dá o foco ao resumo.
	 */
	function abrirAlvo( id, focar ) {
		var el = null;
		if ( ! id ) {
			return;
		}
		try {
			el = document.getElementById( decodeURIComponent( id ) );
		} catch ( err ) {
			el = document.getElementById( id );
		}
		if ( ! el || ! el.closest( '.condu' ) ) {
			return;
		}
		var d = 'DETAILS' === el.tagName ? el : el.parentElement && el.parentElement.closest( 'details' );
		var alvo = d;
		while ( d ) {
			d.open = true;
			d = d.parentElement && d.parentElement.closest( 'details' );
		}
		if ( focar && alvo && 'DETAILS' === el.tagName ) {
			var s = alvo.querySelector( 'summary' );
			if ( s ) {
				s.focus();
			}
		}
	}

	document.addEventListener( 'click', function ( e ) {
		var a = e.target.closest && e.target.closest( 'a[href^="#"]' );
		if ( a && a.getAttribute( 'href' ).length > 1 ) {
			abrirAlvo( a.getAttribute( 'href' ).slice( 1 ), true );
		}
	} );
	window.addEventListener( 'hashchange', function () {
		abrirAlvo( window.location.hash.slice( 1 ), false );
	} );
	abrirAlvo( window.location.hash.slice( 1 ), false );

	/* Mostra o separador atual quando a barra de navegação tem deslocação horizontal. */
	function centrarAtual( barra ) {
		var a = barra.querySelector( '[aria-current="page"]' );
		if ( ! a || barra.scrollWidth <= barra.clientWidth ) {
			return;
		}
		var rb = barra.getBoundingClientRect();
		var ra = a.getBoundingClientRect();
		barra.scrollLeft += ( ra.left + ra.width / 2 ) - ( rb.left + rb.width / 2 );
	}
	document.querySelectorAll( '.condu .condu-tabs' ).forEach( centrarAtual );

	/* Simulador. */
	function subscricao( n ) {
		var restante = n, anterior = 0, total = 0;
		( cfg.escaloes || [] ).forEach( function ( e ) {
			if ( restante <= 0 ) {
				return;
			}
			var ate = parseInt( e.ate, 10 );
			var cabem = ate > 0 ? Math.min( restante, ate - anterior ) : restante;
			total += cabem * parseFloat( e.preco );
			restante -= cabem;
			anterior = ate;
		} );
		return Math.max( cfg.minimo || 0, total );
	}

	function tarifa( meio, valor ) {
		var t = ( cfg.tarifas || {} )[ meio ];
		return t ? Math.round( ( valor * t[ 0 ] / 100 + t[ 1 ] ) * 100 ) / 100 : 0;
	}

	function sim( root ) {
		var v = function ( k ) {
			var el = root.querySelector( '[data-sim="' + k + '"]' );
			return el ? el.value : '';
		};
		var out = function ( k, val ) {
			var el = root.querySelector( '[data-out="' + k + '"]' );
			if ( el ) {
				el.textContent = eur.format( val );
			}
		};
		function calc() {
			var n = Math.max( 0, parseInt( v( 'fracoes' ), 10 ) || 0 );
			var online = Math.max( 0, parseFloat( v( 'online' ) ) || 0 );
			var mensal = subscricao( n );
			var com = online * ( cfg.comissao || 0 ) / 100;
			out( 'mensal', mensal );
			out( 'comissao', com );
			out( 'total', mensal + com );
			out( 'anual', mensal * 10 );

			var p = cfg.precos || {};
			var dig = Math.max( 0, parseInt( v( 'digitais' ), 10 ) || 0 );
			var pre = Math.max( 0, parseInt( v( 'presenciais' ), 10 ) || 0 );
			var regime = v( 'regime' );
			var serv = regime === 'digital' ? ( dig + pre ) * p.digital : regime === 'tradicional' ? ( dig + pre ) * p.presencial : dig * p.hibridoDigital + pre * p.presencial;
			out( 'servico', serv );

			var q = Math.max( 0, parseFloat( v( 'quota' ) ) || 0 );
			[ 'card', 'sepa_debit', 'multibanco' ].forEach( function ( m ) {
				var t = tarifa( m, q );
				out( 'q_' + m, q );
				out( 't_' + m, t );
				out( 'r_' + m, q - t );
			} );
		}
		root.addEventListener( 'input', calc );
		root.addEventListener( 'change', calc );
		calc();
	}

	document.querySelectorAll( '[data-condu-sim]' ).forEach( sim );

	/*
	 * Shell da aplicação: menu lateral recolhível (estado em localStorage
	 * 'condu-nav'), gaveta em ecrãs estreitos e menu do utilizador.
	 */
	var raiz = document.documentElement;
	raiz.classList.add( 'condu-js' );

	function menuUtilizadorAberto() {
		return document.querySelector( '.condu-umenu[open]' );
	}

	/* Menu do utilizador: fecha ao clicar fora. */
	document.addEventListener( 'click', function ( e ) {
		document.querySelectorAll( '.condu-umenu[open]' ).forEach( function ( d ) {
			if ( ! d.contains( e.target ) ) {
				d.removeAttribute( 'open' );
			}
		} );
	} );

	function iniciarShell( shell ) {
		var nav = shell.querySelector( '.condu-nav' );
		var botao = shell.querySelector( '[data-condu-nav-toggle]' );
		var veu = shell.querySelector( '[data-condu-nav-veu]' );
		var conteudo = shell.querySelector( '.condu-conteudo' );
		var estreito = window.matchMedia( '(max-width: 959.98px)' );

		if ( ! nav || ! botao ) {
			return null;
		}

		function ler() {
			try {
				return window.localStorage.getItem( 'condu-nav' );
			} catch ( err ) {
				return null;
			}
		}
		function guardar( v ) {
			try {
				window.localStorage.setItem( 'condu-nav', v );
			} catch ( err ) {}
		}
		function recolhido() {
			return raiz.classList.contains( 'condu-nav-recolhido' );
		}
		function aberta() {
			return shell.classList.contains( 'is-gaveta' );
		}

		/*
		 * Com o menu recolhido, o nome de cada item aparece numa dica em CSS
		 * (::after com attr(data-rotulo), em :hover e :focus-visible). A dica é
		 * fixa à janela, para não ser cortada pelo deslocamento do menu; aqui só
		 * se indica a posição do item.
		 */
		var dicaAtual = null;
		function posicionarDica( el ) {
			dicaAtual = el;
			if ( ! el || ! recolhido() || estreito.matches ) {
				return;
			}
			var r = el.getBoundingClientRect();
			el.style.setProperty( '--condu-dica-x', Math.round( r.right ) + 'px' );
			el.style.setProperty( '--condu-dica-y', Math.round( r.top + r.height / 2 ) + 'px' );
		}
		nav.addEventListener( 'mouseover', function ( e ) {
			posicionarDica( e.target.closest( '[data-rotulo]' ) );
		} );
		nav.addEventListener( 'focusin', function ( e ) {
			posicionarDica( e.target.closest( '[data-rotulo]' ) );
		} );
		nav.addEventListener( 'scroll', function () {
			if ( dicaAtual ) {
				posicionarDica( dicaAtual );
			}
		}, { passive: true } );

		function dicas() {
			/* Restos do title das versões anteriores: a dica é só a de CSS. */
			nav.querySelectorAll( '[data-rotulo][title]' ).forEach( function ( a ) {
				a.removeAttribute( 'title' );
			} );
		}

		function atualizar() {
			var expandido = estreito.matches ? aberta() : ! recolhido();
			var rotulo = estreito.matches ?
				( aberta() ? 'Fechar o menu' : 'Abrir o menu' ) :
				( recolhido() ? 'Expandir o menu lateral' : 'Recolher o menu lateral' );
			botao.setAttribute( 'aria-expanded', expandido ? 'true' : 'false' );
			botao.setAttribute( 'aria-label', rotulo );
			botao.setAttribute( 'title', rotulo );
			dicas();
		}

		function abrirGaveta() {
			shell.classList.add( 'is-gaveta' );
			raiz.classList.add( 'condu-sem-scroll' );
			if ( veu ) {
				veu.hidden = false;
			}
			if ( conteudo ) {
				conteudo.setAttribute( 'inert', '' );
			}
			atualizar();
			var primeiro = nav.querySelector( '[aria-current="page"]' ) || nav.querySelector( 'a, select, button, input' );
			if ( primeiro ) {
				primeiro.focus();
			}
		}

		function fecharGaveta( devolverFoco ) {
			if ( ! aberta() ) {
				return;
			}
			shell.classList.remove( 'is-gaveta' );
			raiz.classList.remove( 'condu-sem-scroll' );
			if ( veu ) {
				veu.hidden = true;
			}
			if ( conteudo ) {
				conteudo.removeAttribute( 'inert' );
			}
			atualizar();
			if ( devolverFoco ) {
				botao.focus();
			}
		}

		botao.addEventListener( 'click', function () {
			if ( estreito.matches ) {
				if ( aberta() ) {
					fecharGaveta( true );
				} else {
					abrirGaveta();
				}
				return;
			}
			raiz.classList.toggle( 'condu-nav-recolhido' );
			guardar( recolhido() ? 'recolhido' : 'expandido' );
			atualizar();
		} );

		/*
		 * Menu recolhido: o avatar do condomínio expande o menu e põe o foco no
		 * seletor de condomínio, que só aparece com o menu largo.
		 */
		nav.addEventListener( 'click', function ( e ) {
			if ( ! e.target.closest( '[data-condu-nav-expandir]' ) ) {
				return;
			}
			raiz.classList.remove( 'condu-nav-recolhido' );
			guardar( 'expandido' );
			atualizar();
			var seletor = nav.querySelector( '.condu-nav__trocar select' );
			if ( seletor ) {
				seletor.focus();
			}
		} );

		if ( veu ) {
			veu.addEventListener( 'click', function () {
				fecharGaveta( true );
			} );
		}

		/* Escolher um item fecha a gaveta. */
		nav.addEventListener( 'click', function ( e ) {
			if ( estreito.matches && e.target.closest( 'a' ) ) {
				fecharGaveta( false );
			}
		} );

		function mudouLargura() {
			fecharGaveta( false );
			atualizar();
		}
		if ( estreito.addEventListener ) {
			estreito.addEventListener( 'change', mudouLargura );
		} else if ( estreito.addListener ) {
			estreito.addListener( mudouLargura );
		}

		/* Caso o script do cabeçalho não tenha corrido (por exemplo, dentro do tema). */
		if ( 'recolhido' === ler() ) {
			raiz.classList.add( 'condu-nav-recolhido' );
		}
		atualizar();

		return { aberta: aberta, fechar: fecharGaveta };
	}

	/*
	 * Formulário recusado no pedido anterior (data-condu-erro): abre os
	 * <details> à volta e põe o foco no campo errado ou na mensagem de erro.
	 */
	var recusado = document.querySelector( 'form[data-condu-erro]' );
	if ( recusado ) {
		for ( var pai = recusado.parentElement; pai; pai = pai.parentElement ) {
			if ( 'DETAILS' === pai.tagName ) {
				pai.open = true;
			}
		}
		var alvoErro = recusado.querySelector( '[aria-invalid="true"]' ) || recusado.querySelector( '.condu-form__erro' );
		if ( alvoErro ) {
			alvoErro.focus( { preventScroll: true } );
			alvoErro.scrollIntoView( { block: 'center' } );
		}
	}

	var gavetas = [];
	document.querySelectorAll( '.condu-shell' ).forEach( function ( s ) {
		var g = iniciarShell( s );
		if ( g ) {
			gavetas.push( g );
		}
	} );

	/* Esc fecha primeiro o menu do utilizador e depois a gaveta. */
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key && 'Esc' !== e.key ) {
			return;
		}
		var d = menuUtilizadorAberto();
		if ( d ) {
			d.removeAttribute( 'open' );
			var s = d.querySelector( 'summary' );
			if ( s ) {
				s.focus();
			}
			return;
		}
		gavetas.forEach( function ( g ) {
			if ( g.aberta() ) {
				g.fechar( true );
			}
		} );
	} );
}() );

/*
 * Campos de ficheiro com formatos próprios (data-formatos="jpg,jpeg,png,webp"),
 * como a imagem de perfil. Corre depois da validação geral de data-maxbytes e
 * substitui a mensagem dela, que só conhece os formatos dos documentos.
 */
( function () {
	'use strict';

	document.addEventListener( 'change', function ( e ) {
		var input = e.target;
		if ( ! input.matches || ! input.matches( 'input[type="file"][data-formatos]' ) || ! input.files.length ) {
			return;
		}
		var formatos = input.getAttribute( 'data-formatos' ).toLowerCase().split( /[\s,]+/ );
		var max = parseInt( input.getAttribute( 'data-maxbytes' ), 10 ) || 0;
		var file = input.files[ 0 ];
		var ext = file.name.indexOf( '.' ) > -1 ? file.name.split( '.' ).pop().toLowerCase() : '';
		var field = input.closest( '.condu-field' );
		var help = field && field.querySelector( '.condu-field__help' );
		var msg = '';
		if ( ! ext || formatos.indexOf( ext ) === -1 ) {
			msg = input.getAttribute( 'data-formatos-erro' ) || 'Formato não aceite.';
		} else if ( max && file.size > max ) {
			msg = 'O ficheiro tem ' + ( file.size / 1048576 ).toFixed( 1 ).replace( '.', ',' ) + ' MB. O limite é ' + ( max / 1048576 ).toFixed( max % 1048576 ? 1 : 0 ).replace( '.', ',' ) + ' MB.';
		}
		if ( field ) {
			field.classList.toggle( 'condu-field--erro', !! msg );
		}
		if ( help ) {
			help.dataset.original = help.dataset.original || help.textContent;
			help.textContent = msg || help.dataset.original;
		}
		input.setCustomValidity( msg );
	} );
}() );

/*
 * Equipa: o perfil escolhido preenche a grelha de níveis por área; mexer na
 * grelha passa o perfil a Personalizado (ou ao perfil com os mesmos níveis).
 * Escolher um condomínio marca «Só os escolhidos».
 */
( function () {
	'use strict';

	function perfis( caixa ) {
		try {
			return JSON.parse( caixa.getAttribute( 'data-condu-perfis' ) || '{}' );
		} catch ( err ) {
			return {};
		}
	}

	document.addEventListener( 'change', function ( e ) {
		var el = e.target;
		if ( ! el.matches ) {
			return;
		}
		var caixa = el.closest( '[data-condu-perfis]' );
		if ( ! caixa ) {
			return;
		}
		var lista = perfis( caixa );
		if ( el.matches( '[data-condu-perfil]' ) ) {
			var niveis = lista[ el.value ];
			if ( ! niveis ) {
				return; // Personalizado: a grelha fica como está.
			}
			Object.keys( niveis ).forEach( function ( area ) {
				var r = caixa.querySelector( 'input[data-condu-perm="' + area + '"][value="' + niveis[ area ] + '"]' );
				if ( r ) {
					r.checked = true;
				}
			} );
		} else if ( el.matches( 'input[data-condu-perm]' ) ) {
			var atual = {};
			caixa.querySelectorAll( 'input[data-condu-perm]:checked' ).forEach( function ( r ) {
				atual[ r.getAttribute( 'data-condu-perm' ) ] = r.value;
			} );
			var nome = 'personalizado';
			Object.keys( lista ).some( function ( k ) {
				var igual = Object.keys( lista[ k ] ).every( function ( a ) {
					return lista[ k ][ a ] === atual[ a ];
				} );
				if ( igual ) {
					nome = k;
				}
				return igual;
			} );
			var sel = caixa.querySelector( '[data-condu-perfil]' );
			if ( sel ) {
				sel.value = nome;
			}
		} else if ( el.matches( 'input[name="condominios[]"]' ) && el.checked ) {
			var alguns = caixa.querySelector( 'input[name="ambito"][value="alguns"]' );
			if ( alguns ) {
				alguns.checked = true;
			}
		}
	} );
}() );

/*
 * Tutorial da primeira entrada (Condu\Tutorial): balões que apontam as funções
 * principais. Abre sozinho na primeira vez, salta-se com o botão «Saltar
 * tutorial», um só, no canto inferior direito, ou com Esc, e revê-se em «Ver
 * tutorial», nas definições da conta (partials/tutorial-rever). Cada passo aponta um
 * elemento [data-tour]; os passos sem elemento na página (por exemplo, itens a
 * que um funcionário não tem acesso) ficam de fora, e os de elementos fora do
 * ecrã (gaveta fechada em ecrãs estreitos) aparecem ao centro.
 */
( function () {
	'use strict';

	var fonte = document.getElementById( 'condu-tour-dados' );
	if ( ! fonte ) {
		return;
	}
	var dados;
	try {
		dados = JSON.parse( fonte.textContent );
	} catch ( err ) {
		return;
	}
	if ( ! dados || ! dados.passos || ! dados.passos.length ) {
		return;
	}
	document.querySelectorAll( '[data-condu-tour-item]' ).forEach( function ( li ) {
		li.hidden = false;
	} );

	var raiz = fonte.closest( '.condu' ) || document.body;
	var t = null;

	function alvos( p ) {
		return p.alvo ? document.querySelectorAll( '[data-tour="' + p.alvo + '"]' ) : [];
	}

	/* Elemento visível dentro da janela, ou null (passo ao centro). */
	function alvoVisivel( p ) {
		var els = alvos( p );
		for ( var i = 0; i < els.length; i++ ) {
			var r = els[ i ].getBoundingClientRect();
			var s = window.getComputedStyle( els[ i ] );
			if ( r.width > 0 && r.height > 0 && r.right > 0 && r.left < window.innerWidth && s.visibility !== 'hidden' ) {
				return els[ i ];
			}
		}
		return null;
	}

	function criar( tag, cls, texto ) {
		var el = document.createElement( tag );
		if ( cls ) {
			el.className = cls;
		}
		if ( texto ) {
			el.textContent = texto;
		}
		return el;
	}

	function botao( texto, estilo, acao ) {
		var b = criar( 'button', 'condu-btn condu-btn--' + estilo, texto );
		b.type = 'button';
		b.setAttribute( 'data-acao', acao );
		return b;
	}

	/* Grava que o tutorial foi visto (Actions::a_tutorial), sem sair da página. */
	function marcar() {
		var fd = new FormData();
		fd.append( 'action', 'condu_tutorial' );
		fd.append( '_condu_nonce', dados.nonce );
		fd.append( 'perfil', dados.perfil );
		fd.append( 'beacon', '1' );
		if ( navigator.sendBeacon && navigator.sendBeacon( dados.url, fd ) ) {
			return;
		}
		if ( window.fetch ) {
			window.fetch( dados.url, { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true } ).catch( function () {} );
		}
	}

	function posicionar() {
		if ( ! t ) {
			return;
		}
		var b = t.balao;
		var m = 12;
		var alvo = t.alvo;
		var w = b.offsetWidth;
		var h = b.offsetHeight;
		var vw = window.innerWidth;
		// O balão não tapa o botão «Saltar tutorial», no canto inferior direito.
		var vh = window.innerHeight - ( t.saltar && ! t.saltar.hidden ? t.saltar.offsetHeight + m : 0 );
		if ( ! alvo ) {
			b.setAttribute( 'data-lado', 'centro' );
			b.style.left = Math.max( m, Math.round( ( vw - w ) / 2 ) ) + 'px';
			b.style.top = Math.max( m, Math.round( ( vh - h ) / 2 ) ) + 'px';
			t.realce.className = 'condu-tour__realce condu-tour__realce--total';
			t.realce.removeAttribute( 'style' );
			return;
		}
		var r = alvo.getBoundingClientRect();
		var folga = 6;
		t.realce.className = 'condu-tour__realce';
		t.realce.style.left = ( r.left - folga ) + 'px';
		t.realce.style.top = ( r.top - folga ) + 'px';
		t.realce.style.width = ( r.width + folga * 2 ) + 'px';
		t.realce.style.height = ( r.height + folga * 2 ) + 'px';

		var lado;
		var x;
		var y;
		if ( r.right + 16 + w + m <= vw && r.left < vw / 3 ) {
			lado = 'direita';
			x = r.right + 16;
			y = r.top + r.height / 2 - h / 2;
		} else if ( r.bottom + 16 + h + m <= vh ) {
			lado = 'baixo';
			x = r.left + r.width / 2 - w / 2;
			y = r.bottom + 16;
		} else {
			lado = 'cima';
			x = r.left + r.width / 2 - w / 2;
			y = r.top - 16 - h;
		}
		x = Math.min( Math.max( m, x ), vw - w - m );
		// Em ecrãs baixos, o topo do balão nunca sai do ecrã: aí o Saltar fica por cima dele.
		y = Math.max( m, Math.min( Math.max( m, y ), vh - h - m ) );
		b.setAttribute( 'data-lado', lado );
		b.style.left = Math.round( x ) + 'px';
		b.style.top = Math.round( y ) + 'px';
		// A seta aponta o centro do alvo, mesmo com o balão encostado à margem.
		if ( 'direita' === lado ) {
			b.style.setProperty( '--condu-seta', Math.round( Math.min( Math.max( 16, r.top + r.height / 2 - y ), h - 16 ) ) + 'px' );
		} else {
			b.style.setProperty( '--condu-seta', Math.round( Math.min( Math.max( 16, r.left + r.width / 2 - x ), w - 16 ) ) + 'px' );
		}
	}

	function mostrar( i ) {
		var p = t.passos[ i ];
		t.i = i;
		t.alvo = alvoVisivel( p );
		if ( t.alvo && t.alvo.scrollIntoView ) {
			var r = t.alvo.getBoundingClientRect();
			if ( r.top < 0 || r.bottom > window.innerHeight ) {
				t.alvo.scrollIntoView( { block: 'center' } );
			}
		}
		t.contador.textContent = 'Passo ' + ( i + 1 ) + ' de ' + t.passos.length;
		t.titulo.textContent = p.titulo;
		t.texto.textContent = p.texto;
		t.anterior.hidden = 0 === i;
		var ultimo = i === t.passos.length - 1;
		t.seguinte.textContent = ultimo ? 'Concluir' : 'Seguinte';
		t.saltar.hidden = ultimo;
		posicionar();
		t.titulo.focus();
	}

	function fechar() {
		if ( ! t ) {
			return;
		}
		var voltar = t.foco;
		t.balao.remove();
		t.realce.remove();
		t.saltar.remove();
		window.removeEventListener( 'resize', posicionar );
		window.removeEventListener( 'scroll', posicionar, true );
		document.removeEventListener( 'keydown', teclas, true );
		t = null;
		marcar();
		if ( voltar && document.contains( voltar ) && voltar.focus ) {
			voltar.focus();
		}
	}

	function teclas( e ) {
		if ( ! t ) {
			return;
		}
		if ( 'Escape' === e.key ) {
			e.preventDefault();
			fechar();
		} else if ( t.balao.contains( document.activeElement ) && ( 'ArrowRight' === e.key || 'ArrowLeft' === e.key ) ) {
			e.preventDefault();
			if ( 'ArrowRight' === e.key ) {
				if ( t.i < t.passos.length - 1 ) {
					mostrar( t.i + 1 );
				}
			} else if ( t.i > 0 ) {
				mostrar( t.i - 1 );
			}
		}
	}

	function abrir( foco ) {
		if ( t ) {
			return;
		}
		var passos = dados.passos.filter( function ( p ) {
			return ! p.alvo || alvos( p ).length > 0;
		} );
		if ( ! passos.length ) {
			return;
		}
		var balao = criar( 'div', 'condu-tour' );
		balao.setAttribute( 'role', 'dialog' );
		balao.setAttribute( 'aria-labelledby', 'condu-tour-titulo' );
		balao.setAttribute( 'aria-describedby', 'condu-tour-texto' );
		var contador = criar( 'p', 'condu-tour__passo' );
		var titulo = criar( 'h2', 'condu-tour__titulo' );
		titulo.id = 'condu-tour-titulo';
		titulo.tabIndex = -1;
		var texto = criar( 'p', 'condu-tour__texto' );
		texto.id = 'condu-tour-texto';
		var acoes = criar( 'div', 'condu-tour__acoes' );
		var nav = criar( 'div', 'condu-tour__nav' );
		var anterior = botao( 'Anterior', 'secundario', 'anterior' );
		var seguinte = botao( 'Seguinte', 'primario', 'seguinte' );
		nav.appendChild( anterior );
		nav.appendChild( seguinte );
		acoes.appendChild( nav );
		balao.appendChild( contador );
		balao.appendChild( titulo );
		balao.appendChild( texto );
		balao.appendChild( acoes );
		var realce = criar( 'div', 'condu-tour__realce' );
		realce.setAttribute( 'aria-hidden', 'true' );
		raiz.appendChild( realce );
		raiz.appendChild( balao );
		// Um só «Saltar tutorial», fora do balão, feito no servidor com o design system.
		var modelo = document.getElementById( 'condu-tour-saltar' );
		var saltar = modelo && modelo.content && modelo.content.firstElementChild ? modelo.content.firstElementChild.cloneNode( true ) : botao( 'Saltar tutorial', 'claro condu-tour__saltar', 'saltar' );
		raiz.appendChild( saltar );

		t = {
			passos: passos,
			i: 0,
			balao: balao,
			realce: realce,
			contador: contador,
			titulo: titulo,
			texto: texto,
			saltar: saltar,
			anterior: anterior,
			seguinte: seguinte,
			alvo: null,
			foco: foco || document.activeElement
		};
		saltar.addEventListener( 'click', fechar );
		balao.addEventListener( 'click', function ( e ) {
			var b = e.target.closest( '[data-acao]' );
			if ( ! b || ! t ) {
				return;
			}
			var acao = b.getAttribute( 'data-acao' );
			if ( 'anterior' === acao && t.i > 0 ) {
				mostrar( t.i - 1 );
			} else if ( 'seguinte' === acao ) {
				if ( t.i < t.passos.length - 1 ) {
					mostrar( t.i + 1 );
				} else {
					fechar();
				}
			}
		} );
		window.addEventListener( 'resize', posicionar );
		window.addEventListener( 'scroll', posicionar, true );
		document.addEventListener( 'keydown', teclas, true );
		mostrar( 0 );
	}

	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest && e.target.closest( '[data-condu-tour-abrir]' );
		if ( ! b ) {
			return;
		}
		e.preventDefault();
		var menu = b.closest( 'details' );
		var resumo = menu && menu.querySelector( 'summary' );
		if ( menu ) {
			menu.removeAttribute( 'open' );
		}
		abrir( resumo );
	} );

	if ( dados.auto ) {
		window.setTimeout( function () {
			abrir( null );
		}, 400 );
	}
}() );

/**
 * Botão do Google (Google Identity Services). Desenha o botão oficial com
 * renderButton e, quando o Google devolve o ID token, envia o formulário do
 * CONDU que contém o botão. Um valor aleatório vai no cookie g_csrf_token, no
 * campo com o mesmo nome e no nonce do token: o servidor exige os três iguais.
 */
( function () {
	'use strict';

	var caixas = Array.prototype.slice.call( document.querySelectorAll( '[data-condu-google]' ) );
	if ( ! caixas.length || ! window.crypto || ! window.crypto.getRandomValues ) {
		return;
	}

	var bytes = new Uint8Array( 16 );
	window.crypto.getRandomValues( bytes );
	var nonce = Array.prototype.map.call( bytes, function ( b ) {
		return ( '0' + b.toString( 16 ) ).slice( -2 );
	} ).join( '' );
	var primeira = caixas[ 0 ];
	document.cookie = 'g_csrf_token=' + nonce + '; path=' + ( primeira.getAttribute( 'data-caminho' ) || '/' ) + '; SameSite=Strict' + ( 'https:' === window.location.protocol ? '; Secure' : '' );

	/* O botão onde a pessoa está: o Google não diz qual foi usado. */
	var ativa = primeira;
	caixas.forEach( function ( c ) {
		c.addEventListener( 'mouseenter', function () { ativa = c; } );
		c.addEventListener( 'focusin', function () { ativa = c; } );
	} );

	function recebido( r ) {
		var form = ativa.closest( 'form' );
		if ( ! r || ! r.credential || ! form ) {
			return;
		}
		form.querySelector( '[name="credential"]' ).value = r.credential;
		form.querySelector( '[name="g_csrf_token"]' ).value = nonce;
		form.submit();
	}

	var contextos = { signup_with: 'signup', continue_with: 'use' };
	var iniciado = false;
	function iniciar() {
		if ( iniciado || ! window.google || ! window.google.accounts || ! window.google.accounts.id ) {
			return;
		}
		iniciado = true;
		window.google.accounts.id.initialize( {
			client_id: primeira.getAttribute( 'data-client' ),
			callback: recebido,
			nonce: nonce,
			ux_mode: 'popup',
			auto_select: false,
			context: contextos[ primeira.getAttribute( 'data-texto' ) ] || 'signin',
			itp_support: true
		} );
		caixas.forEach( desenhar );

		/* O Google desenha o botão com uma largura fixa: volta a desenhá-lo quando a do contentor muda. */
		var espera = null;
		window.addEventListener( 'resize', function () {
			window.clearTimeout( espera );
			espera = window.setTimeout( function () {
				caixas.forEach( function ( c ) {
					if ( Math.abs( largura( c ) - ( parseInt( c.getAttribute( 'data-largura' ), 10 ) || 0 ) ) >= 8 ) {
						desenhar( c );
					}
				} );
			}, 200 );
		} );
	}

	/* Largura disponível, entre os 200 e os 400 px que o Google aceita. */
	function largura( c ) {
		return Math.max( 200, Math.min( 400, Math.floor( c.clientWidth ) || 320 ) );
	}

	function desenhar( c ) {
		var l = largura( c );
		c.setAttribute( 'data-largura', String( l ) );
		c.innerHTML = '';
		window.google.accounts.id.renderButton( c, {
			type: 'standard',
			theme: 'outline',
			size: 'large',
			text: c.getAttribute( 'data-texto' ) || 'signin_with',
			shape: 'rectangular',
			logo_alignment: 'center',
			width: l,
			locale: 'pt-PT'
		} );
	}

	if ( window.google && window.google.accounts && window.google.accounts.id ) {
		iniciar();
	} else {
		var anterior = window.onGoogleLibraryLoad;
		window.onGoogleLibraryLoad = function () {
			if ( 'function' === typeof anterior ) {
				anterior();
			}
			iniciar();
		};
	}

	/* Sem biblioteca ao fim de 10 segundos (rede, bloqueador): explica. */
	window.setTimeout( function () {
		iniciar();
		if ( ! iniciado ) {
			caixas.forEach( function ( c ) {
				var aviso = c.parentNode.querySelector( '.condu-google__falhou' );
				if ( aviso ) {
					aviso.hidden = false;
				}
			} );
		}
	}, 10000 );
}() );

/*
 * Desafio do Cloudflare Turnstile na entrada: a Cloudflare não o desenha com
 * menos de 300 px. Em ecrãs estreitos, encolhe-se o widget inteiro à largura
 * do formulário, como um botão, em vez de o deixar sair da caixa.
 */
( function () {
	var MINIMO = 300;
	var caixas = document.querySelectorAll( '.condu-auth__extra' );
	if ( ! caixas.length ) {
		return;
	}

	function ajustar( caixa ) {
		var w = caixa.querySelector( '.cf-turnstile' );
		if ( ! w ) {
			return;
		}
		var largura = caixa.clientWidth;
		if ( largura > 0 && largura < MINIMO ) {
			var escala = largura / MINIMO;
			caixa.classList.add( 'condu-auth__extra--escala' );
			w.style.width = MINIMO + 'px';
			w.style.transform = 'scale(' + escala + ')';
			// A escala não muda o espaço ocupado: tira-se a altura que sobra.
			w.style.marginBottom = ( w.offsetHeight * ( escala - 1 ) ) + 'px';
		} else {
			caixa.classList.remove( 'condu-auth__extra--escala' );
			w.style.width = '';
			w.style.transform = '';
			w.style.marginBottom = '';
		}
	}

	caixas.forEach( function ( caixa ) {
		ajustar( caixa );
		if ( window.ResizeObserver ) {
			var ro = new ResizeObserver( function () {
				ajustar( caixa );
			} );
			ro.observe( caixa );
			// A altura do widget só se conhece depois de a Cloudflare o desenhar.
			var w = caixa.querySelector( '.cf-turnstile' );
			if ( w ) {
				ro.observe( w );
			}
		} else {
			window.addEventListener( 'resize', function () {
				ajustar( caixa );
			} );
		}
	} );
}() );

/*
 * Webapp (Condu\App): regista o service worker e mostra o cartão «App CONDU»
 * com o botão de instalação (Chrome e Edge) ou as instruções (Safari no iOS).
 */
( function () {
	var meta = document.querySelector( 'meta[name="condu-sw"]' );
	if ( meta && 'serviceWorker' in navigator && window.isSecureContext ) {
		window.addEventListener( 'load', function () {
			navigator.serviceWorker.register( meta.content, { scope: meta.getAttribute( 'data-ambito' ) } ).catch( function ( e ) {
				if ( window.console ) {
					window.console.warn( 'CONDU: o service worker não ficou registado.', e );
				}
			} );
		} );
	}

	var cartao = document.querySelector( '[data-condu-app]' );
	if ( ! cartao ) {
		return;
	}
	var instalada = ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches ) || true === window.navigator.standalone;
	if ( instalada ) {
		return;
	}
	var botao = cartao.querySelector( '[data-condu-app-instalar]' );
	var ios = cartao.querySelector( '[data-condu-app-ios]' );
	var outros = cartao.querySelector( '[data-condu-app-outros]' );
	var eIos = /iphone|ipad|ipod/i.test( navigator.userAgent ) || ( 'MacIntel' === navigator.platform && navigator.maxTouchPoints > 1 );
	var pedido = null;

	cartao.hidden = false;
	if ( eIos ) {
		ios.hidden = false;
	} else {
		outros.hidden = false;
	}

	// O Chrome e o Edge deixam instalar com um botão próprio.
	window.addEventListener( 'beforeinstallprompt', function ( e ) {
		e.preventDefault();
		pedido = e;
		botao.hidden = false;
		outros.hidden = true;
	} );
	botao.querySelector( 'button' ).addEventListener( 'click', function () {
		if ( ! pedido ) {
			return;
		}
		pedido.prompt();
		pedido.userChoice.then( function ( r ) {
			if ( r && 'accepted' === r.outcome ) {
				cartao.hidden = true;
			}
			pedido = null;
			botao.hidden = true;
		} );
	} );
	window.addEventListener( 'appinstalled', function () {
		cartao.hidden = true;
	} );
}() );

/*
 * Notificações push (Condu\Push). O cartão «Notificações» ativa ou desativa
 * este browser. Em cada página, a subscrição deste browser é conferida com o
 * servidor: se era de outra conta (aparelho partilhado), é anulada. Ao sair, o
 * servidor esquece este browser até a mesma conta voltar a entrar. O teste de
 * envio está no wp-admin (CONDU › Definições).
 */
( function () {
	var meta = document.querySelector( 'meta[name="condu-push"]' );
	var metaSw = document.querySelector( 'meta[name="condu-sw"]' );
	var cartao = document.querySelector( '[data-condu-push-cartao]' );
	var MARCA = 'condu-push';
	var suporta = !! meta && !! metaSw && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;
	var conta = meta ? meta.getAttribute( 'data-conta' ) : '';

	function ler( chave, guardado ) {
		try {
			return guardado.getItem( chave );
		} catch ( e ) {
			return null;
		}
	}

	function gravar( chave, valor, guardado ) {
		try {
			if ( null === valor ) {
				guardado.removeItem( chave );
			} else {
				guardado.setItem( chave, valor );
			}
		} catch ( e ) {}
	}

	/*
	 * Pedido à ação condu_push (Actions::a_push), com a subscrição deste browser.
	 * Uma resposta que não seja JSON (sessão ou nonce expirados: o servidor
	 * redireciona para uma página) é um erro.
	 */
	function pedir( op, sub ) {
		var fd = new FormData();
		fd.append( 'action', 'condu_push' );
		fd.append( '_condu_nonce', meta.getAttribute( 'data-nonce' ) );
		fd.append( 'op', op );
		if ( sub ) {
			var j = sub.toJSON();
			fd.append( 'endpoint', j.endpoint || '' );
			if ( j.keys ) {
				fd.append( 'p256dh', j.keys.p256dh || '' );
				fd.append( 'auth', j.keys.auth || '' );
			}
		}
		return window.fetch( meta.getAttribute( 'data-url' ), { method: 'POST', body: fd, credentials: 'same-origin', keepalive: 'cancelar' === op } ).then( function ( r ) {
			var tipo = r.headers.get( 'content-type' ) || '';
			if ( -1 === tipo.indexOf( 'json' ) ) {
				throw new Error( 'sessao' );
			}
			return r.json();
		} );
	}

	/* Chave pública VAPID (base64url) no formato que o subscribe() pede. */
	function chave( b64 ) {
		var falta = ( 4 - b64.length % 4 ) % 4;
		var bin = window.atob( ( b64 + '==='.slice( 0, falta ) ).replace( /-/g, '+' ).replace( /_/g, '/' ) );
		var out = new Uint8Array( bin.length );
		for ( var i = 0; i < bin.length; i++ ) {
			out[ i ] = bin.charCodeAt( i );
		}
		return out;
	}

	/*
	 * Registo do service worker, já ativo. O ready nunca falha: sem service
	 * worker fica à espera para sempre. Por isso regista-o aqui também (devolve o
	 * registo que já exista) e desiste ao fim de 15 segundos.
	 */
	function pronto() {
		var registo = navigator.serviceWorker.register( metaSw.content, { scope: metaSw.getAttribute( 'data-ambito' ) } ).then( function () {
			return navigator.serviceWorker.ready;
		} );
		var prazo = new Promise( function ( ok, falha ) {
			window.setTimeout( function () {
				falha( new Error( 'sw' ) );
			}, 15000 );
		} );
		return Promise.race( [ registo, prazo ] );
	}

	function subscricao() {
		return pronto().then( function ( reg ) {
			return reg.pushManager.getSubscription();
		} );
	}

	function anular( sub ) {
		gravar( MARCA, null, window.localStorage );
		return sub ? sub.unsubscribe().catch( function () {} ) : Promise.resolve();
	}

	/* Confere a subscrição deste browser; devolve true se for desta conta. */
	function conferir() {
		return subscricao().then( function ( sub ) {
			if ( ! sub ) {
				return false;
			}
			if ( ler( MARCA, window.sessionStorage ) === conta ) {
				return true;
			}
			return pedir( 'verificar', sub ).then( function ( r ) {
				if ( 'meu' === r.estado ) {
					return true;
				}
				// Subscrição nova (renovada pelo browser, ou depois de sair) da mesma conta: volta a guardá-la.
				if ( 'novo' === r.estado && ler( MARCA, window.localStorage ) === conta && 'granted' === Notification.permission ) {
					return pedir( 'subscrever', sub ).then( function ( s ) {
						return !! s.ok;
					} );
				}
				return anular( sub ).then( function () {
					return false;
				} );
			} ).then( function ( meu ) {
				gravar( MARCA, meu ? conta : null, window.sessionStorage );
				return meu;
			} );
		} ).catch( function () {
			return false;
		} );
	}

	var mostrar = function () {};

	if ( suporta ) {
		window.addEventListener( 'load', function () {
			conferir().then( function ( ativas ) {
				mostrar( ativas );
			} );
		} );

		// Ao sair, o servidor deixa de enviar para este browser.
		document.addEventListener( 'click', function ( e ) {
			var a = e.target.closest ? e.target.closest( 'a[href*="action=logout"]' ) : null;
			if ( ! a || e.defaultPrevented || e.button > 0 || e.ctrlKey || e.metaKey || e.shiftKey ) {
				return;
			}
			e.preventDefault();
			var saiu = false;
			var seguir = function () {
				if ( saiu ) {
					return;
				}
				saiu = true;
				gravar( MARCA, null, window.sessionStorage );
				window.location.href = a.href;
			};
			window.setTimeout( seguir, 1500 );
			subscricao().then( function ( sub ) {
				return sub ? pedir( 'cancelar', sub ) : null;
			} ).catch( function () {} ).then( seguir );
		} );
	}

	if ( ! cartao ) {
		return;
	}
	var estado = cartao.querySelector( '[data-condu-push-estado]' );
	var ativar = cartao.querySelector( '[data-condu-push-ativar]' );
	var desativar = cartao.querySelector( '[data-condu-push-desativar]' );
	var bAtivar = ativar.querySelector( 'button' );
	var bDesligar = desativar.querySelector( '[data-condu-push-desligar]' );
	var partes = {
		ios: cartao.querySelector( '[data-condu-push-ios]' ),
		sem: cartao.querySelector( '[data-condu-push-sem]' ),
		bloqueadas: cartao.querySelector( '[data-condu-push-bloqueadas]' )
	};

	function so( nome ) {
		Object.keys( partes ).forEach( function ( k ) {
			partes[ k ].hidden = k !== nome;
		} );
	}

	mostrar = function ( ativas ) {
		ativar.hidden = true;
		desativar.hidden = true;
		if ( ! suporta ) {
			var eIos = /iphone|ipad|ipod/i.test( navigator.userAgent ) || ( 'MacIntel' === navigator.platform && navigator.maxTouchPoints > 1 );
			var instalada = true === window.navigator.standalone || ( window.matchMedia && window.matchMedia( '(display-mode: standalone)' ).matches );
			so( eIos && ! instalada ? 'ios' : 'sem' );
			estado.textContent = '';
			return;
		}
		if ( 'denied' === Notification.permission ) {
			so( 'bloqueadas' );
			estado.textContent = '';
			return;
		}
		so( '' );
		estado.textContent = ativas ? 'As notificações estão ativas neste aparelho.' : 'As notificações estão desligadas neste aparelho.';
		( ativas ? desativar : ativar ).hidden = false;
	};

	function ocupado( b, sim ) {
		b.disabled = sim;
		b.setAttribute( 'aria-busy', sim ? 'true' : 'false' );
	}

	function falhou( erro ) {
		var m = erro && erro.message;
		if ( 'sw' === m ) {
			estado.textContent = 'O serviço da app não arrancou neste aparelho. Feche a app, volte a abri-la e tente de novo.';
		} else if ( 'sessao' === m ) {
			estado.textContent = 'A página expirou. Recarregue a página e tente de novo.';
		} else {
			estado.textContent = 'Não foi possível mudar as notificações. Recarregue a página e tente de novo.';
		}
	}

	if ( ! suporta ) {
		mostrar( false );
		return;
	}
	estado.textContent = 'A verificar as notificações deste aparelho…';

	bAtivar.addEventListener( 'click', function () {
		ocupado( bAtivar, true );
		var nova = null;
		// O pedido de permissão tem de sair deste clique.
		Notification.requestPermission().then( function ( p ) {
			if ( 'granted' !== p ) {
				return false;
			}
			return pronto().then( function ( reg ) {
				// Uma subscrição antiga (por exemplo, com outra chave) sai antes da nova.
				return reg.pushManager.getSubscription().then( function ( antiga ) {
					return antiga ? antiga.unsubscribe() : true;
				} ).then( function () {
					return reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: chave( meta.content ) } );
				} );
			} ).then( function ( sub ) {
				nova = sub;
				return pedir( 'subscrever', sub );
			} ).then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'recusado' );
				}
				gravar( MARCA, conta, window.localStorage );
				gravar( MARCA, conta, window.sessionStorage );
				return true;
			} );
		} ).then( function ( ativas ) {
			ocupado( bAtivar, false );
			mostrar( ativas );
		} ).catch( function ( erro ) {
			// O servidor não ficou com a subscrição: não a deixa ativa só no browser.
			if ( nova ) {
				nova.unsubscribe().catch( function () {} );
			}
			ocupado( bAtivar, false );
			mostrar( false );
			falhou( erro );
		} );
	} );

	bDesligar.addEventListener( 'click', function () {
		ocupado( bDesligar, true );
		subscricao().then( function ( sub ) {
			if ( ! sub ) {
				return null;
			}
			return pedir( 'cancelar', sub ).then( function () {
				return anular( sub );
			} );
		} ).then( function () {
			gravar( MARCA, null, window.sessionStorage );
			ocupado( bDesligar, false );
			mostrar( false );
		} ).catch( function ( erro ) {
			ocupado( bDesligar, false );
			falhou( erro );
		} );
	} );
}() );

/*
 * Mensagens, notas e comentários. Os controlos de editar e apagar
 * (data-condu-prazo, timestamp unix do fim do prazo, e data-condu-agora, hora
 * do servidor ao gerar a página) desaparecem quando o prazo
 * acaba; o servidor verifica sempre. O fio de uma conversa (data-condu-fio)
 * abre na mensagem do endereço (#m-ID) ou, sem ela, na mais recente.
 */
( function () {
	'use strict';

	document.querySelectorAll( '[data-condu-prazo]' ).forEach( function ( bloco ) {
		var fim = parseInt( bloco.getAttribute( 'data-condu-prazo' ), 10 );
		var agora = parseInt( bloco.getAttribute( 'data-condu-agora' ), 10 );
		if ( ! fim ) {
			return;
		}
		// Conta o tempo que falta pelo relógio do servidor (data-condu-agora),
		// para um aparelho com a hora errada não esconder os botões cedo ou tarde.
		fim = agora ? Date.now() + ( fim - agora ) * 1000 : fim * 1000;
		function esconder() {
			// Uma edição já aberta fica até ser enviada ou fechada (o servidor
			// responde que o prazo terminou); o resto sai logo.
			if ( ! bloco.querySelector( 'details[open]' ) ) {
				bloco.hidden = true;
				return;
			}
			Array.prototype.forEach.call( bloco.children, function ( filho ) {
				if ( 'DETAILS' !== filho.tagName ) {
					filho.hidden = true;
				}
			} );
			bloco.addEventListener( 'toggle', function () {
				if ( ! bloco.querySelector( 'details[open]' ) ) {
					bloco.hidden = true;
				}
			}, true );
		}
		var falta = fim - Date.now();
		if ( falta <= 0 ) {
			esconder();
		} else {
			window.setTimeout( esconder, Math.min( falta, 2147483647 ) );
		}
	} );

	document.querySelectorAll( '[data-condu-fio]' ).forEach( function ( fio ) {
		var id = window.location.hash.slice( 1 );
		var alvo = null;
		if ( id ) {
			try {
				alvo = document.getElementById( decodeURIComponent( id ) );
			} catch ( err ) {
				alvo = document.getElementById( id );
			}
		}
		if ( alvo && fio.contains( alvo ) ) {
			fio.scrollTop = Math.max( 0, alvo.offsetTop - ( fio.clientHeight - alvo.offsetHeight ) / 2 );
		} else {
			fio.scrollTop = fio.scrollHeight;
		}
	} );

	/*
	 * Anexos e documentos: miniatura da primeira página dos PDF e pré-visualização
	 * (lightbox) sem sair da página. O pdf.js (assets/lib/pdfjs) só se carrega
	 * quando há um PDF no ecrã; o servidor confere sempre quem abre cada ficheiro.
	 */
	var pdfjsPromessa = null;
	function pdfjs() {
		if ( ! pdfjsPromessa ) {
			var c = ( window.conduCfg && window.conduCfg.pdfjs ) || {};
			pdfjsPromessa = new Promise( function ( ok, falha ) {
				if ( ! c.lib || ! c.worker ) {
					falha( new Error( 'pdf.js indisponível' ) );
					return;
				}
				var importar;
				try {
					/* import() dentro de uma função: um browser sem módulos não deixa de correr o resto deste ficheiro. */
					importar = new Function( 'u', 'return import(u)' ); // eslint-disable-line no-new-func
				} catch ( err ) {
					falha( err );
					return;
				}
				importar( c.lib ).then( function ( m ) {
					m.GlobalWorkerOptions.workerSrc = c.worker;
					ok( m );
				}, falha );
			} );
		}
		return pdfjsPromessa;
	}

	/* Fecha um PDF aberto pelo pdf.js (na versão 6, pela tarefa de carregamento). */
	function fecharPdf( pdf ) {
		try {
			if ( pdf.loadingTask ) {
				pdf.loadingTask.destroy();
			} else if ( pdf.destroy ) {
				pdf.destroy();
			}
		} catch ( err ) {
			/* Já fechado. */
		}
	}

	function abrirPdf( url ) {
		return pdfjs().then( function ( m ) {
			return m.getDocument( { url: url, enableXfa: false, useSystemFonts: true, stopAtErrors: false } ).promise;
		} );
	}

	/* Desenha uma página num canvas com a largura pedida (em píxeis CSS). */
	function desenharPagina( pdf, n, largura ) {
		return pdf.getPage( n ).then( function ( pag ) {
			var base = pag.getViewport( { scale: 1 } );
			var dpr = Math.min( window.devicePixelRatio || 1, 2 );
			var vista = pag.getViewport( { scale: ( largura / base.width ) * dpr } );
			var canvas = document.createElement( 'canvas' );
			canvas.width = Math.floor( vista.width );
			canvas.height = Math.floor( vista.height );
			return pag.render( { canvas: canvas, viewport: vista } ).promise.then( function () {
				pag.cleanup();
				return canvas;
			} );
		} );
	}

	/* Miniaturas dos PDF: quando aparecem no ecrã, duas de cada vez. Sem pdf.js, fica o ícone. */
	( function () {
		var alvos = document.querySelectorAll( '[data-condu-pdf]' );
		var poupar = navigator.connection && navigator.connection.saveData;
		if ( ! alvos.length || poupar ) {
			return;
		}
		var fila = [];
		var ativas = 0;
		function proxima() {
			if ( ativas >= 2 || ! fila.length ) {
				return;
			}
			var el = fila.shift();
			ativas++;
			var largura = Math.max( 120, el.parentNode.clientWidth || 168 );
			var doc = null;
			abrirPdf( el.getAttribute( 'data-condu-pdf' ) ).then( function ( pdf ) {
				doc = pdf;
				return desenharPagina( pdf, 1, largura );
			} ).then( function ( canvas ) {
				el.appendChild( canvas );
			} ).catch( function () {
				/* PDF danificado, protegido ou browser antigo: fica o ícone. */
			} ).then( function () {
				if ( doc ) {
					fecharPdf( doc );
				}
				ativas--;
				proxima();
			} );
		}
		function pedir( el ) {
			fila.push( el );
			proxima();
		}
		if ( 'IntersectionObserver' in window ) {
			var obs = new IntersectionObserver( function ( entradas ) {
				entradas.forEach( function ( en ) {
					if ( en.isIntersecting ) {
						obs.unobserve( en.target );
						pedir( en.target.querySelector( '[data-condu-pdf]' ) );
					}
				} );
			}, { rootMargin: '200px' } );
			/* Observa-se a caixa da miniatura: a do canvas fica escondida enquanto está vazia. */
			alvos.forEach( function ( el ) {
				obs.observe( el.parentNode );
			} );
		} else {
			alvos.forEach( pedir );
		}
	}() );

	/* Pré-visualização: <dialog> por cima da página, com galeria, Esc, setas e o botão Voltar do telemóvel. */
	( function () {
		if ( typeof window.HTMLDialogElement !== 'function' ) {
			return; /* Browser antigo: as ligações abrem normalmente. */
		}
		var SVG = function ( d ) {
			return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + d + '</svg>';
		};
		var ICONES = {
			externo: '<path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
			download: '<path d="M12 3v12M7 10l5 5 5-5M5 21h14"/>',
			fechar: '<path d="M18 6 6 18M6 6l12 12"/>',
			anterior: '<path d="m15 18-6-6 6-6"/>',
			seguinte: '<path d="m9 18 6-6-6-6"/>'
		};
		var lb = null;
		var lista = [];
		var atual = 0;
		var origem = null;
		var noHistorico = false;
		var pdfAberto = null;

		function criar() {
			var d = document.createElement( 'dialog' );
			d.className = 'condu-lightbox';
			d.setAttribute( 'aria-labelledby', 'condu-lightbox-titulo' );
			d.innerHTML =
				'<div class="condu-lightbox__quadro">' +
					'<div class="condu-lightbox__barra">' +
						'<h2 class="condu-lightbox__titulo" id="condu-lightbox-titulo"></h2>' +
						'<span class="condu-lightbox__contagem" aria-live="polite"></span>' +
						'<a class="condu-lightbox__botao" data-lb="separador" target="_blank" rel="noopener">' + SVG( ICONES.externo ) + '<span class="condu-sr">Abrir num separador</span></a>' +
						'<a class="condu-lightbox__botao" data-lb="descarregar">' + SVG( ICONES.download ) + '<span class="condu-sr">Descarregar</span></a>' +
						'<button type="button" class="condu-lightbox__botao" data-lb="fechar">' + SVG( ICONES.fechar ) + '<span class="condu-sr">Fechar</span></button>' +
					'</div>' +
					'<div class="condu-lightbox__palco"></div>' +
					'<button type="button" class="condu-lightbox__botao condu-lightbox__anterior" data-lb="anterior">' + SVG( ICONES.anterior ) + '<span class="condu-sr">Anterior</span></button>' +
					'<button type="button" class="condu-lightbox__botao condu-lightbox__seguinte" data-lb="seguinte">' + SVG( ICONES.seguinte ) + '<span class="condu-sr">Seguinte</span></button>' +
				'</div>';
			( document.querySelector( '.condu' ) || document.body ).appendChild( d );
			d.addEventListener( 'click', function ( e ) {
				var b = e.target.closest( '[data-lb]' );
				var acao = b ? b.getAttribute( 'data-lb' ) : '';
				if ( 'fechar' === acao ) {
					d.close();
				} else if ( 'anterior' === acao ) {
					mostrar( atual - 1 );
				} else if ( 'seguinte' === acao ) {
					mostrar( atual + 1 );
				} else if ( e.target === d || e.target.classList.contains( 'condu-lightbox__palco' ) ) {
					d.close(); /* Clique no fundo escuro. */
				}
			} );
			d.addEventListener( 'keydown', function ( e ) {
				if ( 'ArrowLeft' === e.key && lista.length > 1 ) {
					e.preventDefault();
					mostrar( atual - 1 );
				} else if ( 'ArrowRight' === e.key && lista.length > 1 ) {
					e.preventDefault();
					mostrar( atual + 1 );
				}
			} );
			var toqueX = null;
			d.addEventListener( 'touchstart', function ( e ) {
				toqueX = 1 === e.touches.length ? e.touches[ 0 ].clientX : null;
			}, { passive: true } );
			d.addEventListener( 'touchend', function ( e ) {
				if ( null === toqueX || lista.length < 2 || ! e.changedTouches.length || ! e.target.closest( '.condu-lightbox__palco > img' ) ) {
					return;
				}
				var dx = e.changedTouches[ 0 ].clientX - toqueX;
				if ( Math.abs( dx ) > 60 ) {
					mostrar( atual + ( dx < 0 ? 1 : -1 ) );
				}
			}, { passive: true } );
			d.addEventListener( 'close', function () {
				limpar();
				if ( noHistorico ) {
					noHistorico = false;
					if ( window.history.state && window.history.state.conduLightbox ) {
						window.history.back();
					}
				}
				if ( origem && document.contains( origem ) ) {
					origem.focus();
				}
			} );
			return d;
		}

		function limpar() {
			if ( pdfAberto ) {
				fecharPdf( pdfAberto );
				pdfAberto = null;
			}
			if ( lb ) {
				lb.querySelector( '.condu-lightbox__palco' ).textContent = '';
			}
		}

		function aviso( palco, texto, href ) {
			var p = document.createElement( 'p' );
			p.className = 'condu-lightbox__nota';
			p.textContent = texto + ' ';
			if ( href ) {
				var a = document.createElement( 'a' );
				a.href = href;
				a.textContent = 'Descarregar o ficheiro';
				a.style.color = 'inherit';
				p.appendChild( a );
			}
			palco.appendChild( p );
		}

		/* PDF sem visualizador no browser (Android): as páginas desenhadas pelo pdf.js, até 50. */
		function paginasPdf( palco, href, descarregar ) {
			var caixa = document.createElement( 'div' );
			caixa.className = 'condu-lightbox__paginas';
			palco.appendChild( caixa );
			aviso( caixa, 'A abrir o PDF…', '' );
			abrirPdf( href ).then( function ( pdf ) {
				if ( ! caixa.isConnected ) {
					fecharPdf( pdf );
					return null;
				}
				pdfAberto = pdf;
				caixa.textContent = '';
				var largura = Math.min( caixa.clientWidth || window.innerWidth - 24, 1000 );
				var total = Math.min( pdf.numPages, 50 );
				var cadeia = Promise.resolve();
				for ( var n = 1; n <= total; n++ ) {
					( function ( n ) {
						cadeia = cadeia.then( function () {
							if ( pdfAberto !== pdf ) {
								return null;
							}
							return desenharPagina( pdf, n, largura ).then( function ( c ) {
								c.setAttribute( 'role', 'img' );
								c.setAttribute( 'aria-label', 'Página ' + n + ' de ' + pdf.numPages );
								caixa.appendChild( c );
							} );
						} );
					}( n ) );
				}
				return cadeia.then( function () {
					if ( pdfAberto === pdf && pdf.numPages > total ) {
						aviso( caixa, 'Mostram-se as primeiras ' + total + ' páginas.', descarregar );
					}
				} );
			} ).catch( function () {
				if ( caixa.isConnected ) {
					caixa.textContent = '';
					aviso( caixa, 'Não foi possível mostrar este PDF aqui.', descarregar || href );
				}
			} );
		}

		function mostrar( i ) {
			if ( ! lista.length ) {
				return;
			}
			atual = ( i + lista.length ) % lista.length;
			limpar();
			var a = lista[ atual ];
			var tipo = a.getAttribute( 'data-condu-ver' );
			var href = a.href;
			var titulo = a.getAttribute( 'data-condu-titulo' ) || a.textContent.trim();
			var descarregar = a.getAttribute( 'data-condu-descarregar' ) || '';
			var palco = lb.querySelector( '.condu-lightbox__palco' );
			lb.querySelector( '.condu-lightbox__titulo' ).textContent = titulo;
			lb.querySelector( '.condu-lightbox__contagem' ).textContent = ( atual + 1 ) + ' de ' + lista.length;
			lb.classList.toggle( 'condu-lightbox--uma', lista.length < 2 );
			lb.querySelector( '[data-lb="anterior"]' ).hidden = lista.length < 2;
			lb.querySelector( '[data-lb="seguinte"]' ).hidden = lista.length < 2;
			lb.querySelector( '[data-lb="separador"]' ).href = href;
			var bDesc = lb.querySelector( '[data-lb="descarregar"]' );
			bDesc.hidden = ! descarregar;
			if ( descarregar ) {
				bDesc.href = descarregar;
			}
			if ( 'imagem' === tipo ) {
				var img = document.createElement( 'img' );
				img.alt = titulo;
				img.decoding = 'async';
				img.src = href;
				palco.appendChild( img );
			} else if ( 'pdf' === tipo && ( ! navigator.pdfViewerEnabled || window.matchMedia( '(pointer: coarse)' ).matches ) ) {
				/* Sem visualizador de PDF, ou num ecrã tátil (no iPhone, o PDF num iframe não se percorre). */
				paginasPdf( palco, href, descarregar );
			} else {
				var f = document.createElement( 'iframe' );
				f.title = titulo;
				if ( 'html' === tipo ) {
					f.setAttribute( 'sandbox', '' ); /* Recibos e declarações: sem scripts. */
				}
				f.src = href;
				palco.appendChild( f );
			}
		}

		document.addEventListener( 'click', function ( e ) {
			var a = e.target.closest( 'a[data-condu-ver]' );
			if ( ! a || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey ) {
				return;
			}
			e.preventDefault();
			var grupo = a.getAttribute( 'data-condu-galeria' );
			if ( grupo ) {
				var vistos = {};
				lista = Array.prototype.filter.call( document.querySelectorAll( 'a[data-condu-ver][data-condu-galeria]' ), function ( el ) {
					if ( el.getAttribute( 'data-condu-galeria' ) !== grupo || vistos[ el.href ] ) {
						return false;
					}
					vistos[ el.href ] = true;
					return true;
				} );
			} else {
				lista = [ a ];
			}
			var i = lista.indexOf( a );
			if ( i < 0 ) {
				i = lista.findIndex( function ( el ) {
					return el.href === a.href;
				} );
			}
			lb = lb || criar();
			origem = a;
			mostrar( Math.max( 0, i ) );
			if ( ! lb.open ) {
				lb.showModal();
				/* O botão Voltar do telemóvel fecha a pré-visualização em vez de sair da página. */
				try {
					window.history.pushState( { conduLightbox: true }, '' );
					noHistorico = true;
				} catch ( err ) {
					noHistorico = false;
				}
			}
		} );

		window.addEventListener( 'popstate', function () {
			if ( lb && lb.open && noHistorico ) {
				noHistorico = false; /* O Voltar já tirou a entrada: fechar sem voltar outra vez. */
				lb.close();
			}
		} );
	}() );
}() );
