<?php
/**
 * Coyomi (読者向けのアーカイブカレンダー) との連携.
 *
 * キャンペーンの期間の日を、Coyomi のカレンダーに予定として出す (設計書 §8.6).
 * 🔴 依存はしない. Coyomi が入っていなければフィルタが呼ばれないだけで、何も変わらない.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * Coyomi へ予定を差し込む橋渡し.
 */
class Nefudaya_Integration_Coyomi {

	/**
	 * 予定を受け取る Coyomi のフィルタ. 集計のときだけ呼ばれ、ページ表示では呼ばれない.
	 */
	const EVENTS_FILTER = 'coyomi_events';

	/**
	 * Coyomi へ作り直しを頼む action. 集計はリクエストの最後に 1 回にまとまる.
	 */
	const REBUILD_ACTION = 'coyomi_request_rebuild';

	/**
	 * 予定の出どころの名札.
	 */
	const SOURCE = 'nefudaya';

	/**
	 * 今日から前後何日までを出すか. Coyomi の日次の作り直しで範囲が進む.
	 */
	const RANGE_DAYS = 90;

	/**
	 * このリクエストで作った予定. データセット (カレンダー) ごとに同じものを足す.
	 *
	 * @var array[]|null
	 */
	private static $events = null;

	/**
	 * フックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( self::EVENTS_FILTER, array( __CLASS__, 'add_events' ) );
		add_action( Nefudaya_Repository::SAVED_ACTION, array( __CLASS__, 'request_rebuild' ) );

		// リンク先の記事のパーマリンクは集計したときの値で Coyomi の JSON に残る.
		// Coyomi はスラッグの変化と、自分の投稿タイプの外 (固定ページなど) を見ていない.
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'on_updated' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted' ) );
	}

	/**
	 * Coyomi が有効か.
	 *
	 * Coyomi は読み込み時に作り直しの action を登録する. 公開のフック名で見る.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return (bool) has_action( self::REBUILD_ACTION );
	}

	/**
	 * 有効化のとき.
	 *
	 * 有効化のリクエストでは plugins_loaded が済んでいて init() が呼ばれていない.
	 * フィルタを付けてから頼まないと、リクエストの最後の集計にキャンペーンが入らない.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === has_filter( self::EVENTS_FILTER, array( __CLASS__, 'add_events' ) ) ) {
			add_filter( self::EVENTS_FILTER, array( __CLASS__, 'add_events' ) );
		}

		self::request_rebuild();
	}

	/**
	 * 停止のとき.
	 *
	 * 🔴 先にフィルタを外す. 付けたまま頼むと、同じリクエストの最後の集計で
	 * キャンペーンが書き戻される.
	 *
	 * @return void
	 */
	public static function deactivate() {
		remove_filter( self::EVENTS_FILTER, array( __CLASS__, 'add_events' ) );
		self::request_rebuild();
	}

	/**
	 * Coyomi に作り直しを頼む.
	 *
	 * @return void
	 */
	public static function request_rebuild() {
		self::$events = null;

		do_action( self::REBUILD_ACTION ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Coyomi の公開フック.
	}

	/**
	 * Coyomi の予定に自分のキャンペーンを足す.
	 *
	 * @param mixed $events ほかのプラグインが足した予定.
	 * @return array
	 */
	public static function add_events( $events ) {
		if ( ! is_array( $events ) ) {
			$events = array();
		}

		// 集計は読者の初回表示や cron の中でも走る. 失敗したら予定を足さないだけにする.
		// Coyomi 側でも包んでいるが、そこまで投げるとほかのプラグインの予定まで落ちる.
		try {
			if ( null === self::$events ) {
				self::$events = self::events( Nefudaya_Repository::all() );
			}
		} catch ( \Throwable $e ) {
			return $events;
		}

		foreach ( self::$events as $event ) {
			$events[] = $event;
		}

		return $events;
	}

	/**
	 * キャンペーンを日ごとの予定にする.
	 *
	 * 🔴 `affiliate_url` は使わない. Coyomi の予定のリンクには rel が付かないので、
	 * 入れると `rel="sponsored"` の無い広告リンクが公開ページに出る.
	 *
	 * @param array[]     $campaigns キャンペーン.
	 * @param string|null $today     今日 (サイトのタイムゾーンの `Y-m-d`). 省略時は今日.
	 * @return array[]
	 */
	public static function events( $campaigns, $today = null ) {
		if ( null === $today ) {
			$today = current_datetime()->format( 'Y-m-d' );
		}

		$base = self::date( $today );

		if ( null === $base ) {
			return array();
		}

		$from = $base->modify( '-' . self::RANGE_DAYS . ' days' )->format( 'Y-m-d' );
		$to   = $base->modify( '+' . self::RANGE_DAYS . ' days' )->format( 'Y-m-d' );
		$out  = array();
		$urls = array();

		foreach ( (array) $campaigns as $campaign ) {
			$campaign = Nefudaya_Campaign::sanitize( $campaign );

			if ( ! self::is_listed( $campaign ) ) {
				continue;
			}

			$days = self::days( $campaign['starts_at'], $campaign['ends_at'], $from, $to );

			if ( empty( $days ) ) {
				continue;
			}

			$post_id = $campaign['coyomi']['post_id'];

			if ( ! isset( $urls[ $post_id ] ) ) {
				$urls[ $post_id ] = self::url( $post_id );
			}

			// 続く日は label・url・source を日ごとに変えない. Coyomi が一覧で 1 行にまとめる.
			foreach ( $days as $day ) {
				$out[] = array(
					'date'   => $day,
					'label'  => $campaign['sale_name'],
					'url'    => $urls[ $post_id ],
					'color'  => Nefudaya_Schemes::accent( $campaign['scheme'] ),
					'source' => self::SOURCE,
				);
			}
		}

		return $out;
	}

	/**
	 * 期間に少しでもかかる日 (範囲で切る).
	 *
	 * 日時はサイトのタイムゾーンの壁時計の文字列なので、そのまま日付を読む.
	 * 終わりがちょうど 0:00 のときは、その日にかかるのは 0:00:00 の一瞬だけなので出さない
	 * (Kukuriya Pro の「終わりの時刻を含まない」と同じ日になる. 設計書 §8.6).
	 *
	 * @param string $starts_at 開始 (`Y-m-d\TH:i`).
	 * @param string $ends_at   終了 (`Y-m-d\TH:i`).
	 * @param string $from      範囲の最初の日 (`Y-m-d`).
	 * @param string $to        範囲の最後の日 (`Y-m-d`).
	 * @return string[] `Y-m-d` の配列.
	 */
	public static function days( $starts_at, $ends_at, $from, $to ) {
		if ( ! Nefudaya_Schedule::is_valid( $starts_at ) || ! Nefudaya_Schedule::is_valid( $ends_at ) || $ends_at <= $starts_at ) {
			return array();
		}

		$first = substr( $starts_at, 0, 10 );
		$last  = self::date( substr( $ends_at, 0, 10 ) );

		if ( null === $last ) {
			return array();
		}

		if ( '00:00' === substr( $ends_at, 11, 5 ) ) {
			$last = $last->modify( '-1 day' );
		}

		$last  = $last->format( 'Y-m-d' );
		$first = max( $first, $from );
		$last  = min( $last, $to );
		$day   = self::date( $first );
		$out   = array();

		while ( null !== $day && $day->format( 'Y-m-d' ) <= $last ) {
			$out[] = $day->format( 'Y-m-d' );
			$day   = $day->modify( '+1 day' );
		}

		return $out;
	}

	/**
	 * 予定に出すか.
	 *
	 * @param array $campaign キャンペーン (サニタイズ済み).
	 * @return bool
	 */
	public static function is_listed( $campaign ) {
		return ! empty( $campaign['coyomi']['enabled'] ) && array() === self::hidden_reasons( $campaign );
	}

	/**
	 * 「公開カレンダーに出す」を選んでいても出ない理由 (編集画面の案内にも使う).
	 *
	 * @param array $campaign キャンペーン (サニタイズ済み).
	 * @return string[] `disabled` (キャンペーンが無効) / `no_label` (セール名が空) / `no_period` (期間が無い).
	 */
	public static function hidden_reasons( $campaign ) {
		$reasons = array();

		if ( empty( $campaign['enabled'] ) ) {
			$reasons[] = 'disabled';
		}

		// 読者向けの名前は sale_name (CTA と同じ). name は管理用なので出さない.
		if ( '' === $campaign['sale_name'] ) {
			$reasons[] = 'no_label';
		}

		// 開始か終了が空だと、どの日にもかかってしまう.
		if ( '' === $campaign['starts_at'] || '' === $campaign['ends_at'] || $campaign['ends_at'] <= $campaign['starts_at'] ) {
			$reasons[] = 'no_period';
		}

		return $reasons;
	}

	/**
	 * リンク先の記事の URL.
	 *
	 * 公開でパスワードの無い記事だけ. ほかは空 (Coyomi はラベルだけで出す).
	 * cron・WP-CLI・読者の表示ではユーザーが 0 なので、権限では判定しない.
	 *
	 * @param int $post_id 投稿 ID.
	 * @return string
	 */
	public static function url( $post_id ) {
		$post = self::linkable_post( $post_id );

		if ( null === $post ) {
			return '';
		}

		$url = get_permalink( $post );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * リンクを付けられる記事.
	 *
	 * @param int $post_id 投稿 ID.
	 * @return WP_Post|null
	 */
	public static function linkable_post( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 ) {
			return null;
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_type_viewable( $post->post_type ) ) {
			return null;
		}

		return $post;
	}

	/**
	 * 記事の公開状態が変わった.
	 *
	 * @param string  $new_status 新しい状態.
	 * @param string  $old_status 古い状態.
	 * @param WP_Post $post       投稿.
	 * @return void
	 */
	public static function on_transition( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ( 'publish' !== $new_status && 'publish' !== $old_status ) ) {
			return;
		}

		if ( $post instanceof WP_Post && self::is_linked( $post->ID ) ) {
			self::request_rebuild();
		}
	}

	/**
	 * 公開中の記事のパーマリンクかパスワードが変わった.
	 *
	 * @param int     $post_id ID.
	 * @param WP_Post $after   更新後.
	 * @param WP_Post $before  更新前.
	 * @return void
	 */
	public static function on_updated( $post_id, $after, $before ) {
		if ( ! $after instanceof WP_Post || ! $before instanceof WP_Post || 'publish' !== $after->post_status ) {
			return;
		}

		// 固定ページは親が変わってもパーマリンクが変わる.
		if ( $after->post_name === $before->post_name && $after->post_password === $before->post_password && (int) $after->post_parent === (int) $before->post_parent ) {
			return;
		}

		if ( self::is_linked( $post_id ) ) {
			self::request_rebuild();
		}
	}

	/**
	 * 記事が完全に削除された.
	 *
	 * @param int $post_id ID.
	 * @return void
	 */
	public static function on_deleted( $post_id ) {
		if ( self::is_linked( $post_id ) ) {
			self::request_rebuild();
		}
	}

	/**
	 * 予定のリンク先にしている記事か.
	 *
	 * @param int $post_id 投稿 ID.
	 * @return bool
	 */
	private static function is_linked( $post_id ) {
		$post_id = (int) $post_id;

		if ( $post_id <= 0 ) {
			return false;
		}

		foreach ( Nefudaya_Repository::all() as $campaign ) {
			if ( self::is_listed( $campaign ) && $campaign['coyomi']['post_id'] === $post_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * `Y-m-d` を日付の計算用に読む. タイムゾーンの切り替わりで日がずれないよう UTC で持つ.
	 *
	 * @param string $ymd 日付.
	 * @return DateTimeImmutable|null
	 */
	private static function date( $ymd ) {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $ymd, new DateTimeZone( 'UTC' ) );

		return false === $date || $date->format( 'Y-m-d' ) !== $ymd ? null : $date;
	}
}
