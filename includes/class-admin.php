<?php
/**
 * 管理画面.
 *
 * メニューは 1 つ (設計書 §6). 統合元 3 本がそれぞれ持っていた設定画面を
 * 「キャンペーン一覧 / キャンペーン編集 / 設定」の 3 画面にまとめた.
 *
 * 実装は PHP 描画 + 素の JS. 配布サイズと審査面積を抑えるため React は使わない.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 管理画面の組み立て.
 */
class Nefudaya_Admin {

	/**
	 * メニューのスラッグ.
	 */
	const PAGE = 'nefudaya';

	/**
	 * 設定画面のスラッグ.
	 */
	const SETTINGS_PAGE = 'nefudaya-settings';

	/**
	 * 必要な権限.
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * フックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_post_nefudaya_save_campaign', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_nefudaya_delete_campaign', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_nefudaya_duplicate_campaign', array( __CLASS__, 'handle_duplicate' ) );
		add_action( 'admin_post_nefudaya_reorder_campaigns', array( __CLASS__, 'handle_reorder' ) );
		add_action( 'admin_post_nefudaya_save_settings', array( __CLASS__, 'handle_save_settings' ) );
	}

	/**
	 * メニューを足す.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page(
			__( 'Nefudaya', 'nefudaya' ),
			__( 'Nefudaya', 'nefudaya' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-megaphone',
			30
		);

		add_submenu_page(
			self::PAGE,
			__( 'Campaigns', 'nefudaya' ),
			__( 'Campaigns', 'nefudaya' ),
			self::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' )
		);

		add_submenu_page(
			self::PAGE,
			__( 'Settings', 'nefudaya' ),
			__( 'Settings', 'nefudaya' ),
			self::CAPABILITY,
			self::SETTINGS_PAGE,
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * 管理画面のアセット.
	 *
	 * @param string $hook 現在の画面.
	 * @return void
	 */
	public static function enqueue( $hook ) {
		$is_plugin_page = false !== strpos( $hook, self::PAGE );
		$is_post_edit   = in_array( $hook, array( 'post.php', 'post-new.php' ), true );

		if ( ! $is_plugin_page && ! $is_post_edit ) {
			return;
		}

		wp_enqueue_style( 'nefudaya-admin', NEFUDAYA_URL . 'assets/css/admin.css', array(), Nefudaya_Bootstrap::asset_version( 'assets/css/admin.css' ) );

		// 配色プレビューを本物の CSS で見せるため、フロントの CSS も読む.
		if ( $is_plugin_page ) {
			wp_enqueue_style( 'nefudaya-front', NEFUDAYA_URL . 'assets/css/front.css', array(), Nefudaya_Bootstrap::asset_version( 'assets/css/front.css' ) );
		}

		$deps = array();

		if ( $is_plugin_page ) {
			$deps[] = 'jquery-ui-sortable';
		}

		// 商品画像とスタンプ画像をメディアライブラリから選べるようにする.
		// 記事の編集画面にもスタンプ画像の欄があるので、そちらでも読む.
		wp_enqueue_media();

		wp_enqueue_script( 'nefudaya-admin', NEFUDAYA_URL . 'assets/js/admin.js', $deps, Nefudaya_Bootstrap::asset_version( 'assets/js/admin.js' ), true );

		wp_localize_script(
			'nefudaya-admin',
			'nefudayaAdmin',
			array(
				/* translators: %s: item name */
				'confirmDelete'    => __( 'Delete "%s"?', 'nefudaya' ),
				'confirmDeleteRow' => __( 'Delete this row?', 'nefudaya' ),
				'newProduct'       => __( 'New product', 'nefudaya' ),
				'newSection'       => __( 'Section heading', 'nefudaya' ),
				'newCoupon'        => __( 'New coupon', 'nefudaya' ),
				/* translators: %d: number of rows */
				'countFormat'      => __( '(%d rows)', 'nefudaya' ),
				'discountAuto'     => __( '%OFF (auto)', 'nefudaya' ),
				'autoPlaceholder'  => __( 'Auto', 'nefudaya' ),
				'mediaTitle'       => __( 'Select a product image', 'nefudaya' ),
				'mediaButton'      => __( 'Use this image', 'nefudaya' ),
				'followSetting'    => __( 'Follow the setting', 'nefudaya' ),
				'copied'           => __( 'Copied', 'nefudaya' ),
			)
		);
	}

	/**
	 * キャンペーンの画面 (一覧 / 編集).
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nefudaya' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示の切り替えだけ. 更新は admin_post 側で nonce を見る.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';

		if ( 'edit' === $action || 'new' === $action ) {
			self::render_edit();
			return;
		}

		self::render_list();
	}

	// ---- 画面 A: キャンペーン一覧 ----

	/**
	 * 一覧を描く.
	 *
	 * @return void
	 */
	private static function render_list() {
		$campaigns = Nefudaya_Repository::all();
		?>
		<div class="wrap nfy-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Nefudaya campaigns', 'nefudaya' ); ?></h1>
			<a href="<?php echo esc_url( self::page_url( array( 'action' => 'new' ) ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Add new', 'nefudaya' ); ?>
			</a>

			<?php self::notice(); ?>

			<p class="description">
				<?php esc_html_e( 'One campaign feeds all four outputs. Drag rows to change the order — when more than one campaign matches a post, the one nearer the top wins for the bar and the stamp.', 'nefudaya' ); ?>
			</p>

			<?php if ( empty( $campaigns ) ) : ?>
				<div class="nfy-empty">
					<p><?php esc_html_e( 'No campaigns yet.', 'nefudaya' ); ?></p>
					<a href="<?php echo esc_url( self::page_url( array( 'action' => 'new' ) ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Create the first campaign', 'nefudaya' ); ?>
					</a>
				</div>
				<?php
				return;
			endif;
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="nfy-order-form">
				<input type="hidden" name="action" value="nefudaya_reorder_campaigns">
				<?php wp_nonce_field( 'nefudaya_reorder' ); ?>

				<table class="widefat striped nfy-list">
					<thead>
						<tr>
							<th class="nfy-col-handle"></th>
							<th><?php esc_html_e( 'Name', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Status', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Period', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Outputs', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'nefudaya' ); ?></th>
						</tr>
					</thead>
					<tbody id="nfy-campaign-rows">
						<?php foreach ( $campaigns as $campaign ) : ?>
							<?php self::list_row( $campaign ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p class="nfy-order-actions" hidden>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save order', 'nefudaya' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * 一覧の 1 行.
	 *
	 * @param array $campaign キャンペーン.
	 * @return void
	 */
	private static function list_row( $campaign ) {
		$status  = Nefudaya_Schedule::status( $campaign['enabled'], $campaign['starts_at'], $campaign['ends_at'] );
		// セール一覧は 2026-09-13 に独立したので、ここには出ない.
		$outputs = array(
			'bar'   => __( 'Bar', 'nefudaya' ),
			'cta'   => __( 'CTA', 'nefudaya' ),
			'stamp' => __( 'Stamp', 'nefudaya' ),
		);
		$edit    = self::page_url(
			array(
				'action' => 'edit',
				'id'     => $campaign['id'],
			)
		);
		?>
		<tr data-id="<?php echo esc_attr( $campaign['id'] ); ?>">
			<td class="nfy-col-handle"><span class="nfy-handle dashicons dashicons-menu" aria-hidden="true"></span></td>
			<td>
				<input type="hidden" name="ids[]" value="<?php echo esc_attr( $campaign['id'] ); ?>">
				<strong><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( '' !== $campaign['name'] ? $campaign['name'] : __( '(no name)', 'nefudaya' ) ); ?></a></strong>
				<div class="nfy-row-meta"><code><?php echo esc_html( $campaign['id'] ); ?></code></div>
			</td>
			<td><span class="nfy-status nfy-status--<?php echo esc_attr( $status ); ?>"><?php echo esc_html( Nefudaya_Schedule::status_label( $status ) ); ?></span></td>
			<td><?php echo esc_html( self::period_label( $campaign ) ); ?></td>
			<td>
				<?php foreach ( $outputs as $key => $label ) : ?>
					<span class="nfy-chip <?php echo empty( $campaign[ $key ]['enabled'] ) ? 'nfy-chip--off' : 'nfy-chip--on'; ?>">
						<?php echo esc_html( $label ); ?>
					</span>
				<?php endforeach; ?>
			</td>
			<td class="nfy-col-actions">
				<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'nefudaya' ); ?></a>
				<?php echo self::action_link( 'nefudaya_duplicate_campaign', $campaign['id'], __( 'Duplicate', 'nefudaya' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部で escape 済み. ?>
				<?php echo self::action_link( 'nefudaya_delete_campaign', $campaign['id'], __( 'Delete', 'nefudaya' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部で escape 済み. ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * 一覧の操作リンク (nonce つき).
	 *
	 * @param string $action  admin_post のアクション名.
	 * @param string $id      キャンペーン ID.
	 * @param string $label   表示文言.
	 * @param bool   $confirm 確認ダイアログを出すか.
	 * @return string
	 */
	private static function action_link( $action, $id, $label, $confirm = false ) {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => $action,
					'id'     => $id,
				),
				admin_url( 'admin-post.php' )
			),
			$action . '_' . $id
		);

		return sprintf(
			'<a href="%1$s" class="%2$s"%3$s>%4$s</a>',
			esc_url( $url ),
			$confirm ? 'nfy-delete-link' : '',
			$confirm ? ' data-confirm="' . esc_attr( $label ) . '"' : '',
			esc_html( $label )
		);
	}

	/**
	 * 期間の表示文.
	 *
	 * @param array $campaign キャンペーン.
	 * @return string
	 */
	private static function period_label( $campaign ) {
		$starts = str_replace( 'T', ' ', $campaign['starts_at'] );
		$ends   = str_replace( 'T', ' ', $campaign['ends_at'] );

		if ( '' === $starts && '' === $ends ) {
			return __( 'No limit', 'nefudaya' );
		}

		if ( '' === $ends ) {
			/* translators: %s: start date/time */
			return sprintf( __( 'From %s', 'nefudaya' ), $starts );
		}

		if ( '' === $starts ) {
			/* translators: %s: end date/time */
			return sprintf( __( 'Until %s', 'nefudaya' ), $ends );
		}

		/* translators: 1: start date/time, 2: end date/time */
		return sprintf( __( '%1$s – %2$s', 'nefudaya' ), $starts, $ends );
	}

	// ---- 画面 C: 設定 ----

	/**
	 * 設定画面.
	 *
	 * @return void
	 */
	public static function render_settings() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'nefudaya' ) );
		}

		$settings   = Nefudaya_Repository::settings();
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		?>
		<div class="wrap nfy-admin">
			<h1><?php esc_html_e( 'Nefudaya settings', 'nefudaya' ); ?></h1>

			<?php self::notice(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nefudaya_save_settings">
				<?php wp_nonce_field( 'nefudaya_save_settings' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="nfy-thumb-selectors"><?php esc_html_e( 'Thumbnail selectors', 'nefudaya' ); ?></label></th>
						<td>
							<textarea id="nfy-thumb-selectors" name="nefudaya_settings[thumb_selectors]" rows="6" class="large-text code"><?php echo esc_textarea( implode( "\n", $settings['thumb_selectors'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One CSS selector per line. Stamps are placed inside the first element that matches. Leave empty to restore the defaults.', 'nefudaya' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Where to show stamps', 'nefudaya' ); ?></th>
						<td>
							<fieldset>
								<div class="nfy-switch-list">
								<?php foreach ( Nefudaya_Repository::place_labels() as $nefudaya_place => $nefudaya_label ) : ?>
									<label class="nfy-switch-label">
										<?php Nefudaya_Fields::switch_markup( 'nefudaya_settings[stamp_places][' . $nefudaya_place . ']', ! empty( $settings['stamp_places'][ $nefudaya_place ] ) ); ?>
										<span class="nfy-switch-label__text"><?php echo esc_html( $nefudaya_label ); ?></span>
									</label>
								<?php endforeach; ?>
								</div>
							</fieldset>
							<p class="description"><?php esc_html_e( 'The same post can appear in several places on one page. Turn off the ones you do not want a stamp on.', 'nefudaya' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nfy-stamp-scale-pc"><?php esc_html_e( 'Default stamp size', 'nefudaya' ); ?></label></th>
						<td>
							<label for="nfy-stamp-scale-pc"><?php esc_html_e( 'Desktop', 'nefudaya' ); ?></label>
							<input type="number" id="nfy-stamp-scale-pc" name="nefudaya_settings[stamp_scale_pc]"
								value="<?php echo esc_attr( (string) $settings['stamp_scale_pc'] ); ?>"
								min="50" max="200" class="small-text nfy-size-input">
							&nbsp;
							<label for="nfy-stamp-scale-sp"><?php esc_html_e( 'Mobile', 'nefudaya' ); ?></label>
							<input type="number" id="nfy-stamp-scale-sp" name="nefudaya_settings[stamp_scale_sp]"
								value="<?php echo esc_attr( (string) $settings['stamp_scale_sp'] ); ?>"
								min="50" max="200" class="small-text nfy-size-input">
							<p class="description"><?php esc_html_e( 'Used when a campaign or a post leaves the size empty. 50 to 200 percent.', 'nefudaya' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types', 'nefudaya' ); ?></th>
						<td>
							<fieldset>
								<div class="nfy-switch-list">
								<?php foreach ( $post_types as $post_type ) : ?>
									<label class="nfy-switch-label">
										<?php Nefudaya_Fields::switch_markup( 'nefudaya_settings[post_types][]', in_array( $post_type->name, $settings['post_types'], true ), '', $post_type->name ); ?>
										<span class="nfy-switch-label__text"><?php echo esc_html( $post_type->label ); ?></span>
									</label>
								<?php endforeach; ?>
								</div>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Which post types campaigns can target.', 'nefudaya' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="nfy-scan-limit"><?php esc_html_e( 'Scan limit', 'nefudaya' ); ?></label></th>
						<td>
							<input type="number" id="nfy-scan-limit" name="nefudaya_settings[scan_limit]" min="10" max="500"
								value="<?php echo esc_attr( (string) $settings['scan_limit'] ); ?>" class="small-text">
							<p class="description"><?php esc_html_e( 'How many posts to look through when working out where stamps go. Higher values cost more on the first load after a change; the result is cached for an hour.', 'nefudaya' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	// ---- 保存処理 ----

	/**
	 * キャンペーンの保存.
	 *
	 * @return void
	 */
	public static function handle_save() {
		self::guard( 'nefudaya_save_campaign' );

		// nonce は直前の guard() で検証済み. 値は Nefudaya_Campaign::sanitize() が許可リストで洗うので、ここでは生の配列のまま渡す.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing
		$input = isset( $_POST['nefudaya'] ) ? wp_unslash( $_POST['nefudaya'] ) : array();
		$saved = Nefudaya_Repository::save( $input );

		self::redirect(
			array(
				'action'  => 'edit',
				'id'      => $saved['id'],
				'message' => 'saved',
			)
		);
	}

	/**
	 * キャンペーンの削除.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		$id = self::requested_id();
		self::guard( 'nefudaya_delete_campaign_' . $id, 'GET' );

		Nefudaya_Repository::delete( $id );

		self::redirect( array( 'message' => 'deleted' ) );
	}

	/**
	 * キャンペーンの複製.
	 *
	 * @return void
	 */
	public static function handle_duplicate() {
		$id = self::requested_id();
		self::guard( 'nefudaya_duplicate_campaign_' . $id, 'GET' );

		$campaign = Nefudaya_Repository::find( $id );

		if ( null === $campaign ) {
			self::redirect( array( 'message' => 'missing' ) );
		}

		$campaign['id']      = '';
		$campaign['enabled'] = 0;
		/* translators: %s: original campaign name */
		$campaign['name'] = sprintf( __( '%s (copy)', 'nefudaya' ), $campaign['name'] );

		$saved = Nefudaya_Repository::save( $campaign );

		self::redirect(
			array(
				'action'  => 'edit',
				'id'      => $saved['id'],
				'message' => 'duplicated',
			)
		);
	}

	/**
	 * 並び順の保存.
	 *
	 * @return void
	 */
	public static function handle_reorder() {
		self::guard( 'nefudaya_reorder' );

		$ids = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- 直前の guard() で検証済み.
		if ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- 同上.
			$ids = array_map( 'sanitize_key', wp_unslash( $_POST['ids'] ) );
		}

		Nefudaya_Repository::reorder( $ids );

		self::redirect( array( 'message' => 'reordered' ) );
	}

	/**
	 * 設定の保存.
	 *
	 * @return void
	 */
	public static function handle_save_settings() {
		self::guard( 'nefudaya_save_settings' );

		// nonce は直前の guard() で検証済み. 値は save_settings() が型と範囲を整える.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing
		$input = isset( $_POST['nefudaya_settings'] ) ? wp_unslash( $_POST['nefudaya_settings'] ) : array();

		Nefudaya_Repository::save_settings( $input );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::SETTINGS_PAGE,
					'message' => 'saved',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	// ---- 共通処理 ----

	/**
	 * 権限と nonce を見る.
	 *
	 * @param string $nonce_action nonce のアクション名.
	 * @param string $method       'POST' または 'GET'.
	 * @return void
	 */
	private static function guard( $nonce_action, $method = 'POST' ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'nefudaya' ) );
		}

		if ( 'GET' === $method ) {
			check_admin_referer( $nonce_action );
			return;
		}

		check_admin_referer( $nonce_action );
	}

	/**
	 * リクエストされたキャンペーン ID.
	 *
	 * @return string
	 */
	private static function requested_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 呼び出し元が直後に guard() で検証する.
		return isset( $_REQUEST['id'] ) ? sanitize_key( wp_unslash( $_REQUEST['id'] ) ) : '';
	}

	/**
	 * プラグイン画面の URL.
	 *
	 * @param array $args クエリ引数.
	 * @return string
	 */
	private static function page_url( $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => self::PAGE ), $args ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * 一覧へ戻す.
	 *
	 * @param array $args クエリ引数.
	 * @return void
	 */
	private static function redirect( $args ) {
		wp_safe_redirect( self::page_url( $args ) );
		exit;
	}

	/**
	 * 保存結果の通知.
	 *
	 * @return void
	 */
	private static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示だけ.
		$message = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';

		$messages = array(
			'saved'      => array( 'success', __( 'Saved.', 'nefudaya' ) ),
			'deleted'    => array( 'success', __( 'Campaign deleted.', 'nefudaya' ) ),
			'duplicated' => array( 'success', __( 'Campaign duplicated. It starts disabled — turn it on when you are ready.', 'nefudaya' ) ),
			'reordered'  => array( 'success', __( 'Order saved.', 'nefudaya' ) ),
			'missing'    => array( 'error', __( 'That campaign no longer exists.', 'nefudaya' ) ),
		);

		if ( ! isset( $messages[ $message ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $message ][0] ),
			esc_html( $messages[ $message ][1] )
		);
	}

	// ---- 画面 B: キャンペーン編集 ----

	/**
	 * 編集画面.
	 *
	 * @return void
	 */
	private static function render_edit() {
		$id       = self::requested_id();
		$campaign = '' !== $id ? Nefudaya_Repository::find( $id ) : null;
		$is_new   = null === $campaign;

		if ( $is_new ) {
			$campaign = Nefudaya_Campaign::defaults();
		}

		require NEFUDAYA_DIR . 'includes/views/campaign-edit.php';
	}
}
