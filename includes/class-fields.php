<?php
/**
 * 管理画面のフォーム部品.
 *
 * 入力欄の name はデータ構造にそのまま対応させる (`nefudaya[bar][text]` など).
 * そうすると保存側は `Nefudaya_Campaign::sanitize( $_POST['nefudaya'] )` を呼ぶだけで済む.
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

/**
 * 入力欄の描画.
 */
class Nefudaya_Fields {

	/**
	 * 1 行テキスト / URL / 数値 など.
	 *
	 * @param string $name        input の name.
	 * @param mixed  $value       現在値.
	 * @param string $label       ラベル.
	 * @param array  $args        `type` `description` `placeholder` `class` `min` `max` `data`.
	 * @return void
	 */
	public static function text( $name, $value, $label, $args = array() ) {
		$args = array_merge(
			array(
				'type'        => 'text',
				'description' => '',
				'placeholder' => '',
				'class'       => 'regular-text',
				'min'         => '',
				'max'         => '',
				// data-* 属性. JS 側の目印に使う.
				'data'        => array(),
			),
			$args
		);

		$id = self::id( $name );
		?>
		<div class="nfy-field">
			<label class="nfy-field__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input type="<?php echo esc_attr( $args['type'] ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				value="<?php echo esc_attr( (string) $value ); ?>"
				class="<?php echo esc_attr( $args['class'] ); ?>"
				<?php if ( '' !== $args['placeholder'] ) : ?>
					placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>"
				<?php endif; ?>
				<?php if ( '' !== $args['min'] ) : ?>
					min="<?php echo esc_attr( (string) $args['min'] ); ?>"
				<?php endif; ?>
				<?php if ( '' !== $args['max'] ) : ?>
					max="<?php echo esc_attr( (string) $args['max'] ); ?>"
				<?php endif; ?>
				<?php foreach ( (array) $args['data'] as $nefudaya_key => $nefudaya_value ) : ?>
					data-<?php echo esc_attr( $nefudaya_key ); ?>="<?php echo esc_attr( (string) $nefudaya_value ); ?>"
				<?php endforeach; ?>>
			<?php self::description( $args['description'] ); ?>
		</div>
		<?php
	}

	/**
	 * 複数行テキスト.
	 *
	 * @param string $name        input の name.
	 * @param string $value       現在値.
	 * @param string $label       ラベル.
	 * @param array  $args        `rows` `description`.
	 * @return void
	 */
	public static function textarea( $name, $value, $label, $args = array() ) {
		$args = array_merge(
			array(
				'rows'        => 3,
				'description' => '',
			),
			$args
		);

		$id = self::id( $name );
		?>
		<div class="nfy-field">
			<label class="nfy-field__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<textarea id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				rows="<?php echo esc_attr( (string) $args['rows'] ); ?>"
				class="large-text"><?php echo esc_textarea( (string) $value ); ?></textarea>
			<?php self::description( $args['description'] ); ?>
		</div>
		<?php
	}

	/**
	 * 「オフ | オン」の 2 分割スイッチ (中身は checkbox).
	 *
	 * 🔴 素の checkbox は小さく、オンかどうかが一目で分からないと指摘された
	 * (2026-09-15)。LiteSpeed Cache と同じ、選ばれている側を塗る 2 枚のボタンにする。
	 * input は checkbox のままなので、保存側 (hidden の 0 + value) は何も変わらない。
	 * 必ず <label> で包んで使う (どちらの文字を押しても切り替わる)。既に選ばれて
	 * いる側を押したときに戻らないようにするのは admin.js の仕事。
	 *
	 * @param string $name    input の name.
	 * @param bool   $checked 現在オンか.
	 * @param string $id      input の id. '' なら付けない (label で包む前提).
	 * @param string $value   input の value.
	 * @return void
	 */
	public static function switch_markup( $name, $checked, $id = '', $value = '1' ) {
		// id は無いこともある (label で包むので必須ではない). 属性ごと組んでおくと
		// HTML のなかで条件分岐せずに済み、余計な改行も入らない.
		$id_attr = '' === $id ? '' : ' id="' . esc_attr( $id ) . '"';
		?>
		<span class="nfy-switch">
			<input type="checkbox" class="nfy-switch__input"
				name="<?php echo esc_attr( $name ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				<?php echo $id_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- 上で esc_attr 済み. ?>
				<?php checked( (bool) $checked ); ?>>
			<span class="nfy-switch__opt nfy-switch__opt--off" aria-hidden="true"><?php esc_html_e( 'Off', 'nefudaya' ); ?></span>
			<span class="nfy-switch__opt nfy-switch__opt--on" aria-hidden="true"><?php esc_html_e( 'On', 'nefudaya' ); ?></span>
		</span>
		<?php
	}

	/**
	 * チェックボックス.
	 *
	 * 未チェックでもキーが届くように hidden を先に置く.
	 *
	 * @param string $name        input の name.
	 * @param mixed  $value       現在値.
	 * @param string $label       ラベル.
	 * @param array  $args        `description`.
	 * @return void
	 */
	public static function checkbox( $name, $value, $label, $args = array() ) {
		$args = array_merge( array( 'description' => '' ), $args );
		$id   = self::id( $name );
		?>
		<div class="nfy-field nfy-field--check">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
			<label class="nfy-switch-label" for="<?php echo esc_attr( $id ); ?>">
				<?php self::switch_markup( $name, ! empty( $value ), $id ); ?>
				<span class="nfy-switch-label__text"><?php echo esc_html( $label ); ?></span>
			</label>
			<?php self::description( $args['description'] ); ?>
		</div>
		<?php
	}

	/**
	 * 出力ブロックの ON/OFF トグル (タブの先頭に置く).
	 *
	 * @param string $name  input の name.
	 * @param mixed  $value 現在値.
	 * @param string $label ラベル.
	 * @param string $note  補足.
	 * @return void
	 */
	public static function toggle( $name, $value, $label, $note = '' ) {
		$id = self::id( $name );
		?>
		<div class="nfy-toggle">
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
			<label class="nfy-switch-label nfy-toggle__label" for="<?php echo esc_attr( $id ); ?>">
				<?php self::switch_markup( $name, ! empty( $value ), $id ); ?>
				<strong><?php echo esc_html( $label ); ?></strong>
			</label>
			<?php if ( '' !== $note ) : ?>
				<span class="nfy-toggle__note"><?php echo esc_html( $note ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * 選択.
	 *
	 * @param string $name        input の name.
	 * @param mixed  $value       現在値.
	 * @param string $label       ラベル.
	 * @param array  $options     値 => 表示名.
	 * @param array  $args        `description` `class`.
	 * @return void
	 */
	public static function select( $name, $value, $label, $options, $args = array() ) {
		$args = array_merge(
			array(
				'description' => '',
				'class'       => '',
			),
			$args
		);

		$id = self::id( $name );
		?>
		<div class="nfy-field">
			<label class="nfy-field__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="<?php echo esc_attr( $args['class'] ); ?>">
				<?php foreach ( $options as $key => $option_label ) : ?>
					<option value="<?php echo esc_attr( (string) $key ); ?>" <?php selected( (string) $value, (string) $key ); ?>>
						<?php echo esc_html( $option_label ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php self::description( $args['description'] ); ?>
		</div>
		<?php
	}

	/**
	 * 日時 (`YYYY-MM-DDTHH:MM`).
	 *
	 * @param string $name        input の name.
	 * @param string $value       現在値.
	 * @param string $label       ラベル.
	 * @param string $description 補足.
	 * @return void
	 */
	public static function datetime( $name, $value, $label, $description = '' ) {
		self::text(
			$name,
			$value,
			$label,
			array(
				'type'        => 'datetime-local',
				'class'       => '',
				'description' => $description,
			)
		);
	}

	/**
	 * ショートコードの札.
	 *
	 * 押すとクリップボードへ入る。手で打ち写すと角かっこや下線を間違えやすい
	 * (2026-09-13 の指定)。コピーの処理は admin.js が受け持つ。
	 *
	 * @param string $code ショートコード.
	 * @return void
	 */
	public static function shortcode( $code ) {
		?>
		<div class="nfy-field nfy-field--shortcode">
			<button type="button" class="nfy-code" data-nfy-copy="<?php echo esc_attr( $code ); ?>">
				<code class="nfy-code__text"><?php echo esc_html( $code ); ?></code>
				<span class="nfy-code__hint"><?php esc_html_e( 'Copy', 'nefudaya' ); ?></span>
			</button>
		</div>
		<?php
	}

	/**
	 * 画像 URL + メディアライブラリ選択.
	 *
	 * 外部 URL のホットリンクは従来どおり可能なまま、自前の画像も選べるようにする
	 * (2026-09-11 決定). 選んだ添付の URL を欄に書き戻すだけで、添付 ID は保存しない.
	 *
	 * @param string $name        input の name.
	 * @param string $value       現在値.
	 * @param string $label       ラベル.
	 * @param string $description 補足.
	 * @return void
	 */
	public static function image( $name, $value, $label, $description = '' ) {
		$id = self::id( $name );
		?>
		<div class="nfy-field nfy-field--image">
			<label class="nfy-field__label" for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div class="nfy-image-row">
				<input type="url" id="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					value="<?php echo esc_attr( (string) $value ); ?>"
					class="large-text nfy-image-url"
					placeholder="https://example.com/image.jpg">
				<button type="button" class="button nfy-image-pick"><?php esc_html_e( 'Choose from library', 'nefudaya' ); ?></button>
			</div>
			<?php self::description( $description ); ?>
		</div>
		<?php
	}

	/**
	 * 補足文.
	 *
	 * @param string $text 文言.
	 * @return void
	 */
	private static function description( $text ) {
		if ( '' === $text ) {
			return;
		}
		?>
		<p class="description"><?php echo esc_html( $text ); ?></p>
		<?php
	}

	/**
	 * name から id を作る.
	 *
	 * @param string $name input の name.
	 * @return string
	 */
	private static function id( $name ) {
		return 'nfy-' . trim( preg_replace( '/[^a-z0-9]+/i', '-', $name ), '-' );
	}
}
