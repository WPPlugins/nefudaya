/**
 * Nefudaya — Front JS
 *
 * 統合元 4 本 (campaign/front.js + campaign/stamp.js + showcase/front.js +
 * stamp/front.js) を 1 本にまとめたもの.
 *
 * 期間判定はすべて data-start / data-end (UTC ミリ秒) を見る.
 * PHP 側でも期間を判定しているが、ページキャッシュがあると古い HTML が配られるので
 * ブラウザ側でもう一度判定して表示を合わせる. これが 4 出力すべてで同じ作法になった.
 */
(function () {
	'use strict';

	var l10n = window.nefudayaL10n || {};
	var cfg = window.nefudayaFront || {};
	var stampData = window.nefudayaStamps || [];

	var TICK_MS = 30000;
	var tickers = [];

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	function find( selector, root ) {
		return ( root || document ).querySelectorAll( selector );
	}

	function ms( el, name ) {
		return parseInt( el.getAttribute( name ), 10 ) || 0;
	}

	/**
	 * 要素の期間の状態を返す.
	 *
	 * @return {string} 'before' | 'live' | 'after'
	 */
	function windowState( el ) {
		var start = ms( el, 'data-start' );
		var end = ms( el, 'data-end' );
		var now = Date.now();

		if ( start > 0 && now < start ) {
			return 'before';
		}
		if ( end > 0 && now > end ) {
			return 'after';
		}
		return 'live';
	}

	/** 期間を見る処理を登録する. 30 秒ごとにまとめて回す. */
	function watch( fn ) {
		fn();
		tickers.push( fn );
	}

	function copyText( text ) {
		// 🔴 writeText は権限が無いと reject する. 受けないとコンソールに
		// 未処理の失敗が残る. 断られたら下の控えに落とす.
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			try {
				navigator.clipboard.writeText( text ).catch( function () {
					copyFallback( text );
				} );
				return;
			} catch ( e ) {
				// noop.
			}
		}

		copyFallback( text );
	}

	/** https でない環境やクリップボード API を持たないブラウザ向け. */
	function copyFallback( text ) {
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.style.position = 'fixed';
		ta.style.opacity = '0';
		document.body.appendChild( ta );
		ta.select();

		try {
			document.execCommand( 'copy' );
		} catch ( e ) {
			// noop.
		}
		document.body.removeChild( ta );
	}

	/**
	 * クーポンのタップコピーを仕込む.
	 *
	 * @param {string} selector    コード側の要素.
	 * @param {string} toastClass  トーストに付けるクラス (CTA と一覧で見た目が違う).
	 */
	function bindCopy( selector, toastClass ) {
		each( find( selector ), function ( el ) {
			var toast = el.querySelector( '.' + toastClass );

			if ( ! toast ) {
				toast = document.createElement( 'span' );
				toast.className = toastClass;
				toast.textContent = l10n.copied || '✓ Copied!';
				el.style.position = 'relative';
				el.appendChild( toast );
			}

			el.addEventListener( 'click', function () {
				copyText( el.getAttribute( 'data-code' ) || el.textContent.trim() );
				toast.classList.add( 'nfy-show' );
				setTimeout( function () {
					toast.classList.remove( 'nfy-show' );
				}, 1500 );
			} );
		} );
	}

	/* ==================================================================
	   1. 通知バー
	   ================================================================== */
	function initBar() {
		var bar = document.querySelector( '.nfy-notify-bar' );

		if ( ! bar ) {
			return;
		}

		function hide() {
			bar.classList.add( 'nfy-hidden' );
			setTimeout( function () {
				if ( bar.parentNode ) {
					bar.parentNode.removeChild( bar );
				}
			}, 500 );
		}

		var inner = bar.querySelector( '.nfy-notify-inner' );
		if ( inner ) {
			inner.addEventListener( 'click', function () {
				// 同じキャンペーンの CTA を優先し、無ければページ内の最初の CTA.
				var cta = document.getElementById( bar.getAttribute( 'data-cta' ) )
					|| document.querySelector( '.nfy-cta-wrapper' );

				if ( cta ) {
					cta.scrollIntoView( { behavior: 'smooth', block: 'center' } );
					cta.classList.add( 'nfy-flash' );
					setTimeout( function () {
						cta.classList.remove( 'nfy-flash' );
					}, 2000 );
					return;
				}

				// 同じページに CTA が無ければセール会場へ送る.
				var href = bar.getAttribute( 'data-href' );
				if ( href ) {
					window.open( href, '_blank', 'noopener' );
				}
			} );
		}

		var closeBtn = bar.querySelector( '.nfy-notify-close' );
		if ( closeBtn ) {
			closeBtn.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				try {
					sessionStorage.setItem( 'nfy-bar-closed', bar.getAttribute( 'data-id' ) || '1' );
				} catch ( err ) {
					// プライベートモード等. 記憶できなくても閉じる動作は続ける.
				}
				hide();
			} );
		}

		// 閉じたことを覚えていたら出さない.
		try {
			if ( sessionStorage.getItem( 'nfy-bar-closed' ) === ( bar.getAttribute( 'data-id' ) || '1' ) ) {
				bar.parentNode.removeChild( bar );
				return;
			}
		} catch ( err ) {
			// noop.
		}

		watch( function () {
			var state = windowState( bar );

			if ( 'live' === state ) {
				bar.style.display = '';
			} else if ( 'after' === state ) {
				hide();
			} else {
				bar.style.display = 'none';
			}
		} );
	}

	/* ==================================================================
	   2. CTA ボックス
	   ================================================================== */
	/**
	 * バナーの箱の比を 1 枚目の画像の縦横比にする.
	 *
	 * 読めるまでと読めなかったときは CSS の 16:9 のまま. 2 枚目以降は 1 枚目の箱に
	 * 合わせて切り抜くので、切り替えで高さは変わらない. 遅延読み込みのテーマが src に
	 * 置く仮の画像 (data: の 1×1 など) は数えず、本物に替わった load を待つ.
	 *
	 * @param {Element}          banner .nfy-cta-banner
	 * @param {HTMLImageElement} img    1 枚目
	 */
	function fitBanner( banner, img ) {
		function apply() {
			var src = img.currentSrc || img.src || '';

			if ( 0 === src.indexOf( 'data:' ) || img.naturalWidth < 2 || img.naturalHeight < 2 ) {
				return false;
			}

			banner.style.aspectRatio = img.naturalWidth + ' / ' + img.naturalHeight;
			return true;
		}

		function onLoad() {
			if ( apply() ) {
				img.removeEventListener( 'load', onLoad );
			}
		}

		if ( img.complete && apply() ) {
			return;
		}

		img.addEventListener( 'load', onLoad );
	}

	function initCta() {
		each( find( '.nfy-cta-wrapper' ), function ( wrapper ) {
			watch( function () {
				var state = windowState( wrapper );

				if ( 'live' === state ) {
					wrapper.classList.remove( 'nfy-expired' );
					wrapper.style.display = '';
				} else if ( 'after' === state ) {
					if ( ! wrapper.classList.contains( 'nfy-expired' ) ) {
						wrapper.classList.add( 'nfy-expired' );
						setTimeout( function () {
							wrapper.style.display = 'none';
						}, 700 );
					}
				} else {
					wrapper.style.display = 'none';
				}
			} );
		} );

		// 箱の比と、バナー 2 枚のスライダー.
		each( find( '.nfy-cta-banner' ), function ( banner ) {
			var imgs = banner.querySelectorAll( ':scope > img' );
			var dots = banner.querySelectorAll( '.nfy-cta-banner-dots span' );

			if ( imgs.length ) {
				fitBanner( banner, imgs[ 0 ] );
			}

			if ( imgs.length < 2 ) {
				return;
			}

			var current = 0;
			var timer;

			function showSlide( i ) {
				each( imgs, function ( img ) {
					img.classList.remove( 'nfy-active' );
				} );
				each( dots, function ( dot ) {
					dot.classList.remove( 'nfy-dot-active' );
				} );
				imgs[ i ].classList.add( 'nfy-active' );
				if ( dots[ i ] ) {
					dots[ i ].classList.add( 'nfy-dot-active' );
				}
				current = i;
			}

			function nextSlide() {
				showSlide( ( current + 1 ) % imgs.length );
			}

			each( dots, function ( dot, i ) {
				dot.addEventListener( 'click', function () {
					clearInterval( timer );
					showSlide( i );
					timer = setInterval( nextSlide, 5000 );
				} );
			} );

			timer = setInterval( nextSlide, 5000 );
		} );

		bindCopy( '.nfy-cta-coupon-code', 'nfy-cta-copied' );
	}

	/* ==================================================================
	   3. セール一覧
	   ================================================================== */
	function initShowcase() {
		bindCopy( '.nfy-coupon-code', 'nfy-copied-toast' );

		each( find( '.nfy-item-card__details-toggle' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				var details = btn.closest( '.nfy-item-card__details' );
				if ( details ) {
					details.classList.toggle( 'nfy-open' );
				}
			} );
		} );

		var rows = find( '.nfy-item-card[data-start], .nfy-item-card[data-end], .nfy-section-header[data-start], .nfy-section-header[data-end]' );

		if ( ! rows.length ) {
			return;
		}

		watch( function () {
			each( rows, function ( row ) {
				var state = windowState( row );

				if ( 'live' === state ) {
					if ( ! row.classList.contains( 'nfy-expired' ) ) {
						row.style.display = '';
					}
				} else if ( 'after' === state ) {
					if ( ! row.classList.contains( 'nfy-expired' ) ) {
						row.classList.add( 'nfy-expired' );
						setTimeout( function () {
							row.style.display = 'none';
						}, 700 );
					}
				} else {
					row.style.display = 'none';
				}
			} );
		} );
	}

	/* ==================================================================
	   4. アイキャッチのスタンプ
	   ------------------------------------------------------------------
	   統合元は 2 実装あった. データを JS に渡す形 (campaign) と、
	   サムネイルの探し方 (stamp) の良いところを合わせている.
	   ================================================================== */
	var thumbSelectors = ( Array.isArray( cfg.selectors ) && cfg.selectors.length ) ? cfg.selectors : [
		'.p-articleThumb',
		'.p-postList__thumb',
		'.c-postThumb',
		'figure.post_thumb',
		'.post_thumbnail'
	];

	/** コンテナの中からサムネイル要素を選ぶ. */
	function pickThumb( root ) {
		for ( var i = 0; i < thumbSelectors.length; i++ ) {
			try {
				var el = root.querySelector( thumbSelectors[ i ] );
				if ( el ) {
					return el;
				}
			} catch ( e ) {
				// フィルタから不正なセレクタが来た場合は飛ばす.
			}
		}

		// 最後の手段: アイキャッチ画像の親.
		var img = root.querySelector( 'img.wp-post-image' );
		return ( img && img.parentElement ) ? img.parentElement : null;
	}

	/**
	 * 記事 ID と URL の両方からサムネイルを探す.
	 *
	 * @param {number} postId    記事 ID.
	 * @param {string} postUrl   パーマリンク.
	 * @param {boolean} isCurrent いま開いている記事か.
	 */
	var places = cfg.places || null;
	var ownThumb = null;
	var emblemSeq = 0;
	var placeSelector = cfg.placeSelector || {};

	/**
	 * サムネイルがページのどこにあるかを見分ける.
	 *
	 * 狭いところから順に当てる。どれにも当たらなければ、
	 * いま開いている記事のアイキャッチなら single、それ以外は list。
	 *
	 * @param {Element} thumb     サムネイル要素.
	 * @param {boolean} isCurrent いま開いている記事のものか.
	 * @return {string} single / list / related / sidebar / slider.
	 */
	function placeOf( thumb, isCurrent ) {
		var order = [ 'slider', 'sidebar', 'related' ];
		var i;

		for ( i = 0; i < order.length; i++ ) {
			var selector = placeSelector[ order[ i ] ];

			if ( ! selector ) {
				continue;
			}

			try {
				if ( thumb.closest( selector ) ) {
					return order[ i ];
				}
			} catch ( e ) {
				// 不正なセレクタは飛ばす.
			}
		}

		// 記事そのもののアイキャッチだけを single と見なす.
		// 一覧の中のカードは、開いている記事のものでも一覧扱い.
		if ( isCurrent && thumb === ownThumb ) {
			return 'single';
		}

		return 'list';
	}

	/** その場所にスタンプを出す設定になっているか. */
	function placeEnabled( place ) {
		// 設定が届いていないときは出す (従来どおり).
		if ( ! places || ! places.hasOwnProperty( place ) ) {
			return true;
		}

		return !! parseInt( places[ place ], 10 );
	}

	var pageThumbCache;

	/**
	 * 開いている記事本体のアイキャッチ. 単一記事でなければ null.
	 *
	 * ヘッダーのスライダーを拾ってしまわないよう、本文側から先に探す.
	 * テーマごとに器の名前が違うので、よくあるものを順に当てる.
	 *
	 * @return {?Element}
	 */
	function currentPageThumb() {
		if ( undefined !== pageThumbCache ) {
			return pageThumbCache;
		}

		pageThumbCache = null;

		if ( ! ( parseInt( cfg.currentPostId, 10 ) || 0 ) ) {
			return pageThumbCache;
		}

		var main = null;
		var mains = [ 'main', '[role="main"]', '.l-mainContent', '#main', '#primary', '#content', '.site-main', '.entry-content' ];

		for ( var m = 0; m < mains.length && ! main; m++ ) {
			try {
				main = document.querySelector( mains[ m ] );
			} catch ( e ) {
				main = null;
			}
		}

		pageThumbCache = pickThumb( main || document ) || pickThumb( document );

		return pageThumbCache;
	}

	/**
	 * 1 記事ぶんのサムネイルをページ中から集める.
	 *
	 * ヘッダーのスライダー・サイドバー・記事下の関連記事にも同じ記事の
	 * サムネイルが出るので、1 つ見つけて終わりにしない
	 * (2026-09-12 に「各所に出ない」と指摘された).
	 *
	 * @param {number}  postId    記事 ID.
	 * @param {string}  postUrl   記事 URL.
	 * @param {boolean} isCurrent いま開いている記事か.
	 * @return {Element[]}
	 */
	function findThumbs( postId, postUrl, isCurrent ) {
		var found = [];

		// 記事そのもののアイキャッチ. 場所の判定で使う.
		ownThumb = null;

		/** 重複を避けて足す. 入れ子になっている候補は外側だけ残す. */
		function add( el ) {
			if ( ! el ) {
				return;
			}

			for ( var i = 0; i < found.length; i++ ) {
				if ( found[ i ] === el || found[ i ].contains( el ) || el.contains( found[ i ] ) ) {
					return;
				}
			}

			found.push( el );
		}

		// 開いている記事本体のアイキャッチ. よその記事のスタンプはここに付けない.
		var pageThumb = currentPageThumb();

		// いま開いている記事は、記事本体のアイキャッチも対象にする.
		// SWELL は単一記事の記事要素に post-{ID} クラスを付けないので、
		// コンテナ経由では自分自身のアイキャッチに辿り着けない
		// (2026-09-11 に テストサイト の実機で判明).
		if ( isCurrent && pageThumb ) {
			ownThumb = pageThumb;
			add( pageThumb );
		}

		/** よその記事のサムネイルとして足す. 開いている記事のアイキャッチは外す. */
		function addOther( el ) {
			if ( el && ! isCurrent && el === pageThumb ) {
				return;
			}
			add( el );
		}

		if ( postId ) {
			each( document.querySelectorAll( '.post-' + postId + ', #post-' + postId ), function ( container ) {
				addOther( pickThumb( container ) );
			} );
		}

		if ( postUrl ) {
			each( document.querySelectorAll( 'a[href="' + postUrl + '"]' ), function ( link ) {
				// 🔴 本文の文中リンクは一覧のカードに入っていないので、closest( 'article' ) が
				// 記事全体を返し、開いている記事のアイキャッチに別の記事のスタンプが付いた
				// (2026-10-16、PHYSCE の記事に UGREEN の記事のクーポンが出た). addOther で外す.
				var card = link.closest( 'li' )
					|| link.closest( 'article' )
					|| link.closest( '.p-postList__item' )
					|| link.closest( 'div' );

				if ( card ) {
					addOther( pickThumb( card ) );
				}

				// リンク自身がサムネイルを含んでいることもある.
				addOther( pickThumb( link ) );
			} );
		}

		return found;
	}

	/**
	 * サムネイルの角丸を読む.
	 *
	 * テーマによっては外枠 (figure) ではなく中の img に角丸が付いている
	 * (SWELL の .p-articleThumb がそう). 両方を見る.
	 *
	 * @param {Element} thumb サムネイル要素.
	 * @return {string} 角丸. 無ければ空文字.
	 */
	function thumbRadius( thumb ) {
		var candidates = [ thumb, thumb.querySelector( 'img' ) ];

		for ( var i = 0; i < candidates.length; i++ ) {
			if ( ! candidates[ i ] ) {
				continue;
			}
			try {
				var radius = getComputedStyle( candidates[ i ] ).borderTopRightRadius;
				if ( radius && '0px' !== radius ) {
					return radius;
				}
			} catch ( e ) {
				// noop.
			}
		}

		return '';
	}

	function unclip( thumb ) {
		thumb.style.position = 'relative';
		thumb.style.overflow = 'visible';

		var parent = thumb.parentElement;
		var level = 0;

		while ( parent && parent !== document.body && level < 2 ) {
			try {
				var overflow = getComputedStyle( parent ).overflow;
				if ( 'hidden' === overflow || 'clip' === overflow ) {
					parent.style.overflow = 'visible';
				}
			} catch ( e ) {
				// noop.
			}
			parent = parent.parentElement;
			level++;
		}
	}

	var SVG_NS = 'http://www.w3.org/2000/svg';
	var EMBLEM_STYLES = [ 'laurel', 'laurel-band', 'medal', 'crown', 'shield' ];
	/* エンブレムの差し色. 金と紺の組み合わせが定番なので、地の色に依らず固定する. */
	var EMBLEM_ACCENT = '#1f3a68';
	var EMBLEM_ACCENT_DARK = '#16294a';
	/* 星は地の色に関係なく金にする. 盾が何色でも「賞」らしく見せるため. */
	var EMBLEM_STAR_LIGHT = '#fffbe8';
	var EMBLEM_STAR_MID = '#ffd34d';
	var EMBLEM_STAR_DARK = '#d99b00';
	/* 縁は濃紺. 金の盾に金の星を置いても輪郭が立つ (2026-09-12). */
	var EMBLEM_STAR_EDGE = '#16294a';

	/**
	 * エンブレムごとの寸法.
	 *
	 * w / h / vb は SVG の素の大きさ。
	 * k は「見た目の大きさを揃える」ための倍率で、絵の面積の平方根が
	 * どれも同じになるように決めた (2026-09-12 に大きさが不揃いと指摘された)。
	 * padL / padT は viewBox の端から絵までの余白 (getBBox で実測)。
	 * これを使って、絵がサムネイルの角から一定量はみ出すように置く。
	 *
	 * @type {Object}
	 */
	var EMBLEM_BOX = {
		'laurel': { w: 112, h: 104, vb: '-56 -52 112 104', padL: 12.4, padT: 4.6, k: 1.02 },
		'laurel-band': { w: 116, h: 116, vb: '-58 -54 116 116', padL: 4.0, padT: 6.6, k: 0.92 },
		'medal': { w: 100, h: 124, vb: '-50 -52 100 124', padL: 12.0, padT: 14.0, k: 0.99 },
		'crown': { w: 100, h: 128, vb: '-50 -72 100 128', padL: 15.0, padT: 5.6, k: 1.05 },
		'shield': { w: 104, h: 118, vb: '-52 -54 104 118', padL: 12.0, padT: 8.0, k: 1.02 }
	};

	/* 絵をサムネイルの角から何 px はみ出させるか. */
	var EMBLEM_BLEED = 10;

	/* 絵の「見た目の大きさ」の基準 (面積の平方根). EMBLEM_BOX.k はこれに揃えてある.
	   自前の画像もこの大きさに合わせるので、組み込みの形と並べても揃う. */
	var EMBLEM_SIZE = 95;

	/* ── リボンの寸法 (§ fitRibbon) ──────────────
	   太さと文字は CSS が決める. ここは「帯をどこまで伸ばすか」の加減. */

	/* 角から帯までの最小距離 (太さの倍数). 短い文言でも帯らしく見せるため.
	   帯には a と無関係の長さ (t * 1.5 + e * 3) があるので、ここは小さくてよい. */
	var RIBBON_A_MIN = 1.5;

	/* サムネイルの短辺のうち、帯が食い込んでよい割合. */
	var RIBBON_ROOM = 0.8;

	/* 弦に持たせる余裕. ちょうどに着地すると丸め誤差で文字が無駄に縮む. */
	var RIBBON_SLACK = 1.04;

	/* 文字とサムネイルの辺のあいだに置く余白 (片側). */
	var RIBBON_EDGE = 6;

	/* これを下回るなら「読めない」とみなす (px). 2 行を諦める判断に使う. */
	var RIBBON_READABLE = 9;

	/* 最後の手段として文字を縮めるときの下限. */
	var RIBBON_FIT_MIN = 0.62;

	/** その形が SVG で描くエンブレムか. */
	function isEmblem( style ) {
		return EMBLEM_STYLES.indexOf( style ) !== -1;
	}

	/** `#rrggbb` を明るく / 暗くする. amount は -1〜1. */
	function shade( hex, amount ) {
		var m = /^#?([0-9a-f]{6})$/i.exec( String( hex ).trim() );

		if ( ! m ) {
			return hex;
		}

		var num = parseInt( m[ 1 ], 16 );
		var out = '#';
		var i;

		for ( i = 2; i >= 0; i-- ) {
			var c = ( num >> ( i * 8 ) ) & 255;

			c = amount >= 0 ? c + ( 255 - c ) * amount : c * ( 1 + amount );
			c = Math.max( 0, Math.min( 255, Math.round( c ) ) );
			out += ( '0' + c.toString( 16 ) ).slice( -2 );
		}

		return out;
	}

	/** SVG の要素を作る. */
	function svgEl( name, attrs ) {
		var el = document.createElementNS( SVG_NS, name );
		var key;

		for ( key in attrs ) {
			if ( attrs.hasOwnProperty( key ) ) {
				el.setAttribute( key, attrs[ key ] );
			}
		}

		return el;
	}

	/**
	 * 文字列の描画幅を見積もる.
	 *
	 * 全角はほぼ 1em、半角は 0.62em 前後。実測できないときの当てなので、
	 * 狭く見積もらないことを優先する。
	 *
	 * @param {string}        value   文言.
	 * @param {number}        size    font-size.
	 * @param {string|number} spacing letter-spacing (`.08em` など).
	 * @return {number}
	 */
	function guessTextWidth( value, size, spacing ) {
		var text = String( value || '' );
		var em = 0;
		var i;

		for ( i = 0; i < text.length; i++ ) {
			// CJK・全角記号はほぼ 1em, それ以外は半角幅とみなす.
			em += text.charCodeAt( i ) > 0x2e7f ? 1 : 0.62;
		}

		var gap = /em$/.test( String( spacing ) ) ? parseFloat( spacing ) : 0;

		return ( em + Math.max( 0, text.length - 1 ) * gap ) * size;
	}

	/**
	 * 文字を 1 行置く.
	 *
	 * 中身はユーザーが入れた文言なので textContent で入れる。
	 * max は図形に収めたい幅 (SVG のユーザー単位)。はみ出したら
	 * fitEmblem() が font-size を落として収める。
	 */
	function svgText( x, y, size, weight, fill, spacing, value, max ) {
		// 🔴 実測 (getComputedTextLength) だけに頼らない.
		// 画面外のサムネイルや遅延読み込みの最中は 0 が返り、縮小が効かないまま
		// 図形から文字がはみ出す (2026-09-12 に テストサイト の実機で判明).
		// まず文字数から幅を見積もって縮めておき、実測できたときに詰め直す.
		size = Math.max( size * 0.45, Math.min( size, size * max / Math.max( 1, guessTextWidth( value, size, spacing ) ) ) );

		var el = svgEl( 'text', {
			x: x,
			y: y,
			'data-nfy-max': max
		} );

		// 🔴 presentation attribute (font-size="…") にすると、テーマの CSS に
		// 負けて指定が効かない。SVG の属性は通常の CSS より弱い。
		// インラインスタイルで当てる (2026-09-12 に SWELL の実機で判明).
		el.style.fontSize = size + 'px';
		el.style.fontWeight = weight;
		el.style.fill = fill;
		el.style.letterSpacing = spacing ? spacing : 'normal';
		el.style.textAnchor = 'middle';
		el.textContent = value;

		return el;
	}

	/**
	 * エンブレムの文言を図形に収める.
	 *
	 * SVG の文字は自動で縮まないので、入れたあとに実寸を測って font-size を落とす。
	 * 図形の外へ文字が出ていた (2026-09-12 に テストサイト の実機で判明)。
	 * getComputedTextLength() は DOM に入ってからでないと測れないので、
	 * サムネイルへ append したあとに呼ぶこと。
	 */
	function fitEmblem( stamp ) {
		each( stamp.querySelectorAll( 'text[data-nfy-max]' ), function ( el ) {
			var max = parseFloat( el.getAttribute( 'data-nfy-max' ) );
			var size = parseFloat( el.style.fontSize );
			var len = 0;

			try {
				len = el.getComputedTextLength();
			} catch ( e ) {
				return;
			}

			// 画面外だと 0 が返る. その場合は見積もりのままにしておく.
			if ( ! max || ! size || ! len || len <= max ) {
				return;
			}

			// 小さくしすぎない. それでも入らなければ、そこは読ませない割り切り.
			el.style.fontSize = Math.max( size * 0.45, size * max / len ).toFixed( 2 ) + 'px';
		} );
	}

	/**
	 * 五芒星のパスを作る.
	 *
	 * 相対座標の寄せ集めだと形が崩れるので、頂点から計算する。
	 *
	 * @param {number} cx 中心 x.
	 * @param {number} cy 中心 y.
	 * @param {number} r  外接円の半径.
	 * @return {string}
	 */
	function starPath( cx, cy, r ) {
		var d = '';
		var i;

		for ( i = 0; i < 10; i++ ) {
			var radius = i % 2 ? r * 0.45 : r;
			var angle = ( -90 + i * 36 ) * Math.PI / 180;

			d += ( i ? 'L' : 'M' ) + ( cx + Math.cos( angle ) * radius ).toFixed( 2 )
				+ ',' + ( cy + Math.sin( angle ) * radius ).toFixed( 2 ) + ' ';
		}

		return d + 'Z';
	}

	/**
	 * 月桂樹の片側を作る.
	 *
	 * 茎を二次ベジエで描き、その上に葉を外向きに生やす。
	 * 葉の向きは茎の接線から求めるので、茎の形を変えても崩れない。
	 *
	 * @param {number} side  -1 なら左、1 なら右.
	 * @param {string} fill   葉の塗り.
	 * @param {string} vein   葉脈の色.
	 * @return {SVGElement}
	 */
	function laurelArm( side, fill, vein ) {
		var g = svgEl( 'g', {} );
		var p0 = { x: side * 7, y: 42 };
		var p1 = { x: side * 46, y: 6 };
		var p2 = { x: side * 14, y: -40 };
		var n = 10;
		var i;

		g.appendChild( svgEl( 'path', {
			d: 'M' + p0.x + ',' + p0.y + ' Q' + p1.x + ',' + p1.y + ' ' + p2.x + ',' + p2.y,
			fill: 'none',
			stroke: fill,
			'stroke-width': 2.6,
			'stroke-linecap': 'round'
		} ) );

		for ( i = 0; i < n; i++ ) {
			var t = ( i + 0.5 ) / n;
			var mt = 1 - t;
			var x = mt * mt * p0.x + 2 * mt * t * p1.x + t * t * p2.x;
			var y = mt * mt * p0.y + 2 * mt * t * p1.y + t * t * p2.y;
			var dx = 2 * mt * ( p1.x - p0.x ) + 2 * t * ( p2.x - p1.x );
			var dy = 2 * mt * ( p1.y - p0.y ) + 2 * t * ( p2.y - p1.y );
			var tilt = ( Math.atan2( dy, dx ) * 180 / Math.PI ) + 90 + side * 34;
			var scale = 0.55 + Math.sin( t * Math.PI ) * 0.5;
			var leaf = svgEl( 'g', {
				transform: 'translate(' + x.toFixed( 1 ) + ',' + y.toFixed( 1 ) + ') rotate(' + tilt.toFixed( 1 ) + ') scale(' + scale.toFixed( 2 ) + ')'
			} );

			leaf.appendChild( svgEl( 'path', { d: 'M0,0 C3.6,-4.2 4.2,-12 0,-19 C-4.2,-12 -3.6,-4.2 0,0 Z', fill: fill } ) );
			leaf.appendChild( svgEl( 'path', {
				d: 'M0,-1 C1.4,-5 1.6,-12 0,-18',
				fill: 'none',
				stroke: vein,
				'stroke-width': 0.6,
				opacity: 0.5
			} ) );
			g.appendChild( leaf );
		}

		return g;
	}

	/**
	 * エンブレムの SVG を組み立てる.
	 *
	 * 素材画像は使わず、すべてここで描く。色は campaign の色から
	 * 明暗 3 段を作るので、金でも赤でも同じ形で出せる。
	 *
	 * @param {string} style 形.
	 * @param {Object} data  スタンプのデータ.
	 * @return {SVGElement}
	 */
	function buildEmblem( style, data ) {
		var base = data.color || '#eab308';
		var light = shade( base, 0.62 );
		var dark = shade( base, -0.42 );
		var ink = shade( base, -0.72 );
		var rim = shade( base, 0.78 );
		var uid = 'nfy-e' + ( ++emblemSeq );
		var top = data.toptext || '';
		var main = data.text || '';
		var sub = data.subtext || '';

		var box = EMBLEM_BOX[ style ] || EMBLEM_BOX.laurel;

		var svg = svgEl( 'svg', {
			width: ( box.w * box.k ).toFixed( 1 ),
			height: ( box.h * box.k ).toFixed( 1 ),
			viewBox: box.vb,
			role: 'img'
		} );

		// テーマの行間やフォントに引きずられないようにする.
		svg.style.fontFamily = '"Hiragino Kaku Gothic ProN", "Hiragino Sans", "Noto Sans JP", "Yu Gothic", Meiryo, sans-serif';
		svg.style.lineHeight = '1';

		// 塗り. id はスタンプごとに変えないと、同じページの別スタンプと混ざる.
		var defs = svgEl( 'defs', {} );
		var leafGrad = svgEl( 'linearGradient', { id: uid + '-a', x1: 0, y1: 0, x2: 1, y2: 1 } );
		leafGrad.appendChild( svgEl( 'stop', { offset: 0, 'stop-color': light } ) );
		leafGrad.appendChild( svgEl( 'stop', { offset: 0.55, 'stop-color': base } ) );
		leafGrad.appendChild( svgEl( 'stop', { offset: 1, 'stop-color': dark } ) );

		var plateGrad = svgEl( 'linearGradient', { id: uid + '-b', x1: 0, y1: 0, x2: 0, y2: 1 } );
		plateGrad.appendChild( svgEl( 'stop', { offset: 0, 'stop-color': rim } ) );
		plateGrad.appendChild( svgEl( 'stop', { offset: 0.5, 'stop-color': base } ) );
		plateGrad.appendChild( svgEl( 'stop', { offset: 1, 'stop-color': dark } ) );

		var discGrad = svgEl( 'radialGradient', { id: uid + '-c', cx: 0.35, cy: 0.3, r: 0.8 } );
		discGrad.appendChild( svgEl( 'stop', { offset: 0, 'stop-color': rim } ) );
		discGrad.appendChild( svgEl( 'stop', { offset: 0.55, 'stop-color': base } ) );
		discGrad.appendChild( svgEl( 'stop', { offset: 1, 'stop-color': dark } ) );

		var starGrad = svgEl( 'linearGradient', { id: uid + '-s', x1: 0, y1: 0, x2: 0.3, y2: 1 } );
		starGrad.appendChild( svgEl( 'stop', { offset: 0, 'stop-color': EMBLEM_STAR_LIGHT } ) );
		starGrad.appendChild( svgEl( 'stop', { offset: 0.45, 'stop-color': EMBLEM_STAR_MID } ) );
		starGrad.appendChild( svgEl( 'stop', { offset: 1, 'stop-color': EMBLEM_STAR_DARK } ) );

		defs.appendChild( leafGrad );
		defs.appendChild( plateGrad );
		defs.appendChild( discGrad );
		defs.appendChild( starGrad );
		svg.appendChild( defs );

		var leafFill = 'url(#' + uid + '-a)';
		var plateFill = 'url(#' + uid + '-b)';
		var discFill = 'url(#' + uid + '-c)';

		if ( 'laurel' === style || 'laurel-band' === style ) {
			svg.appendChild( laurelArm( -1, leafFill, dark ) );
			svg.appendChild( laurelArm( 1, leafFill, dark ) );

			if ( 'laurel' === style ) {
				svg.appendChild( svgText( 0, -16, 9, 700, ink, '.08em', top, 62 ) );
				svg.appendChild( svgText( 0, 9, 25, 900, ink, 0, main, 66 ) );
				svg.appendChild( svgText( 0, 25, 8, 700, ink, '.06em', sub, 76 ) );
			} else {
				svg.appendChild( svgText( 0, -18, 9, 700, ink, '.08em', top, 62 ) );
				svg.appendChild( svgText( 0, 8, 25, 900, ink, 0, main, 66 ) );
				svg.appendChild( svgEl( 'path', { d: 'M-46,26 h92 v16 h-92 z', fill: EMBLEM_ACCENT } ) );
				svg.appendChild( svgEl( 'path', { d: 'M-46,26 l-8,8 l8,8 z M46,26 l8,8 l-8,8 z', fill: EMBLEM_ACCENT_DARK } ) );
				svg.appendChild( svgText( 0, 38, 9, 700, '#fff', '.1em', sub, 84 ) );
			}
		} else if ( 'medal' === style ) {
			svg.appendChild( svgEl( 'path', { d: 'M-20,26 l-12,42 l16,-8 l10,10 l8,-40 z', fill: EMBLEM_ACCENT } ) );
			svg.appendChild( svgEl( 'path', { d: 'M20,26 l12,42 l-16,-8 l-10,10 l-8,-40 z', fill: EMBLEM_ACCENT_DARK } ) );
			svg.appendChild( svgEl( 'circle', { cx: 0, cy: 0, r: 38, fill: discFill } ) );
			svg.appendChild( svgEl( 'circle', { cx: 0, cy: 0, r: 32, fill: 'none', stroke: rim, 'stroke-width': 1.6, opacity: 0.75 } ) );
			svg.appendChild( svgEl( 'circle', { cx: 0, cy: 0, r: 38, fill: 'none', stroke: dark, 'stroke-width': 2 } ) );
			svg.appendChild( svgText( 0, -12, 8, 700, ink, '.08em', top, 58 ) );
			svg.appendChild( svgText( 0, 12, 24, 900, ink, 0, main, 62 ) );
			svg.appendChild( svgText( 0, 24, 7.5, 700, ink, 0, sub, 48 ) );
		} else if ( 'crown' === style ) {
			// 🔴 絶対座標で書く. 相対座標で積み上げると左右がずれる
			// (中心が -12 にずれていた. 2026-09-12 に指摘された).
			svg.appendChild( svgEl( 'path', {
				d: 'M-26,-30 L-32,-52 L-16,-41 L0,-58 L16,-41 L32,-52 L26,-30 Z',
				fill: plateFill,
				stroke: dark,
				'stroke-width': 1.4,
				'stroke-linejoin': 'round'
			} ) );
			svg.appendChild( svgEl( 'circle', { cx: -32, cy: -57, r: 3, fill: plateFill } ) );
			svg.appendChild( svgEl( 'circle', { cx: 0, cy: -63, r: 3.4, fill: plateFill } ) );
			svg.appendChild( svgEl( 'circle', { cx: 32, cy: -57, r: 3, fill: plateFill } ) );
			svg.appendChild( svgEl( 'circle', { cx: 0, cy: 4, r: 34, fill: discFill, stroke: dark, 'stroke-width': 2 } ) );
			svg.appendChild( svgEl( 'circle', { cx: 0, cy: 4, r: 28, fill: 'none', stroke: rim, 'stroke-width': 1.4, opacity: 0.75 } ) );
			svg.appendChild( svgText( 0, -6, 8, 700, ink, '.08em', top, 54 ) );
			svg.appendChild( svgText( 0, 14, 21, 900, ink, 0, main, 58 ) );
			svg.appendChild( svgText( 0, 26, 7.5, 700, ink, 0, sub, 44 ) );
		} else {
			svg.appendChild( svgEl( 'path', {
				d: 'M0,-46 L40,-32 V2 C40,26 22,42 0,52 C-22,42 -40,26 -40,2 V-32 Z',
				fill: plateFill,
				stroke: dark,
				'stroke-width': 2,
				'stroke-linejoin': 'round'
			} ) );
			svg.appendChild( svgEl( 'path', {
				d: 'M0,-40 L34,-28 V2 C34,22 19,36 0,45 C-19,36 -34,22 -34,2 V-28 Z',
				fill: 'none',
				stroke: rim,
				'stroke-width': 1.4,
				opacity: 0.7
			} ) );
			svg.appendChild( svgText( 0, -16, 8, 700, ink, '.08em', top, 56 ) );
			svg.appendChild( svgText( 0, 8, 24, 900, ink, 0, main, 60 ) );
			svg.appendChild( svgText( 0, 22, 7.5, 700, ink, '.06em', sub, 56 ) );

			// 星は地の色に関係なく金にする (2026-09-12 の指定).
			// 盾の下側は地の色が濃いので、濃い金の縁を付けて輪郭を出す.
			var xs = [ -13, 0, 13 ];
			var k;

			// 影を 1 枚下に敷いてから金の星を重ねる. 地の色が何であっても
			// 星が浮いて見えるようにする.
			var shadow = svgEl( 'g', { fill: EMBLEM_STAR_EDGE, opacity: 0.45 } );
			var stars = svgEl( 'g', {
				fill: 'url(#' + uid + '-s)',
				stroke: EMBLEM_STAR_EDGE,
				'stroke-width': 0.7,
				'stroke-linejoin': 'round'
			} );

			for ( k = 0; k < xs.length; k++ ) {
				shadow.appendChild( svgEl( 'path', { d: starPath( xs[ k ], 34.2, 5.9 ) } ) );
				stars.appendChild( svgEl( 'path', { d: starPath( xs[ k ], 33, 5.6 ) } ) );
			}

			svg.appendChild( shadow );
			svg.appendChild( stars );
		}

		return svg;
	}

	/**
	 * 自前の画像を、組み込みの形と同じ見た目の大きさで置く.
	 *
	 * 画像の縦横比はそのままに、面積の平方根が EMBLEM_SIZE になるよう拡縮する。
	 * 素の大きさは読み込むまで分からないので、load を待ってから決める。
	 *
	 * @param {Object} data スタンプのデータ.
	 * @return {Element}
	 */
	function buildImage( data ) {
		var img = document.createElement( 'img' );

		img.className = 'nfy-stamp__image';
		img.src = data.image;
		img.alt = data.text || '';
		img.loading = 'eager';
		img.decoding = 'async';

		/** 素の大きさが分かったら、見た目の大きさを揃える. */
		function resize() {
			var w = img.naturalWidth;
			var h = img.naturalHeight;

			if ( ! w || ! h ) {
				return;
			}

			var k = EMBLEM_SIZE / Math.sqrt( w * h );

			img.style.width = ( w * k ).toFixed( 1 ) + 'px';
			img.style.height = ( h * k ).toFixed( 1 ) + 'px';
		}

		if ( img.complete ) {
			resize();
		}

		img.addEventListener( 'load', resize );

		return img;
	}

	/** スタンプの DOM を組む. innerHTML は使わない. */
	function buildStamp( data ) {
		var style = data.style || 'ribbon';
		var el = document.createElement( 'div' );

		el.className = 'nfy-stamp nfy-stamp--' + style + ' nfy-stamp--' + ( 'right' === data.position ? 'right' : 'left' );
		el.style.setProperty( '--nfy-stamp-color', data.color );
		// 折り返しは帯より濃い色にする. color-mix が無いブラウザでは
		// CSS 側の既定 (黒の半透明) にそのまま落ちる.
		el.style.setProperty( '--nfy-stamp-fold-color', 'color-mix(in srgb, ' + data.color + ' 58%, #000)' );

		if ( data.start ) {
			el.setAttribute( 'data-start', data.start );
		}
		if ( data.end ) {
			el.setAttribute( 'data-end', data.end );
		}

		var inner = document.createElement( 'div' );
		inner.className = 'nfy-stamp__inner';

		var text = document.createElement( 'span' );
		text.className = 'nfy-stamp__text';
		text.textContent = data.text;
		inner.appendChild( text );

		if ( data.subtext ) {
			var subtext = document.createElement( 'span' );
			subtext.className = 'nfy-stamp__subtext';
			subtext.textContent = data.subtext;
			inner.appendChild( subtext );
		}

		if ( 'image' === style ) {
			if ( ! data.image ) {
				return null;
			}

			el.appendChild( buildImage( data ) );

			var imgSide = 'right' === data.position ? 'right' : 'left';

			el.style.top = '-' + EMBLEM_BLEED + 'px';
			el.style[ imgSide ] = '-' + EMBLEM_BLEED + 'px';

			return el;
		}

		if ( isEmblem( style ) ) {
			// エンブレムは SVG で描く. 文言は SVG の中に入るので inner は使わない.
			el.appendChild( buildEmblem( style, data ) );

			// 置き場所は形ごとに違う. 余白 × 倍率 + はみ出し量.
			var box = EMBLEM_BOX[ style ] || EMBLEM_BOX.laurel;
			var side = 'right' === data.position ? 'right' : 'left';

			el.style.top = '-' + ( box.padT * box.k + EMBLEM_BLEED ).toFixed( 1 ) + 'px';
			el.style[ side ] = '-' + ( box.padL * box.k + EMBLEM_BLEED ).toFixed( 1 ) + 'px';

			return el;
		}

		if ( 'ribbon' !== style ) {
			el.appendChild( inner );
			return el;
		}

		// 帯はサムネイルの辺で切り取る. 切り取らないと帯の角が辺からはみ出して
		// 「折れ曲がっている」ように見えない.
		var clip = document.createElement( 'div' );
		clip.className = 'nfy-stamp__clip';
		clip.appendChild( inner );

		// 折り返しは回転していない外側に置く. 帯の中に入れると一緒に回ってしまい、
		// サムネイルの辺に沿わない.
		var foldStart = document.createElement( 'i' );
		var foldEnd = document.createElement( 'i' );
		foldStart.className = 'nfy-stamp__fold nfy-stamp__fold--start';
		foldEnd.className = 'nfy-stamp__fold nfy-stamp__fold--end';

		el.appendChild( clip );
		el.appendChild( foldStart );
		el.appendChild( foldEnd );

		return el;
	}

	/**
	 * 帯の中身がどれだけはみ出しているか (1 でぴったり).
	 *
	 * inner.scrollWidth では測れない。中身は flex で中央寄せなので
	 * はみ出しが左右に半分ずつ出て、scrollWidth は片側しか数えない。
	 * 子要素の幅を直接見る。
	 */
	function overflowRatio( inner ) {
		var style = getComputedStyle( inner );
		var avail = inner.clientWidth -
			( parseFloat( style.paddingLeft ) || 0 ) -
			( parseFloat( style.paddingRight ) || 0 );
		var need = 0;
		var i;

		for ( i = 0; i < inner.children.length; i++ ) {
			if ( ! inner.children[ i ].hidden ) {
				need = Math.max( need, inner.children[ i ].offsetWidth );
			}
		}

		return avail > 0 && need > 0 ? need / avail : 0;
	}

	/**
	 * リボンの寸法を文言から決める.
	 *
	 * 🔴 順番が肝 (2026-09-14 に組み替え).
	 * もとは倍率 1 本で太さ・文字・角からの距離をまとめて拡大していたため、
	 * 角からの距離 (= 画像を覆う面積) と文字サイズ (= 読めるか) が同じ倍率に
	 * 縛られ、「小さく収めて、なお読める」が作れなかった。
	 * いまは CSS 側で文字に下限を置き、太さを文字から出し、
	 * 残る角からの距離だけをここで文言の実測から決める。
	 *
	 * 寸法の関係 (CSS と合わせること):
	 *   帯の長さ   len   = a * 1.4142 + t * 1.5 + e * 3
	 *   食い込み   reach = a + cross   (cross = t * 0.7071)
	 *
	 * transform はレイアウト幅に影響しないので、回転後でも offsetWidth で測れる。
	 */
	function fitRibbon( stamp, thumb ) {
		var inner = stamp.querySelector( '.nfy-stamp__inner' );
		var fold = stamp.querySelector( '.nfy-stamp__fold--start' );

		if ( ! inner || ! fold || ! inner.clientWidth ) {
			return;
		}

		var short = Math.min( thumb.offsetWidth, thumb.offsetHeight );
		var subtext = inner.querySelector( '.nfy-stamp__subtext' );

		if ( ! subtext ) {
			stamp.style.setProperty( '--nfy-ribbon-sub-h', '0px' );
		}

		/**
		 * いまの行立てで寸法を解く.
		 *
		 * 太さとはみ出しは実寸で読む (CSS 変数は calc のまま返るので数値にならない).
		 *
		 * @return {Object} a: 角からの距離 / shrink: 必要な文字の縮小率 (1 なら等倍).
		 */
		function solve() {
			var t = inner.offsetHeight;
			var cross = t * 0.7071;
			var want = textWidth( inner );

			// 直角の角を 45 度で横切る弦は、角からの距離 d のところで長さ 2d。
			// 帯の中心は d = a / √2 にあるので、中心の弦は a * 1.4142。
			var a = Math.max( t * RIBBON_A_MIN, want.need * RIBBON_SLACK / 1.4142 );

			// 食い込みの上限. サムネイルを食いつぶさない.
			var max = short > 0 ? short * RIBBON_ROOM - cross : a;

			a = Math.max( 0, Math.min( a, max ) );

			var room = a * 1.4142;
			var shrink = 1;

			// 🔴 room / need では足りない. 文字を縮めても、行のずれと辺の余白
			// (want.fixed) は縮まないので、そのぶんを引いてから割る。
			// 引かずに割ると、縮めたあともわずかにはみ出す
			// (2026-09-14 に 導入先 の 127x78 のサムネイルで 1.2px 出た)。
			if ( room > 0 && want.need > room && want.text > 0 ) {
				shrink = ( room - want.fixed ) / want.text;
			}

			return {
				a: a,
				shrink: shrink
			};
		}

		var fit = solve();

		// 🔴 入力された 2 行は、原則そのまま 2 行で出す (2026-09-14 の指定).
		// 補足には割引率が入っている。帯が大きくなるのを嫌って落とすと、
		// スタンプの用件そのものを捨てることになる。
		//
		// 落とすのは「2 行のままだと文字が読めない大きさになる」ときだけ。
		// 帯を細く設定した、あるいはサムネイルが小さすぎて、2 行を収めるには
		// 文字を潰すしかない場合がこれに当たる。
		if ( subtext && baseFontSize( inner ) * fit.shrink < RIBBON_READABLE ) {
			subtext.hidden = true;
			stamp.style.setProperty( '--nfy-ribbon-sub-h', '0px' );
			fit = solve();
		}

		stamp.style.setProperty( '--nfy-ribbon-a', fit.a.toFixed( 1 ) + 'px' );

		if ( fit.shrink < 1 ) {
			stamp.style.setProperty( '--nfy-stamp-fit', Math.max( RIBBON_FIT_MIN, fit.shrink ).toFixed( 3 ) );
		}
	}

	/**
	 * 縮める前の本文の文字サイズ.
	 *
	 * --nfy-stamp-fit を当てる前に呼ぶので、getComputedStyle がそのまま基準値を返す.
	 *
	 * @param {Element} inner 帯.
	 * @return {number} px.
	 */
	function baseFontSize( inner ) {
		var text = inner.querySelector( '.nfy-stamp__text' );

		return text ? ( parseFloat( getComputedStyle( text ).fontSize ) || 0 ) : 0;
	}

	/**
	 * 帯の中心での弦が、どれだけあれば全部の行が収まるか.
	 *
	 * 🔴 行ごとに条件が違う. 帯は 45 度で角を横切るので、中心線より角側に
	 * ある行ほど弦が短い (距離 d の弦は 2d)。中心から角側へ u ずれた行は
	 * 弦が 2u だけ短いので、その行には「幅 + 2u」の中心弦が要る。
	 * 2 行のとき本文は中心より上 = 角側に寄るため、ここを見ないと
	 * 本文の頭がサムネイルの外へ出る (2026-09-14 に実測で判明)。
	 *
	 * @param {Element} inner 帯.
	 * @return {number} px. 中心での弦として必要な長さ.
	 */
	function textWidth( inner ) {
		// 🔴 帯の左右 padding は足さない. あれは帯の斜めの端に文字が
		// 寄りすぎないための余白で、弦の端はサムネイルの辺で切れる別物。
		// ここで padding を足すと、その両側ぶん帯が伸びて食い込みが増える。
		var half = inner.clientHeight / 2;
		var need = 0;
		var text = 0;
		var fixed = 0;
		var child;
		var toCorner;
		var i;

		for ( i = 0; i < inner.children.length; i++ ) {
			child = inner.children[ i ];

			if ( child.hidden ) {
				continue;
			}

			// 中心より角側 (上) にあるぶん. 反対側は弦が長くなるので数えない.
			toCorner = Math.max( 0, half - ( child.offsetTop + child.offsetHeight / 2 ) );

			if ( child.offsetWidth + toCorner * 2 > need ) {
				need = child.offsetWidth + toCorner * 2;
				// 文字を縮めたときに縮まない部分 (行のずれと辺の余白) を控えておく.
				fixed = toCorner * 2 + RIBBON_EDGE * 2;
				text = child.offsetWidth;
			}
		}

		return {
			need: need > 0 ? need + RIBBON_EDGE * 2 : 0,
			// 文字の実寸と、それに連れて縮まない部分.
			text: text,
			fixed: fixed
		};
	}

	/**
	 * バッジとバナーの文言を、枠に収まるところまで縮める.
	 *
	 * バナーは横 1 本なので幅で見る。文言と補足が横並びなので合計幅。
	 * バッジは丸なので折り返してよく、高さで見る。折り返し位置は
	 * 文字を縮めると変わるので数回繰り返して収める。
	 */
	function fitStamp( stamp, style ) {
		var inner = stamp.querySelector( '.nfy-stamp__inner' );

		if ( ! inner || ! inner.clientWidth ) {
			return;
		}

		var css = getComputedStyle( inner );
		var fit = 1;
		var i;
		var n;
		var need;
		var avail;

		if ( 'badge' === style ) {
			// 丸に内接する正方形のぶんだけ使える.
			avail = inner.clientHeight * 0.78;

			for ( i = 0; i < 3; i++ ) {
				need = 0;

				for ( n = 0; n < inner.children.length; n++ ) {
					need += inner.children[ n ].offsetHeight;
				}

				if ( need <= avail || need <= 0 ) {
					break;
				}

				fit = Math.max( 0.5, fit * ( avail / need ) );
				stamp.style.setProperty( '--nfy-stamp-fit', fit.toFixed( 3 ) );

				if ( 0.5 === fit ) {
					break;
				}
			}

			return;
		}

		avail = inner.clientWidth -
			( parseFloat( css.paddingLeft ) || 0 ) -
			( parseFloat( css.paddingRight ) || 0 );
		need = 0;

		for ( n = 0; n < inner.children.length; n++ ) {
			need += inner.children[ n ].offsetWidth + ( n ? ( parseFloat( css.columnGap ) || 0 ) : 0 );
		}

		if ( avail > 0 && need > avail ) {
			stamp.style.setProperty( '--nfy-stamp-fit', Math.max( 0.55, avail / need ).toFixed( 3 ) );
		}
	}

	function initStamps() {
		if ( ! stampData.length ) {
			return;
		}

		var currentPostId = parseInt( cfg.currentPostId, 10 ) || 0;

		var isSp = window.innerWidth <= 600;
		var placed = [];

		each( stampData, function ( data ) {
			if ( ! data || ! data.text ) {
				return;
			}

			var isCurrent = !! ( currentPostId && currentPostId === data.postId );

			each( findThumbs( data.postId, data.url, isCurrent ), function ( thumb ) {
				if ( thumb.querySelector( '.nfy-stamp' ) ) {
					return;
				}

				if ( ! placeEnabled( placeOf( thumb, isCurrent ) ) ) {
					return;
				}

				unclip( thumb );

				var stamp = buildStamp( data );

				// 画像が指定されていない「画像」スタンプは出さない.
				if ( ! stamp ) {
					return;
				}

				var percent = parseInt( isSp ? data.scaleSp : data.scalePc, 10 );

				if ( isNaN( percent ) ) {
					percent = 100;
				}

				var width = thumb.offsetWidth || thumb.clientWidth || 320;

				if ( 'ribbon' === data.style ) {
					// 🔴 倍率は 1 本にまとめる. サムネイル幅からの倍率と、設定した
					// パーセントを掛け合わせて --nfy-stamp-scale に渡す.
					// zoom と併用すると倍率が二重に掛かり、帯が細くなって文字がはみ出す
					// (2026-09-11 に 導入先 で scale_pc=60 のキャンペーンが崩れた).
					//
					// 🔴 リボンだけ追従を圧縮する (2026-09-14).
					// そのまま width/320 を使うと 215px のサムネイルで 0.67 倍になり、
					// 文字が 8.7px まで落ちて読めなくなる。サムネイルは 8 倍の幅差が
					// あっても、文字に欲しい差は 10px 対 17px しかない。
					var fit = Math.min( 1.35, Math.max( 0.62, 0.55 + 0.45 * ( width / 320 ) ) );

					stamp.style.setProperty( '--nfy-stamp-scale', ( fit * percent / 100 ).toFixed( 3 ) );
				} else {
					// バッジ・バナー・エンブレムは単純な箱なので zoom で拡げる.
					// リボンと同じくサムネイル幅に追従させる (0.5〜1.3 倍).
					var box = Math.min( 1.3, Math.max( 0.5, width / 320 ) ) * percent / 100;

					if ( 1 !== box ) {
						stamp.style.zoom = box;
					}
				}

				// サムネイルが角丸なら、その角に合わせる.
				// リボンは帯を切り取る箱へ、バナーは自分自身へ渡す.
				var radius = thumbRadius( thumb );

				if ( radius ) {
					if ( 'ribbon' === data.style ) {
						stamp.style.setProperty( '--nfy-stamp-radius', radius );
					} else if ( 'banner' === data.style ) {
						var face = stamp.querySelector( '.nfy-stamp__inner' );

						if ( face ) {
							face.style.borderTopLeftRadius = radius;
							face.style.borderTopRightRadius = radius;
						}
					}
				}

				thumb.appendChild( stamp );

				if ( 'ribbon' === data.style ) {
					fitRibbon( stamp, thumb );
				} else if ( isEmblem( data.style ) ) {
					fitEmblem( stamp );
				} else if ( 'image' !== data.style ) {
					fitStamp( stamp, data.style );
				}

				placed.push( stamp );
			} );
		} );

		if ( ! placed.length ) {
			return;
		}

		watch( function () {
			placed.forEach( function ( stamp ) {
				if ( ! stamp.parentNode ) {
					return;
				}

				var state = windowState( stamp );

				if ( 'live' === state ) {
					stamp.style.display = '';
				} else if ( 'after' === state ) {
					stamp.style.transition = 'opacity .5s ease';
					stamp.style.opacity = '0';
					setTimeout( function () {
						if ( stamp.parentNode ) {
							stamp.parentNode.removeChild( stamp );
						}
					}, 600 );
				} else {
					stamp.style.display = 'none';
				}
			} );
		} );
	}

	/* ================================================================== */

	function init() {
		initBar();
		initCta();
		initShowcase();
		initStamps();

		if ( tickers.length ) {
			setInterval( function () {
				tickers.forEach( function ( fn ) {
					fn();
				} );
			}, TICK_MS );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
})();
