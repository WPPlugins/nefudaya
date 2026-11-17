<?php
/**
 * 対象判定.
 *
 * 「この記事にこのキャンペーンが当たるか」と「このキャンペーンはどの記事に当たるか」の 2 方向.
 * 前者はバー・CTA・一覧が使い、後者はスタンプ (一覧ページのサムネイルに重ねる) が使う.
 *
 * 統合元 Sale Campaign の `matches_target()` / `get_stamp_target_urls()` を移植した.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * キャンペーンの対象記事を判定する.
 */
class Nefudaya_Targeting {

	/**
	 * 走査結果のキャッシュ.
	 *
	 * ハッシュごとに transient を分けると保存時に一括破棄できないので、
	 * 1 本の transient に `ハッシュ => 投稿 ID の配列` を持つ (統合元と同じ形).
	 */
	const CACHE_KEY = 'nefudaya_targets';

	/**
	 * 対象の指定方法.
	 *
	 * @return string[]
	 */
	public static function types() {
		return array( 'shortcode', 'category', 'tag', 'taxonomy', 'keyword', 'post_ids', 'all' );
	}

	/**
	 * 当て先の狭さ。小さい値ほど先に表示する.
	 *
	 * キャンペーンの target は type を一つだけ持つため、その種類が実際に
	 * 一致した条件になる.
	 *
	 * @param array $campaign キャンペーン.
	 * @return int
	 */
	public static function priority( $campaign ) {
		$type = isset( $campaign['target']['type'] ) ? $campaign['target']['type'] : 'shortcode';
		$ranks = array(
			'post_ids'  => 0,
			'shortcode' => 1,
			'category'  => 2,
			'tag'       => 2,
			'taxonomy'  => 2,
			'keyword'   => 3,
			'all'       => 4,
		);

		return isset( $ranks[ $type ] ) ? $ranks[ $type ] : 4;
	}

	/**
	 * 対象の指定方法 (表示名つき).
	 *
	 * @return array<string, string>
	 */
	public static function type_labels() {
		return array(
			'shortcode' => __( 'Posts containing the shortcode', 'nefudaya' ),
			'category'  => __( 'By category', 'nefudaya' ),
			'tag'       => __( 'By tag', 'nefudaya' ),
			'taxonomy'  => __( 'By custom taxonomy', 'nefudaya' ),
			'keyword'   => __( 'By keyword in title or content', 'nefudaya' ),
			'post_ids'  => __( 'Specific posts (by ID)', 'nefudaya' ),
			'all'       => __( 'All posts', 'nefudaya' ),
		);
	}

	/**
	 * 記事がキャンペーンの対象か.
	 *
	 * @param array        $campaign キャンペーン (サニタイズ済み).
	 * @param WP_Post|null $post     判定する記事.
	 * @return bool
	 */
	public static function matches( $campaign, $post = null ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		$target = isset( $campaign['target'] ) && is_array( $campaign['target'] ) ? $campaign['target'] : array();
		$type   = isset( $target['type'] ) ? $target['type'] : 'shortcode';

		switch ( $type ) {
			case 'shortcode':
				foreach ( Nefudaya_Bootstrap::shortcode_tags() as $tag ) {
					if ( ! has_shortcode( $post->post_content, $tag ) ) {
						continue;
					}

					preg_match_all( '/' . get_shortcode_regex( array( $tag ) ) . '/', $post->post_content, $shortcodes, PREG_SET_ORDER );
					foreach ( $shortcodes as $shortcode ) {
						if ( $tag !== $shortcode[2] || ( '[' === $shortcode[1] && ']' === $shortcode[6] ) ) {
							continue;
						}

						$atts = shortcode_parse_atts( $shortcode[3] );
						if ( ! is_array( $atts ) || ! isset( $atts['id'] ) || '' === $atts['id'] ) {
							return true;
						}

						if ( isset( $campaign['id'] ) && $campaign['id'] === $atts['id'] ) {
							return true;
						}
					}
				}
				return false;

			case 'category':
				foreach ( self::to_list( $target, 'categories' ) as $slug ) {
					if ( has_category( $slug, $post ) ) {
						return true;
					}
				}
				return false;

			case 'tag':
				foreach ( self::to_list( $target, 'tags' ) as $slug ) {
					if ( has_tag( $slug, $post ) ) {
						return true;
					}
				}
				return false;

			case 'taxonomy':
				$taxonomy = isset( $target['taxonomy'] ) ? trim( $target['taxonomy'] ) : '';
				$terms    = self::to_list( $target, 'terms' );
				if ( '' === $taxonomy || empty( $terms ) ) {
					return false;
				}
				foreach ( $terms as $term ) {
					if ( has_term( $term, $taxonomy, $post ) ) {
						return true;
					}
				}
				return false;

			case 'keyword':
				$keywords = self::to_list( $target, 'keywords' );
				if ( empty( $keywords ) ) {
					return false;
				}
				$haystack = strtolower( $post->post_title . ' ' . $post->post_content );
				foreach ( $keywords as $keyword ) {
					if ( false !== strpos( $haystack, strtolower( $keyword ) ) ) {
						return true;
					}
				}
				return false;

			case 'post_ids':
				$ids = array_map( 'intval', self::to_list( $target, 'post_ids' ) );
				return in_array( (int) $post->ID, $ids, true );

			case 'all':
				return true;
		}

		return false;
	}

	/**
	 * キャンペーンが当たる投稿 ID の一覧 (キャッシュあり).
	 *
	 * スタンプは一覧ページのサムネイルに重ねるため、表示中の記事とは別に
	 * 「対象記事すべて」を知る必要がある. 走査は重いので transient に載せ、
	 * キャンペーン保存時と記事保存時に破棄する.
	 *
	 * @param array $campaign キャンペーン (サニタイズ済み).
	 * @return int[]
	 */
	public static function target_post_ids( $campaign ) {
		$target = isset( $campaign['target'] ) && is_array( $campaign['target'] ) ? $campaign['target'] : array();
		$type   = isset( $target['type'] ) ? $target['type'] : 'shortcode';
		$limit  = Nefudaya_Repository::scan_limit();
		$types  = Nefudaya_Repository::post_types();
		$key    = array( $target, $limit, $types );

		// ショートコードの判定は本文の id とキャンペーンの ID を比べるので、キャンペーンごとに分ける.
		if ( 'shortcode' === $type ) {
			$key[] = isset( $campaign['id'] ) ? (string) $campaign['id'] : '';
		}

		$hash = md5( (string) wp_json_encode( $key ) );

		$cache = get_transient( self::CACHE_KEY );
		if ( is_array( $cache ) && isset( $cache[ $hash ] ) && is_array( $cache[ $hash ] ) ) {
			return $cache[ $hash ];
		}

		$ids = self::scan( $campaign, $type, $target, $types, $limit );

		if ( ! is_array( $cache ) ) {
			$cache = array();
		}
		$cache[ $hash ] = $ids;
		set_transient( self::CACHE_KEY, $cache, HOUR_IN_SECONDS );

		return $ids;
	}

	/**
	 * 走査本体.
	 *
	 * @param array    $campaign   キャンペーン.
	 * @param string   $type       対象の指定方法.
	 * @param array    $target     対象の設定.
	 * @param string[] $post_types 走査する投稿タイプ.
	 * @param int      $limit      走査上限.
	 * @return int[]
	 */
	private static function scan( $campaign, $type, $target, $post_types, $limit ) {
		if ( 'post_ids' === $type ) {
			$ids = array_filter( array_map( 'intval', self::to_list( $target, 'post_ids' ) ) );
			return array_values( array_slice( array_unique( $ids ), 0, $limit ) );
		}

		$args = array(
			'post_type'              => $post_types,
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		);

		switch ( $type ) {
			case 'category':
				$slugs = self::to_list( $target, 'categories' );
				if ( empty( $slugs ) ) {
					return array();
				}
				$args['category_name'] = implode( ',', $slugs );
				break;

			case 'tag':
				$slugs = self::to_list( $target, 'tags' );
				if ( empty( $slugs ) ) {
					return array();
				}
				$args['tag'] = implode( ',', $slugs );
				break;

			case 'taxonomy':
				$taxonomy = isset( $target['taxonomy'] ) ? trim( $target['taxonomy'] ) : '';
				$terms    = self::to_list( $target, 'terms' );
				if ( '' === $taxonomy || empty( $terms ) ) {
					return array();
				}
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- 対象記事の走査に必要. 結果は transient に載せている.
				$args['tax_query'] = array(
					array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => $terms,
					),
				);
				break;
		}

		// shortcode / keyword は本文を見ないと判定できないので、取得してから絞る.
		$needs_content = in_array( $type, array( 'shortcode', 'keyword' ), true );

		if ( ! $needs_content ) {
			$args['fields'] = 'ids';
		}

		$posts = get_posts( $args );

		if ( ! $needs_content ) {
			return array_map( 'intval', $posts );
		}

		$ids = array();
		foreach ( $posts as $post ) {
			if ( self::matches( $campaign, $post ) ) {
				$ids[] = (int) $post->ID;
			}
		}

		return $ids;
	}

	/**
	 * 走査結果のキャッシュを破棄する.
	 *
	 * キャンペーンの保存時 (対象条件が変わる) と記事の保存時 (対象集合が変わる) に呼ぶ.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * カンマ区切りの設定値を配列にする.
	 *
	 * @param array  $target 対象の設定.
	 * @param string $key    キー.
	 * @return string[]
	 */
	private static function to_list( $target, $key ) {
		if ( empty( $target[ $key ] ) || ! is_string( $target[ $key ] ) ) {
			return array();
		}

		return array_values( array_filter( array_map( 'trim', explode( ',', $target[ $key ] ) ) ) );
	}
}
