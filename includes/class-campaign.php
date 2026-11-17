<?php
/**
 * キャンペーン 1 件.
 *
 * 統合の要は「共通素材を出力ブロックの外に出す」こと (設計書 §3.1).
 * 統合元 Sale Campaign はセール名・クーポン・アフィリエイト URL を CTA 専用に持ち、
 * 同じ値を Sale Showcase 側にも入れ直させていた.
 *
 * 🔴 保存経路はすべて `sanitize()` を通す.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * キャンペーンの値オブジェクトとサニタイズ.
 */
class Nefudaya_Campaign {

	/**
	 * スタンプの色プリセット.
	 *
	 * キーのほかに `#rrggbb` も受ける (配色プリセットの主色に合わせられるように).
	 *
	 * @var array<string, string>
	 */
	private static $stamp_colors = array(
		'red'    => '#e94560',
		'orange' => '#f97316',
		'gold'   => '#eab308',
		'green'  => '#22c55e',
		'blue'   => '#3b82f6',
		'purple' => '#8b5cf6',
	);

	/**
	 * スタンプの色プリセット (表示名つき).
	 *
	 * @return array<string, string>
	 */
	public static function stamp_color_labels() {
		return array(
			'red'    => __( 'Red', 'nefudaya' ),
			'orange' => __( 'Orange', 'nefudaya' ),
			'gold'   => __( 'Gold', 'nefudaya' ),
			'green'  => __( 'Green', 'nefudaya' ),
			'blue'   => __( 'Blue', 'nefudaya' ),
			'purple' => __( 'Purple', 'nefudaya' ),
		);
	}

	/**
	 * スタンプの大きさ.
	 *
	 * 0 は「全体設定に従う」. 空欄も 0 として扱う.
	 *
	 * @param mixed $value 入力.
	 * @return int
	 */
	private static function stamp_scale( $value ) {
		if ( '' === $value || null === $value ) {
			return 0;
		}

		$value = (int) $value;

		if ( $value <= 0 ) {
			return 0;
		}

		return max( 50, min( 200, $value ) );
	}

	/**
	 * スタンプの色を実際の色値に解決する.
	 *
	 * @param string $color プリセットキーまたは `#rrggbb`.
	 * @return string
	 */
	public static function stamp_color_hex( $color ) {
		if ( isset( self::$stamp_colors[ $color ] ) ) {
			return self::$stamp_colors[ $color ];
		}

		if ( is_string( $color ) && preg_match( '/^#[0-9a-f]{6}$/i', $color ) ) {
			return strtolower( $color );
		}

		return self::$stamp_colors['red'];
	}

	/**
	 * スタンプの形.
	 *
	 * @return string[]
	 */
	public static function stamp_styles() {
		return array_keys( self::stamp_style_labels() );
	}

	/**
	 * スタンプの形 (表示名つき).
	 *
	 * laurel 以降は「定番のエンブレム」. 素材画像は同梱せず、すべて SVG で描く
	 * (2026-09-12 に追加). 文言は上・中央・下の 3 段を使う.
	 *
	 * @return array<string, string>
	 */
	public static function stamp_style_labels() {
		return array(
			'ribbon'      => __( 'Ribbon (corner)', 'nefudaya' ),
			'badge'       => __( 'Badge (circle)', 'nefudaya' ),
			'banner'      => __( 'Banner (across the top)', 'nefudaya' ),
			'laurel'      => __( 'Emblem: laurel wreath', 'nefudaya' ),
			'laurel-band' => __( 'Emblem: laurel wreath with a band', 'nefudaya' ),
			'medal'       => __( 'Emblem: medal with ribbons', 'nefudaya' ),
			'crown'       => __( 'Emblem: crown and medal', 'nefudaya' ),
			'shield'      => __( 'Emblem: shield with stars', 'nefudaya' ),
			'image'       => __( 'Your own image', 'nefudaya' ),
		);
	}

	/**
	 * エンブレム (SVG で描く形) かどうか.
	 *
	 * @param string $style 形.
	 * @return bool
	 */
	public static function is_emblem( $style ) {
		return in_array( $style, array( 'laurel', 'laurel-band', 'medal', 'crown', 'shield' ), true );
	}

	/**
	 * スタンプを置く角.
	 *
	 * 既定は左. SWELL は記事一覧のサムネイル右上にカテゴリーラベルを置くため、
	 * 右だと重なる (2026-09-11 に 導入先 の実機で判明).
	 *
	 * @return array<string, string>
	 */
	public static function stamp_positions() {
		return array(
			'left'  => __( 'Top left', 'nefudaya' ),
			'right' => __( 'Top right', 'nefudaya' ),
		);
	}

	/**
	 * CTA の挿入位置.
	 *
	 * 統合元は対象の指定方法が `shortcode` かどうかで暗黙に決まっていた. ここでは明示する.
	 *
	 * @return string[]
	 */
	public static function placements() {
		return array( 'shortcode', 'append', 'prepend' );
	}

	/**
	 * 一覧の在庫表示.
	 *
	 * @return array<string, string>
	 */
	public static function stock_statuses() {
		return array(
			''    => __( '— Do not display —', 'nefudaya' ),
			'in'  => __( 'In stock', 'nefudaya' ),
			'low' => __( 'Low stock', 'nefudaya' ),
			'out' => __( 'Out of stock', 'nefudaya' ),
		);
	}

	/**
	 * 新規キャンペーンの初期値.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'id'            => '',
			'name'          => '',
			'enabled'       => 0,
			'starts_at'     => '',
			'ends_at'       => '',
			'scheme'        => Nefudaya_Schemes::DEFAULT_SCHEME,
			'target'        => array(
				'type'       => 'shortcode',
				'categories' => '',
				'tags'       => '',
				'taxonomy'   => '',
				'terms'      => '',
				'keywords'   => '',
				'post_ids'   => '',
			),
			'sale_name'     => '',
			'period_text'   => '',
			'affiliate_url' => '',
			'max_discount'  => '',
			'coupons'       => array(),
			'extra_coupons' => array(),
			'bar'           => array(
				'enabled' => 0,
				'icon'    => '',
				'text'    => '',
				'sub'     => '',
			),
			'cta'           => array(
				'enabled'        => 0,
				'placement'      => 'shortcode',
				'ribbon_text'    => '',
				'catchphrase'    => '',
				'description'    => '',
				'banners'        => array(),
				'coupon_heading' => '',
				'coupon_subtext' => '',
				'button_text'    => '',
			),
			'stamp'         => array(
				'enabled'  => 0,
				'toptext'  => '',
				'image'    => '',
				'text'     => '',
				'subtext'  => '',
				'style'    => 'ribbon',
				'position' => 'left',
				'color'    => 'red',
				'scale_pc' => 0,
				'scale_sp' => 0,
			),
			// 🔴 旧データの置き場. セール一覧は 2026-09-13 に独立し
			// (`nefudaya_showcases` / Nefudaya_Showcase)、ここはもう書き込まれない.
			// 旧い版へ戻せるように、読み書きの形だけ残してある.
			'showcase'      => array(
				'enabled'        => 0,
				'title'          => '',
				'intro'          => '',
				'hide_from_list' => 0,
				'items'          => array(),
			),
			'kukuriya'      => array(
				'badge_style'     => '',
				'badge_color'     => '',
				'countdown'       => 0,
				'countdown_style' => '',
				'countdown_seconds' => 0,
				'countdown_label' => '',
				'countdown_within' => 0,
				'target_store'    => '',
			),
			// Coyomi (読者向けのアーカイブカレンダー) に予定として出すか (設計書 §8.6).
			// 既定は出さない. リンク先は URL ではなく投稿 ID で持ち、集計のたびに解決する.
			'coyomi'        => array(
				'enabled' => 0,
				'post_id' => 0,
			),
		);
	}

	/**
	 * キャンペーン 1 件を許可リストで正規化する.
	 *
	 * 入力に無いキーは初期値で埋め、知らないキーは落とす.
	 *
	 * @param mixed $input 生の入力 (フォーム / 移行データ). 配列でなければ初期値を返す.
	 * @return array
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			$input = array();
		}

		$out = self::defaults();

		$out['id']        = self::id( isset( $input['id'] ) ? $input['id'] : '' );
		$out['name']      = self::text( isset( $input['name'] ) ? $input['name'] : '', 80 );
		$out['enabled']   = self::bool( isset( $input['enabled'] ) ? $input['enabled'] : 0 );
		$out['starts_at'] = self::datetime( isset( $input['starts_at'] ) ? $input['starts_at'] : '' );
		$out['ends_at']   = self::datetime( isset( $input['ends_at'] ) ? $input['ends_at'] : '' );
		$out['scheme']    = Nefudaya_Schemes::normalize( isset( $input['scheme'] ) ? $input['scheme'] : '' );

		$target                 = isset( $input['target'] ) && is_array( $input['target'] ) ? $input['target'] : array();
		$type                   = isset( $target['type'] ) ? $target['type'] : '';
		$out['target']['type']  = in_array( $type, Nefudaya_Targeting::types(), true ) ? $type : 'shortcode';
		foreach ( array( 'categories', 'tags', 'taxonomy', 'terms', 'keywords', 'post_ids' ) as $key ) {
			$out['target'][ $key ] = self::text( isset( $target[ $key ] ) ? $target[ $key ] : '', 500 );
		}

		$out['sale_name']     = self::text( isset( $input['sale_name'] ) ? $input['sale_name'] : '', 80 );
		$out['period_text']   = self::text( isset( $input['period_text'] ) ? $input['period_text'] : '', 120 );
		$out['affiliate_url'] = self::url( isset( $input['affiliate_url'] ) ? $input['affiliate_url'] : '' );
		$out['max_discount']  = self::text( isset( $input['max_discount'] ) ? $input['max_discount'] : '', 20 );
		$out['coupons']       = self::coupons( isset( $input['coupons'] ) ? $input['coupons'] : array() );
		$out['extra_coupons'] = self::coupons( isset( $input['extra_coupons'] ) ? $input['extra_coupons'] : array() );

		$bar                 = isset( $input['bar'] ) && is_array( $input['bar'] ) ? $input['bar'] : array();
		$out['bar']['enabled'] = self::bool( isset( $bar['enabled'] ) ? $bar['enabled'] : 0 );
		$out['bar']['icon']    = self::text( isset( $bar['icon'] ) ? $bar['icon'] : '', 8 );
		$out['bar']['text']    = self::text( isset( $bar['text'] ) ? $bar['text'] : '', 120 );
		$out['bar']['sub']     = self::text( isset( $bar['sub'] ) ? $bar['sub'] : '', 120 );

		$cta                            = isset( $input['cta'] ) && is_array( $input['cta'] ) ? $input['cta'] : array();
		$placement                      = isset( $cta['placement'] ) ? $cta['placement'] : '';
		$out['cta']['enabled']          = self::bool( isset( $cta['enabled'] ) ? $cta['enabled'] : 0 );
		$out['cta']['placement']        = in_array( $placement, self::placements(), true ) ? $placement : 'shortcode';
		$out['cta']['ribbon_text']      = self::text( isset( $cta['ribbon_text'] ) ? $cta['ribbon_text'] : '', 40 );
		$out['cta']['catchphrase']      = self::text( isset( $cta['catchphrase'] ) ? $cta['catchphrase'] : '', 120 );
		$out['cta']['description']      = self::kses( isset( $cta['description'] ) ? $cta['description'] : '' );
		$out['cta']['banners']          = self::banners( isset( $cta['banners'] ) ? $cta['banners'] : array() );
		$out['cta']['coupon_heading']   = self::text( isset( $cta['coupon_heading'] ) ? $cta['coupon_heading'] : '', 60 );
		$out['cta']['coupon_subtext']   = self::text( isset( $cta['coupon_subtext'] ) ? $cta['coupon_subtext'] : '', 120 );
		$out['cta']['button_text']      = self::text( isset( $cta['button_text'] ) ? $cta['button_text'] : '', 40 );

		$stamp                       = isset( $input['stamp'] ) && is_array( $input['stamp'] ) ? $input['stamp'] : array();
		$out['stamp']                = self::stamp( $stamp );

		// 旧データ (独立前のセール一覧). 形だけ通して残す.
		$showcase                           = isset( $input['showcase'] ) && is_array( $input['showcase'] ) ? $input['showcase'] : array();
		$out['showcase']['enabled']         = self::bool( isset( $showcase['enabled'] ) ? $showcase['enabled'] : 0 );
		$out['showcase']['title']           = self::text( isset( $showcase['title'] ) ? $showcase['title'] : '', 120 );
		$out['showcase']['intro']           = self::kses( isset( $showcase['intro'] ) ? $showcase['intro'] : '' );
		$out['showcase']['hide_from_list']  = self::bool( isset( $showcase['hide_from_list'] ) ? $showcase['hide_from_list'] : 0 );
		$out['showcase']['items']           = self::items( isset( $showcase['items'] ) ? $showcase['items'] : array() );

		$kukuriya                             = isset( $input['kukuriya'] ) && is_array( $input['kukuriya'] ) ? $input['kukuriya'] : array();
		$out['kukuriya']['badge_style']       = self::text( isset( $kukuriya['badge_style'] ) ? $kukuriya['badge_style'] : '', 40 );
		$out['kukuriya']['badge_color']       = self::text( isset( $kukuriya['badge_color'] ) ? $kukuriya['badge_color'] : '', 40 );
		$out['kukuriya']['countdown']         = self::bool( isset( $kukuriya['countdown'] ) ? $kukuriya['countdown'] : 0 );
		$out['kukuriya']['countdown_style']   = self::text( isset( $kukuriya['countdown_style'] ) ? $kukuriya['countdown_style'] : '', 40 );
		$out['kukuriya']['countdown_seconds'] = empty( $kukuriya['countdown_seconds'] ) ? 0 : 1;
		$out['kukuriya']['countdown_label']   = self::text( isset( $kukuriya['countdown_label'] ) ? $kukuriya['countdown_label'] : '', 40 );
		$out['kukuriya']['countdown_within']  = isset( $kukuriya['countdown_within'] ) && is_numeric( $kukuriya['countdown_within'] )
			? max( 0, min( 2592000, (int) $kukuriya['countdown_within'] ) )
			: 0;
		$out['kukuriya']['target_store']      = self::text( isset( $kukuriya['target_store'] ) ? $kukuriya['target_store'] : '', 40 );

		$coyomi                   = isset( $input['coyomi'] ) && is_array( $input['coyomi'] ) ? $input['coyomi'] : array();
		$out['coyomi']['enabled'] = self::bool( isset( $coyomi['enabled'] ) ? $coyomi['enabled'] : 0 );
		$out['coyomi']['post_id'] = isset( $coyomi['post_id'] ) && is_numeric( $coyomi['post_id'] ) ? max( 0, (int) $coyomi['post_id'] ) : 0;

		return $out;
	}

	/**
	 * スタンプ設定のサニタイズ.
	 *
	 * 記事単位の上書き (`_nefudaya_stamp`) もこれを通す.
	 *
	 * @param array $stamp 入力.
	 * @return array
	 */
	public static function stamp( $stamp ) {
		if ( ! is_array( $stamp ) ) {
			$stamp = array();
		}

		$style    = isset( $stamp['style'] ) ? $stamp['style'] : '';
		$color    = isset( $stamp['color'] ) ? $stamp['color'] : '';
		$position = isset( $stamp['position'] ) ? $stamp['position'] : '';

		return array(
			'enabled'  => self::bool( isset( $stamp['enabled'] ) ? $stamp['enabled'] : 0 ),
			// エンブレムの上段. ほかの形では使わない.
			'toptext'  => self::text( isset( $stamp['toptext'] ) ? $stamp['toptext'] : '', 30 ),
			// 形が image のときに使う画像. ほかの形では使わない.
			'image'    => self::url( isset( $stamp['image'] ) ? $stamp['image'] : '' ),
			'text'     => self::text( isset( $stamp['text'] ) ? $stamp['text'] : '', 30 ),
			'subtext'  => self::text( isset( $stamp['subtext'] ) ? $stamp['subtext'] : '', 40 ),
			'style'    => in_array( $style, self::stamp_styles(), true ) ? $style : 'ribbon',
			'position' => array_key_exists( $position, self::stamp_positions() ) ? $position : 'left',
			'color'    => self::stamp_color( $color ),
			// 0 は「全体設定に従う」. 出力時に Nefudaya_Repository が埋める.
			'scale_pc' => self::stamp_scale( isset( $stamp['scale_pc'] ) ? $stamp['scale_pc'] : 0 ),
			'scale_sp' => self::stamp_scale( isset( $stamp['scale_sp'] ) ? $stamp['scale_sp'] : 0 ),
		);
	}

	/**
	 * 一覧の行.
	 *
	 * @param mixed $items 入力.
	 * @return array
	 */
	public static function items( $items ) {
		if ( ! is_array( $items ) ) {
			return array();
		}

		$out = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) ) {
				continue;
			}

			$type = isset( $item['type'] ) && 'section' === $item['type'] ? 'section' : 'product';

			if ( 'section' === $type ) {
				$out[] = array(
					'type'         => 'section',
					'name'         => self::text( $item['name'], 120 ),
					'description'  => self::text( isset( $item['description'] ) ? $item['description'] : '', 200 ),
					'period_start' => self::datetime( isset( $item['period_start'] ) ? $item['period_start'] : '' ),
					'period_end'   => self::datetime( isset( $item['period_end'] ) ? $item['period_end'] : '' ),
					'scheme'       => Nefudaya_Schemes::normalize( isset( $item['scheme'] ) ? $item['scheme'] : '', true ),
				);
				continue;
			}

			$stock_status = isset( $item['stock_status'] ) ? $item['stock_status'] : '';
			if ( ! array_key_exists( $stock_status, self::stock_statuses() ) ) {
				$stock_status = '';
			}

			$out[] = array(
				'type'                => 'product',
				'name'                => self::text( $item['name'], 200 ),
				'image'               => self::url( isset( $item['image'] ) ? $item['image'] : '' ),
				'price_original'      => self::text( isset( $item['price_original'] ) ? $item['price_original'] : '', 20 ),
				'price_sale'          => self::text( isset( $item['price_sale'] ) ? $item['price_sale'] : '', 20 ),
				'discount'            => self::text( isset( $item['discount'] ) ? $item['discount'] : '', 20 ),
				'affiliate_url'       => self::url( isset( $item['affiliate_url'] ) ? $item['affiliate_url'] : '' ),
				'coupon'              => self::text( isset( $item['coupon'] ) ? $item['coupon'] : '', 40 ),
				'period_start'        => self::datetime( isset( $item['period_start'] ) ? $item['period_start'] : '' ),
				'period_end'          => self::datetime( isset( $item['period_end'] ) ? $item['period_end'] : '' ),
				'description'         => self::text( isset( $item['description'] ) ? $item['description'] : '', 200 ),
				'description_long'    => self::kses( isset( $item['description_long'] ) ? $item['description_long'] : '' ),
				'category'            => self::text( isset( $item['category'] ) ? $item['category'] : '', 40 ),
				'store'               => self::text( isset( $item['store'] ) ? $item['store'] : '', 40 ),
				'stock_limit'         => self::text( isset( $item['stock_limit'] ) ? $item['stock_limit'] : '', 40 ),
				'stock_status'        => $stock_status,
				'review_url'          => self::url( isset( $item['review_url'] ) ? $item['review_url'] : '' ),
				'review_auto_off'     => self::bool( isset( $item['review_auto_off'] ) ? $item['review_auto_off'] : 0 ),
				'kukuriya_product_id' => isset( $item['kukuriya_product_id'] ) ? max( 0, (int) $item['kukuriya_product_id'] ) : 0,
			);
		}

		return $out;
	}

	/**
	 * クーポンの配列.
	 *
	 * コードが空でも割引 (label) があれば残す. コードの無いカードは、CTA で
	 * 値段の一覧として出す (コピーの札と、クーポンの説明・注意書きを出さない).
	 * コードも割引も空の行は、編集画面が送ってくる空の行なので捨てる.
	 *
	 * @param mixed $coupons 入力.
	 * @return array
	 */
	private static function coupons( $coupons ) {
		if ( ! is_array( $coupons ) ) {
			return array();
		}

		$out = array();

		foreach ( $coupons as $coupon ) {
			if ( ! is_array( $coupon ) ) {
				continue;
			}

			$code  = self::text( isset( $coupon['code'] ) ? $coupon['code'] : '', 40 );
			$label = self::text( isset( $coupon['label'] ) ? $coupon['label'] : '', 60 );

			if ( '' === $code && '' === $label ) {
				continue;
			}

			$out[] = array(
				'code'  => $code,
				'label' => $label,
				'note'  => self::text( isset( $coupon['note'] ) ? $coupon['note'] : '', 120 ),
			);
		}

		return $out;
	}

	/**
	 * コードの入ったクーポンがあるか.
	 *
	 * コードの無いカード (値段の一覧) だけのときは false.
	 *
	 * @param array $campaign sanitize 済みのキャンペーン.
	 * @return bool
	 */
	public static function has_coupon_code( $campaign ) {
		foreach ( array( 'coupons', 'extra_coupons' ) as $group ) {
			if ( empty( $campaign[ $group ] ) || ! is_array( $campaign[ $group ] ) ) {
				continue;
			}

			foreach ( $campaign[ $group ] as $coupon ) {
				if ( is_array( $coupon ) && isset( $coupon['code'] ) && '' !== $coupon['code'] ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * CTA のバナー (最大 2 枚).
	 *
	 * @param mixed $banners 入力.
	 * @return string[]
	 */
	private static function banners( $banners ) {
		if ( ! is_array( $banners ) ) {
			return array();
		}

		$out = array();

		foreach ( $banners as $banner ) {
			$url = self::url( $banner );
			if ( '' !== $url ) {
				$out[] = $url;
			}
			if ( count( $out ) >= 2 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * キャンペーン ID.
	 *
	 * @param string $id 入力.
	 * @return string 空文字なら未採番 (Nefudaya_Repository が採番する).
	 */
	public static function id( $id ) {
		$id = is_string( $id ) ? strtolower( trim( $id ) ) : '';
		$id = preg_replace( '/[^a-z0-9-]/', '', $id );

		return (string) substr( (string) $id, 0, 12 );
	}

	/**
	 * スタンプの色.
	 *
	 * @param string $color 入力.
	 * @return string プリセットキーまたは `#rrggbb`.
	 */
	private static function stamp_color( $color ) {
		if ( is_string( $color ) && isset( self::$stamp_colors[ $color ] ) ) {
			return $color;
		}

		if ( is_string( $color ) && preg_match( '/^#[0-9a-f]{6}$/i', $color ) ) {
			return strtolower( $color );
		}

		return 'red';
	}

	/**
	 * 1 行テキスト.
	 *
	 * @param mixed $value  入力.
	 * @param int   $length 最大文字数.
	 * @return string
	 */
	public static function text( $value, $length ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$value = sanitize_text_field( (string) $value );

		return mb_substr( $value, 0, $length );
	}

	/**
	 * 簡単な HTML を許すテキスト.
	 *
	 * @param mixed $value 入力.
	 * @return string
	 */
	public static function kses( $value ) {
		return is_scalar( $value ) ? wp_kses_post( (string) $value ) : '';
	}

	/**
	 * URL.
	 *
	 * @param mixed $value 入力.
	 * @return string
	 */
	private static function url( $value ) {
		return is_scalar( $value ) ? esc_url_raw( trim( (string) $value ) ) : '';
	}

	/**
	 * 真偽値 (0 / 1 で保存する).
	 *
	 * @param mixed $value 入力.
	 * @return int
	 */
	public static function bool( $value ) {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * 日時文字列.
	 *
	 * 形が違うものは空 (= 制限なし) ではなく、そのまま落として空にする.
	 * 不正値を UTC 変換で 0 扱いすると意図せず露出するため、入口で弾く.
	 *
	 * @param mixed $value 入力.
	 * @return string
	 */
	private static function datetime( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		return Nefudaya_Schedule::is_valid( $value ) ? $value : '';
	}
}
