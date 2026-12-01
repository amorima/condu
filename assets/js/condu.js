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
	document.querySelectorAll( '.condu .condu-tabs, .condu .condu-top__nav' ).forEach( centrarAtual );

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
}() );
