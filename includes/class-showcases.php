<?php
/**
 * セール一覧の保管庫.
 *
 * キャンペーン (`Nefudaya_Repository`) と同じ作りにしてある。
 * 保存順がそのまま表示順で、行のドラッグで入れ替える。
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * `nefudaya_showcases` の読み書き.
 */
class Nefudaya_Showcases {

	/**
	 * option 名.
	 */
	const OPTION = 'nefudaya_showcases';

	/**
	 * 全件 (保存順).
	 *
	 * @return array[]
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();

		foreach ( $stored as $showcase ) {
			if ( is_array( $showcase ) ) {
				$out[] = Nefudaya_Showcase::sanitize( $showcase );
			}
		}

		return $out;
	}

	/**
	 * ID で 1 件.
	 *
	 * @param string $id ID.
	 * @return array|null
	 */
	public static function find( $id ) {
		$id = (string) $id;

		if ( '' === $id ) {
			return null;
		}

		foreach ( self::all() as $showcase ) {
			if ( $showcase['id'] === $id ) {
				return $showcase;
			}
		}

		return null;
	}

	/**
	 * 引数なしのショートコードが出す 1 本.
	 *
	 * 先頭を使う。並べ替えできるので「どれが既定か」は管理画面で決められる。
	 *
	 * @return array|null
	 */
	public static function first() {
		$all = self::all();

		return $all ? $all[0] : null;
	}

	/**
	 * まとめて保存する (並び順もここで決まる).
	 *
	 * @param array $showcases 一覧の配列.
	 * @return array[] 保存した内容.
	 */
	public static function save_all( $showcases ) {
		if ( ! is_array( $showcases ) ) {
			$showcases = array();
		}

		$out  = array();
		$used = array();

		foreach ( $showcases as $showcase ) {
			if ( ! is_array( $showcase ) ) {
				continue;
			}

			$showcase = Nefudaya_Showcase::sanitize( $showcase );

			if ( '' === $showcase['id'] || isset( $used[ $showcase['id'] ] ) ) {
				$showcase['id'] = self::generate_id( $used );
			}

			$used[ $showcase['id'] ] = true;
			$out[]                   = $showcase;
		}

		update_option( self::OPTION, $out, false );
		Nefudaya_Output_Showcase::flush_cache();

		return $out;
	}

	/**
	 * 1 件保存する. 新しいものは先頭に入る.
	 *
	 * @param array $showcase 一覧.
	 * @return array 保存した 1 件.
	 */
	public static function save( $showcase ) {
		$showcase = Nefudaya_Showcase::sanitize( $showcase );
		$all      = self::all();
		$found    = false;

		foreach ( $all as $index => $existing ) {
			if ( '' !== $showcase['id'] && $existing['id'] === $showcase['id'] ) {
				$all[ $index ] = $showcase;
				$found         = true;
				break;
			}
		}

		if ( ! $found ) {
			// キャンペーンと同じく、新しいものを先頭に置く.
			array_unshift( $all, $showcase );
		}

		$saved = self::save_all( $all );

		foreach ( $saved as $stored ) {
			if ( '' !== $showcase['id'] && $stored['id'] === $showcase['id'] ) {
				return $stored;
			}
		}

		return reset( $saved );
	}

	/**
	 * 1 件消す.
	 *
	 * @param string $id ID.
	 * @return bool 消したか.
	 */
	public static function delete( $id ) {
		$id   = (string) $id;
		$all  = self::all();
		$kept = array();
		$hit  = false;

		foreach ( $all as $showcase ) {
			if ( $showcase['id'] === $id ) {
				$hit = true;
				continue;
			}

			$kept[] = $showcase;
		}

		if ( $hit ) {
			self::save_all( $kept );
		}

		return $hit;
	}

	/**
	 * 並べ替える.
	 *
	 * @param string[] $ids 新しい順の ID.
	 * @return array[]
	 */
	public static function reorder( $ids ) {
		if ( ! is_array( $ids ) ) {
			return self::all();
		}

		$all   = self::all();
		$by_id = array();

		foreach ( $all as $showcase ) {
			$by_id[ $showcase['id'] ] = $showcase;
		}

		$sorted = array();

		foreach ( $ids as $id ) {
			$id = (string) $id;

			if ( isset( $by_id[ $id ] ) ) {
				$sorted[] = $by_id[ $id ];
				unset( $by_id[ $id ] );
			}
		}

		// 指定に無かったものは後ろへ回す (取りこぼさない).
		foreach ( $by_id as $showcase ) {
			$sorted[] = $showcase;
		}

		return self::save_all( $sorted );
	}

	/**
	 * まだ使われていない ID を作る.
	 *
	 * @param array<string, bool> $used いま作っている途中で使った ID.
	 * @return string
	 */
	private static function generate_id( $used ) {
		for ( $i = 0; $i < 10; $i++ ) {
			$id = strtolower( wp_generate_password( 12, false, false ) );
			$id = preg_replace( '/[^a-z0-9]/', '', (string) $id );
			$id = substr( str_pad( (string) $id, 12, '0' ), 0, 12 );

			if ( ! isset( $used[ $id ] ) && null === self::find( $id ) ) {
				return $id;
			}
		}

		// 現実には到達しないが、衝突し続けた場合の最後の手段.
		return substr( md5( (string) wp_rand() . microtime() ), 0, 12 );
	}
}
