<?php
/**
 * CTA ボックス.
 *
 * 出し方は 3 通り (設計書 §3.2 `cta.placement`).
 *   shortcode … [nefudaya_cta] を置いた場所
 *   append    … 本文の末尾に自動挿入
 *   prepend   … 本文の先頭に自動挿入
 *
 * 統合元 Sale Campaign は対象の指定方法が `shortcode` かどうかで暗黙に決まっていた.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * CTA ボックスの描画.
 */
class Nefudaya_Output_Cta {

	/**
	 * ショートコード.
	 *
	 * @param array $atts 属性. `id` を省略するとその記事に当たる有効なもの全部.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => '' ), $atts, 'nefudaya_cta' );

		if ( '' !== $atts['id'] ) {
			$campaign = Nefudaya_Repository::find( $atts['id'] );

			if ( null === $campaign || empty( $campaign['enabled'] ) ) {
				return '';
			}

			return self::render( $campaign );
		}

		$html = '';

		foreach ( Nefudaya_Repository::matching( get_post() ) as $campaign ) {
			if ( ! empty( $campaign['cta']['enabled'] ) ) {
				$html .= self::render( $campaign );
			}
		}

		return $html;
	}

	/**
	 * 本文への自動挿入.
	 *
	 * @param string $content 本文.
	 * @return string
	 */
	public static function auto_insert( $content ) {
		if ( is_admin() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		$before = '';
		$after  = '';

		foreach ( Nefudaya_Repository::matching( get_post() ) as $campaign ) {
			if ( empty( $campaign['cta']['enabled'] ) ) {
				continue;
			}

			if ( 'prepend' === $campaign['cta']['placement'] ) {
				$before .= self::render( $campaign );
			} elseif ( 'append' === $campaign['cta']['placement'] ) {
				$after .= self::render( $campaign );
			}
		}

		return $before . $content . $after;
	}

	/**
	 * このページに CTA が出るか (アセットの読み込み判定用).
	 *
	 * @return bool
	 */
	public static function has_output() {
		if ( is_admin() || ! is_singular() ) {
			return false;
		}

		$post = get_post();

		if ( ! $post instanceof WP_Post ) {
			return false;
		}

		foreach ( Nefudaya_Repository::matching( $post ) as $campaign ) {
			if ( empty( $campaign['cta']['enabled'] ) ) {
				continue;
			}

			if ( 'shortcode' !== $campaign['cta']['placement'] ) {
				return true;
			}

			foreach ( Nefudaya_Bootstrap::shortcode_tags() as $tag ) {
				if ( has_shortcode( $post->post_content, $tag ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * CTA 1 件の HTML.
	 *
	 * @param array $campaign キャンペーン.
	 * @return string
	 */
	public static function render( $campaign ) {
		$name = '' !== $campaign['sale_name'] ? $campaign['sale_name'] : $campaign['name'];

		if ( '' === $name ) {
			return '';
		}

		$cta      = $campaign['cta'];
		$period   = $campaign['period_text'];
		$coupons  = $campaign['coupons'];
		$extra    = $campaign['extra_coupons'];
		$dom_id   = 'nfy-cta-' . $campaign['id'];
		$toggle   = $dom_id . '-more';
		$ribbon   = '' !== $cta['ribbon_text']
			/* translators: %s: sale name. */
			? $cta['ribbon_text'] : sprintf( __( '🎉 %s is on now!', 'nefudaya' ), $name );
		$catch    = '' !== $cta['catchphrase'] ? $cta['catchphrase'] : __( 'Save even more with great coupons!', 'nefudaya' );
		$button   = '' !== $cta['button_text']
			/* translators: %s: sale name. */
			? $cta['button_text'] : sprintf( __( '🛒 Go to %s', 'nefudaya' ), $name );
		$url      = '' !== $campaign['affiliate_url'] ? $campaign['affiliate_url'] : '#';

		ob_start();
		?>
		<div class="nfy-cta-wrapper <?php echo esc_attr( Nefudaya_Schemes::css_class( $campaign['scheme'] ) ); ?>"
			id="<?php echo esc_attr( $dom_id ); ?>"
			data-start="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $campaign['starts_at'] ) ); ?>"
			data-end="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $campaign['ends_at'] ) ); ?>">
			<div class="nfy-cta-wrap">
				<div class="nfy-cta-ribbon"><?php echo esc_html( $ribbon ); ?></div>

				<?php if ( ! empty( $cta['banners'] ) ) : ?>
					<div class="nfy-cta-banner">
						<?php foreach ( $cta['banners'] as $index => $banner ) : ?>
							<img src="<?php echo esc_url( $banner ); ?>"
								alt="<?php echo esc_attr( $name ); ?>"
								class="<?php echo 0 === $index ? 'nfy-active' : ''; ?>"
								loading="lazy">
						<?php endforeach; ?>
						<?php if ( count( $cta['banners'] ) > 1 ) : ?>
							<div class="nfy-cta-banner-dots">
								<?php foreach ( $cta['banners'] as $index => $banner ) : ?>
									<span class="<?php echo 0 === $index ? 'nfy-dot-active' : ''; ?>"></span>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="nfy-cta-body">
					<?php if ( '' !== $campaign['max_discount'] ) : ?>
						<div class="nfy-cta-sale-badge">
							<span class="nfy-fire">🔥</span> <?php echo esc_html( $campaign['max_discount'] ); ?>
						</div>
					<?php endif; ?>

					<h3 class="nfy-cta-title"><?php echo esc_html( $name ); ?><br><?php echo esc_html( $catch ); ?></h3>

					<?php if ( '' !== $cta['description'] ) : ?>
						<p class="nfy-cta-description"><?php echo wp_kses_post( $cta['description'] ); ?></p>
					<?php endif; ?>

					<?php if ( '' !== $period ) : ?>
						<p class="nfy-cta-period">
							<span class="nfy-clock">🕐</span>
							<?php
							/* translators: %s: sale period text. */
							printf( esc_html__( 'Period: %s', 'nefudaya' ), esc_html( $period ) );
							?>
						</p>
					<?php endif; ?>

					<?php if ( ! empty( $coupons ) ) : ?>
						<div class="nfy-cta-coupon-section">
							<?php if ( '' !== $cta['coupon_heading'] ) : ?>
								<p class="nfy-cta-coupon-heading"><?php echo esc_html( $cta['coupon_heading'] ); ?></p>
							<?php endif; ?>
							<?php if ( '' !== $cta['coupon_subtext'] ) : ?>
								<p class="nfy-cta-coupon-subtext"><?php echo esc_html( $cta['coupon_subtext'] ); ?></p>
							<?php endif; ?>

							<div class="nfy-cta-coupon-grid">
								<?php foreach ( $coupons as $coupon ) : ?>
									<?php self::coupon_card( $coupon ); ?>
								<?php endforeach; ?>
							</div>

							<?php if ( ! empty( $extra ) ) : ?>
								<input type="checkbox" id="<?php echo esc_attr( $toggle ); ?>" class="nfy-cta-more-toggle">
								<div class="nfy-cta-more-coupons">
									<?php foreach ( $extra as $coupon ) : ?>
										<?php self::coupon_card( $coupon ); ?>
									<?php endforeach; ?>
								</div>
								<label for="<?php echo esc_attr( $toggle ); ?>" class="nfy-cta-more-label">
									<span class="nfy-more-text"><?php esc_html_e( '+ Show all coupons', 'nefudaya' ); ?></span>
									<span class="nfy-less-text"><?php esc_html_e( '− Hide coupons', 'nefudaya' ); ?></span>
								</label>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>

				<div class="nfy-cta-button-wrap">
					<a href="<?php echo esc_url( $url ); ?>" class="nfy-cta-button" target="_blank" rel="nofollow sponsored noopener noreferrer">
						<?php echo esc_html( $button ); ?>
						<span class="nfy-cta-button-sub"><?php esc_html_e( 'Copy the coupon code and enter it at checkout!', 'nefudaya' ); ?></span>
					</a>
				</div>

				<div class="nfy-cta-notes">
					<?php
					if ( '' !== $period ) {
						/* translators: %s: sale period text. */
						printf( esc_html__( '* Coupon valid period: %s', 'nefudaya' ), esc_html( $period ) );
						echo '<br>';
					}
					esc_html_e( '* Coupons cannot be used on some products not participating in the campaign.', 'nefudaya' );
					echo '<br>';
					esc_html_e( '* Listed prices are for reference only and may differ from the actual amount due to exchange rate fluctuations.', 'nefudaya' );
					echo '<br>';
					esc_html_e( '* Coupons are first-come, first-served — use them early.', 'nefudaya' );
					?>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * クーポン 1 枚.
	 *
	 * @param array $coupon `{ code, label, note }`.
	 * @return void
	 */
	private static function coupon_card( $coupon ) {
		?>
		<div class="nfy-cta-coupon-card">
			<span class="nfy-cta-coupon-code" data-code="<?php echo esc_attr( $coupon['code'] ); ?>"><?php echo esc_html( $coupon['code'] ); ?></span>
			<?php if ( '' !== $coupon['label'] ) : ?>
				<div class="nfy-cta-coupon-discount"><?php echo esc_html( $coupon['label'] ); ?></div>
			<?php endif; ?>
			<?php if ( '' !== $coupon['note'] ) : ?>
				<div class="nfy-cta-coupon-condition"><?php echo esc_html( $coupon['note'] ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
