<?php
/**
 * option の読み書き.
 *
 * キャンペーンは `nefudaya_campaigns`、全体設定は `nefudaya_settings`.
 * 保存は必ず `Nefudaya_Campaign::sanitize()` を通し、ID 未採番の行にはここで採番する.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * キャンペーンと全体設定の保管庫.
 */
class Nefudaya_Repository {

	/**
	 * キャンペーンの option 名.
	 */
	const CAMPAIGNS_OPTION = 'nefudaya_campaigns';

	/**
	 * 全体設定の option 名.
	 */
	const SETTINGS_OPTION = 'nefudaya_settings';

	/**
	 * 編集画面が送ってこないことがある塊. 送られなかったときは保存済みの値を残す.
	 *
	 * - `showcase`: セール一覧は 2026-09-13 に独立したので、キャンペーンの編集画面は送ってこない
	 *   (旧い版へ戻せる状態を保つ).
	 * - `kukuriya`: 「商品カード」タブは Kukuriya Pro が有効なときだけ描く. Pro を止めている間に
	 *   保存すると、バッジ・カウントダウンの設定が既定値に戻っていた (1.2.1 で直した).
	 *   タブには常に送られるテキスト欄があるので、タブを描いたときは必ず届く.
	 * - `coyomi`: 「公開カレンダー」タブは Coyomi が有効なときだけ描く. トグルは隠しの 0 を
	 *   必ず送るので、タブを描いたときは必ず届く.
	 */
	const KEPT_WHEN_ABSENT = array( 'showcase', 'kukuriya', 'coyomi' );

	/**
	 * キャンペーンを保存したときに発火する action (公開の約束. 設計書 §8.7).
	 */
	const SAVED_ACTION = 'nefudaya_campaigns_saved';

	/**
	 * 全キャンペーン (保存順).
	 *
	 * @return array[]
	 */
	public static function all() {
		$stored = get_option( self::CAMPAIGNS_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $campaign ) {
			if ( is_array( $campaign ) ) {
				$out[] = Nefudaya_Campaign::sanitize( $campaign );
			}
		}

		return $out;
	}

	/**
	 * ID でキャンペーンを 1 件.
	 *
	 * @param string $id キャンペーン ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		$id = (string) $id;

		foreach ( self::all() as $campaign ) {
			if ( $campaign['id'] === $id ) {
				return $campaign;
			}
		}

		return null;
	}

	/**
	 * いま公開期間内で有効なキャンペーン (保存順).
	 *
	 * @param int|null $now 判定時刻の UTC epoch.
	 * @return array[]
	 */
	public static function live( $now = null ) {
		$out = array();

		foreach ( self::all() as $campaign ) {
			if ( empty( $campaign['enabled'] ) ) {
				continue;
			}
			if ( ! Nefudaya_Schedule::is_live( $campaign['starts_at'], $campaign['ends_at'], $now ) ) {
				continue;
			}
			$out[] = $campaign;
		}

		return $out;
	}

	/**
	 * 記事に当たる有効なキャンペーン (当て先が狭い順、同順位は保存順).
	 *
	 * @param WP_Post|null $post 判定する記事.
	 * @param int|null     $now  判定時刻の UTC epoch.
	 * @return array[]
	 */
	public static function matching( $post = null, $now = null ) {
		$out   = array();
		$index = 0;

		foreach ( self::live( $now ) as $campaign ) {
			if ( Nefudaya_Targeting::matches( $campaign, $post ) ) {
				$out[] = array(
					'campaign' => $campaign,
					'priority' => Nefudaya_Targeting::priority( $campaign ),
					'index'    => $index,
				);
			}
			++$index;
		}

		usort(
			$out,
			static function ( $a, $b ) {
				if ( $a['priority'] === $b['priority'] ) {
					return $a['index'] <=> $b['index'];
				}
				return $a['priority'] <=> $b['priority'];
			}
		);

		return array_column( $out, 'campaign' );
	}

	/**
	 * キャンペーンをまとめて保存する.
	 *
	 * @param array[] $campaigns サニタイズ前でよい.
	 * @return array[] 保存した内容.
	 */
	public static function save_all( $campaigns ) {
		if ( ! is_array( $campaigns ) ) {
			$campaigns = array();
		}

		$out  = array();
		$used = array();

		foreach ( $campaigns as $campaign ) {
			if ( ! is_array( $campaign ) ) {
				continue;
			}

			$campaign = Nefudaya_Campaign::sanitize( $campaign );

			if ( '' === $campaign['id'] || isset( $used[ $campaign['id'] ] ) ) {
				$campaign['id'] = self::generate_id( $used );
			}

			$used[ $campaign['id'] ] = true;
			$out[]                   = $campaign;
		}

		update_option( self::CAMPAIGNS_OPTION, $out, false );

		// 対象条件が変わった可能性があるので走査結果を捨てる.
		Nefudaya_Targeting::flush_cache();

		/**
		 * キャンペーンを保存した.
		 *
		 * 🔴 公開の約束 (設計書 §8.7). 名前と引数を変えない. Kukuriya Pro が商品カードの
		 * ページキャッシュを消すのに使い、本プラグインも Coyomi へ作り直しを頼むのに使う.
		 *
		 * 保存・削除・複製・並べ替え・有効の切り替えは、どれもここを 1 回だけ通る.
		 * 中身が変わっていなくても呼ぶ. 本プラグインの停止では呼ばない.
		 *
		 * @param array[] $campaigns 保存した後の全キャンペーン (サニタイズ済み・保存順).
		 */
		// 名前は self::SAVED_ACTION と同じ. 検査がフック名を読めるよう、ここだけは文字列で書く.
		do_action( 'nefudaya_campaigns_saved', $out );

		return $out;
	}

	/**
	 * キャンペーンを 1 件保存する (既存は差し替え、無ければ追加).
	 *
	 * @param array $campaign キャンペーン.
	 * @return array 保存した内容.
	 */
	public static function save( $campaign ) {
		$all = self::all();

		// 🔴 送られてこなかった塊をそのまま sanitize に通すと、キャンペーンを
		// 開いて保存しただけで既定値に戻る. 保存済みの値を残す (KEPT_WHEN_ABSENT).
		if ( is_array( $campaign ) && ! empty( $campaign['id'] ) ) {
			foreach ( $all as $existing ) {
				if ( $existing['id'] !== (string) $campaign['id'] ) {
					continue;
				}
				foreach ( self::KEPT_WHEN_ABSENT as $key ) {
					if ( ! isset( $campaign[ $key ] ) ) {
						$campaign[ $key ] = $existing[ $key ];
					}
				}
				break;
			}
		}

		$campaign = Nefudaya_Campaign::sanitize( $campaign );
		$found    = false;

		foreach ( $all as $index => $existing ) {
			if ( '' !== $campaign['id'] && $existing['id'] === $campaign['id'] ) {
				$all[ $index ] = $campaign;
				$found         = true;
				break;
			}
		}

		if ( ! $found ) {
			// 新しいものを先頭に置く (2026-09-13 の指定).
			// 同じ狭さの当て先では一覧の上にあるものが先になる.
			// 順番は行をドラッグして変えられる.
			array_unshift( $all, $campaign );
		}

		$saved = self::save_all( $all );

		foreach ( $saved as $stored ) {
			if ( '' !== $campaign['id'] && $stored['id'] === $campaign['id'] ) {
				return $stored;
			}
		}

		// id がまだ無い (新規) ときは、いま先頭に入れたものを返す.
		return reset( $saved );
	}

	/**
	 * キャンペーンを 1 件消す.
	 *
	 * @param string $id キャンペーン ID.
	 * @return bool 消せたか.
	 */
	public static function delete( $id ) {
		$id   = (string) $id;
		$all  = self::all();
		$kept = array();
		$hit  = false;

		foreach ( $all as $campaign ) {
			if ( $campaign['id'] === $id ) {
				$hit = true;
				continue;
			}
			$kept[] = $campaign;
		}

		if ( $hit ) {
			self::save_all( $kept );
		}

		return $hit;
	}

	/**
	 * 並び順を差し替える.
	 *
	 * バーとスタンプは「当たったうちの先頭 1 つ」を出すので、並び順が優先順位になる.
	 *
	 * @param string[] $ids 新しい順の ID 配列.
	 * @return array[] 保存した内容.
	 */
	public static function reorder( $ids ) {
		if ( ! is_array( $ids ) ) {
			return self::all();
		}

		$all    = self::all();
		$by_id  = array();
		$sorted = array();

		foreach ( $all as $campaign ) {
			$by_id[ $campaign['id'] ] = $campaign;
		}

		foreach ( $ids as $id ) {
			$id = (string) $id;
			if ( isset( $by_id[ $id ] ) ) {
				$sorted[] = $by_id[ $id ];
				unset( $by_id[ $id ] );
			}
		}

		// 指定に無かったものは末尾に元の順で残す.
		foreach ( $by_id as $campaign ) {
			$sorted[] = $campaign;
		}

		return self::save_all( $sorted );
	}

	// ---- 全体設定 ----

	/**
	 * 全体設定の初期値.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			// テーマは SWELL に限らないので、汎用のものも並べる.
			// 上から順に当てて、最初に当たった要素にスタンプを置く.
			'thumb_selectors' => array(
				'.p-articleThumb',     // SWELL の単一記事.
				'.p-postList__thumb',  // SWELL の記事一覧 (外側).
				'.c-postThumb',        // SWELL 共通 (内側).
				'figure.post_thumb',   // SWELL の figure.
				'.post_thumbnail',     // 汎用.
				'.post-thumbnail',     // WP 標準テーマ系.
				'.wp-block-post-featured-image', // ブロックテーマ.
				'.entry-thumbnail',    // 汎用.
				'.entry-thumb',        // 汎用.
				'.entry-image',        // 汎用.
				'.eye-catch',          // 日本語テーマでよくある名前.
				'.eyecatch',           // 同上.
				'.thumb',              // 最後の砦 (img.wp-post-image の親も別途見る).
			),
			'post_types'      => array( 'post' ),
			'scan_limit'      => 100,
			// スタンプの大きさの既定値. キャンペーンと記事が 0 のときに使う.
			'stamp_scale_pc'  => 100,
			'stamp_scale_sp'  => 100,
			// スタンプを出す場所. テーマによって当たり外れがあるので個別に切れる.
			'stamp_places'    => array(
				'single'  => 1,
				'list'    => 1,
				'related' => 1,
				'sidebar' => 1,
				'slider'  => 1,
			),
		);
	}

	/**
	 * スタンプを出す場所の一覧 (表示名つき).
	 *
	 * @return array<string, string>
	 */
	public static function place_labels() {
		return array(
			'single'  => __( 'The featured image of the post itself', 'nefudaya' ),
			'list'    => __( 'Post lists in the main column', 'nefudaya' ),
			'related' => __( 'Related posts under the article', 'nefudaya' ),
			'sidebar' => __( 'Sidebar and widgets', 'nefudaya' ),
			'slider'  => __( 'Header slider', 'nefudaya' ),
		);
	}

	/**
	 * 場所を見分けるためのセレクタ.
	 *
	 * 上から順に当てて、最初に当たったものをその場所とみなす。
	 * どれにも当たらなければ「記事のアイキャッチ」か「一覧」になる。
	 *
	 * @return array<string, string>
	 */
	public static function place_selectors() {
		$selectors = array(
			// スライダー / カルーセル. SWELL のほか主要なライブラリの器を並べる.
			'slider'  => '.p-postSlider, .p-mainVisual, .swiper, .swiper-container, .slick-slider, .slick-slide, '
				. '.splide, .glide, .owl-carousel, .flickity-enabled, .carousel, [class*="slider"], [class*="Slider"]',
			// サイドバー / ウィジェット領域.
			'sidebar' => 'aside, #sidebar, #secondary, .sidebar, .l-sidebar, .widget-area, .widget_area, '
				. '.c-widget, .widget, .wp-block-sidebar',
			// 記事下の関連記事.
			'related' => '.l-articleBottom, .-related, .related, #related, .related-posts, .related-entries, '
				. '.p-relatedPosts, .wp-block-latest-posts, [class*="related"], [id*="related"]',
		);

		/**
		 * 場所を見分けるセレクタを差し替える.
		 *
		 * テーマ側の構造に合わせて調整できるように残している.
		 *
		 * @param array<string, string> $selectors セレクタ.
		 */
		$selectors = apply_filters( 'nefudaya_place_selectors', $selectors );

		return is_array( $selectors ) ? $selectors : array();
	}

	/**
	 * スタンプの大きさの既定値.
	 *
	 * キャンペーンと記事が 0 (= 全体設定に従う) のときに使う.
	 *
	 * @param bool $is_sp スマホか.
	 * @return int
	 */
	public static function default_stamp_scale( $is_sp ) {
		$settings = self::settings();
		$value    = $is_sp ? $settings['stamp_scale_sp'] : $settings['stamp_scale_pc'];

		/**
		 * スタンプの大きさの既定値を差し替える.
		 *
		 * @param int  $value 大きさ (%).
		 * @param bool $is_sp スマホか.
		 */
		$value = (int) apply_filters( 'nefudaya_default_stamp_scale', $value, $is_sp );

		return max( 50, min( 200, $value ) );
	}

	/**
	 * スタンプを出す場所.
	 *
	 * @return array<string, int>
	 */
	public static function stamp_places() {
		$settings = self::settings();

		/**
		 * スタンプを出す場所を差し替える.
		 *
		 * @param array<string, int> $places 場所ごとの 0/1.
		 */
		$places = apply_filters( 'nefudaya_stamp_places', $settings['stamp_places'] );

		return self::place_flags( $places, self::default_settings()['stamp_places'] );
	}

	/**
	 * 場所ごとの 0/1 を整える.
	 *
	 * @param mixed $value    入力.
	 * @param array $defaults 初期値.
	 * @return array<string, int>
	 */
	private static function place_flags( $value, $defaults ) {
		if ( ! is_array( $value ) ) {
			return $defaults;
		}

		$out = array();

		foreach ( $defaults as $key => $default ) {
			$out[ $key ] = isset( $value[ $key ] ) && $value[ $key ] ? 1 : 0;
		}

		return $out;
	}

	/**
	 * 全体設定.
	 *
	 * @return array
	 */
	public static function settings() {
		$stored   = get_option( self::SETTINGS_OPTION, array() );
		$defaults = self::default_settings();

		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		return array(
			'thumb_selectors' => isset( $stored['thumb_selectors'] ) ? self::string_list( $stored['thumb_selectors'], $defaults['thumb_selectors'] ) : $defaults['thumb_selectors'],
			'post_types'      => isset( $stored['post_types'] ) ? self::string_list( $stored['post_types'], $defaults['post_types'] ) : $defaults['post_types'],
			'scan_limit'      => isset( $stored['scan_limit'] ) ? max( 10, min( 500, (int) $stored['scan_limit'] ) ) : $defaults['scan_limit'],
			'stamp_scale_pc'  => isset( $stored['stamp_scale_pc'] ) ? max( 50, min( 200, (int) $stored['stamp_scale_pc'] ) ) : $defaults['stamp_scale_pc'],
			'stamp_scale_sp'  => isset( $stored['stamp_scale_sp'] ) ? max( 50, min( 200, (int) $stored['stamp_scale_sp'] ) ) : $defaults['stamp_scale_sp'],
			'stamp_places'    => isset( $stored['stamp_places'] ) ? self::place_flags( $stored['stamp_places'], $defaults['stamp_places'] ) : $defaults['stamp_places'],
		);
	}

	/**
	 * 全体設定を保存する.
	 *
	 * @param array $settings 設定.
	 * @return array 保存した内容.
	 */
	public static function save_settings( $settings ) {
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$defaults = self::default_settings();

		$out = array(
			'thumb_selectors' => isset( $settings['thumb_selectors'] ) ? self::string_list( $settings['thumb_selectors'], $defaults['thumb_selectors'] ) : $defaults['thumb_selectors'],
			'post_types'      => isset( $settings['post_types'] ) ? self::string_list( $settings['post_types'], $defaults['post_types'] ) : $defaults['post_types'],
			'scan_limit'      => isset( $settings['scan_limit'] ) ? max( 10, min( 500, (int) $settings['scan_limit'] ) ) : $defaults['scan_limit'],
			'stamp_scale_pc'  => isset( $settings['stamp_scale_pc'] ) ? max( 50, min( 200, (int) $settings['stamp_scale_pc'] ) ) : $defaults['stamp_scale_pc'],
			'stamp_scale_sp'  => isset( $settings['stamp_scale_sp'] ) ? max( 50, min( 200, (int) $settings['stamp_scale_sp'] ) ) : $defaults['stamp_scale_sp'],
			'stamp_places'    => self::place_flags( isset( $settings['stamp_places'] ) ? $settings['stamp_places'] : array(), $defaults['stamp_places'] ),
		);

		update_option( self::SETTINGS_OPTION, $out, false );
		Nefudaya_Targeting::flush_cache();

		return $out;
	}

	/**
	 * スタンプを載せるサムネイル要素のセレクタ.
	 *
	 * @return string[]
	 */
	public static function thumb_selectors() {
		$settings = self::settings();

		/**
		 * サムネイル要素のセレクタを差し替える.
		 *
		 * テーマ側の構造に合わせて調整できるように残している.
		 *
		 * @param string[] $selectors セレクタ.
		 */
		$selectors = apply_filters( 'nefudaya_thumb_selectors', $settings['thumb_selectors'] );

		return self::string_list( $selectors, self::default_settings()['thumb_selectors'] );
	}

	/**
	 * スタンプ・走査の対象とする投稿タイプ.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$settings = self::settings();

		/**
		 * 対象の投稿タイプを差し替える.
		 *
		 * @param string[] $post_types 投稿タイプ.
		 */
		$post_types = apply_filters( 'nefudaya_post_types', $settings['post_types'] );

		return self::string_list( $post_types, array( 'post' ) );
	}

	/**
	 * 対象記事の走査上限.
	 *
	 * @return int
	 */
	public static function scan_limit() {
		$settings = self::settings();

		return $settings['scan_limit'];
	}

	// ---- 内部処理 ----

	/**
	 * 重複しないキャンペーン ID を作る.
	 *
	 * @param array<string, bool> $used すでに使われている ID.
	 * @return string
	 */
	private static function generate_id( $used ) {
		for ( $i = 0; $i < 10; $i++ ) {
			$id = strtolower( wp_generate_password( 12, false, false ) );
			$id = preg_replace( '/[^a-z0-9]/', '', $id );
			$id = substr( str_pad( (string) $id, 12, '0' ), 0, 12 );

			if ( ! isset( $used[ $id ] ) && null === self::find( $id ) ) {
				return $id;
			}
		}

		// 現実には到達しないが、衝突し続けた場合の最後の手段.
		return substr( md5( (string) wp_rand() . microtime() ), 0, 12 );
	}

	/**
	 * 文字列の配列に正規化する.
	 *
	 * 改行区切りの文字列も受ける (設定画面の textarea 用).
	 *
	 * @param mixed    $value    入力.
	 * @param string[] $fallback 空になったときの値.
	 * @return string[]
	 */
	private static function string_list( $value, $fallback ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n]+/', $value );
		}

		if ( ! is_array( $value ) ) {
			return $fallback;
		}

		$out = array();

		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$item = sanitize_text_field( trim( (string) $item ) );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}

		return empty( $out ) ? $fallback : array_values( array_unique( $out ) );
	}
}
