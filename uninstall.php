<?php
/**
 * プラグインアンインストール時のクリーンアップ処理。
 *
 * @package Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_metadata( 'user', 0, 'selfie_avatar_camera_meta', '', true );
delete_metadata( 'user', 0, 'selfie_avatar_camera_data', '', true );
delete_metadata( 'user', 0, 'selfie_avatar_camera_photo', '', true );
delete_metadata( 'user', 0, 'selfie_avatar_camera_file', '', true );

$selfie_avatar_camera_upload_dir = wp_upload_dir();

if ( empty( $selfie_avatar_camera_upload_dir['error'] ) && ! empty( $selfie_avatar_camera_upload_dir['basedir'] ) ) {
	$selfie_avatar_camera_basedir    = wp_normalize_path( (string) $selfie_avatar_camera_upload_dir['basedir'] );
	$selfie_avatar_camera_target_dir = wp_normalize_path( trailingslashit( $selfie_avatar_camera_basedir ) . 'selfie-avatar-camera' );

	if (
		is_dir( $selfie_avatar_camera_target_dir ) &&
		str_starts_with( $selfie_avatar_camera_target_dir, trailingslashit( $selfie_avatar_camera_basedir ) )
	) {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( WP_Filesystem() && $wp_filesystem instanceof WP_Filesystem_Base ) {
			$wp_filesystem->rmdir( $selfie_avatar_camera_target_dir, true );
		}
	}
}
