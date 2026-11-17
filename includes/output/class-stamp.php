<?php
/**
 * アイキャッチのスタンプ.
 *
 * 一覧ページ・アーカイブ・単一記事のサムネイルに JS で重ねる.
 * PHP は「どの記事にどのスタンプを載せるか」のデータを渡すだけ.
 *
 * 統合元には実装が 2 つあった (Sale Campaign の stamp.js と Sale Stamp の front.js).
 * 両方とも `.sale-stamp` を使っていたので、同時に有効だと二重に載っていた.
 *
 * 優先順位: 記事メタ (`_nefudaya_stamp`) > キャンペーン. 同じ記事に複数のキャンペーンが
 * 当たったときは当て先が狭いもの、同じ狭さなら並び順が先の 1 つだけ (1 記事 1 スタンプ).
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * スタンプのデータ供給.
 */
class Nefudaya_Output_Stamp {

	/**
	 * 記事単位の上書きを入れる meta キー.
	 */
	const META_KEY = '_nefudaya_stamp';

	/**
	 * このページで出すスタンプ.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * 出すスタンプの一覧.
	 *
	 * @return array[]
	 */
	public static function collect() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		self::$cache = array();

		if ( is_admin() ) {
			return self::$cache;
		}

		$by_post          = array();
		$by_post_priority = array();

		// 1. キャンペーン由来.
		foreach ( Nefudaya_Repository::live() as $campaign ) {
			if ( empty( $campaign['stamp']['enabled'] ) || '' === $campaign['stamp']['text'] ) {
				continue;
			}

			$priority = Nefudaya_Targeting::priority( $campaign );
			foreach ( Nefudaya_Targeting::target_post_ids( $campaign ) as $post_id ) {
				if ( isset( $by_post_priority[ $post_id ] ) && $by_post_priority[ $post_id ] <= $priority ) {
					continue; // 同じ狭さなら一覧で先のものが勝つ.
				}

				$by_post[ $post_id ]          = self::entry( $post_id, $campaign['stamp'], $campaign['starts_at'], $campaign['ends_at'] );
				$by_post_priority[ $post_id ] = $priority;
			}
		}

		// 2. 記事メタの上書き (キャンペーンより強い).
		foreach ( self::overridden_post_ids( array_keys( $by_post ) ) as $post_id ) {
			$meta = get_post_meta( $post_id, self::META_KEY, true );

			if ( ! is_array( $meta ) ) {
				continue;
			}

			$stamp = Nefudaya_Campaign::stamp( $meta );

			if ( empty( $stamp['enabled'] ) || '' === $stamp['text'] ) {
				unset( $by_post[ $post_id ] );
				continue;
			}

			$starts = isset( $meta['start'] ) ? $meta['start'] : '';
			$ends   = isset( $meta['end'] ) ? $meta['end'] : '';

			$by_post[ $post_id ] = self::entry( $post_id, $stamp, $starts, $ends );
		}

		if ( ! empty( $by_post ) ) {
			// パーマリンクをまとめて引けるように投稿キャッシュを温める.
			_prime_post_caches( array_keys( $by_post ), false, false );

			foreach ( $by_post as $post_id => $entry ) {
				$entry['url']  = (string) get_permalink( $post_id );
				self::$cache[] = $entry;
			}
		}

		return self::$cache;
	}

	/**
	 * JS へ渡す 1 件分.
	 *
	 * @param int    $post_id 投稿 ID.
	 * @param array  $stamp   スタンプ設定 (サニタイズ済み).
	 * @param string $starts  開始日時.
	 * @param string $ends    終了日時.
	 * @return array
	 */
	private static function entry( $post_id, $stamp, $starts, $ends ) {
		return array(
			'postId'  => (int) $post_id,
			'url'     => '',
			'style'   => $stamp['style'],
			'position' => $stamp['position'],
			'color'   => Nefudaya_Campaign::stamp_color_hex( $stamp['color'] ),
			'text'    => $stamp['text'],
			'subtext' => $stamp['subtext'],
			'toptext' => isset( $stamp['toptext'] ) ? $stamp['toptext'] : '',
			'image'   => isset( $stamp['image'] ) ? $stamp['image'] : '',
			// 0 は「全体設定に従う」. ここで実際の値に置き換える
			// (記事 > キャンペーン > 全体設定 の順).
			'scalePc' => (int) $stamp['scale_pc'] > 0
				? (int) $stamp['scale_pc']
				: Nefudaya_Repository::default_stamp_scale( false ),
			'scaleSp' => (int) $stamp['scale_sp'] > 0
				? (int) $stamp['scale_sp']
				: Nefudaya_Repository::default_stamp_scale( true ),
			'start'   => Nefudaya_Schedule::to_ms( $starts ),
			'end'     => Nefudaya_Schedule::to_ms( $ends ),
		);
	}

	/**
	 * 記事メタで上書きされている投稿 ID.
	 *
	 * いま表示しているページに出ている記事と、キャンペーンが当たっている記事の
	 * どちらも見る必要があるので、両方を集めてから meta を引く.
	 *
	 * @param int[] $campaign_post_ids キャンペーンが当たっている投稿 ID.
	 * @return int[]
	 */
	private static function overridden_post_ids( $campaign_post_ids ) {
		global $wp_query;

		$ids = $campaign_post_ids;

		if ( is_singular() ) {
			$ids[] = (int) get_the_ID();
		} elseif ( isset( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
			foreach ( $wp_query->posts as $post ) {
				$ids[] = is_object( $post ) ? (int) $post->ID : (int) $post;
			}
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );

		if ( empty( $ids ) ) {
			return array();
		}

		_prime_post_caches( $ids, false, true );

		$out = array();

		foreach ( $ids as $post_id ) {
			if ( '' !== get_post_meta( $post_id, self::META_KEY, true ) ) {
				$out[] = $post_id;
			}
		}

		return $out;
	}

	/**
	 * このページにスタンプが出るか (アセットの読み込み判定用).
	 *
	 * @return bool
	 */
	public static function has_output() {
		return ! empty( self::collect() );
	}

	/**
	 * スタンプのデータを JS へ渡す.
	 *
	 * @param string $handle スクリプトのハンドル.
	 * @return void
	 */
	public static function localize( $handle ) {
		$stamps = self::collect();

		if ( empty( $stamps ) ) {
			return;
		}

		wp_add_inline_script(
			$handle,
			'var nefudayaStamps = ' . wp_json_encode( $stamps, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}
}
