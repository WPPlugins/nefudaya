<?php
/**
 * セール一覧 (値オブジェクト).
 *
 * 統合の当初はキャンペーンの中に持たせていたが、2026-09-13 に独立させた。
 *
 * セール一覧は「複数のセールの商品が混ざった 1 枚のページ」を作るための機能で、
 * 中身の並べ替えが要になる。キャンペーンの中に置くと、セールをまたいで
 * 並べ替える手立てが無くなる (キャンペーンごとに別の箱になってしまう)。
 *
 * 商品行はもともとキャンペーンに何も依存していない。名前・画像・価格・
 * クーポン・期間・在庫・レビュー URL をすべて自前で持っている。
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * セール一覧 1 本ぶんの形を決める.
 */
class Nefudaya_Showcase {

	/**
	 * 空の一覧.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'id'             => '',
			// 管理画面で見分けるための名前. 読者には出さない.
			'name'           => '',
			// 読者に見えるタイトル.
			'title'          => '',
			'intro'          => '',
			'scheme'         => 'dark-navy',
			'hide_from_list' => 0,
			'items'          => array(),
		);
	}

	/**
	 * 許可リストで洗う.
	 *
	 * 商品行の形はキャンペーンのときと同じなので、
	 * Nefudaya_Campaign 側の処理をそのまま通す (移行で形が変わらない).
	 *
	 * @param array $showcase 入力.
	 * @return array
	 */
	public static function sanitize( $showcase ) {
		if ( ! is_array( $showcase ) ) {
			$showcase = array();
		}

		$defaults = self::defaults();

		return array(
			'id'             => Nefudaya_Campaign::id( isset( $showcase['id'] ) ? $showcase['id'] : '' ),
			'name'           => Nefudaya_Campaign::text( isset( $showcase['name'] ) ? $showcase['name'] : '', 120 ),
			'title'          => Nefudaya_Campaign::text( isset( $showcase['title'] ) ? $showcase['title'] : '', 120 ),
			'intro'          => Nefudaya_Campaign::kses( isset( $showcase['intro'] ) ? $showcase['intro'] : '' ),
			'scheme'         => Nefudaya_Schemes::normalize( isset( $showcase['scheme'] ) ? $showcase['scheme'] : $defaults['scheme'] ),
			'hide_from_list' => Nefudaya_Campaign::bool( isset( $showcase['hide_from_list'] ) ? $showcase['hide_from_list'] : 0 ),
			'items'          => Nefudaya_Campaign::items( isset( $showcase['items'] ) ? $showcase['items'] : array() ),
		);
	}

	/**
	 * 一覧の見出しに使う名前.
	 *
	 * 管理用の名前 → 読者向けタイトル → 無名、の順に落とす.
	 *
	 * @param array $showcase 一覧.
	 * @return string
	 */
	public static function label( $showcase ) {
		if ( '' !== $showcase['name'] ) {
			return $showcase['name'];
		}

		if ( '' !== $showcase['title'] ) {
			return $showcase['title'];
		}

		return __( '(no name)', 'nefudaya' );
	}
}
