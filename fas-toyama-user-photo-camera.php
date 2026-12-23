<?php
/**
 * Plugin Name:       FAS Toyama User Photo Camera
 * Description:       ユーザー一覧画面およびプロフィール画面のアイコンを、その場でカメラ撮影した自分の写真に変更できるプラグインです。
 * Version:           1.1.1
 * Requires at least: 7.2
 * Requires PHP:      8.3
 * Author:            FAS Toyama (Furukawa, Araki, Sato)
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fas-toyama-user-photo-camera
 *
 * @package Fas_Toyama_User_Photo_Camera
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FAS_TOYAMA_USER_PHOTO_CAMERA_VERSION', '1.1.1' );
define( 'FAS_TOYAMA_USER_PHOTO_CAMERA_FILE', __FILE__ );
define( 'FAS_TOYAMA_USER_PHOTO_CAMERA_DIR', plugin_dir_path( __FILE__ ) );
define( 'FAS_TOYAMA_USER_PHOTO_CAMERA_URL', plugin_dir_url( __FILE__ ) );

require_once FAS_TOYAMA_USER_PHOTO_CAMERA_DIR . 'includes/class-fas-toyama-photo-storage.php';
require_once FAS_TOYAMA_USER_PHOTO_CAMERA_DIR . 'includes/class-fas-toyama-ajax-handler.php';
require_once FAS_TOYAMA_USER_PHOTO_CAMERA_DIR . 'includes/class-fas-toyama-user-photo-camera.php';

/**
 * プラグインを初期化する。
 *
 * @since 1.0.0
 *
 * @return void
 */
function fas_toyama_user_photo_camera_init(): void {
	if ( ! is_admin() ) {
		return;
	}

	$storage      = new Fas_Toyama_Photo_Storage();
	$ajax_handler = new Fas_Toyama_Ajax_Handler( $storage );
	$plugin       = new Fas_Toyama_User_Photo_Camera( $storage, $ajax_handler );

	$plugin->register();
}
add_action( 'plugins_loaded', 'fas_toyama_user_photo_camera_init' );
