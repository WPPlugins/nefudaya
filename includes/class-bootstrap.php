<?php
/**
 * フック登録.
 *
 * ここは配線だけを持ち、ロジックは各クラスに置く.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * プラグインの入口.
 */
class Nefudaya_Bootstrap {

	/**
	 * 二重初期化の防止.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * フロントのアセットハンドル.
	 */
	const HANDLE = 'nefudaya-front';

	/**
	 * フックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		// Kukuriya Pro があればキャンペーンを流し込む. 無ければフィルタが呼ばれないだけ.
		Nefudaya_Integration_Kukuriya::init();

		// Coyomi があれば、選んだキャンペーンの日を予定として出す. 無ければフィルタが呼ばれないだけ.
		Nefudaya_Integration_Coyomi::init();

		// 対象記事の走査結果は記事の保存で変わる.
		add_action( 'save_post', array( 'Nefudaya_Targeting', 'flush_cache' ) );
		add_action( 'save_post', array( 'Nefudaya_Output_Showcase', 'flush_cache' ) );
		add_action( 'deleted_post', array( 'Nefudaya_Targeting', 'flush_cache' ) );
		add_action( 'deleted_post', array( 'Nefudaya_Output_Showcase', 'flush_cache' ) );

		if ( is_admin() ) {
			Nefudaya_Admin::init();
			Nefudaya_Admin_Showcases::init();
			Nefudaya_Meta_Box::init();
			return;
		}

		// 旧プラグインが有効なままでも二重に出さない. 後勝ちで自分のものに差し替える.
		add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_body_open', array( 'Nefudaya_Output_Bar', 'render' ), 5 );
		add_action( 'wp_footer', array( 'Nefudaya_Output_Bar', 'render' ), 5 );
		add_filter( 'the_content', array( 'Nefudaya_Output_Cta', 'auto_insert' ), 99 );
		add_action( 'pre_get_posts', array( 'Nefudaya_Output_Showcase', 'exclude_from_list' ) );
	}

	/**
	 * ショートコードを登録する.
	 *
	 * 同名の登録が先にあれば外して自分のものに差し替える.
	 *
	 * @return void
	 */
	public static function register_shortcodes() {
		foreach ( self::shortcode_tags() as $tag ) {
			remove_shortcode( $tag );
			add_shortcode( $tag, array( 'Nefudaya_Output_Cta', 'shortcode' ) );
		}

		foreach ( self::showcase_shortcode_tags() as $tag ) {
			remove_shortcode( $tag );
			add_shortcode( $tag, array( 'Nefudaya_Output_Showcase', 'shortcode' ) );
		}
	}

	/**
	 * CTA のショートコード名.
	 *
	 * @return string[]
	 */
	public static function shortcode_tags() {
		return array( 'nefudaya_cta' );
	}

	/**
	 * 一覧のショートコード名.
	 *
	 * @return string[]
	 */
	public static function showcase_shortcode_tags() {
		return array( 'nefudaya_showcase' );
	}

	/**
	 * アセットのバージョン.
	 *
	 * 🔴 プラグインのバージョンだけだと、版を据え置いたまま中身を差し替えたときに
	 * `?ver=` が変わらず、ブラウザや CDN が古いファイルを配り続ける
	 * (2026-09-11 に 導入先 で、サーバ上は新しいのに CDN が旧 front.js を
	 * 返し続ける形で踏んだ). ファイルの更新時刻を足して確実に変える.
	 *
	 * @param string $relative プラグインからの相対パス.
	 * @return string
	 */
	public static function asset_version( $relative ) {
		$path = NEFUDAYA_DIR . $relative;
		$time = is_readable( $path ) ? filemtime( $path ) : false;

		return false === $time ? NEFUDAYA_VERSION : NEFUDAYA_VERSION . '.' . $time;
	}

	/**
	 * フロントのアセットを読む.
	 *
	 * 出すものが 1 つも無いページでは 1 バイトも読まない (設計書 §5.5).
	 * 統合元は css 6 本 / js 5 本だったが 1 本ずつになった.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$needs_stamp = Nefudaya_Output_Stamp::has_output();

		if ( ! $needs_stamp
			&& null === Nefudaya_Output_Bar::campaign()
			&& ! Nefudaya_Output_Cta::has_output()
			&& ! Nefudaya_Output_Showcase::has_output()
		) {
			return;
		}

		wp_enqueue_style( self::HANDLE, NEFUDAYA_URL . 'assets/css/front.css', array(), self::asset_version( 'assets/css/front.css' ) );
		wp_enqueue_script( self::HANDLE, NEFUDAYA_URL . 'assets/js/front.js', array(), self::asset_version( 'assets/js/front.js' ), true );

		wp_localize_script(
			self::HANDLE,
			'nefudayaL10n',
			array(
				'copied' => __( '✓ Copied!', 'nefudaya' ),
			)
		);

		if ( $needs_stamp ) {
			wp_localize_script(
				self::HANDLE,
				'nefudayaFront',
				array(
					'selectors'     => Nefudaya_Repository::thumb_selectors(),
					// 場所ごとの出し分け (設定画面).
					'places'        => Nefudaya_Repository::stamp_places(),
					'placeSelector' => Nefudaya_Repository::place_selectors(),
					// いま開いている記事は、一覧側のサムネイルではなく
					// 記事本体のアイキャッチにスタンプを載せる (設計書 §5.4).
					'currentPostId' => is_singular() ? (int) get_the_ID() : 0,
				)
			);
			Nefudaya_Output_Stamp::localize( self::HANDLE );
		}
	}
}
