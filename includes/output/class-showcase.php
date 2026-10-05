<?php
/**
 * セール一覧ページ.
 *
 * 統合元 Sale Showcase はサイトに 1 つ固定だったが、統合版はキャンペーン単位になった.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * セール一覧の描画.
 */
class Nefudaya_Output_Showcase {

	/**
	 * 記事一覧から除外する投稿 ID のキャッシュ.
	 */
	const EXCLUDE_CACHE_KEY = 'nefudaya_showcase_exclude';

	/**
	 * レビュー記事の検索結果キャッシュの接頭辞.
	 */
	const REVIEW_CACHE_PREFIX = 'nefudaya_review_';

	/**
	 * ショートコード.
	 *
	 * @param array $atts 属性.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), $atts, 'nefudaya_showcase' );

		// セール一覧は 2026-09-13 にキャンペーンから独立した.
		// id はセール一覧の id を指す. 見つからないときは先頭を出す
		// (旧いキャンペーン id を書いた記事があっても空白にならない).
		$showcase = '' !== $atts['id'] ? Nefudaya_Showcases::find( $atts['id'] ) : null;

		if ( null === $showcase ) {
			$showcase = Nefudaya_Showcases::first();
		}

		if ( null === $showcase || empty( $showcase['items'] ) ) {
			return '';
		}

		return self::render( $showcase );
	}

	/**
	 * この記事に一覧のショートコードが含まれるか (アセットの読み込み判定用).
	 *
	 * @return bool
	 */
	public static function has_output() {
		$post = get_post();

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		foreach ( Nefudaya_Bootstrap::showcase_shortcode_tags() as $tag ) {
			if ( has_shortcode( $post->post_content, $tag ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * 一覧の HTML.
	 *
	 * @param array $showcase セール一覧.
	 * @return string
	 */
	public static function render( $showcase ) {
		$title = $showcase['title'];

		ob_start();
		?>
		<div class="nfy-showcase <?php echo esc_attr( Nefudaya_Schemes::css_class( $showcase['scheme'] ) ); ?>">
			<?php if ( '' !== $title || '' !== $showcase['intro'] ) : ?>
				<div class="nfy-intro">
					<?php if ( '' !== $title ) : ?>
						<div class="nfy-intro__title"><?php echo esc_html( $title ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== $showcase['intro'] ) : ?>
						<div class="nfy-intro__body"><?php echo wp_kses_post( $showcase['intro'] ); ?></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="nfy-items">
				<?php foreach ( self::group( $showcase['items'] ) as $group ) : ?>
					<?php
					$group_class = 'nfy-section-group';
					if ( '' !== $group['scheme'] ) {
						$group_class .= ' ' . Nefudaya_Schemes::css_class( $group['scheme'] );
					}
					?>
					<div class="<?php echo esc_attr( $group_class ); ?>">
						<?php foreach ( $group['items'] as $entry ) : ?>
							<?php
							if ( 'section' === $entry['data']['type'] ) {
								self::section( $entry['data'], $entry['index'] );
							} else {
								self::card( $entry['data'], $entry['index'] );
							}
							?>
						<?php endforeach; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * 行をセクションごとの塊にまとめる.
	 *
	 * セクション見出しが持つ配色は、そのセクションに属する商品行にも効かせたい.
	 * そのため見出しから次の見出しまでを 1 つの要素で包む.
	 *
	 * @param array $items 行.
	 * @return array
	 */
	private static function group( $items ) {
		$groups  = array();
		$current = array(
			'scheme' => '',
			'items'  => array(),
		);

		foreach ( $items as $index => $item ) {
			if ( 'section' === $item['type'] ) {
				if ( ! empty( $current['items'] ) ) {
					$groups[] = $current;
				}
				$current = array(
					'scheme' => $item['scheme'],
					'items'  => array(
						array(
							'index' => $index,
							'data'  => $item,
						),
					),
				);
				continue;
			}

			$current['items'][] = array(
				'index' => $index,
				'data'  => $item,
			);
		}

		if ( ! empty( $current['items'] ) ) {
			$groups[] = $current;
		}

		return $groups;
	}

	/**
	 * セクション見出し.
	 *
	 * 見出しは `<h2>` のまま (SWELL の目次連携を維持する).
	 *
	 * @param array $item  行.
	 * @param int   $index 並び順.
	 * @return void
	 */
	private static function section( $item, $index ) {
		$live = Nefudaya_Schedule::is_live( $item['period_start'], $item['period_end'] );
		?>
		<div class="nfy-section-header" id="nfy-section-<?php echo (int) $index; ?>"
			data-start="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $item['period_start'] ) ); ?>"
			data-end="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $item['period_end'] ) ); ?>"
			<?php echo $live ? '' : 'style="display:none;"'; ?>>
			<h2 class="nfy-section-header__title"><?php echo esc_html( $item['name'] ); ?></h2>
			<?php if ( '' !== $item['description'] ) : ?>
				<p class="nfy-section-header__desc"><?php echo esc_html( $item['description'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 商品カード.
	 *
	 * @param array $item  行.
	 * @param int   $index 並び順.
	 * @return void
	 */
	private static function card( $item, $index ) {
		$item     = Nefudaya_Integration_Kukuriya::fill( $item );
		$live     = Nefudaya_Schedule::is_live( $item['period_start'], $item['period_end'] );
		$discount = self::discount( $item );
		$url      = $item['affiliate_url'];
		$review   = self::review_url( $item );
		$start_ts = Nefudaya_Schedule::to_utc( $item['period_start'] );
		$end_ts   = Nefudaya_Schedule::to_utc( $item['period_end'] );
		?>
		<div class="nfy-item-card" id="nfy-item-<?php echo (int) $index; ?>"
			data-start="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $item['period_start'] ) ); ?>"
			data-end="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $item['period_end'] ) ); ?>"
			<?php echo $live ? '' : 'style="display:none;"'; ?>>

			<?php if ( '' !== $discount ) : ?>
				<div class="nfy-item-card__badge"><?php echo esc_html( $discount ); ?></div>
			<?php endif; ?>

			<div class="nfy-item-card__inner">
				<?php if ( '' !== $item['image'] ) : ?>
					<div class="nfy-item-card__image">
						<?php if ( '' !== $url ) : ?>
							<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="nofollow sponsored noopener noreferrer">
								<img src="<?php echo esc_url( $item['image'] ); ?>" alt="<?php echo esc_attr( $item['name'] ); ?>" loading="lazy">
							</a>
						<?php else : ?>
							<img src="<?php echo esc_url( $item['image'] ); ?>" alt="<?php echo esc_attr( $item['name'] ); ?>" loading="lazy">
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="nfy-item-card__content">
					<?php self::meta( $item ); ?>

					<h2 class="nfy-item-card__title"><?php echo esc_html( $item['name'] ); ?></h2>

					<?php if ( '' !== $item['description'] ) : ?>
						<p class="nfy-item-card__desc"><?php echo esc_html( $item['description'] ); ?></p>
					<?php endif; ?>

					<div class="nfy-item-card__price">
						<?php if ( '' !== $item['price_original'] ) : ?>
							<span class="nfy-price-original"><?php echo esc_html( $item['price_original'] ); ?></span>
							<span class="nfy-price-arrow">→</span>
						<?php endif; ?>
						<?php if ( '' !== $item['price_sale'] ) : ?>
							<span class="nfy-price-sale"><?php echo esc_html( $item['price_sale'] ); ?></span>
						<?php endif; ?>
					</div>

					<?php if ( '' !== $item['coupon'] ) : ?>
						<div class="nfy-item-card__coupon">
							<span class="nfy-coupon-label"><?php esc_html_e( '🎫 Coupon:', 'nefudaya' ); ?></span>
							<span class="nfy-coupon-code" data-code="<?php echo esc_attr( $item['coupon'] ); ?>"><?php echo esc_html( $item['coupon'] ); ?></span>
							<span class="nfy-coupon-hint"><?php esc_html_e( 'Tap to copy', 'nefudaya' ); ?></span>
						</div>
					<?php endif; ?>

					<?php if ( null !== $start_ts || null !== $end_ts ) : ?>
						<div class="nfy-item-card__period">⏰ <?php echo esc_html( self::period_text( $start_ts, $end_ts ) ); ?></div>
					<?php endif; ?>

					<?php if ( '' !== $item['stock_limit'] ) : ?>
						<div class="nfy-item-card__stock-limit">
							<?php
							/* translators: %s: quantity */
							printf( esc_html__( '📦 Limited to %s units', 'nefudaya' ), esc_html( $item['stock_limit'] ) );
							?>
						</div>
					<?php endif; ?>

					<?php if ( '' !== $review ) : ?>
						<a href="<?php echo esc_url( $review ); ?>" class="nfy-item-card__review">
							<?php esc_html_e( '📖 Read the review article →', 'nefudaya' ); ?>
						</a>
					<?php endif; ?>

					<?php if ( '' !== $url ) : ?>
						<a href="<?php echo esc_url( $url ); ?>" class="nfy-item-card__button" target="_blank" rel="nofollow sponsored noopener noreferrer">
							<?php esc_html_e( '🛒 View this sale', 'nefudaya' ); ?>
						</a>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( '' !== $item['description_long'] ) : ?>
				<div class="nfy-item-card__details">
					<button type="button" class="nfy-item-card__details-toggle">
						<span class="nfy-details-open"><?php esc_html_e( '▼ See details', 'nefudaya' ); ?></span>
						<span class="nfy-details-close"><?php esc_html_e( '▲ Close', 'nefudaya' ); ?></span>
					</button>
					<div class="nfy-item-card__details-body"><?php echo wp_kses_post( $item['description_long'] ); ?></div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * カテゴリ / ストア / 在庫のタグ.
	 *
	 * @param array $item 行.
	 * @return void
	 */
	private static function meta( $item ) {
		$stock_labels = array(
			'in'  => __( 'In stock', 'nefudaya' ),
			'low' => __( 'Low stock', 'nefudaya' ),
			'out' => __( 'Out of stock', 'nefudaya' ),
		);

		if ( '' === $item['category'] && '' === $item['store'] && '' === $item['stock_status'] ) {
			return;
		}
		?>
		<div class="nfy-item-card__meta">
			<?php if ( '' !== $item['category'] ) : ?>
				<span class="nfy-tag nfy-tag--category"><?php echo esc_html( $item['category'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $item['store'] ) : ?>
				<span class="nfy-tag nfy-tag--store">🏪 <?php echo esc_html( $item['store'] ); ?></span>
			<?php endif; ?>
			<?php if ( isset( $stock_labels[ $item['stock_status'] ] ) ) : ?>
				<span class="nfy-tag nfy-tag--stock nfy-stock-<?php echo esc_attr( $item['stock_status'] ); ?>">
					<?php echo esc_html( $stock_labels[ $item['stock_status'] ] ); ?>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 期間の表示文.
	 *
	 * @param int|null $start UTC epoch.
	 * @param int|null $end   UTC epoch.
	 * @return string
	 */
	private static function period_text( $start, $end ) {
		if ( null !== $start && null !== $end ) {
			return sprintf(
				/* translators: 1: start date/time, 2: end date/time */
				__( '%1$s – %2$s', 'nefudaya' ),
				wp_date( 'n/j H:i', $start ),
				wp_date( 'n/j H:i', $end )
			);
		}

		if ( null !== $end ) {
			/* translators: %s: end date/time */
			return sprintf( __( 'Until %s', 'nefudaya' ), wp_date( 'n/j H:i', $end ) );
		}

		/* translators: %s: start date/time */
		return sprintf( __( 'From %s', 'nefudaya' ), wp_date( 'n/j H:i', $start ) );
	}

	/**
	 * 割引率. 手入力があればそちら、無ければ価格から計算する.
	 *
	 * @param array $item 行.
	 * @return string
	 */
	public static function discount( $item ) {
		if ( '' !== $item['discount'] ) {
			return $item['discount'];
		}

		$original = (float) preg_replace( '/[^\d.]/', '', $item['price_original'] );
		$sale     = (float) preg_replace( '/[^\d.]/', '', $item['price_sale'] );

		if ( $original > 0 && $sale > 0 && $original > $sale ) {
			/* translators: %s: discount percentage */
			return sprintf( __( '%s%%OFF', 'nefudaya' ), (string) round( ( 1 - $sale / $original ) * 100 ) );
		}

		return '';
	}

	/**
	 * レビュー記事の URL.
	 *
	 * 手入力が無ければ商品名でサイト内を検索する (結果は 1 時間キャッシュ).
	 *
	 * @param array $item 行.
	 * @return string
	 */
	private static function review_url( $item ) {
		if ( ! empty( $item['review_auto_off'] ) ) {
			return '';
		}

		if ( '' !== $item['review_url'] ) {
			return $item['review_url'];
		}

		if ( '' === $item['name'] ) {
			return '';
		}

		$key    = self::REVIEW_CACHE_PREFIX . md5( $item['name'] );
		$cached = get_transient( $key );

		if ( false !== $cached ) {
			return (string) $cached;
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				's'                      => $item['name'],
				'posts_per_page'         => 1,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		$url = $query->have_posts() ? (string) get_permalink( $query->posts[0]->ID ) : '';

		wp_reset_postdata();
		set_transient( $key, $url, HOUR_IN_SECONDS );

		return $url;
	}

	/**
	 * 一覧ショートコードを含む記事を記事一覧から外す.
	 *
	 * @param WP_Query $query メインクエリ.
	 * @return void
	 */
	public static function exclude_from_list( $query ) {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->is_singular() || $query->is_feed() ) {
			return;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}

		$post_type = $query->get( 'post_type' );

		if ( ! empty( $post_type ) && 'post' !== $post_type && array( 'post' ) !== $post_type ) {
			return;
		}

		$wanted = false;

		foreach ( Nefudaya_Showcases::all() as $showcase ) {
			if ( ! empty( $showcase['hide_from_list'] ) ) {
				$wanted = true;
				break;
			}
		}

		if ( ! $wanted ) {
			return;
		}

		$existing = $query->get( 'post__not_in' );
		$existing = is_array( $existing ) ? $existing : array();

		$query->set( 'post__not_in', array_merge( $existing, self::excluded_ids() ) );
	}

	/**
	 * 一覧ショートコードを含む投稿 ID.
	 *
	 * @return int[]
	 */
	private static function excluded_ids() {
		$cached = get_transient( self::EXCLUDE_CACHE_KEY );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;

		// 本文にショートコードが入っているかは meta_query では引けないので直に見る.
		// 結果は 1 日 transient に載せる.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish' AND post_content LIKE %s",
				'%' . $wpdb->esc_like( '[nefudaya_showcase' ) . '%'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$ids = array_map( 'intval', (array) $ids );

		if ( empty( $ids ) ) {
			$ids = array( 0 );
		}

		set_transient( self::EXCLUDE_CACHE_KEY, $ids, DAY_IN_SECONDS );

		return $ids;
	}

	/**
	 * 一覧まわりのキャッシュを捨てる.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		delete_transient( self::EXCLUDE_CACHE_KEY );
	}
}
