<?php
/**
 * Kukuriya との連携.
 *
 * 🔴 依存はしない. 入っていなければ何もしないだけで、機能は全部動く (設計書 §8.1).
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * Kukuriya が入っているときだけ働く橋渡し.
 */
class Nefudaya_Integration_Kukuriya {

	/**
	 * Kukuriya Pro へ流すキャンペーン ID の接頭辞.
	 *
	 * 🔴 `nfy:` ではなく `nfy-`. Pro 側の sanitize_campaign() が
	 * `[^a-z0-9\-]` を落とすので、コロンは残らない (設計書 §8.2 の表記を訂正).
	 */
	const ID_PREFIX = 'nfy-';

	/**
	 * Kukuriya Pro へ名乗る出どころ.
	 *
	 * Pro 側は `source` が入っているキャンペーンを他プラグイン由来とみなし、
	 * 読み取り専用で表示して自分の option には保存しない。名乗らなくても Pro が
	 * `external` と印を付けるのでデータ事故は起きないが、画面には
	 * 「external から来ています」と出てしまう。
	 *
	 * 値は Pro 側で小文字化・`[^a-z0-9_-]` 除去・32 文字切り詰めされる。
	 */
	const SOURCE = 'nefudaya';

	/**
	 * 流し込み先のフック名.
	 *
	 * 🔴 Kukuriya は v2.41 (2026-09-11) で公開フックを `kukuriya_*` に一本化した。
	 * 旧名 `bcore/sale/campaigns` の互換発火は無い。1.1.0 で旧名の登録を外した
	 * (今の Pro は新しい名前しか呼ばない。使われない口を残さない. 設計書 §8.2).
	 */
	const FILTERS = array(
		'kukuriya_sale_campaigns',
	);

	/**
	 * フックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		foreach ( self::FILTERS as $filter ) {
			add_filter( $filter, array( __CLASS__, 'supply_campaigns' ) );
		}
	}

	/**
	 * Kukuriya (無料版) が有効か.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return defined( 'BCORE_PLUGIN_FILE' );
	}

	/**
	 * Kukuriya Pro が有効か.
	 *
	 * @return bool
	 */
	public static function is_pro_active() {
		return class_exists( '\PiftoWorks\KukuriyaPro\Bootstrap' );
	}

	/**
	 * 自分のキャンペーンを Kukuriya Pro へ流し込む.
	 *
	 * Pro 側の `SaleSettings::campaigns()` が通すフィルタに乗る (設計書 §8.2).
	 * これで Kukuriya の商品編集画面でこのキャンペーンを選べるようになり、
	 * 商品カードのバッジ・カウントダウン・クーポンが本プラグインの期間に従う.
	 *
	 * Pro 側の既存キャンペーンはそのまま残す (置き換えではなく追加).
	 *
	 * @param mixed $campaigns Pro 側のキャンペーン一覧.
	 * @return array
	 */
	public static function supply_campaigns( $campaigns ) {
		if ( ! is_array( $campaigns ) ) {
			$campaigns = array();
		}

		foreach ( Nefudaya_Repository::all() as $campaign ) {
			if ( empty( $campaign['enabled'] ) ) {
				continue;
			}

			$coupon = self::first_coded_coupon( $campaign['coupons'] );

			$campaigns[] = array(
				'id'                => self::ID_PREFIX . $campaign['id'],
				// 出どころを名乗る. Pro はこれが空でないキャンペーンを読み取り専用として
				// 扱い、自分の option に保存しない (Kukuriya 2026-09-11 の 422af79).
				'source'            => self::SOURCE,
				'name'              => $campaign['name'],
				// Pro の `label` はカードに出る短い文言. 最大割引がそれにあたる.
				'label'             => $campaign['max_discount'],
				'recurrence'        => 'once',
				'recur_days'        => '',
				'target_store'      => $campaign['kukuriya']['target_store'],
				'starts_at'         => $campaign['starts_at'],
				'ends_at'           => $campaign['ends_at'],
				'badge_style'       => $campaign['kukuriya']['badge_style'],
				'badge_color'       => $campaign['kukuriya']['badge_color'],
				'countdown'         => $campaign['kukuriya']['countdown'] ? 1 : 0,
				'countdown_style'   => $campaign['kukuriya']['countdown_style'],
				'countdown_seconds' => $campaign['kukuriya']['countdown_seconds'] ? 1 : 0,
				'countdown_label'   => $campaign['kukuriya']['countdown_label'],
				'countdown_within'  => (int) $campaign['kukuriya']['countdown_within'],
				'coupon_code'       => $coupon['code'],
				'coupon_note'       => $coupon['label'],
				'note'              => '',
			);
		}

		return $campaigns;
	}

	/**
	 * Pro の商品カードに渡すクーポン (コードの入った最初の 1 枚).
	 *
	 * コードの無いカード (CTA の値段の一覧) は、商品カードのクーポンにしない.
	 *
	 * @param array $coupons キャンペーンの `coupons`.
	 * @return array `{ code, label }`. 無ければどちらも空.
	 */
	private static function first_coded_coupon( $coupons ) {
		foreach ( (array) $coupons as $coupon ) {
			if ( is_array( $coupon ) && isset( $coupon['code'] ) && '' !== $coupon['code'] ) {
				return array(
					'code'  => $coupon['code'],
					'label' => isset( $coupon['label'] ) ? $coupon['label'] : '',
				);
			}
		}

		return array(
			'code'  => '',
			'label' => '',
		);
	}

	/**
	 * 一覧の商品行の空欄を Kukuriya の商品データで埋める.
	 *
	 * 手入力があればそちらが勝つ (設計書 §8.3). Kukuriya (無料版) の公開関数だけを使う.
	 *
	 * 🔴 1.0.1 までは Kukuriya の内部の meta (`_bcore_name` など) を読んでいたが、
	 * そのキーは Kukuriya に存在せず、何も埋まっていなかった (2026-09-25 に判明).
	 * 内部の表現は予告なく変わるので読まない.
	 *
	 * - 名前・画像: `kukuriya_product()` の `title` / `image_url`
	 * - リンク: `kukuriya_product_link()` (カードの購入ボタンと同じ、収益化の経路を通したリンク).
	 *   `kukuriya_product()` の `product_url` は素の商品 URL で報酬が付かないので使わない.
	 *   リンクの関数が無い古い Kukuriya (0.15.0 より前) では、リンクは埋めない
	 * - 価格: **埋めない.** Kukuriya はストアの API の価格を 24 時間で出さなくし、「〜時点」を添える
	 *   (ストアの規約). 一覧の HTML はページキャッシュに残るので、その約束を守れない
	 *
	 * @param array $item 商品行.
	 * @return array
	 */
	public static function fill( $item ) {
		if ( empty( $item['kukuriya_product_id'] ) || ! function_exists( 'kukuriya_product' ) ) {
			return $item;
		}

		$product_id = (int) $item['kukuriya_product_id'];
		$product    = kukuriya_product( $product_id );
		if ( ! is_array( $product ) ) {
			return $item;
		}

		$fields = array(
			'name'  => 'title',
			'image' => 'image_url',
		);
		foreach ( $fields as $field => $key ) {
			if ( isset( $item[ $field ] ) && '' !== $item[ $field ] ) {
				continue;
			}
			if ( isset( $product[ $key ] ) && is_scalar( $product[ $key ] ) && '' !== (string) $product[ $key ] ) {
				$item[ $field ] = (string) $product[ $key ];
			}
		}

		if ( ( ! isset( $item['affiliate_url'] ) || '' === $item['affiliate_url'] ) && function_exists( 'kukuriya_product_link' ) ) {
			$link = kukuriya_product_link( $product_id );
			if ( is_string( $link ) && '' !== $link ) {
				$item['affiliate_url'] = $link;
			}
		}

		return $item;
	}
}
