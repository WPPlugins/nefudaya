<?php
/**
 * 編集画面のくり返し部分.
 *
 * `__INDEX__` を入れて呼ぶと `<template>` 用の雛形になる. JS は雛形を
 * cloneNode してから name 属性の `__INDEX__` を差し替えるだけで、
 * HTML を文字列で組み立てない (2026-07-18 の修正方針).
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 一覧の行とクーポンの行を描く.
 */
class Nefudaya_Rows {

	/**
	 * クーポン 1 行.
	 *
	 * @param string     $group  `coupons` か `extra_coupons`.
	 * @param int|string $index  並び順、または `__INDEX__`.
	 * @param array      $coupon `{ code, label, note }`.
	 * @return void
	 */
	public static function coupon_row( $group, $index, $coupon ) {
		$coupon = array_merge(
			array(
				'code'  => '',
				'label' => '',
				'note'  => '',
			),
			$coupon
		);
		$base   = 'nefudaya[' . $group . '][' . $index . ']';
		?>
		<div class="nfy-coupon-row">
			<span class="nfy-handle dashicons dashicons-menu" aria-hidden="true"></span>
			<input type="text" name="<?php echo esc_attr( $base ); ?>[code]"
				value="<?php echo esc_attr( $coupon['code'] ); ?>"
				placeholder="<?php esc_attr_e( 'Code (optional)', 'nefudaya' ); ?>" class="nfy-coupon-code-input">
			<input type="text" name="<?php echo esc_attr( $base ); ?>[label]"
				value="<?php echo esc_attr( $coupon['label'] ); ?>"
				placeholder="<?php esc_attr_e( 'Discount', 'nefudaya' ); ?>">
			<input type="text" name="<?php echo esc_attr( $base ); ?>[note]"
				value="<?php echo esc_attr( $coupon['note'] ); ?>"
				placeholder="<?php esc_attr_e( 'Conditions', 'nefudaya' ); ?>" class="regular-text">
			<button type="button" class="button-link nfy-row-remove" aria-label="<?php esc_attr_e( 'Remove', 'nefudaya' ); ?>">&times;</button>
		</div>
		<?php
	}

	/**
	 * クーポンのくり返し.
	 *
	 * @param string $group   `coupons` か `extra_coupons`.
	 * @param array  $coupons 現在の値.
	 * @param string $label   追加ボタンの文言.
	 * @return void
	 */
	public static function coupon_repeater( $group, $coupons, $label ) {
		?>
		<div class="nfy-repeater nfy-coupons" data-group="<?php echo esc_attr( $group ); ?>">
			<div class="nfy-repeater__rows">
			<?php
			foreach ( $coupons as $index => $coupon ) {
				self::coupon_row( $group, $index, $coupon );
			}
			?>
			</div>
			<button type="button" class="button nfy-add-coupon"><?php echo esc_html( $label ); ?></button>
		</div>
		<?php
	}

	/**
	 * 一覧の行 (商品またはセクション見出し).
	 *
	 * @param int|string $index 並び順、または `__INDEX__`.
	 * @param array      $item  行.
	 * @return void
	 */
	public static function item_panel( $index, $item ) {
		$is_section = isset( $item['type'] ) && 'section' === $item['type'];
		// セール一覧はキャンペーンから独立したので、name の頭に `showcase` を挟まない.
		$base       = 'nefudaya[items][' . $index . ']';
		$name       = isset( $item['name'] ) ? $item['name'] : '';
		$title      = '' !== $name ? $name : ( $is_section ? __( 'Section heading', 'nefudaya' ) : __( 'New product', 'nefudaya' ) );

		$get = static function ( $key ) use ( $item ) {
			return isset( $item[ $key ] ) ? $item[ $key ] : '';
		};
		?>
		<div class="nfy-item-panel<?php echo $is_section ? ' nfy-item-panel--section' : ''; ?>" data-index="<?php echo esc_attr( (string) $index ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $base ); ?>[type]" value="<?php echo $is_section ? 'section' : 'product'; ?>">

			<div class="nfy-item-header">
				<span class="nfy-handle dashicons dashicons-menu" aria-hidden="true"></span>
				<span class="nfy-item-kind"><?php echo $is_section ? esc_html__( 'Section', 'nefudaya' ) : esc_html__( 'Product', 'nefudaya' ); ?></span>
				<span class="nfy-item-title"><?php echo esc_html( $title ); ?></span>
				<button type="button" class="button-link nfy-item-remove" aria-label="<?php esc_attr_e( 'Remove', 'nefudaya' ); ?>">&times;</button>
			</div>

			<div class="nfy-item-body">
				<?php
				Nefudaya_Fields::text(
					$base . '[name]',
					$name,
					$is_section ? __( 'Heading', 'nefudaya' ) : __( 'Product name', 'nefudaya' ),
					array(
						'class'       => 'large-text nfy-name-input',
						'description' => __( 'A row with no name is dropped when you save.', 'nefudaya' ),
					)
				);

				if ( $is_section ) {
					Nefudaya_Fields::text( $base . '[description]', $get( 'description' ), __( 'Description', 'nefudaya' ), array( 'class' => 'large-text' ) );

					$nefudaya_scheme_options = array_merge(
						array( '' => __( '— Same as the list —', 'nefudaya' ) ),
						Nefudaya_Schemes::all()
					);
					Nefudaya_Fields::select( $base . '[scheme]', $get( 'scheme' ), __( 'Colour scheme for this section', 'nefudaya' ), $nefudaya_scheme_options );
				} else {
					Nefudaya_Fields::image( $base . '[image]', $get( 'image' ), __( 'Product image', 'nefudaya' ), __( 'An external URL is hotlinked as-is. Pick from the library to use your own image instead.', 'nefudaya' ) );

					echo '<div class="nfy-field-row">';
					Nefudaya_Fields::text( $base . '[price_original]', $get( 'price_original' ), __( 'Normal price', 'nefudaya' ), array( 'class' => 'nfy-price-orig' ) );
					Nefudaya_Fields::text( $base . '[price_sale]', $get( 'price_sale' ), __( 'Sale price', 'nefudaya' ), array( 'class' => 'nfy-price-sale' ) );
					Nefudaya_Fields::text(
						$base . '[discount]',
						$get( 'discount' ),
						__( 'Discount', 'nefudaya' ),
						array(
							'class'       => 'nfy-discount',
							'placeholder' => __( 'Auto', 'nefudaya' ),
						)
					);
					echo '</div>';

					Nefudaya_Fields::text(
						$base . '[affiliate_url]',
						$get( 'affiliate_url' ),
						__( 'Affiliate URL', 'nefudaya' ),
						array(
							'type' => 'url',
							'class' => 'large-text',
						)
					);
					Nefudaya_Fields::text( $base . '[coupon]', $get( 'coupon' ), __( 'Coupon code', 'nefudaya' ) );

					echo '<div class="nfy-field-row">';
					Nefudaya_Fields::text( $base . '[category]', $get( 'category' ), __( 'Category tag', 'nefudaya' ) );
					Nefudaya_Fields::text( $base . '[store]', $get( 'store' ), __( 'Store', 'nefudaya' ) );
					Nefudaya_Fields::select( $base . '[stock_status]', $get( 'stock_status' ), __( 'Stock', 'nefudaya' ), Nefudaya_Campaign::stock_statuses() );
					echo '</div>';

					Nefudaya_Fields::text( $base . '[stock_limit]', $get( 'stock_limit' ), __( 'Stock note', 'nefudaya' ) );
					Nefudaya_Fields::text( $base . '[description]', $get( 'description' ), __( 'Short description', 'nefudaya' ), array( 'class' => 'large-text' ) );
					Nefudaya_Fields::textarea( $base . '[description_long]', $get( 'description_long' ), __( 'Long description (behind a toggle)', 'nefudaya' ) );
					Nefudaya_Fields::text(
						$base . '[review_url]',
						$get( 'review_url' ),
						__( 'Review article URL', 'nefudaya' ),
						array(
							'type'        => 'url',
							'class'       => 'large-text',
							'description' => __( 'Leave empty and a matching post on this site is looked up by product name.', 'nefudaya' ),
						)
					);
					Nefudaya_Fields::checkbox( $base . '[review_auto_off]', $get( 'review_auto_off' ), __( 'Do not show a review link for this row', 'nefudaya' ) );

					if ( Nefudaya_Integration_Kukuriya::is_active() ) {
						Nefudaya_Fields::text(
							$base . '[kukuriya_product_id]',
							$get( 'kukuriya_product_id' ),
							__( 'Kukuriya product ID', 'nefudaya' ),
							array(
								'type'        => 'number',
								'class'       => 'small-text',
								'description' => __( 'Fills in any blanks above from that product. Anything you type here wins.', 'nefudaya' ),
							)
						);
					}
				}

				echo '<div class="nfy-field-row">';
				Nefudaya_Fields::datetime( $base . '[period_start]', $get( 'period_start' ), __( 'Row starts', 'nefudaya' ) );
				Nefudaya_Fields::datetime( $base . '[period_end]', $get( 'period_end' ), __( 'Row ends', 'nefudaya' ) );
				echo '</div>';
				?>
			</div>
		</div>
		<?php
	}
}
