<?php
/**
 * Plugin Name:       Selfie Avatar Camera
 * Description:       ユーザー一覧画面およびプロフィール画面のアイコンを、その場でカメラ撮影した自分の写真に変更できるプラグインです。
 * Version:           1.4.1
 * Requires at least: 7.2
 * Requires PHP:      8.3
 * Author:            Furukawa, Araki, Sato
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       fas-toyama-selfie-avatar-camera
 *
 * @package Fas_Toyama_Selfie_Avatar_Camera
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FAS_TOYAMA_SELFIE_AVATAR_CAMERA_VERSION', '1.4.1' );
define( 'FAS_TOYAMA_SELFIE_AVATAR_CAMERA_FILE', __FILE__ );
define( 'FAS_TOYAMA_SELFIE_AVATAR_CAMERA_DIR', plugin_dir_path( __FILE__ ) );
define( 'FAS_TOYAMA_SELFIE_AVATAR_CAMERA_URL', plugin_dir_url( __FILE__ ) );

require_once FAS_TOYAMA_SELFIE_AVATAR_CAMERA_DIR . 'includes/class-fas-toyama-photo-storage.php';
require_once FAS_TOYAMA_SELFIE_AVATAR_CAMERA_DIR . 'includes/class-fas-toyama-ajax-handler.php';
require_once FAS_TOYAMA_SELFIE_AVATAR_CAMERA_DIR . 'includes/class-fas-toyama-selfie-avatar-camera.php';

/**
 * プラグインを初期化する。
 *
 * @since 1.0.0
 *
 * @return void
 */
function fas_toyama_selfie_avatar_camera_init(): void {
	if ( ! is_admin() ) {
		return;
	}

	$storage      = new Fas_Toyama_Photo_Storage();
	$ajax_handler = new Fas_Toyama_Ajax_Handler( $storage );
	$plugin       = new Fas_Toyama_Selfie_Avatar_Camera( $storage, $ajax_handler );

	$plugin->register();
}
add_action( 'plugins_loaded', 'fas_toyama_selfie_avatar_camera_init' );
