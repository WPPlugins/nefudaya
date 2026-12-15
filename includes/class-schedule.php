<?php
/**
 * 期間判定.
 *
 * 統合元 3 本が各自で持っていた期間ロジックをここ 1 か所にまとめたもの.
 * 日時はサイトタイムゾーンの `YYYY-MM-DDTHH:MM` 文字列で保存し、判定時に
 * `wp_timezone()` を使って実 UTC epoch へ直す (2026-07-18 決定 #5).
 * `strtotime()` + `current_time( 'timestamp' )` の混用は同型バグの原因なので使わない.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 期間の計算とステータス判定.
 */
class Nefudaya_Schedule {

	/**
	 * 保存する日時文字列の形.
	 */
	const FORMAT = 'Y-m-d\TH:i';

	/**
	 * サイトタイムゾーンの日時文字列を UTC epoch に直す.
	 *
	 * @param string $datetime `YYYY-MM-DDTHH:MM`. 空文字と不正値は null (= 制限なし).
	 * @return int|null
	 */
	public static function to_utc( $datetime ) {
		$datetime = is_string( $datetime ) ? trim( $datetime ) : '';

		if ( '' === $datetime ) {
			return null;
		}

		try {
			$dt = new DateTime( $datetime, wp_timezone() );
		} catch ( Exception $e ) {
			return null;
		}

		return $dt->getTimestamp();
	}

	/**
	 * 日時文字列が保存できる形かどうか.
	 *
	 * サニタイズ側で使う. 形が違うものは空文字に倒すので、不正値が
	 * 「制限なし」として保存されて意図せず露出することはない.
	 *
	 * @param string $datetime 検査する文字列.
	 * @return bool
	 */
	public static function is_valid( $datetime ) {
		if ( ! is_string( $datetime ) || '' === trim( $datetime ) ) {
			return false;
		}

		$dt = DateTime::createFromFormat( self::FORMAT, trim( $datetime ), wp_timezone() );

		return $dt instanceof DateTime && $dt->format( self::FORMAT ) === trim( $datetime );
	}

	/**
	 * いま公開期間内か.
	 *
	 * 開始は「その分になった瞬間から」、終了は「その分の 0 秒まで」含む
	 * (統合元 Sale Campaign と同じ挙動。`23:59` 指定はその分の 0 秒で終わる).
	 *
	 * @param string   $starts_at 開始日時. 空なら下限なし.
	 * @param string   $ends_at   終了日時. 空なら上限なし.
	 * @param int|null $now       判定時刻の UTC epoch. 省略時は現在時刻.
	 * @return bool
	 */
	public static function is_live( $starts_at, $ends_at, $now = null ) {
		$now    = null === $now ? time() : (int) $now;
		$starts = self::to_utc( $starts_at );
		$ends   = self::to_utc( $ends_at );

		if ( null !== $starts && $now < $starts ) {
			return false;
		}

		if ( null !== $ends && $now > $ends ) {
			return false;
		}

		return true;
	}

	/**
	 * 管理画面のステータスバッジ用.
	 *
	 * @param mixed    $enabled   有効フラグ (option には 0 / 1 で入っている).
	 * @param string   $starts_at 開始日時.
	 * @param string   $ends_at   終了日時.
	 * @param int|null $now       判定時刻の UTC epoch. 省略時は現在時刻.
	 * @return string `disabled` | `scheduled` | `active` | `expired`.
	 */
	public static function status( $enabled, $starts_at, $ends_at, $now = null ) {
		if ( empty( $enabled ) ) {
			return 'disabled';
		}

		$now    = null === $now ? time() : (int) $now;
		$starts = self::to_utc( $starts_at );
		$ends   = self::to_utc( $ends_at );

		if ( null !== $starts && $now < $starts ) {
			return 'scheduled';
		}

		if ( null !== $ends && $now > $ends ) {
			return 'expired';
		}

		return 'active';
	}

	/**
	 * ステータスの表示名.
	 *
	 * 一覧と編集画面で同じ文言を使うためここに置く.
	 *
	 * @param string $status status() の戻り値.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'disabled'  => __( 'Disabled', 'nefudaya' ),
			'scheduled' => __( 'Scheduled', 'nefudaya' ),
			'active'    => __( 'Active', 'nefudaya' ),
			'expired'   => __( 'Ended', 'nefudaya' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * フロントの `data-start` / `data-end` 用のミリ秒値.
	 *
	 * ページキャッシュがあっても時限どおりに切り替わるように、出力要素へ埋めて JS 側で表示を切り替える.
	 *
	 * @param string $datetime 日時文字列.
	 * @return int 0 は「制限なし」.
	 */
	public static function to_ms( $datetime ) {
		$epoch = self::to_utc( $datetime );

		return null === $epoch ? 0 : $epoch * 1000;
	}
}
