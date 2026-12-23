<?php
/**
 * プラグインアンインストール時のクリーンアップ処理。
 *
 * @package Fas_Toyama_Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_metadata( 'user', 0, 'fas_toyama_selfie_avatar_file', '', true );

$fas_toyama_upload_dir = wp_upload_dir();

if ( empty( $fas_toyama_upload_dir['error'] ) && ! empty( $fas_toyama_upload_dir['basedir'] ) ) {
	$fas_toyama_basedir    = wp_normalize_path( (string) $fas_toyama_upload_dir['basedir'] );
	$fas_toyama_target_dir = wp_normalize_path( trailingslashit( $fas_toyama_basedir ) . 'fas-toyama-selfie-avatar-camera' );

	if (
		is_dir( $fas_toyama_target_dir ) &&
		str_starts_with( $fas_toyama_target_dir, trailingslashit( $fas_toyama_basedir ) )
	) {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( WP_Filesystem() && $wp_filesystem instanceof WP_Filesystem_Base ) {
			$wp_filesystem->rmdir( $fas_toyama_target_dir, true );
		}
	}
}
