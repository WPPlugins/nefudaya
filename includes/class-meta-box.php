<?php
/**
 * 記事単位のスタンプ上書き.
 *
 * 統合元 Sale Stamp のメタボックスを「この記事だけ」の上書きとして残したもの.
 * 優先順位は 記事メタ > キャンペーン (設計書 §3.4).
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 記事編集画面のメタボックス.
 */
class Nefudaya_Meta_Box {

	/**
	 * meta キー.
	 */
	const META_KEY = '_nefudaya_stamp';

	/**
	 * フックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'add' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
	}

	/**
	 * メタボックスを足す.
	 *
	 * @return void
	 */
	public static function add() {
		foreach ( Nefudaya_Repository::post_types() as $post_type ) {
			add_meta_box(
				'nfy-stamp',
				__( 'Sale stamp', 'nefudaya' ),
				array( __CLASS__, 'render' ),
				$post_type,
				// サイドバーだと欄が多すぎて横に溢れる (2026-09-13 に指摘された).
				// 記事の下に置いて、幅に応じて段組みにする.
				'normal',
				'default'
			);
		}
	}

	/**
	 * メタボックスの中身.
	 *
	 * @param WP_Post $post 記事.
	 * @return void
	 */
	public static function render( $post ) {
		$stored = get_post_meta( $post->ID, self::META_KEY, true );
		$has    = is_array( $stored ) && ! empty( $stored );
		$stamp  = Nefudaya_Campaign::stamp( is_array( $stored ) ? $stored : array() );
		$start  = ( is_array( $stored ) && isset( $stored['start'] ) ) ? $stored['start'] : '';
		$end    = ( is_array( $stored ) && isset( $stored['end'] ) ) ? $stored['end'] : '';

		wp_nonce_field( 'nefudaya_save_stamp', 'nefudaya_stamp_nonce' );

		$from_campaign = self::campaign_stamp( $post );

		if ( null !== $from_campaign && ! $has ) {
			?>
			<p class="nfy-meta-notice nfy-meta-full">
				<?php
				printf(
					/* translators: %s: campaign name */
					esc_html__( 'The stamp from the campaign "%s" is showing on this post. Fill this in only if you want to override it.', 'nefudaya' ),
					esc_html( $from_campaign )
				);
				?>
			</p>
			<?php
		}
		?>
		<div class="nfy-meta">
		<p class="nfy-meta-full">
			<input type="hidden" name="nefudaya_stamp[enabled]" value="0">
			<label class="nfy-switch-label">
				<?php Nefudaya_Fields::switch_markup( 'nefudaya_stamp[enabled]', ! empty( $stamp['enabled'] ) ); ?>
				<strong><?php esc_html_e( 'Show a stamp on this post', 'nefudaya' ); ?></strong>
			</label>
		</p>

		<p>
			<label for="nfy-stamp-toptext"><?php esc_html_e( 'Top line', 'nefudaya' ); ?></label><br>
			<input type="text" id="nfy-stamp-toptext" name="nefudaya_stamp[toptext]" value="<?php echo esc_attr( $stamp['toptext'] ); ?>" class="widefat">
			<span class="description"><?php esc_html_e( 'Only the emblem shapes use this.', 'nefudaya' ); ?></span>
		</p>

		<p>
			<label for="nfy-stamp-text"><?php esc_html_e( 'Text', 'nefudaya' ); ?></label><br>
			<input type="text" id="nfy-stamp-text" name="nefudaya_stamp[text]" value="<?php echo esc_attr( $stamp['text'] ); ?>" class="widefat">
		</p>

		<p>
			<label for="nfy-stamp-subtext"><?php esc_html_e( 'Sub text', 'nefudaya' ); ?></label><br>
			<input type="text" id="nfy-stamp-subtext" name="nefudaya_stamp[subtext]" value="<?php echo esc_attr( $stamp['subtext'] ); ?>" class="widefat">
		</p>

		<p>
			<label for="nfy-stamp-style"><?php esc_html_e( 'Shape', 'nefudaya' ); ?></label><br>
			<select id="nfy-stamp-style" name="nefudaya_stamp[style]" class="widefat">
				<?php foreach ( Nefudaya_Campaign::stamp_style_labels() as $nefudaya_style => $nefudaya_label ) : ?>
					<option value="<?php echo esc_attr( $nefudaya_style ); ?>" <?php selected( $stamp['style'], $nefudaya_style ); ?>><?php echo esc_html( $nefudaya_label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p class="nfy-meta-full">
			<label for="nfy-stamp-image"><?php esc_html_e( 'Image', 'nefudaya' ); ?></label><br>
			<span class="nfy-image-row">
				<input type="url" id="nfy-stamp-image" name="nefudaya_stamp[image]" value="<?php echo esc_attr( $stamp['image'] ); ?>" class="widefat nfy-image-url">
				<button type="button" class="button nfy-image-pick"><?php esc_html_e( 'Choose from library', 'nefudaya' ); ?></button>
			</span>
			<span class="description"><?php esc_html_e( 'Only the "Your own image" shape uses this.', 'nefudaya' ); ?></span>
		</p>

		<p>
			<label for="nfy-stamp-position"><?php esc_html_e( 'Corner', 'nefudaya' ); ?></label><br>
			<select id="nfy-stamp-position" name="nefudaya_stamp[position]" class="widefat">
				<?php foreach ( Nefudaya_Campaign::stamp_positions() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $stamp['position'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p>
			<label for="nfy-stamp-color"><?php esc_html_e( 'Colour', 'nefudaya' ); ?></label><br>
			<select id="nfy-stamp-color" name="nefudaya_stamp[color]" class="widefat">
				<?php foreach ( Nefudaya_Campaign::stamp_color_labels() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $stamp['color'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>

		<p>
			<label for="nfy-stamp-start"><?php esc_html_e( 'Starts', 'nefudaya' ); ?></label><br>
			<input type="datetime-local" id="nfy-stamp-start" name="nefudaya_stamp[start]" value="<?php echo esc_attr( $start ); ?>" class="widefat">
		</p>

		<p>
			<label for="nfy-stamp-end"><?php esc_html_e( 'Ends', 'nefudaya' ); ?></label><br>
			<input type="datetime-local" id="nfy-stamp-end" name="nefudaya_stamp[end]" value="<?php echo esc_attr( $end ); ?>" class="widefat">
		</p>

		<p class="nfy-meta-scale">
			<label for="nfy-stamp-scale-pc"><?php esc_html_e( 'Size PC / SP (%)', 'nefudaya' ); ?></label><br>
			<input type="number" id="nfy-stamp-scale-pc" name="nefudaya_stamp[scale_pc]"
				value="<?php echo esc_attr( $stamp['scale_pc'] ? (string) $stamp['scale_pc'] : '' ); ?>"
				placeholder="<?php echo esc_attr( (string) Nefudaya_Repository::default_stamp_scale( false ) ); ?>"
				min="50" max="200" class="small-text nfy-size-input" data-nfy-inheritable="1">
			<input type="number" id="nfy-stamp-scale-sp" name="nefudaya_stamp[scale_sp]"
				value="<?php echo esc_attr( $stamp['scale_sp'] ? (string) $stamp['scale_sp'] : '' ); ?>"
				placeholder="<?php echo esc_attr( (string) Nefudaya_Repository::default_stamp_scale( true ) ); ?>"
				min="50" max="200" class="small-text nfy-size-input" data-nfy-inheritable="1">
			<br><span class="description"><?php esc_html_e( 'Leave empty to follow the site setting.', 'nefudaya' ); ?></span>
		</p>
		</div>
		<?php
	}

	/**
	 * この記事に当たっているキャンペーンのスタンプ名.
	 *
	 * @param WP_Post $post 記事.
	 * @return string|null
	 */
	private static function campaign_stamp( $post ) {
		foreach ( Nefudaya_Repository::matching( $post ) as $campaign ) {
			if ( ! empty( $campaign['stamp']['enabled'] ) && '' !== $campaign['stamp']['text'] ) {
				return $campaign['name'];
			}
		}

		return null;
	}

	/**
	 * 保存.
	 *
	 * @param int     $post_id 記事 ID.
	 * @param WP_Post $post    記事.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! isset( $_POST['nefudaya_stamp_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nefudaya_stamp_nonce'] ) ), 'nefudaya_save_stamp' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! in_array( $post->post_type, Nefudaya_Repository::post_types(), true ) ) {
			return;
		}

		// 欄は文と画像の URL だけ. 欄ごとに洗ってから、Nefudaya_Campaign::stamp() が許可リストで整える.
		$input = array();
		foreach ( array( 'enabled', 'toptext', 'text', 'subtext', 'style', 'position', 'color', 'scale_pc', 'scale_sp', 'start', 'end' ) as $key ) {
			if ( isset( $_POST['nefudaya_stamp'][ $key ] ) ) {
				$input[ $key ] = sanitize_text_field( wp_unslash( $_POST['nefudaya_stamp'][ $key ] ) );
			}
		}
		if ( isset( $_POST['nefudaya_stamp']['image'] ) ) {
			$input['image'] = esc_url_raw( wp_unslash( $_POST['nefudaya_stamp']['image'] ) );
		}
		$stamp = Nefudaya_Campaign::stamp( $input );

		// 何も入っていなければ meta ごと消す (キャンペーン側の指定に戻す).
		if ( empty( $stamp['enabled'] ) && '' === $stamp['text'] ) {
			delete_post_meta( $post_id, self::META_KEY );
			Nefudaya_Targeting::flush_cache();
			return;
		}

		$stamp['start'] = isset( $input['start'] ) && Nefudaya_Schedule::is_valid( $input['start'] ) ? $input['start'] : '';
		$stamp['end']   = isset( $input['end'] ) && Nefudaya_Schedule::is_valid( $input['end'] ) ? $input['end'] : '';

		update_post_meta( $post_id, self::META_KEY, $stamp );
		Nefudaya_Targeting::flush_cache();
	}
}
