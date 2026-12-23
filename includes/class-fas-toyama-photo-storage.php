<?php
/**
 * 撮影画像の保存・検証・削除およびユーザーメタ管理クラス。
 *
 * @package Fas_Toyama_Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ユーザー撮影写真のストレージ管理クラス。
 *
 * @since 1.0.0
 */
class Fas_Toyama_Photo_Storage {

	/**
	 * 写真ファイル名を保存するユーザーメタキー。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const META_KEY_FILE = 'fas_toyama_selfie_avatar_file';

	/**
	 * アップロードディレクトリ配下の専用サブディレクトリ名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const UPLOAD_SUBDIR = 'fas-toyama-selfie-avatar-camera';

	/**
	 * 保存する正方形画像の1辺のピクセル数。
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public const IMAGE_SIZE = 256;

	/**
	 * JPEG保存時の画質。
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public const JPEG_QUALITY = 85;

	/**
	 * 受け付ける撮影データの最大バイト数（2MB）。
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public const MAX_FILE_SIZE = 2097152;

	/**
	 * 許可する撮影画像のMIMEタイプ。
	 *
	 * @since 1.0.0
	 * @var array<int, string>
	 */
	private const ALLOWED_MIME_TYPES = array(
		'image/jpeg',
		'image/png',
		'image/webp',
	);

	/**
	 * 専用保存ディレクトリの絶対パスを取得する。
	 *
	 * @since 1.0.0
	 *
	 * @return string|WP_Error ディレクトリパス、取得失敗時はWP_Error。
	 */
	public function get_storage_dir(): string|WP_Error {
		$upload_dir = wp_upload_dir();

		if ( ! empty( $upload_dir['error'] ) ) {
			return new WP_Error(
				'fas_toyama_upload_dir_error',
				__( '画像保存先ディレクトリの取得に失敗しました。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		return trailingslashit( $upload_dir['basedir'] ) . self::UPLOAD_SUBDIR;
	}

	/**
	 * 専用保存ディレクトリのベースURLを取得する。
	 *
	 * @since 1.0.0
	 *
	 * @return string URL（取得できない場合は空文字）。
	 */
	public function get_storage_url(): string {
		$upload_dir = wp_upload_dir();

		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['baseurl'] ) ) {
			return '';
		}

		$base_url = trailingslashit( (string) $upload_dir['baseurl'] ) . self::UPLOAD_SUBDIR;

		if ( $this->is_https_request() ) {
			$base_url = set_url_scheme( $base_url, 'https' );
		}

		return $base_url;
	}

	/**
	 * リバースプロキシ配下を含め現在のリクエストがHTTPSか判定する。
	 *
	 * @since 1.1.1
	 *
	 * @return bool HTTPSであればtrue。
	 */
	private function is_https_request(): bool {
		if ( is_ssl() ) {
			return true;
		}

		if ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && is_string( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
			$forwarded_proto = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) );

			if ( 'https' === $forwarded_proto ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * ユーザーに紐づく保存済みファイル名を検証付きで取得する。
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id ユーザーID。
	 * @return string 妥当なファイル名。未設定または不正時は空文字。
	 */
	public function get_user_photo_filename( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}

		$filename = get_user_meta( $user_id, self::META_KEY_FILE, true );

		if ( ! is_string( $filename ) || '' === $filename ) {
			return '';
		}

		$basename = basename( $filename );

		if ( ! $this->is_valid_filename( $basename, $user_id ) ) {
			return '';
		}

		return $basename;
	}

	/**
	 * ユーザーの撮影済み写真ファイルの絶対パスを取得する。
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id ユーザーID。
	 * @return string ファイルが存在する場合は絶対パス、それ以外は空文字。
	 */
	public function get_user_photo_path( int $user_id ): string {
		$filename = $this->get_user_photo_filename( $user_id );

		if ( '' === $filename ) {
			return '';
		}

		$storage_dir = $this->get_storage_dir();

		if ( is_wp_error( $storage_dir ) ) {
			return '';
		}

		$path = trailingslashit( $storage_dir ) . $filename;

		if ( ! is_file( $path ) ) {
			return '';
		}

		return $path;
	}

	/**
	 * ユーザーの撮影済み写真のURLを取得する。
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id ユーザーID。
	 * @return string 写真URL。存在しない場合は空文字。
	 */
	public function get_user_photo_url( int $user_id ): string {
		$path = $this->get_user_photo_path( $user_id );

		if ( '' === $path ) {
			return '';
		}

		$storage_url = $this->get_storage_url();

		if ( '' === $storage_url ) {
			return '';
		}

		return trailingslashit( $storage_url ) . basename( $path );
	}

	/**
	 * ユーザーが撮影済み写真を持っているか判定する。
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id ユーザーID。
	 * @return bool 撮影済み写真が存在すればtrue。
	 */
	public function has_user_photo( int $user_id ): bool {
		return '' !== $this->get_user_photo_url( $user_id );
	}

	/**
	 * カメラ撮影した画像データを検証・再エンコードして保存する。
	 *
	 * 透過を持つ丸い切り抜き（PNG）はPNGのまま保存し、それ以外はJPEGで保存する。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 透過PNG（丸切り抜きフレーム）保存に対応。
	 *
	 * @param int   $user_id 対象ユーザーID。
	 * @param array $file    送信された撮影画像データ配列（tmp_name, size, error）。
	 * @return string|WP_Error 保存した画像のURL、失敗時はWP_Error。
	 */
	public function save_captured_photo( int $user_id, array $file ): string|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'fas_toyama_invalid_user',
				__( '対象ユーザーが不正です。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$upload_error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp_name     = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$file_size    = isset( $file['size'] ) ? (int) $file['size'] : 0;

		if ( UPLOAD_ERR_OK !== $upload_error || '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			return new WP_Error(
				'fas_toyama_invalid_capture',
				__( '撮影した画像データを受け取れませんでした。もう一度撮影してください。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		if ( $file_size <= 0 || $file_size > self::MAX_FILE_SIZE ) {
			return new WP_Error(
				'fas_toyama_invalid_size',
				__( '撮影画像のサイズが上限（2MB）を超えているか不正です。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$detected_mime = wp_get_image_mime( $tmp_name );

		if ( ! is_string( $detected_mime ) || ! in_array( $detected_mime, self::ALLOWED_MIME_TYPES, true ) ) {
			return new WP_Error(
				'fas_toyama_invalid_mime',
				__( '有効な画像データではありません。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$storage_dir = $this->ensure_storage_dir();

		if ( is_wp_error( $storage_dir ) ) {
			return $storage_dir;
		}

		$editor = wp_get_image_editor(
			$tmp_name,
			array(
				'mime_type' => $detected_mime,
			)
		);

		if ( is_wp_error( $editor ) ) {
			return new WP_Error(
				'fas_toyama_image_editor_error',
				__( 'サーバー側で画像を処理できませんでした。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$dimensions = $editor->get_size();

		if ( empty( $dimensions['width'] ) || empty( $dimensions['height'] ) ) {
			return new WP_Error(
				'fas_toyama_image_dimensions_error',
				__( '画像サイズを読み取れませんでした。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$width  = (int) $dimensions['width'];
		$height = (int) $dimensions['height'];
		$side   = min( $width, $height );

		if ( $width !== $height ) {
			$src_x       = (int) floor( ( $width - $side ) / 2 );
			$src_y       = (int) floor( ( $height - $side ) / 2 );
			$crop_result = $editor->crop( $src_x, $src_y, $side, $side );

			if ( is_wp_error( $crop_result ) ) {
				return new WP_Error(
					'fas_toyama_crop_error',
					__( '画像の正方形トリミングに失敗しました。', 'fas-toyama-selfie-avatar-camera' )
				);
			}
		}

		if ( $side > self::IMAGE_SIZE ) {
			$resize_result = $editor->resize( self::IMAGE_SIZE, self::IMAGE_SIZE, true );

			if ( is_wp_error( $resize_result ) ) {
				return new WP_Error(
					'fas_toyama_resize_error',
					__( '画像のリサイズに失敗しました。', 'fas-toyama-selfie-avatar-camera' )
				);
			}
		}

		$save_as_png = 'image/png' === $detected_mime;
		$output_mime = $save_as_png ? 'image/png' : 'image/jpeg';
		$output_ext  = $save_as_png ? 'png' : 'jpg';

		if ( ! $save_as_png ) {
			$editor->set_quality( self::JPEG_QUALITY );
		}

		try {
			$random_suffix = bin2hex( random_bytes( 8 ) );
		} catch ( Exception $exception ) {
			$random_suffix = substr( md5( wp_generate_password( 32, true, true ) ), 0, 16 );
		}

		$new_filename = sprintf( 'user-%d-%s.%s', $user_id, $random_suffix, $output_ext );
		$dest_path    = trailingslashit( $storage_dir ) . $new_filename;
		$saved        = $editor->save( $dest_path, $output_mime );

		if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
			return new WP_Error(
				'fas_toyama_save_error',
				__( '撮影した写真の保存に失敗しました。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$saved_filename = basename( (string) $saved['path'] );

		if ( ! $this->is_valid_filename( $saved_filename, $user_id ) ) {
			wp_delete_file( (string) $saved['path'] );

			return new WP_Error(
				'fas_toyama_filename_error',
				__( '保存ファイル名の検証に失敗しました。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$old_path = $this->get_user_photo_path( $user_id );

		update_user_meta( $user_id, self::META_KEY_FILE, $saved_filename );

		if ( '' !== $old_path && $old_path !== $saved['path'] && is_file( $old_path ) ) {
			wp_delete_file( $old_path );
		}

		$photo_url = $this->get_user_photo_url( $user_id );

		if ( '' === $photo_url ) {
			return new WP_Error(
				'fas_toyama_url_error',
				__( '保存した写真のURL生成に失敗しました。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		return $photo_url;
	}

	/**
	 * ユーザーの撮影済み写真とユーザーメタを削除する。
	 *
	 * @since 1.0.0
	 *
	 * @param int $user_id 対象ユーザーID。
	 * @return bool 削除処理が完了した場合はtrue。
	 */
	public function delete_user_photo( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		$old_path = $this->get_user_photo_path( $user_id );

		delete_user_meta( $user_id, self::META_KEY_FILE );

		if ( '' !== $old_path && is_file( $old_path ) ) {
			wp_delete_file( $old_path );
		}

		return true;
	}

	/**
	 * 専用保存ディレクトリを作成し、ディレクトリ一覧防止用のindex.phpを配置する。
	 *
	 * @since 1.0.0
	 *
	 * @return string|WP_Error 作成済みディレクトリパス、失敗時はWP_Error。
	 */
	private function ensure_storage_dir(): string|WP_Error {
		$storage_dir = $this->get_storage_dir();

		if ( is_wp_error( $storage_dir ) ) {
			return $storage_dir;
		}

		if ( ! is_dir( $storage_dir ) && ! wp_mkdir_p( $storage_dir ) ) {
			return new WP_Error(
				'fas_toyama_mkdir_error',
				__( '写真保存用ディレクトリの作成に失敗しました。', 'fas-toyama-selfie-avatar-camera' )
			);
		}

		$index_file = trailingslashit( $storage_dir ) . 'index.php';

		if ( ! is_file( $index_file ) ) {
			$this->write_silence_index( $index_file );
		}

		return $storage_dir;
	}

	/**
	 * WP_Filesystem経由でディレクトリ一覧防止用index.phpを作成する。
	 *
	 * @since 1.0.0
	 *
	 * @param string $index_file 作成先ファイルパス。
	 * @return void
	 */
	private function write_silence_index( string $index_file ): void {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! WP_Filesystem() ) {
			return;
		}

		if ( $wp_filesystem instanceof WP_Filesystem_Base ) {
			$chmod = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
			$wp_filesystem->put_contents( $index_file, "<?php\n// Silence is golden.\n", $chmod );
		}
	}

	/**
	 * ファイル名が本プラグインの規約（対象ユーザーID・拡張子含む）に一致するか検証する。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 jpgに加えてpng拡張子を許可。
	 *
	 * @param string $filename 検証対象ファイル名。
	 * @param int    $user_id  期待するユーザーID。
	 * @return bool 妥当であればtrue。
	 */
	private function is_valid_filename( string $filename, int $user_id ): bool {
		$pattern = sprintf( '/^user-%d-[a-f0-9]{16}\.(jpg|png)$/', $user_id );

		return 1 === preg_match( $pattern, $filename );
	}
}
