<?php
/**
 * 配色プリセット.
 *
 * 統合元 3 本は同じ配色を部品ごとに書き直していた (front.css 837 + 864 + 295 行).
 * 統合版は `.nfy-scheme-{key}` 1 クラスが CSS 変数の束だけを定義し、
 * バー・CTA・一覧・スタンプの部品 CSS は変数を参照するだけにする.
 *
 * 🔴 色の正本は `assets/css/front.css` 側にあり、このクラスはキーと表示名だけを持つ.
 *    ここに色を書くと CSS と二重管理になるため、値は持たせない.
 *    例外はアクセント色 1 つだけ (ACCENTS). Coyomi へ渡す予定の色に PHP で要る.
 *    front.css の `--nfy-accent` と食い違わないことは SchemesTest で見る.
 *
 * トークンは 2 層 (設計書 §4.1). 同じキーでも統合元では面の色が違っていたため
 * (例 sunset-orange: Campaign は暗いグラデーション背景、Showcase は #fff8f0)、
 * 共通のアクセント + ダーク面 + ライト面に分けている.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 22 種の配色プリセット.
 */
class Nefudaya_Schemes {

	/**
	 * 既定のプリセット.
	 */
	const DEFAULT_SCHEME = 'dark-navy';

	/**
	 * 各プリセットのアクセント色 (front.css の `--nfy-accent` の写し).
	 *
	 * Coyomi の予定の印の色に使う (設計書 §8.6). CSS を直したらここも直す.
	 */
	const ACCENTS = array(
		'dark-navy'     => '#e94560',
		'natural-beige' => '#c4a265',
		'sunset-orange' => '#e8611a',
		'cherry-red'    => '#dc2626',
		'ocean-blue'    => '#2563eb',
		'forest-green'  => '#16a34a',
		'royal-purple'  => '#7c3aed',
		'midnight-dark' => '#e94560',
		'cyber-neon'    => '#00d4ff',
		'gold-rush'     => '#fbbf24',
		'sakura-pink'   => '#ec4899',
		'mono-modern'   => '#525252',
		'terracotta'    => '#c2703e',
		'indigo'        => '#4338ca',
		'emerald'       => '#059669',
		'lavender-mist' => '#8b5cf6',
		'soft-white'    => '#4a6fa5',
		'warm-gray'     => '#b0714a',
		'calm-navy'     => '#1f3a68',
		'sage-green'    => '#5c7a63',
		'paper-beige'   => '#8a7355',
		'quiet-slate'   => '#64748b',
	);

	/**
	 * 統合元のキーから統合版のキーへの読み替え.
	 *
	 * Sale Campaign の `ali-dark` は他社サービス名に由来していたので改名した.
	 * Sale Showcase の `viblog-natural` -> `natural-beige` は統合元ですでに
	 * 済んでいるが、取りこぼしに備えてここでも受ける.
	 *
	 * @var array<string, string>
	 */
	private static $aliases = array(
		'ali-dark'       => 'dark-navy',
		'viblog-natural' => 'natural-beige',
	);

	/**
	 * プリセット一覧.
	 *
	 * @return array<string, string> キー => 表示名.
	 */
	public static function all() {
		return array(
			'dark-navy'     => __( 'Dark Navy', 'nefudaya' ),
			'natural-beige' => __( 'Natural Beige', 'nefudaya' ),
			'sunset-orange' => __( 'Sunset Orange', 'nefudaya' ),
			'cherry-red'    => __( 'Cherry Red', 'nefudaya' ),
			'ocean-blue'    => __( 'Ocean Blue', 'nefudaya' ),
			'forest-green'  => __( 'Forest Green', 'nefudaya' ),
			'royal-purple'  => __( 'Royal Purple', 'nefudaya' ),
			'midnight-dark' => __( 'Midnight Dark', 'nefudaya' ),
			'cyber-neon'    => __( 'Cyber Neon', 'nefudaya' ),
			'gold-rush'     => __( 'Gold Rush', 'nefudaya' ),
			'sakura-pink'   => __( 'Sakura Pink', 'nefudaya' ),
			'mono-modern'   => __( 'Mono Modern', 'nefudaya' ),
			'terracotta'    => __( 'Terracotta', 'nefudaya' ),
			'indigo'        => __( 'Indigo', 'nefudaya' ),
			'emerald'       => __( 'Emerald', 'nefudaya' ),
			'lavender-mist' => __( 'Lavender Mist', 'nefudaya' ),
			// 落ち着いた配色 (2026-09-12 追加). 統合元の 16 種はどれも
			// ダークヒーロー調で、明るい / 彩度の低い選択肢が無かった.
			'soft-white'    => __( 'Soft White', 'nefudaya' ),
			'warm-gray'     => __( 'Warm Gray', 'nefudaya' ),
			'calm-navy'     => __( 'Calm Navy', 'nefudaya' ),
			'sage-green'    => __( 'Sage Green', 'nefudaya' ),
			'paper-beige'   => __( 'Paper Beige', 'nefudaya' ),
			'quiet-slate'   => __( 'Quiet Slate', 'nefudaya' ),
		);
	}

	/**
	 * 有効なキーの配列.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_keys( self::all() );
	}

	/**
	 * 入力値を有効なキーに正規化する.
	 *
	 * @param mixed $scheme      入力値.
	 * @param bool  $allow_empty 空を許すか (一覧のセクション行は「上書きしない」を空で表す).
	 * @return string
	 */
	public static function normalize( $scheme, $allow_empty = false ) {
		$scheme = is_string( $scheme ) ? trim( $scheme ) : '';

		if ( '' === $scheme ) {
			return $allow_empty ? '' : self::DEFAULT_SCHEME;
		}

		if ( isset( self::$aliases[ $scheme ] ) ) {
			$scheme = self::$aliases[ $scheme ];
		}

		if ( in_array( $scheme, self::keys(), true ) ) {
			return $scheme;
		}

		return $allow_empty ? '' : self::DEFAULT_SCHEME;
	}

	/**
	 * 出力要素に付ける CSS クラス.
	 *
	 * @param string $scheme プリセットのキー.
	 * @return string
	 */
	public static function css_class( $scheme ) {
		return 'nfy-scheme-' . self::normalize( $scheme );
	}

	/**
	 * アクセント色 (`#rrggbb`).
	 *
	 * @param string $scheme プリセットのキー.
	 * @return string
	 */
	public static function accent( $scheme ) {
		$scheme = self::normalize( $scheme );

		return isset( self::ACCENTS[ $scheme ] ) ? self::ACCENTS[ $scheme ] : self::ACCENTS[ self::DEFAULT_SCHEME ];
	}
}
