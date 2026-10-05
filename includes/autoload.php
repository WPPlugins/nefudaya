<?php
/**
 * クラスオートローダ.
 *
 * ランタイムの外部依存を持たないため Composer の autoloader は使わず、
 * `Nefudaya_*` を WordPress 標準の `class-*.php` 命名に解決する.
 *
 *   Nefudaya_Schedule              -> includes/class-schedule.php
 *   Nefudaya_Meta_Box              -> includes/class-meta-box.php
 *   Nefudaya_Output_Bar            -> includes/output/class-bar.php
 *   Nefudaya_Integration_Kukuriya  -> includes/integration/class-kukuriya.php
 *
 * @package Nefudaya
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Nefudaya_' ) ) {
			return;
		}

		$rest        = substr( $class_name, strlen( 'Nefudaya_' ) );
		$dir         = 'includes/';
		$subfolders  = array(
			'Output'      => 'output/',
			'Integration' => 'integration/',
		);

		foreach ( $subfolders as $prefix => $sub ) {
			if ( 0 === strpos( $rest, $prefix . '_' ) ) {
				$rest = substr( $rest, strlen( $prefix ) + 1 );
				$dir .= $sub;
				break;
			}
		}

		$file = NEFUDAYA_DIR . $dir . 'class-' . str_replace( '_', '-', strtolower( $rest ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
