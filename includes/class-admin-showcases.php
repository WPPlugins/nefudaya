<?php
/**
 * セール一覧の管理画面.
 *
 * キャンペーンとは別のメニューにしてある (2026-09-13).
 * セール一覧は「複数のセールの商品が混ざった 1 枚のページ」を作るための機能で、
 * 中身の並べ替えが要になる。キャンペーンの中に置くと、セールをまたいで
 * 並べ替える手立てが無くなる (キャンペーンごとに別の箱になってしまう)。
 *
 * 画面の作りはキャンペーン側と揃えてある (一覧 → 編集、行はドラッグで並べ替え).
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * セール一覧の画面と保存処理.
 */
class Nefudaya_Admin_Showcases {

	/**
	 * メニューのスラッグ.
	 *
	 * 🔴 `nefudaya` で始める. 管理画面のアセットは
	 * `Nefudaya_Admin::enqueue()` が `strpos( $hook, 'nefudaya' )` で判定している.
	 */
	const PAGE = 'nefudaya-showcases';

	/**
	 * フックを登録する.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 11 );
		add_action( 'admin_post_nefudaya_save_showcase', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_nefudaya_delete_showcase', array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_post_nefudaya_duplicate_showcase', array( __CLASS__, 'handle_duplicate' ) );
		add_action( 'admin_post_nefudaya_reorder_showcases', array( __CLASS__, 'handle_reorder' ) );
	}

	/**
	 * メニューを足す.
	 *
	 * キャンペーンと設定の間に入れる (出力の並び順に合わせる).
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page(
			Nefudaya_Admin::PAGE,
			__( 'Sale lists', 'nefudaya' ),
			__( 'Sale lists', 'nefudaya' ),
			Nefudaya_Admin::CAPABILITY,
			self::PAGE,
			array( __CLASS__, 'render' ),
			1
		);
	}

	/**
	 * 画面の振り分け.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Nefudaya_Admin::CAPABILITY ) ) {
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

	// ---- 一覧 ----

	/**
	 * セール一覧の一覧を描く.
	 *
	 * @return void
	 */
	private static function render_list() {
		$showcases = Nefudaya_Showcases::all();
		?>
		<div class="wrap nfy-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Nefudaya sale lists', 'nefudaya' ); ?></h1>
			<a href="<?php echo esc_url( self::page_url( array( 'action' => 'new' ) ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Add new', 'nefudaya' ); ?>
			</a>

			<?php self::notice(); ?>

			<p class="description">
				<?php esc_html_e( 'A sale list is one page of products. Products from several campaigns can be mixed in one list and reordered freely. Put the shortcode in a post or page to show it.', 'nefudaya' ); ?>
			</p>

			<?php if ( empty( $showcases ) ) : ?>
				<div class="nfy-empty">
					<p><?php esc_html_e( 'No sale lists yet.', 'nefudaya' ); ?></p>
					<a href="<?php echo esc_url( self::page_url( array( 'action' => 'new' ) ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Create the first sale list', 'nefudaya' ); ?>
					</a>
				</div>
				<?php
				return;
			endif;
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="nfy-order-form">
				<input type="hidden" name="action" value="nefudaya_reorder_showcases">
				<?php wp_nonce_field( 'nefudaya_reorder_showcases' ); ?>

				<table class="widefat striped nfy-list">
					<thead>
						<tr>
							<th class="nfy-col-handle"></th>
							<th><?php esc_html_e( 'Name', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Rows', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Shortcode', 'nefudaya' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'nefudaya' ); ?></th>
						</tr>
					</thead>
					<tbody id="nfy-campaign-rows">
						<?php foreach ( $showcases as $nefudaya_index => $showcase ) : ?>
							<?php self::list_row( $showcase, 0 === $nefudaya_index ); ?>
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
	 * @param array $showcase  セール一覧.
	 * @param bool  $is_first  先頭か (id なしのショートコードが出す 1 本).
	 * @return void
	 */
	private static function list_row( $showcase, $is_first ) {
		$edit = self::page_url(
			array(
				'action' => 'edit',
				'id'     => $showcase['id'],
			)
		);

		$products = 0;
		$sections = 0;

		foreach ( $showcase['items'] as $item ) {
			if ( 'section' === $item['type'] ) {
				$sections++;
				continue;
			}

			$products++;
		}
		?>
		<tr data-id="<?php echo esc_attr( $showcase['id'] ); ?>">
			<td class="nfy-col-handle"><span class="nfy-handle dashicons dashicons-menu" aria-hidden="true"></span></td>
			<td>
				<input type="hidden" name="ids[]" value="<?php echo esc_attr( $showcase['id'] ); ?>">
				<strong><a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( Nefudaya_Showcase::label( $showcase ) ); ?></a></strong>
				<?php if ( $is_first ) : ?>
					<span class="nfy-chip nfy-chip--on"><?php esc_html_e( 'Default', 'nefudaya' ); ?></span>
				<?php endif; ?>
				<div class="nfy-row-meta"><code><?php echo esc_html( $showcase['id'] ); ?></code></div>
			</td>
			<td>
				<?php
				printf(
					/* translators: 1: number of products, 2: number of section headings */
					esc_html__( '%1$d products / %2$d headings', 'nefudaya' ),
					(int) $products,
					(int) $sections
				);
				?>
			</td>
			<td><?php Nefudaya_Fields::shortcode( '[nefudaya_showcase id="' . $showcase['id'] . '"]' ); ?></td>
			<td class="nfy-col-actions">
				<a href="<?php echo esc_url( $edit ); ?>"><?php esc_html_e( 'Edit', 'nefudaya' ); ?></a>
				<?php echo self::action_link( 'nefudaya_duplicate_showcase', $showcase['id'], __( 'Duplicate', 'nefudaya' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部で escape 済み. ?>
				<?php echo self::action_link( 'nefudaya_delete_showcase', $showcase['id'], __( 'Delete', 'nefudaya' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 内部で escape 済み. ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * 操作リンク (nonce つき).
	 *
	 * @param string $action  admin_post のアクション名.
	 * @param string $id      セール一覧の ID.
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

	// ---- 編集 ----

	/**
	 * 編集画面.
	 *
	 * @return void
	 */
	private static function render_edit() {
		$id       = self::requested_id();
		$showcase = '' !== $id ? Nefudaya_Showcases::find( $id ) : null;
		$is_new   = null === $showcase;

		if ( $is_new ) {
			$showcase = Nefudaya_Showcase::defaults();
		}

		require NEFUDAYA_DIR . 'includes/views/showcase-edit.php';
	}

	// ---- 保存処理 ----

	/**
	 * 保存.
	 *
	 * @return void
	 */
	public static function handle_save() {
		self::guard( 'nefudaya_save_showcase' );

		// nonce は直前の guard() で検証済み. 値は Nefudaya_Showcase::sanitize() が許可リストで洗う.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.NonceVerification.Missing
		$input = isset( $_POST['nefudaya'] ) ? wp_unslash( $_POST['nefudaya'] ) : array();
		$saved = Nefudaya_Showcases::save( $input );

		self::redirect(
			array(
				'action'  => 'edit',
				'id'      => $saved['id'],
				'message' => 'saved',
			)
		);
	}

	/**
	 * 削除.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		$id = self::requested_id();
		self::guard( 'nefudaya_delete_showcase_' . $id );

		Nefudaya_Showcases::delete( $id );

		self::redirect( array( 'message' => 'deleted' ) );
	}

	/**
	 * 複製.
	 *
	 * @return void
	 */
	public static function handle_duplicate() {
		$id = self::requested_id();
		self::guard( 'nefudaya_duplicate_showcase_' . $id );

		$showcase = Nefudaya_Showcases::find( $id );

		if ( null === $showcase ) {
			self::redirect( array( 'message' => 'missing' ) );
		}

		$showcase['id'] = '';
		/* translators: %s: original sale list name */
		$showcase['name'] = sprintf( __( '%s (copy)', 'nefudaya' ), Nefudaya_Showcase::label( $showcase ) );

		$saved = Nefudaya_Showcases::save( $showcase );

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
		self::guard( 'nefudaya_reorder_showcases' );

		$ids = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- 直前の guard() で検証済み.
		if ( isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- 同上.
			$ids = array_map( 'sanitize_key', wp_unslash( $_POST['ids'] ) );
		}

		Nefudaya_Showcases::reorder( $ids );

		self::redirect( array( 'message' => 'reordered' ) );
	}

	// ---- 共通処理 ----

	/**
	 * 権限と nonce を見る.
	 *
	 * @param string $nonce_action nonce のアクション名.
	 * @return void
	 */
	private static function guard( $nonce_action ) {
		if ( ! current_user_can( Nefudaya_Admin::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'nefudaya' ) );
		}

		check_admin_referer( $nonce_action );
	}

	/**
	 * リクエストされた ID.
	 *
	 * @return string
	 */
	private static function requested_id() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 呼び出し元が直後に guard() で検証する.
		return isset( $_REQUEST['id'] ) ? sanitize_key( wp_unslash( $_REQUEST['id'] ) ) : '';
	}

	/**
	 * 画面の URL.
	 *
	 * @param array $args クエリ引数.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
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
	public static function notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- 表示だけ.
		$message = isset( $_GET['message'] ) ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';

		$messages = array(
			'saved'      => array( 'success', __( 'Saved.', 'nefudaya' ) ),
			'deleted'    => array( 'success', __( 'Sale list deleted.', 'nefudaya' ) ),
			'duplicated' => array( 'success', __( 'Sale list duplicated.', 'nefudaya' ) ),
			'reordered'  => array( 'success', __( 'Order saved.', 'nefudaya' ) ),
			'missing'    => array( 'error', __( 'That sale list no longer exists.', 'nefudaya' ) ),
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
}
