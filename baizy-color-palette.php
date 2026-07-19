<?php
/**
 * Plugin Name:       Baizy Color Palette
 * Plugin URI:        https://github.com/yukiuota/baizy
 * Description:       ブロックエディターで使用するカラーパレットを管理画面から追加・編集できます。保存したカラーは theme.json のパレットに動的にマージされます。
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Yuki Uota
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       baizy-color-palette
 *
 * @package baizy-color-palette
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BAIZY_CP_VERSION', '1.0.0' );
define( 'BAIZY_CP_PATH', plugin_dir_path( __FILE__ ) );
define( 'BAIZY_CP_URL', plugin_dir_url( __FILE__ ) );

/**
 * カラーパレット管理ページを追加（外観メニュー配下）
 */
add_action(
	'admin_menu',
	function () {
		add_theme_page(
			'カラーパレット管理',
			'カラーパレット',
			'manage_options',
			'custom-color-palette',
			'baizy_cp_render_settings_page'
		);
	}
);

/**
 * カラーパレット管理画面のCSS・JSを読み込み
 */
add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'appearance_page_custom-color-palette' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );

		wp_enqueue_style(
			'baizy-color-palette-admin',
			BAIZY_CP_URL . 'assets/color_palette_admin.css',
			array(),
			BAIZY_CP_VERSION
		);

		wp_enqueue_script(
			'baizy-color-palette-admin',
			BAIZY_CP_URL . 'assets/color_palette_admin.js',
			array( 'jquery' ),
			BAIZY_CP_VERSION,
			true
		);
	}
);

/**
 * カラーパレット管理ページの表示
 */
function baizy_cp_render_settings_page() {
	// 権限チェック
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// カラーの保存処理
	if ( isset( $_POST['save_colors'] ) && check_admin_referer( 'save_custom_colors', 'custom_colors_nonce' ) ) {
		$colors = array();

		if ( isset( $_POST['color_name'] ) && is_array( $_POST['color_name'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$color_names = array_map( 'sanitize_text_field', array_map( 'wp_unslash', (array) $_POST['color_name'] ) );
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$color_codes = isset( $_POST['color_code'] ) ? array_map( 'wp_unslash', (array) $_POST['color_code'] ) : array();
			foreach ( $color_names as $index => $name ) {
				if ( ! empty( $name ) && ! empty( $color_codes[ $index ] ) ) {
					$colors[] = array(
						'name'  => $name,
						'color' => sanitize_hex_color( $color_codes[ $index ] ),
						'slug'  => sanitize_title( $name ),
					);
				}
			}
		}

		update_option( 'custom_color_palette', $colors );
		echo '<div class="notice notice-success is-dismissible"><p>カラーパレットを保存しました。</p></div>';
	}

	// 保存されているカラーを取得
	$saved_colors = get_option( 'custom_color_palette', array() );

	// ビューファイルを読み込み
	include BAIZY_CP_PATH . 'views/color_palette_settings.php';
}

/**
 * カラー行を表示
 *
 * @param int   $index 行のインデックス.
 * @param array $color カラーデータ（name / color）.
 */
function baizy_cp_render_color_row( int $index, array $color ) {
	$name       = $color['name'] ?? '';
	$color_code = $color['color'] ?? '#000000';
	?>
<div class="color-row">
	<label>カラー名:</label>
	<input type="text" name="color_name[<?php echo absint( $index ); ?>]" value="<?php echo esc_attr( $name ); ?>" placeholder="例: プライマリー" required>
	<label>カラーコード:</label>
	<?php // 送信値はテキスト側の color_code のみ。カラーピッカーは JS でテキストと同期する（color_palette_admin.js） ?>
	<input type="color" value="<?php echo esc_attr( $color_code ); ?>" required>
	<input type="text" name="color_code[<?php echo absint( $index ); ?>]" value="<?php echo esc_attr( $color_code ); ?>" class="color-code-text" pattern="^#[0-9A-Fa-f]{6}$" required>
	<span class="dashicons dashicons-trash remove-color-btn"></span>
</div>
	<?php
}

/**
 * テーマのカラーパレットにカスタムカラーを追加する
 * Core のデフォルトカラーパレットを非表示にする
 *
 * @param object $theme_json テーマJSONオブジェクト.
 * @return object 更新されたテーマJSONオブジェクト.
 */
add_filter(
	'wp_theme_json_data_theme',
	function ( $theme_json ) {
		$saved_colors = get_option( 'custom_color_palette', array() );
		if ( empty( $saved_colors ) || ! is_array( $saved_colors ) ) {
			return $theme_json;
		}

		$get_data          = $theme_json->get_data();
		$theme_palette     = $get_data['settings']['color']['palette']['theme'] ?? array();
		$add_color_palette = array();

		foreach ( $saved_colors as $color ) {
			if ( empty( $color['slug'] ) || empty( $color['color'] ) || empty( $color['name'] ) ) {
				continue;
			}
			$add_color_palette[] = array(
				'slug'  => $color['slug'],
				'color' => $color['color'],
				'name'  => $color['name'],
			);
		}

		$new_color_palette = array_merge(
			$theme_palette,
			$add_color_palette
		);

		$new_data = array(
			'version'  => 2,
			'settings' => array(
				'color' => array(
					'palette'        => $new_color_palette,
					'defaultPalette' => false,
				),
			),
		);

		return $theme_json->update_with( $new_data );
	}
);
