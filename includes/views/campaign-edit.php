<?php
/**
 * キャンペーン編集画面 (設計書 §6 画面 B).
 *
 * 入力欄の name はデータ構造にそのまま対応させ、保存側は
 * `Nefudaya_Campaign::sanitize()` を 1 回通すだけにしている.
 *
 * @package Nefudaya
 *
 * @var array $campaign キャンペーン (Nefudaya_Admin::render_edit から).
 * @var bool  $is_new   新規か.
 */

defined( 'ABSPATH' ) || exit;

$nefudaya_tabs = array(
	'basic'    => __( 'Basics', 'nefudaya' ),
	'target'   => __( 'Target', 'nefudaya' ),
	'bar'      => __( 'Bar', 'nefudaya' ),
	'cta'      => __( 'CTA', 'nefudaya' ),
	// セール一覧はここには無い. 2026-09-13 に独立したメニューへ移した
	// (複数のセールの商品を 1 枚に混ぜて並べ替えるため).
	'stamp'    => __( 'Stamp', 'nefudaya' ),
);

if ( Nefudaya_Integration_Kukuriya::is_pro_active() ) {
	$nefudaya_tabs['kukuriya'] = __( 'Product cards', 'nefudaya' );
}

if ( Nefudaya_Integration_Coyomi::is_active() ) {
	$nefudaya_tabs['calendar'] = __( 'Public calendar', 'nefudaya' );
}

$nefudaya_status = Nefudaya_Schedule::status( $campaign['enabled'], $campaign['starts_at'], $campaign['ends_at'] );
?>
<div class="wrap nfy-admin nfy-edit">
	<h1>
		<?php echo $is_new ? esc_html__( 'New campaign', 'nefudaya' ) : esc_html__( 'Edit campaign', 'nefudaya' ); ?>
		<?php if ( ! $is_new ) : ?>
			<span class="nfy-status nfy-status--<?php echo esc_attr( $nefudaya_status ); ?>"><?php echo esc_html( Nefudaya_Schedule::status_label( $nefudaya_status ) ); ?></span>
		<?php endif; ?>
	</h1>

	<?php if ( isset( $nefudaya_tabs['calendar'] ) && ! empty( $campaign['coyomi']['enabled'] ) && '' === $campaign['sale_name'] ) : ?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'This campaign is set to appear in the public calendar, but it has no sale name. Enter one on the Basics tab; until then it is not shown in the calendar.', 'nefudaya' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nfy-form">
		<input type="hidden" name="action" value="nefudaya_save_campaign">
		<input type="hidden" name="nefudaya[id]" value="<?php echo esc_attr( $campaign['id'] ); ?>">
		<?php wp_nonce_field( 'nefudaya_save_campaign' ); ?>

		<nav class="nfy-tabs" role="tablist">
			<?php $nefudaya_first = true; ?>
			<?php foreach ( $nefudaya_tabs as $nefudaya_key => $nefudaya_label ) : ?>
				<button type="button" class="nfy-tab<?php echo $nefudaya_first ? ' is-active' : ''; ?>"
					data-tab="<?php echo esc_attr( $nefudaya_key ); ?>" role="tab">
					<?php echo esc_html( $nefudaya_label ); ?>
				</button>
				<?php $nefudaya_first = false; ?>
			<?php endforeach; ?>
		</nav>

		<!-- ============================== 基本 ============================== -->
		<section class="nfy-panel is-active" data-panel="basic">
			<?php
			Nefudaya_Fields::toggle(
				'nefudaya[enabled]',
				$campaign['enabled'],
				__( 'Enable this campaign', 'nefudaya' ),
				__( 'Nothing is shown while this is off, whatever the period says.', 'nefudaya' )
			);

			Nefudaya_Fields::text(
				'nefudaya[name]',
				$campaign['name'],
				__( 'Campaign name (admin only)', 'nefudaya' ),
				array( 'placeholder' => __( 'Autumn sale, September', 'nefudaya' ) )
			);

			Nefudaya_Fields::datetime(
				'nefudaya[starts_at]',
				$campaign['starts_at'],
				__( 'Starts', 'nefudaya' ),
				__( 'Leave empty for no start limit. Times follow the site timezone.', 'nefudaya' )
			);

			Nefudaya_Fields::datetime(
				'nefudaya[ends_at]',
				$campaign['ends_at'],
				__( 'Ends', 'nefudaya' ),
				__( 'Leave empty for no end limit.', 'nefudaya' )
			);

			Nefudaya_Fields::select(
				'nefudaya[scheme]',
				$campaign['scheme'],
				__( 'Colour scheme', 'nefudaya' ),
				Nefudaya_Schemes::all(),
				array( 'class' => 'nfy-scheme-select' )
			);
			?>

			<p class="nfy-scheme-preview__caption"><?php esc_html_e( 'How this scheme looks', 'nefudaya' ); ?></p>
			<div class="nfy-scheme-preview <?php echo esc_attr( Nefudaya_Schemes::css_class( $campaign['scheme'] ) ); ?>" aria-hidden="true">
				<span class="nfy-scheme-preview__face nfy-scheme-preview__dark">
					<span class="nfy-scheme-preview__label"><?php esc_html_e( 'Bar / CTA', 'nefudaya' ); ?></span>
					<span class="nfy-scheme-preview__chip"></span>
				</span>
				<span class="nfy-scheme-preview__face nfy-scheme-preview__light">
					<span class="nfy-scheme-preview__label"><?php esc_html_e( 'Sale list', 'nefudaya' ); ?></span>
					<span class="nfy-scheme-preview__chip"></span>
				</span>
			</div>

			<h2><?php esc_html_e( 'Shared content', 'nefudaya' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Entered once and reused by every output below.', 'nefudaya' ); ?></p>

			<?php
			Nefudaya_Fields::text(
				'nefudaya[sale_name]',
				$campaign['sale_name'],
				__( 'Sale name (shown to readers)', 'nefudaya' ),
				array( 'placeholder' => __( 'Autumn Big Sale', 'nefudaya' ) )
			);

			Nefudaya_Fields::text(
				'nefudaya[period_text]',
				$campaign['period_text'],
				__( 'Period text', 'nefudaya' ),
				array(
					'placeholder' => __( 'Sept 4 (8pm) – Sept 11 (2am)', 'nefudaya' ),
					'description' => __( 'Free text for display only. The period above is what actually controls visibility.', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[affiliate_url]',
				$campaign['affiliate_url'],
				__( 'Affiliate URL', 'nefudaya' ),
				array(
					'type'  => 'url',
					'class' => 'large-text',
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[max_discount]',
				$campaign['max_discount'],
				__( 'Biggest discount', 'nefudaya' ),
				array( 'placeholder' => __( 'Up to 80% off', 'nefudaya' ) )
			);
			?>

			<h3><?php esc_html_e( 'Coupons', 'nefudaya' ); ?></h3>
			<?php Nefudaya_Rows::coupon_repeater( 'coupons', $campaign['coupons'], __( 'Add coupon', 'nefudaya' ) ); ?>

			<h3><?php esc_html_e( 'More coupons (collapsed behind a link)', 'nefudaya' ); ?></h3>
			<?php Nefudaya_Rows::coupon_repeater( 'extra_coupons', $campaign['extra_coupons'], __( 'Add extra coupon', 'nefudaya' ) ); ?>
		</section>

		<!-- ============================== 対象 ============================== -->
		<section class="nfy-panel" data-panel="target">
			<?php
			Nefudaya_Fields::select(
				'nefudaya[target][type]',
				$campaign['target']['type'],
				__( 'Which posts does this campaign apply to?', 'nefudaya' ),
				Nefudaya_Targeting::type_labels(),
				array( 'class' => 'nfy-target-type' )
			);
			?>

			<div class="nfy-target-fields" data-for="category">
				<?php
				Nefudaya_Fields::text(
					'nefudaya[target][categories]',
					$campaign['target']['categories'],
					__( 'Category slugs', 'nefudaya' ),
					array(
						'class'       => 'large-text',
						'description' => __( 'Comma separated.', 'nefudaya' ),
					)
				);
				?>
			</div>

			<div class="nfy-target-fields" data-for="tag">
				<?php
				Nefudaya_Fields::text(
					'nefudaya[target][tags]',
					$campaign['target']['tags'],
					__( 'Tag slugs', 'nefudaya' ),
					array(
						'class'       => 'large-text',
						'description' => __( 'Comma separated.', 'nefudaya' ),
					)
				);
				?>
			</div>

			<div class="nfy-target-fields" data-for="taxonomy">
				<?php
				Nefudaya_Fields::text( 'nefudaya[target][taxonomy]', $campaign['target']['taxonomy'], __( 'Taxonomy name', 'nefudaya' ) );
				Nefudaya_Fields::text(
					'nefudaya[target][terms]',
					$campaign['target']['terms'],
					__( 'Term slugs', 'nefudaya' ),
					array(
						'class'       => 'large-text',
						'description' => __( 'Comma separated.', 'nefudaya' ),
					)
				);
				?>
			</div>

			<div class="nfy-target-fields" data-for="keyword">
				<?php
				Nefudaya_Fields::text(
					'nefudaya[target][keywords]',
					$campaign['target']['keywords'],
					__( 'Keywords', 'nefudaya' ),
					array(
						'class'       => 'large-text',
						'description' => __( 'Comma separated. Matches the title or the body, ignoring case.', 'nefudaya' ),
					)
				);
				?>
			</div>

			<div class="nfy-target-fields" data-for="post_ids">
				<?php
				Nefudaya_Fields::text(
					'nefudaya[target][post_ids]',
					$campaign['target']['post_ids'],
					__( 'Post IDs', 'nefudaya' ),
					array(
						'class'       => 'large-text',
						'description' => __( 'Comma separated. Useful for pinning a campaign to one sale page.', 'nefudaya' ),
					)
				);
				?>
			</div>
		</section>

		<!-- ============================== バー ============================== -->
		<section class="nfy-panel" data-panel="bar">
			<?php
			Nefudaya_Fields::toggle(
				'nefudaya[bar][enabled]',
				$campaign['bar']['enabled'],
				__( 'Show the notification bar', 'nefudaya' ),
				__( 'One bar per page. When campaigns overlap, the narrower target wins, then the list order.', 'nefudaya' )
			);

			Nefudaya_Fields::text(
				'nefudaya[bar][icon]',
				$campaign['bar']['icon'],
				__( 'Icon', 'nefudaya' ),
				array(
					'class'       => 'small-text',
					'placeholder' => '🎉',
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[bar][text]',
				$campaign['bar']['text'],
				__( 'Main text', 'nefudaya' ),
				array(
					'class'       => 'large-text',
					'placeholder' => __( 'The sale is on now!', 'nefudaya' ),
					'description' => __( 'The bar is not shown while this is empty.', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[bar][sub]',
				$campaign['bar']['sub'],
				__( 'Sub text', 'nefudaya' ),
				array(
					'class'       => 'large-text',
					'description' => __( 'Shown after a separator, with an arrow that points at the CTA.', 'nefudaya' ),
				)
			);
			?>
		</section>

		<!-- ============================== CTA ============================== -->
		<section class="nfy-panel" data-panel="cta">
			<?php
			Nefudaya_Fields::toggle(
				'nefudaya[cta][enabled]',
				$campaign['cta']['enabled'],
				__( 'Show the CTA box', 'nefudaya' )
			);

			Nefudaya_Fields::select(
				'nefudaya[cta][placement]',
				$campaign['cta']['placement'],
				__( 'Where to put it', 'nefudaya' ),
				array(
					'shortcode' => __( 'Only where the shortcode is', 'nefudaya' ),
					'append'    => __( 'At the end of the post body', 'nefudaya' ),
					'prepend'   => __( 'At the start of the post body', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::shortcode( '[nefudaya_cta]' );

			Nefudaya_Fields::text(
				'nefudaya[cta][ribbon_text]',
				$campaign['cta']['ribbon_text'],
				__( 'Ribbon text', 'nefudaya' ),
				array(
					'class'       => 'large-text',
					'description' => __( 'Leave empty to use the sale name.', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[cta][catchphrase]',
				$campaign['cta']['catchphrase'],
				__( 'Catchphrase', 'nefudaya' ),
				array( 'class' => 'large-text' )
			);

			Nefudaya_Fields::textarea(
				'nefudaya[cta][description]',
				$campaign['cta']['description'],
				__( 'Description', 'nefudaya' ),
				array( 'rows' => 4 )
			);

			Nefudaya_Fields::image(
				'nefudaya[cta][banners][0]',
				isset( $campaign['cta']['banners'][0] ) ? $campaign['cta']['banners'][0] : '',
				__( 'Banner 1', 'nefudaya' )
			);

			Nefudaya_Fields::image(
				'nefudaya[cta][banners][1]',
				isset( $campaign['cta']['banners'][1] ) ? $campaign['cta']['banners'][1] : '',
				__( 'Banner 2', 'nefudaya' ),
				__( 'With two banners they cross-fade as a slider.', 'nefudaya' )
			);

			Nefudaya_Fields::text(
				'nefudaya[cta][coupon_heading]',
				$campaign['cta']['coupon_heading'],
				__( 'Coupon heading', 'nefudaya' ),
				array( 'class' => 'large-text' )
			);

			Nefudaya_Fields::text(
				'nefudaya[cta][coupon_subtext]',
				$campaign['cta']['coupon_subtext'],
				__( 'Coupon sub text', 'nefudaya' ),
				array( 'class' => 'large-text' )
			);

			Nefudaya_Fields::text(
				'nefudaya[cta][button_text]',
				$campaign['cta']['button_text'],
				__( 'Button text', 'nefudaya' ),
				array(
					'class'       => 'large-text',
					'description' => __( 'Leave empty to use the sale name.', 'nefudaya' ),
				)
			);
			?>
		</section>

		<!-- ============================== スタンプ ============================== -->
		<section class="nfy-panel" data-panel="stamp">
			<?php
			Nefudaya_Fields::toggle(
				'nefudaya[stamp][enabled]',
				$campaign['stamp']['enabled'],
				__( 'Put a stamp on the featured images', 'nefudaya' ),
				__( 'One stamp per post. A stamp set on the post itself overrides this.', 'nefudaya' )
			);

			Nefudaya_Fields::text(
				'nefudaya[stamp][toptext]',
				$campaign['stamp']['toptext'],
				__( 'Top line', 'nefudaya' ),
				array(
					'placeholder' => __( 'RANKING', 'nefudaya' ),
					'description' => __( 'Only the emblem shapes use this.', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[stamp][text]',
				$campaign['stamp']['text'],
				__( 'Text', 'nefudaya' ),
				array(
					'placeholder' => __( 'SALE', 'nefudaya' ),
					'description' => __( 'The stamp is not shown while this is empty.', 'nefudaya' ),
				)
			);

			Nefudaya_Fields::text( 'nefudaya[stamp][subtext]', $campaign['stamp']['subtext'], __( 'Sub text', 'nefudaya' ) );

			Nefudaya_Fields::select(
				'nefudaya[stamp][style]',
				$campaign['stamp']['style'],
				__( 'Shape', 'nefudaya' ),
				Nefudaya_Campaign::stamp_style_labels()
			);

			Nefudaya_Fields::image(
				'nefudaya[stamp][image]',
				$campaign['stamp']['image'],
				__( 'Image', 'nefudaya' ),
				__( 'Only the "Your own image" shape uses this. PNG with a transparent background works best. It is shown at the same size as the built-in shapes, so the proportions of your file are kept.', 'nefudaya' )
			);

			Nefudaya_Fields::select(
				'nefudaya[stamp][position]',
				$campaign['stamp']['position'],
				__( 'Corner', 'nefudaya' ),
				Nefudaya_Campaign::stamp_positions(),
				array( 'description' => __( 'Many themes put a category label in the top right of list thumbnails, so the left is the safer default.', 'nefudaya' ) )
			);

			Nefudaya_Fields::select(
				'nefudaya[stamp][color]',
				$campaign['stamp']['color'],
				__( 'Colour', 'nefudaya' ),
				Nefudaya_Campaign::stamp_color_labels(),
				array( 'description' => __( 'A hex value such as #c75b39 also works if you type it in.', 'nefudaya' ) )
			);

			// 0 は「全体設定に従う」なので、入力欄では空にして見せる.
			Nefudaya_Fields::text(
				'nefudaya[stamp][scale_pc]',
				$campaign['stamp']['scale_pc'] ? (string) $campaign['stamp']['scale_pc'] : '',
				__( 'Size on desktop (%)', 'nefudaya' ),
				array(
					'type'        => 'number',
					'class'       => 'small-text nfy-size-input',
					'min'         => 50,
					'max'         => 200,
					'placeholder' => (string) Nefudaya_Repository::default_stamp_scale( false ),
					'description' => __( 'Leave empty to follow the site setting.', 'nefudaya' ),
					'data'        => array( 'nfy-inheritable' => '1' ),
				)
			);

			Nefudaya_Fields::text(
				'nefudaya[stamp][scale_sp]',
				$campaign['stamp']['scale_sp'] ? (string) $campaign['stamp']['scale_sp'] : '',
				__( 'Size on mobile (%)', 'nefudaya' ),
				array(
					'type'        => 'number',
					'class'       => 'small-text nfy-size-input',
					'min'         => 50,
					'max'         => 200,
					'placeholder' => (string) Nefudaya_Repository::default_stamp_scale( true ),
					'description' => __( 'Leave empty to follow the site setting.', 'nefudaya' ),
					'data'        => array( 'nfy-inheritable' => '1' ),
				)
			);
			?>
		</section>

		<?php if ( isset( $nefudaya_tabs['kukuriya'] ) ) : ?>
			<!-- ============================== Kukuriya ============================== -->
			<section class="nfy-panel" data-panel="kukuriya">
				<p class="description">
					<?php esc_html_e( 'Kukuriya Pro is active. These values are handed to its product cards so their badges and countdowns follow this campaign period.', 'nefudaya' ); ?>
				</p>
				<?php
				Nefudaya_Fields::text( 'nefudaya[kukuriya][badge_style]', $campaign['kukuriya']['badge_style'], __( 'Badge style', 'nefudaya' ) );
				Nefudaya_Fields::text( 'nefudaya[kukuriya][badge_color]', $campaign['kukuriya']['badge_color'], __( 'Badge colour', 'nefudaya' ) );
				Nefudaya_Fields::checkbox( 'nefudaya[kukuriya][countdown]', $campaign['kukuriya']['countdown'], __( 'Show a countdown', 'nefudaya' ) );
				Nefudaya_Fields::text( 'nefudaya[kukuriya][countdown_style]', $campaign['kukuriya']['countdown_style'], __( 'Countdown style', 'nefudaya' ) );
				Nefudaya_Fields::checkbox( 'nefudaya[kukuriya][countdown_seconds]', $campaign['kukuriya']['countdown_seconds'], __( 'Show seconds when under an hour is left', 'nefudaya' ) );
				Nefudaya_Fields::text( 'nefudaya[kukuriya][countdown_label]', $campaign['kukuriya']['countdown_label'], __( 'Countdown label', 'nefudaya' ) );
				Nefudaya_Fields::text(
					'nefudaya[kukuriya][countdown_within]',
					$campaign['kukuriya']['countdown_within'],
					__( 'Start showing (seconds before the end)', 'nefudaya' ),
					array(
						'type'        => 'number',
						'class'       => 'small-text',
						'description' => __( '0 shows it the whole time. 86400 = last 24 hours, 259200 = last 3 days.', 'nefudaya' ),
					)
				);
				Nefudaya_Fields::text( 'nefudaya[kukuriya][target_store]', $campaign['kukuriya']['target_store'], __( 'Target store', 'nefudaya' ) );
				?>
			</section>
		<?php endif; ?>

		<?php if ( isset( $nefudaya_tabs['calendar'] ) ) : ?>
			<!-- ============================== 公開カレンダー (Coyomi) ============================== -->
			<section class="nfy-panel" data-panel="calendar">
				<p class="description">
					<?php esc_html_e( 'Coyomi is active. Turn this on to mark every day of this campaign in its archive calendar, under the sale name from the Basics tab. Off by default.', 'nefudaya' ); ?>
				</p>
				<?php
				Nefudaya_Fields::toggle( 'nefudaya[coyomi][enabled]', $campaign['coyomi']['enabled'], __( 'Show in the public calendar', 'nefudaya' ) );
				Nefudaya_Fields::text(
					'nefudaya[coyomi][post_id]',
					$campaign['coyomi']['post_id'] > 0 ? $campaign['coyomi']['post_id'] : '',
					__( 'Link to post (ID)', 'nefudaya' ),
					array(
						'type'        => 'number',
						'class'       => 'small-text',
						'min'         => 0,
						'description' => __( 'The days in the calendar link to this post on your site, such as the post with your sale list. Leave it empty for no link. The affiliate link is never used here, because calendar links carry no rel="sponsored".', 'nefudaya' ),
					)
				);

				$nefudaya_link_id   = $campaign['coyomi']['post_id'];
				$nefudaya_link_post = Nefudaya_Integration_Coyomi::linkable_post( $nefudaya_link_id );
				$nefudaya_notes     = array();

				if ( null !== $nefudaya_link_post ) {
					/* translators: %s: post title */
					$nefudaya_notes[] = sprintf( __( 'Links to: %s', 'nefudaya' ), get_the_title( $nefudaya_link_post ) );
				} elseif ( $nefudaya_link_id > 0 && get_post( $nefudaya_link_id ) ) {
					/* translators: %d: post ID */
					$nefudaya_notes[] = sprintf( __( 'Post %d is not published or has a password, so the days are shown without a link.', 'nefudaya' ), $nefudaya_link_id );
				} elseif ( $nefudaya_link_id > 0 ) {
					/* translators: %d: post ID */
					$nefudaya_notes[] = sprintf( __( 'There is no post with the ID %d, so the days are shown without a link.', 'nefudaya' ), $nefudaya_link_id );
				}

				if ( 'post_ids' === $campaign['target']['type'] ) {
					$nefudaya_candidates = array();
					foreach ( array_slice( Nefudaya_Targeting::target_post_ids( $campaign ), 0, 10 ) as $nefudaya_candidate ) {
						$nefudaya_candidates[] = $nefudaya_candidate . ' (' . get_the_title( $nefudaya_candidate ) . ')';
					}
					if ( ! empty( $nefudaya_candidates ) ) {
						/* translators: %s: comma separated list of "ID (title)" */
						$nefudaya_notes[] = sprintf( __( 'Posts on the Target tab: %s', 'nefudaya' ), implode( ', ', $nefudaya_candidates ) );
					}
				}

				if ( ! empty( $campaign['coyomi']['enabled'] ) ) {
					$nefudaya_reasons = array(
						'disabled'  => __( 'The campaign itself is disabled, so nothing is shown.', 'nefudaya' ),
						'no_label'  => __( 'The sale name on the Basics tab is empty, so nothing is shown.', 'nefudaya' ),
						'no_period' => __( 'The campaign needs both a start and an end, with the end after the start. Until then nothing is shown.', 'nefudaya' ),
					);
					foreach ( Nefudaya_Integration_Coyomi::hidden_reasons( $campaign ) as $nefudaya_reason ) {
						$nefudaya_notes[] = $nefudaya_reasons[ $nefudaya_reason ];
					}
				}
				?>
				<?php if ( ! empty( $nefudaya_notes ) ) : ?>
					<ul class="nfy-calendar-notes">
						<?php foreach ( $nefudaya_notes as $nefudaya_note ) : ?>
							<li><?php echo esc_html( $nefudaya_note ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save campaign', 'nefudaya' ); ?></button>
			<a href="<?php echo esc_url( add_query_arg( 'page', 'nefudaya', admin_url( 'admin.php' ) ) ); ?>" class="button">
				<?php esc_html_e( 'Back to the list', 'nefudaya' ); ?>
			</a>
		</p>
	</form>

	<?php
	// リピーターの雛形. JS は <template> を cloneNode して使うので innerHTML を組み立てない.
	?>
	<template id="nfy-tpl-coupon-coupons"><?php Nefudaya_Rows::coupon_row( 'coupons', '__INDEX__', array() ); ?></template>
	<template id="nfy-tpl-coupon-extra_coupons"><?php Nefudaya_Rows::coupon_row( 'extra_coupons', '__INDEX__', array() ); ?></template>
</div>
