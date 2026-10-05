<?php
/**
 * アンインストール時の後始末.
 *
 * 消すのは本プラグインが作ったものだけ.
 *
 * @package Nefudaya
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'nefudaya_campaigns' );
delete_option( 'nefudaya_showcases' );
delete_option( 'nefudaya_settings' );

delete_post_meta_by_key( '_nefudaya_stamp' );

global $wpdb;

// 走査結果 (nefudaya_targets) とレビュー記事検索 (nefudaya_review_*) の transient.
// キー名が md5 で増えるため LIKE で消す. delete_transient を個別に呼ぶ手段がない.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_nefudaya_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_nefudaya_' ) . '%'
	)
);

if ( is_multisite() ) {
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
			$wpdb->esc_like( '_site_transient_nefudaya_' ) . '%',
			$wpdb->esc_like( '_site_transient_timeout_nefudaya_' ) . '%'
		)
	);
}
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
