/**
 * Nefudaya — Admin JS
 *
 * 素の JS. 雛形は <template> を cloneNode して使い、HTML を文字列で
 * 組み立てない (2026-07-18 の修正方針).
 *
 * 並び替えだけは WP 同梱の jQuery UI Sortable を使う (外部ライブラリは足さない).
 */
( function () {
	'use strict';

	var l10n = window.nefudayaAdmin || {};

	function each( list, fn ) {
		Array.prototype.forEach.call( list, fn );
	}

	/* ==================================================================
	   「オフ | オン」スイッチ
	   中身は checkbox なので、label 経由でどこを押しても反転する。
	   既に選ばれている側 (オンのときの「オン」) を押したときは何もしない —
	   ラジオボタンと同じ感覚で、押した文字の状態になるのが期待どおり。
	   ================================================================== */
	function initSwitches() {
		document.addEventListener( 'click', function ( event ) {
			var opt = event.target.closest ? event.target.closest( '.nfy-switch__opt' ) : null;

			if ( ! opt ) {
				return;
			}

			var input = opt.parentNode.querySelector( '.nfy-switch__input' );
			var wantsOn = opt.classList.contains( 'nfy-switch__opt--on' );

			if ( input && input.checked === wantsOn ) {
				event.preventDefault();
			}
		} );
	}

	/* ==================================================================
	   タブ
	   ================================================================== */
	function initTabs() {
		var tabs = document.querySelectorAll( '.nfy-tab' );

		if ( ! tabs.length ) {
			return;
		}

		each( tabs, function ( tab ) {
			tab.addEventListener( 'click', function () {
				var name = tab.getAttribute( 'data-tab' );

				each( tabs, function ( other ) {
					other.classList.toggle( 'is-active', other === tab );
				} );

				each( document.querySelectorAll( '.nfy-panel' ), function ( panel ) {
					panel.classList.toggle( 'is-active', panel.getAttribute( 'data-panel' ) === name );
				} );
			} );
		} );
	}

	/* ==================================================================
	   対象の指定方法に応じて入力欄を出し分ける
	   ================================================================== */
	function initTargetFields() {
		var select = document.querySelector( '.nfy-target-type' );

		if ( ! select ) {
			return;
		}

		function sync() {
			each( document.querySelectorAll( '.nfy-target-fields' ), function ( group ) {
				group.hidden = group.getAttribute( 'data-for' ) !== select.value;
			} );
		}

		select.addEventListener( 'change', sync );
		sync();
	}

	/* ==================================================================
	   配色プレビュー
	   ================================================================== */
	function initSchemePreview() {
		var select = document.querySelector( '.nfy-scheme-select' );
		var preview = document.querySelector( '.nfy-scheme-preview' );

		if ( ! select || ! preview ) {
			return;
		}

		select.addEventListener( 'change', function () {
			preview.className = 'nfy-scheme-preview nfy-scheme-' + select.value;
		} );
	}

	/* ==================================================================
	   ショートコードのコピー

	   手で打ち写すと角かっこや下線を間違えやすいので、押すだけで
	   クリップボードへ入るようにする。
	   ================================================================== */
	function copyText( text ) {
		/** https でない環境や古いブラウザ向けの控え. */
		function fallback() {
			var area = document.createElement( 'textarea' );

			area.value = text;
			area.setAttribute( 'readonly', 'readonly' );
			area.style.position = 'fixed';
			area.style.opacity = '0';
			document.body.appendChild( area );
			area.select();

			try {
				document.execCommand( 'copy' );
			} catch ( e ) {
				// noop.
			}

			document.body.removeChild( area );
		}

		// 🔴 writeText は権限が無いと reject する. 受けないとコンソールに
		// 未処理の失敗が残る. 断られたら控えに落とす.
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			try {
				navigator.clipboard.writeText( text ).catch( fallback );
				return;
			} catch ( e ) {
				// noop.
			}
		}

		fallback();
	}

	function initCopyButtons() {
		each( document.querySelectorAll( '[data-nfy-copy]' ), function ( button ) {
			if ( button.dataset.nfyCopyBound ) {
				return;
			}
			button.dataset.nfyCopyBound = '1';

			var hint = button.querySelector( '.nfy-code__hint' );
			var original = hint ? hint.textContent : '';
			var timer = null;

			button.addEventListener( 'click', function () {
				copyText( button.dataset.nfyCopy );

				if ( ! hint ) {
					return;
				}

				hint.textContent = l10n.copied || original;
				button.classList.add( 'is-copied' );

				if ( timer ) {
					clearTimeout( timer );
				}

				timer = setTimeout( function () {
					hint.textContent = original;
					button.classList.remove( 'is-copied' );
				}, 1600 );
			} );
		} );
	}

	/* ==================================================================
	   大きさのスライダー

	   数字の欄だけだと、何 % がちょうどよいのか当てが付かない。
	   つまみで大まかに決めて、数字で詰められるようにする。

	   欄によっては空 = 「上位の設定に従う」の意味がある
	   (data-nfy-inheritable)。空のときはつまみを placeholder の位置に置き、
	   薄く見せる。動かすと数字が入り、「継承に戻す」で空へ戻せる。
	   ================================================================== */
	function initSizeSliders() {
		each( document.querySelectorAll( '.nfy-size-input' ), function ( input ) {
			if ( input.dataset.nfyRangeBound ) {
				return;
			}
			input.dataset.nfyRangeBound = '1';

			var min = parseInt( input.getAttribute( 'min' ), 10 );
			var max = parseInt( input.getAttribute( 'max' ), 10 );

			if ( isNaN( min ) || isNaN( max ) || max <= min ) {
				return;
			}

			var inheritable = '1' === input.dataset.nfyInheritable;
			var fallback = parseInt( input.getAttribute( 'placeholder' ), 10 );

			if ( isNaN( fallback ) ) {
				fallback = Math.round( ( min + max ) / 2 );
			}

			var wrap = document.createElement( 'span' );
			wrap.className = 'nfy-size';

			var range = document.createElement( 'input' );
			range.type = 'range';
			range.className = 'nfy-size__range';
			range.min = min;
			range.max = max;
			range.step = 5;
			// スライダーは数字の欄を動かすためだけの飾り. 値を送るのは数字の欄で、
			// キーボードの上下でも同じことができる. 読み上げと Tab からは外す.
			range.setAttribute( 'aria-hidden', 'true' );
			range.tabIndex = -1;

			var suffix = document.createElement( 'span' );
			suffix.className = 'nfy-size__suffix';
			suffix.textContent = '%';

			var reset = null;

			if ( inheritable ) {
				reset = document.createElement( 'button' );
				reset.type = 'button';
				reset.className = 'nfy-size__reset';
				reset.textContent = l10n.followSetting || '';
				reset.title = l10n.followSetting || '';
			}

			input.parentNode.insertBefore( wrap, input );
			wrap.appendChild( input );
			wrap.appendChild( suffix );
			wrap.appendChild( range );

			if ( reset ) {
				wrap.appendChild( reset );
			}

			/** 数字の欄に合わせて、つまみの位置と塗りを更新する. */
			function sync() {
				var raw = input.value.trim();
				var empty = '' === raw;
				var value = empty ? fallback : parseInt( raw, 10 );

				if ( isNaN( value ) ) {
					value = fallback;
					empty = true;
				}

				value = Math.max( min, Math.min( max, value ) );
				range.value = value;

				// 塗りは背景で描く. -webkit-slider-runnable-track を使うと
				// Firefox と食い違うので、要素の背景に直接置く.
				var ratio = ( value - min ) / ( max - min ) * 100;
				range.style.setProperty( '--nfy-size-fill', ratio.toFixed( 1 ) + '%' );
				wrap.classList.toggle( 'is-inherited', empty );

				if ( reset ) {
					reset.disabled = empty;
				}
			}

			range.addEventListener( 'input', function () {
				input.value = range.value;
				sync();
			} );

			input.addEventListener( 'input', sync );
			input.addEventListener( 'change', sync );

			if ( reset ) {
				reset.addEventListener( 'click', function () {
					input.value = '';
					sync();
				} );
			}

			sync();
		} );
	}

	/* ==================================================================
	   メディアライブラリからの画像選択
	   ------------------------------------------------------------------
	   選んだ添付の URL を欄に書き戻すだけ. 添付 ID は保存しないので
	   データ構造は URL 文字列のまま (2026-09-11 決定).
	   ================================================================== */
	function pickImage( input ) {
		if ( ! window.wp || ! window.wp.media ) {
			return;
		}

		var frame = window.wp.media( {
			title: l10n.mediaTitle || 'Select an image',
			button: { text: l10n.mediaButton || 'Use this image' },
			library: { type: 'image' },
			multiple: false
		} );

		frame.on( 'select', function () {
			var attachment = frame.state().get( 'selection' ).first();

			if ( attachment ) {
				input.value = attachment.toJSON().url;
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			}
		} );

		frame.open();
	}

	function bindImagePickers( root ) {
		each( root.querySelectorAll( '.nfy-image-pick' ), function ( button ) {
			if ( button.dataset.nfyBound ) {
				return;
			}
			button.dataset.nfyBound = '1';

			button.addEventListener( 'click', function () {
				var input = button.parentElement.querySelector( '.nfy-image-url' );
				if ( input ) {
					pickImage( input );
				}
			} );
		} );
	}

	/* ==================================================================
	   name 属性の付け替え
	   ================================================================== */

	/** 雛形の __INDEX__ を実際の番号に差し替える. */
	function applyIndex( root, index ) {
		each( root.querySelectorAll( '[name], [id], [for]' ), function ( el ) {
			[ 'name', 'id', 'for' ].forEach( function ( attr ) {
				var value = el.getAttribute( attr );
				if ( value && value.indexOf( '__INDEX__' ) !== -1 ) {
					el.setAttribute( attr, value.split( '__INDEX__' ).join( String( index ) ) );
				}
			} );
		} );

		root.setAttribute( 'data-index', String( index ) );
	}

	/**
	 * 並べ替えたあとに番号を振り直す.
	 *
	 * @param {Element} container 行を入れている要素.
	 * @param {string}  selector  行のセレクタ.
	 * @param {RegExp}  pattern   name の中の添字にあたる部分.
	 * @param {Function} build    新しい添字の文字列を作る関数.
	 */
	function reindex( container, selector, pattern, build ) {
		each( container.querySelectorAll( selector ), function ( row, index ) {
			each( row.querySelectorAll( '[name]' ), function ( el ) {
				el.setAttribute( 'name', el.getAttribute( 'name' ).replace( pattern, build( index ) ) );
			} );
			row.setAttribute( 'data-index', String( index ) );
		} );
	}

	/* ==================================================================
	   クーポンのくり返し
	   ================================================================== */
	function initCoupons() {
		each( document.querySelectorAll( '.nfy-coupons' ), function ( repeater ) {
			var group = repeater.getAttribute( 'data-group' );
			var rows = repeater.querySelector( '.nfy-repeater__rows' );
			var addBtn = repeater.querySelector( '.nfy-add-coupon' );
			var template = document.getElementById( 'nfy-tpl-coupon-' + group );

			function renumber() {
				reindex( rows, '.nfy-coupon-row', /\[(coupons|extra_coupons)\]\[\d+\]/, function ( index ) {
					return '[' + group + '][' + index + ']';
				} );
			}

			function bindRow( row ) {
				var remove = row.querySelector( '.nfy-row-remove' );
				if ( remove ) {
					remove.addEventListener( 'click', function () {
						row.parentNode.removeChild( row );
						renumber();
					} );
				}
			}

			each( rows.querySelectorAll( '.nfy-coupon-row' ), bindRow );

			if ( addBtn && template ) {
				addBtn.addEventListener( 'click', function () {
					var clone = template.content.cloneNode( true );
					var row = clone.querySelector( '.nfy-coupon-row' );

					applyIndex( row, rows.querySelectorAll( '.nfy-coupon-row' ).length );
					rows.appendChild( clone );
					bindRow( rows.lastElementChild );
					renumber();
				} );
			}
		} );
	}

	/* ==================================================================
	   一覧の行のくり返し
	   ================================================================== */
	function initItems() {
		var container = document.getElementById( 'nfy-items' );

		if ( ! container ) {
			return;
		}

		function renumber() {
			reindex( container, '.nfy-item-panel', /\[items\]\[[^\]]+\]/, function ( index ) {
				return '[items][' + index + ']';
			} );
			updateCount();
		}

		function updateCount() {
			var counter = document.querySelector( '.nfy-item-count' );
			if ( counter ) {
				counter.textContent = ( l10n.countFormat || '(%d rows)' )
					.replace( '%d', container.querySelectorAll( '.nfy-item-panel' ).length );
			}
		}

		function bindPanel( panel ) {
			var header = panel.querySelector( '.nfy-item-header' );
			var body = panel.querySelector( '.nfy-item-body' );
			var remove = panel.querySelector( '.nfy-item-remove' );
			var nameInput = panel.querySelector( '.nfy-name-input' );
			var titleEl = panel.querySelector( '.nfy-item-title' );
			var isSection = panel.classList.contains( 'nfy-item-panel--section' );

			if ( header && body ) {
				header.addEventListener( 'click', function ( e ) {
					if ( e.target.closest( '.nfy-item-remove' ) || e.target.closest( '.nfy-handle' ) ) {
						return;
					}
					panel.classList.toggle( 'is-open' );
				} );
			}

			if ( remove ) {
				remove.addEventListener( 'click', function ( e ) {
					e.stopPropagation();
					var label = titleEl ? titleEl.textContent.trim() : '';
					if ( window.confirm( ( l10n.confirmDelete || 'Delete "%s"?' ).replace( '%s', label ) ) ) {
						panel.parentNode.removeChild( panel );
						renumber();
					}
				} );
			}

			if ( nameInput && titleEl ) {
				nameInput.addEventListener( 'input', function () {
					titleEl.textContent = nameInput.value
						|| ( isSection ? ( l10n.newSection || 'Section heading' ) : ( l10n.newProduct || 'New product' ) );
				} );
			}

			bindDiscount( panel );
			bindImagePickers( panel );
		}

		/** 割引率を入力の横に出す (保存する値ではなく placeholder). */
		function bindDiscount( panel ) {
			var orig = panel.querySelector( '.nfy-price-orig' );
			var sale = panel.querySelector( '.nfy-price-sale' );
			var discount = panel.querySelector( '.nfy-discount' );

			if ( ! orig || ! sale || ! discount ) {
				return;
			}

			function calc() {
				var a = parseFloat( ( orig.value || '' ).replace( /[^\d.]/g, '' ) );
				var b = parseFloat( ( sale.value || '' ).replace( /[^\d.]/g, '' ) );

				if ( a > 0 && b > 0 && a > b ) {
					discount.placeholder = Math.round( ( 1 - b / a ) * 100 ) + ( l10n.discountAuto || '%OFF (auto)' );
				} else {
					discount.placeholder = l10n.autoPlaceholder || 'Auto';
				}
			}

			orig.addEventListener( 'input', calc );
			sale.addEventListener( 'input', calc );
			calc();
		}

		function addPanel( templateId ) {
			var template = document.getElementById( templateId );

			if ( ! template ) {
				return;
			}

			var clone = template.content.cloneNode( true );
			var panel = clone.querySelector( '.nfy-item-panel' );

			applyIndex( panel, container.querySelectorAll( '.nfy-item-panel' ).length );
			panel.classList.add( 'is-open' );
			container.appendChild( clone );

			var added = container.lastElementChild;
			bindPanel( added );
			renumber();
			added.scrollIntoView( { behavior: 'smooth', block: 'center' } );
		}

		each( container.querySelectorAll( '.nfy-item-panel' ), bindPanel );
		updateCount();

		var addProduct = document.getElementById( 'nfy-add-product' );
		var addSection = document.getElementById( 'nfy-add-section' );

		if ( addProduct ) {
			addProduct.addEventListener( 'click', function () {
				addPanel( 'nfy-tpl-product' );
			} );
		}

		if ( addSection ) {
			addSection.addEventListener( 'click', function () {
				addPanel( 'nfy-tpl-section' );
			} );
		}

		sortable( container, '.nfy-item-panel', renumber );
	}

	/* ==================================================================
	   一覧画面の並び替え
	   ================================================================== */
	function initCampaignOrder() {
		var rows = document.getElementById( 'nfy-campaign-rows' );

		if ( ! rows ) {
			return;
		}

		sortable( rows, 'tr', function () {
			var actions = document.querySelector( '.nfy-order-actions' );
			if ( actions ) {
				actions.hidden = false;
			}
		} );

		each( document.querySelectorAll( '.nfy-delete-link' ), function ( link ) {
			link.addEventListener( 'click', function ( e ) {
				if ( ! window.confirm( ( l10n.confirmDelete || 'Delete "%s"?' ).replace( '%s', link.closest( 'tr' ).querySelector( 'strong' ).textContent.trim() ) ) ) {
					e.preventDefault();
				}
			} );
		} );
	}

	/** WP 同梱の jQuery UI Sortable を使う. 無ければ並び替えなしで動かす. */
	function sortable( container, itemSelector, onUpdate ) {
		var $ = window.jQuery;

		if ( ! $ || ! $.fn || ! $.fn.sortable ) {
			return;
		}

		$( container ).sortable( {
			items: itemSelector,
			handle: '.nfy-handle',
			placeholder: 'nfy-sort-placeholder',
			tolerance: 'pointer',
			opacity: 0.8,
			update: onUpdate
		} );
	}

	/* ================================================================== */

	function init() {
		initSwitches();
		initTabs();
		initTargetFields();
		initSchemePreview();
		initSizeSliders();
		initCopyButtons();
		initCoupons();
		initItems();
		initCampaignOrder();
		bindImagePickers( document );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
