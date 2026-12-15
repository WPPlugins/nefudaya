<?php
/**
 * Plugin Name:       Nefudaya – Sale Announcements
 * Description:       Announce limited-time sales in one place: notification bar, CTA box, sale list page and thumbnail stamps, all from a single campaign entry.
 * Version:           1.3.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Pifto Works
 * Author URI:        https://piftoworks.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nefudaya
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'NEFUDAYA_FILE' ) ) {
	return;
}

define( 'NEFUDAYA_FILE', __FILE__ );
define( 'NEFUDAYA_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEFUDAYA_URL', plugin_dir_url( __FILE__ ) );
define( 'NEFUDAYA_VERSION', '1.3.1' );
define( 'NEFUDAYA_MIN_PHP', '7.4' );

if ( version_compare( PHP_VERSION, NEFUDAYA_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>';
			printf(
				/* translators: 1: required PHP version, 2: running PHP version */
				esc_html__( 'Nefudaya requires PHP %1$s or higher. You are running %2$s.', 'nefudaya' ),
				esc_html( NEFUDAYA_MIN_PHP ),
				esc_html( PHP_VERSION )
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once NEFUDAYA_DIR . 'includes/autoload.php';

// Coyomi のカレンダーに出した予定を、有効化・停止に合わせて出し直す.
register_activation_hook( __FILE__, array( 'Nefudaya_Integration_Coyomi', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Nefudaya_Integration_Coyomi', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		Nefudaya_Bootstrap::init();
	}
);
