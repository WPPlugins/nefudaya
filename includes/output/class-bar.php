<?php
/**
 * 通知バー.
 *
 * 1 ページに 1 本だけ. 複数のキャンペーンが当たったら並び順が先のものを出す
 * (統合元 Sale Campaign と同じ. 並び順が優先順位になる).
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 画面上部の通知バー.
 */
class Nefudaya_Output_Bar {

	/**
	 * このページで出すキャンペーン (無ければ null).
	 *
	 * 読み込むアセットを決めるために描画より前に呼ばれる.
	 *
	 * @var array|null|false false = 未判定.
	 */
	private static $campaign = false;

	/**
	 * このページで出すバーのキャンペーンを返す.
	 *
	 * @return array|null
	 */
	public static function campaign() {
		if ( false !== self::$campaign ) {
			return self::$campaign;
		}

		self::$campaign = null;

		if ( is_admin() || ! is_singular() ) {
			return null;
		}

		$post = get_post();

		foreach ( Nefudaya_Repository::matching( $post ) as $campaign ) {
			if ( ! empty( $campaign['bar']['enabled'] ) && '' !== $campaign['bar']['text'] ) {
				self::$campaign = $campaign;
				break;
			}
		}

		return self::$campaign;
	}

	/**
	 * バーを描画する.
	 *
	 * `wp_body_open` が無いテーマ向けに `wp_footer` でも呼ばれるので、
	 * 二重に出さないよう自分で番をする.
	 *
	 * @return void
	 */
	public static function render() {
		static $done = false;

		if ( $done ) {
			return;
		}

		$campaign = self::campaign();

		if ( null === $campaign ) {
			return;
		}

		$done = true;

		$bar   = $campaign['bar'];
		$class = 'nfy-notify-bar ' . Nefudaya_Schemes::css_class( $campaign['scheme'] );
		?>
		<div class="<?php echo esc_attr( $class ); ?>"
			data-id="<?php echo esc_attr( $campaign['id'] ); ?>"
			data-cta="nfy-cta-<?php echo esc_attr( $campaign['id'] ); ?>"
			data-href="<?php echo esc_url( $campaign['affiliate_url'] ); ?>"
			data-start="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $campaign['starts_at'] ) ); ?>"
			data-end="<?php echo esc_attr( (string) Nefudaya_Schedule::to_ms( $campaign['ends_at'] ) ); ?>"
			style="display:none;">
			<div class="nfy-bar">
				<div class="nfy-notify-inner">
					<?php if ( '' !== $bar['icon'] ) : ?>
						<span class="nfy-notify-icon"><?php echo esc_html( $bar['icon'] ); ?></span>
					<?php endif; ?>
					<span class="nfy-notify-main"><?php echo esc_html( $bar['text'] ); ?></span>
					<?php if ( '' !== $bar['sub'] ) : ?>
						<span class="nfy-notify-sep">｜</span>
						<span class="nfy-notify-sub">
							<?php echo esc_html( $bar['sub'] ); ?>
							<span class="nfy-notify-arrow">▼</span>
						</span>
					<?php endif; ?>
				</div>
				<button type="button" class="nfy-notify-close" aria-label="<?php esc_attr_e( 'Close', 'nefudaya' ); ?>">&times;</button>
			</div>
		</div>
		<?php
	}
}
