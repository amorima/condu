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
