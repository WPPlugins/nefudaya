<?php
/**
 * セール一覧の編集画面.
 *
 * 入力欄の name はデータ構造にそのまま対応させ、保存側は
 * `Nefudaya_Showcase::sanitize()` を 1 回通すだけにしている.
 *
 * タブは持たない. キャンペーンと違って出力が 1 つしかないので、
 * 設定 → 行、の 1 本道で足りる.
 *
 * @package Nefudaya
 *
 * @var array $showcase セール一覧 (Nefudaya_Admin_Showcases::render_edit から).
 * @var bool  $is_new   新規か.
 */

defined( 'ABSPATH' ) || exit;

?>
<div class="wrap nfy-admin nfy-edit">
	<h1><?php echo $is_new ? esc_html__( 'New sale list', 'nefudaya' ) : esc_html__( 'Edit sale list', 'nefudaya' ); ?></h1>

	<?php Nefudaya_Admin_Showcases::notice(); ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nfy-form">
		<input type="hidden" name="action" value="nefudaya_save_showcase">
		<input type="hidden" name="nefudaya[id]" value="<?php echo esc_attr( $showcase['id'] ); ?>">
		<?php wp_nonce_field( 'nefudaya_save_showcase' ); ?>

		<section class="nfy-panel is-active" data-panel="showcase">
			<?php
			Nefudaya_Fields::text(
				'nefudaya[name]',
				$showcase['name'],
				__( 'Name (for you)', 'nefudaya' ),
				array(
					'class'       => 'large-text',
					'description' => __( 'Only shown here, to tell your lists apart.', 'nefudaya' ),
				)
			);
			?>

			<?php if ( ! $is_new ) : ?>
				<div class="nfy-field">
					<span class="nfy-field__label"><?php esc_html_e( 'Shortcode', 'nefudaya' ); ?></span>
					<?php Nefudaya_Fields::shortcode( '[nefudaya_showcase id="' . $showcase['id'] . '"]' ); ?>
					<p class="description">
						<?php esc_html_e( 'Put this in a post or page. A bare [nefudaya_showcase] shows whichever list is at the top of the list screen.', 'nefudaya' ); ?>
					</p>
				</div>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'The shortcode appears here once you save.', 'nefudaya' ); ?></p>
			<?php endif; ?>

			<?php
			Nefudaya_Fields::text(
				'nefudaya[title]',
				$showcase['title'],
				__( 'Title (shown to readers)', 'nefudaya' ),
				array(
					'class'       => 'large-text',
					'description' => __( 'Leave empty to show no heading above the list.', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::textarea(
				'nefudaya[intro]',
				$showcase['intro'],
				__( 'Introduction', 'nefudaya' ),
				array( 'rows' => 4 )
			);

			Nefudaya_Fields::select(
				'nefudaya[scheme]',
				$showcase['scheme'],
				__( 'Colour scheme', 'nefudaya' ),
				Nefudaya_Schemes::all(),
				array( 'class' => 'nfy-scheme-select' )
			);
			?>

			<p class="nfy-scheme-preview__caption"><?php esc_html_e( 'How this scheme looks', 'nefudaya' ); ?></p>
			<div class="nfy-scheme-preview <?php echo esc_attr( Nefudaya_Schemes::css_class( $showcase['scheme'] ) ); ?>" aria-hidden="true">
				<span class="nfy-scheme-preview__face nfy-scheme-preview__dark">
					<span class="nfy-scheme-preview__label"><?php esc_html_e( 'Bar / CTA', 'nefudaya' ); ?></span>
					<span class="nfy-scheme-preview__chip"></span>
				</span>
				<span class="nfy-scheme-preview__face nfy-scheme-preview__light">
					<span class="nfy-scheme-preview__label"><?php esc_html_e( 'Sale list', 'nefudaya' ); ?></span>
					<span class="nfy-scheme-preview__chip"></span>
				</span>
			</div>

			<?php
			Nefudaya_Fields::checkbox(
				'nefudaya[hide_from_list]',
				$showcase['hide_from_list'],
				__( 'Keep the page holding this list out of the post archive', 'nefudaya' )
			);
			?>

			<h2>
				<?php esc_html_e( 'Rows', 'nefudaya' ); ?>
				<span class="nfy-item-count"></span>
			</h2>
			<p class="description">
				<?php esc_html_e( 'Products from different sales can sit side by side here. Drag rows to change the order. A section heading applies its colour scheme to every product below it, until the next heading.', 'nefudaya' ); ?>
			</p>

			<div id="nfy-items">
			<?php
			foreach ( $showcase['items'] as $nefudaya_index => $nefudaya_item ) {
				Nefudaya_Rows::item_panel( $nefudaya_index, $nefudaya_item );
			}
			?>
			</div>

			<p class="nfy-repeater-actions">
				<button type="button" class="button" id="nfy-add-product"><?php esc_html_e( '+ Product', 'nefudaya' ); ?></button>
				<button type="button" class="button" id="nfy-add-section"><?php esc_html_e( '+ Section heading', 'nefudaya' ); ?></button>
			</p>
		</section>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save sale list', 'nefudaya' ); ?></button>
			<a href="<?php echo esc_url( Nefudaya_Admin_Showcases::page_url() ); ?>" class="button">
				<?php esc_html_e( 'Back to the list', 'nefudaya' ); ?>
			</a>
		</p>
	</form>

	<?php
	// リピーターの雛形. JS は <template> を cloneNode して使うので innerHTML を組み立てない.
	?>
	<template id="nfy-tpl-product"><?php Nefudaya_Rows::item_panel( '__INDEX__', array( 'type' => 'product' ) ); ?></template>
	<template id="nfy-tpl-section"><?php Nefudaya_Rows::item_panel( '__INDEX__', array( 'type' => 'section' ) ); ?></template>
</div>
