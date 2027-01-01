<?php
/**
 * 撮影画像の検証・再エンコードおよびユーザーメタ保存管理クラス。
 *
 * @package Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ユーザー撮影写真のデータベース（wp_usermeta）保存管理クラス。
 *
 * uploads ディレクトリにはファイルを保存せず、検証・再エンコード後のメタ情報と
 * 画像データ本体を分離してユーザーメタへ保存し、専用エンドポイント経由で配信する。
 *
 * @since 1.0.0
 * @since 1.6.0 uploads ファイル保存から wp_usermeta 保存へ移行。
 * @since 1.8.0 メタ情報と画像データ本体のユーザーメタキーを分離。
 */
class Selfie_Avatar_Camera_Photo_Storage {

	/**
	 * 写真メタ情報（MIME・トークン）を保存するユーザーメタキー。
	 *
	 * @since 1.8.0
	 * @var string
	 */
	public const META_KEY_META = 'selfie_avatar_camera_meta';

	/**
	 * 写真データ本体（Base64）を保存するユーザーメタキー。
	 *
	 * @since 1.8.0
	 * @var string
	 */
	public const META_KEY_DATA = 'selfie_avatar_camera_data';

	/**
	 * 旧バージョン（v1.6.0〜v1.7.1）で使用していた統合ユーザーメタキー。
	 *
	 * @since 1.6.0
	 * @var string
	 */
	public const META_KEY_LEGACY_PHOTO = 'selfie_avatar_camera_photo';

	/**
	 * 旧バージョン（ファイル保存方式）で使用していたユーザーメタキー。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const META_KEY_LEGACY_FILE = 'selfie_avatar_camera_file';

	/**
	 * 保存する正方形画像の1辺のピクセル数。
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public const IMAGE_SIZE = 256;

	/**
	 * 受け付ける元画像の最大ピクセル数（デコンプレッションボム対策）。
	 *
	 * @since 1.6.0
	 * @var int
	 */
	public const MAX_DIMENSION = 4096;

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
	 * 許可する入力画像のMIMEタイプ。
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
	 * 保存・配信を許可する出力画像のMIMEタイプ。
	 *
	 * @since 1.6.0
	 * @var array<int, string>
	 */
	private const OUTPUT_MIME_TYPES = array(
		'image/jpeg',
		'image/png',
	);

	/**
	 * ユーザーに紐づく写真メタ情報（MIME・トークン）のみを軽量に取得する。
	 *
	 * 画像本体（Base64）を読み込まずにURL生成や存在確認を行うために使用する。
	 *
	 * @since 1.8.0
	 *
	 * @param int $user_id ユーザーID。
	 * @return array{mime: string, hash: string}|null 妥当なメタ情報、未設定または不正時はnull。
	 */
	public function get_user_photo_meta( int $user_id ): ?array {
		if ( $user_id <= 0 ) {
			return null;
		}

		$meta = get_user_meta( $user_id, self::META_KEY_META, true );

		if ( is_array( $meta ) ) {
			$validated = $this->validate_photo_meta( $meta );

			if ( null !== $validated ) {
				return $validated;
			}
		}

		// 旧バージョン（v1.6.0〜v1.7.1）の統合キーからの後方互換フォールバック。
		$legacy = get_user_meta( $user_id, self::META_KEY_LEGACY_PHOTO, true );

		if ( is_array( $legacy ) && ! empty( $legacy['data'] ) && is_string( $legacy['data'] ) ) {
			return $this->validate_photo_meta( $legacy );
		}

		return null;
	}

	/**
	 * ユーザーの撮影済み写真バイナリとメタ情報を取得する。
	 *
	 * @since 1.6.0
	 * @since 1.8.0 分離キーを優先し、旧統合キーへフォールバック。
	 *
	 * @param int $user_id ユーザーID。
	 * @return array{mime: string, binary: string, hash: string}|null バイナリデータ配列、取得不可時はnull。
	 */
	public function get_user_photo_binary( int $user_id ): ?array {
		if ( $user_id <= 0 ) {
			return null;
		}

		$mime = '';
		$hash = '';
		$data = '';

		$meta = get_user_meta( $user_id, self::META_KEY_META, true );

		if ( is_array( $meta ) ) {
			$validated = $this->validate_photo_meta( $meta );

			if ( null !== $validated ) {
				$stored_data = get_user_meta( $user_id, self::META_KEY_DATA, true );

				if ( is_string( $stored_data ) && '' !== $stored_data ) {
					$mime = $validated['mime'];
					$hash = $validated['hash'];
					$data = $stored_data;
				}
			}
		}

		if ( '' === $data ) {
			$legacy = get_user_meta( $user_id, self::META_KEY_LEGACY_PHOTO, true );

			if ( is_array( $legacy ) && isset( $legacy['data'] ) && is_string( $legacy['data'] ) && '' !== $legacy['data'] ) {
				$validated = $this->validate_photo_meta( $legacy );

				if ( null !== $validated ) {
					$mime = $validated['mime'];
					$hash = $validated['hash'];
					$data = $legacy['data'];
				}
			}
		}

		if ( '' === $data ) {
			return null;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decoding validated image binary stored in user meta.
		$binary = base64_decode( $data, true );

		if ( false === $binary || '' === $binary ) {
			return null;
		}

		return array(
			'mime'   => $mime,
			'binary' => $binary,
			'hash'   => $hash,
		);
	}

	/**
	 * ユーザーの撮影済み写真を配信するURLを取得する。
	 *
	 * @since 1.0.0
	 * @since 1.6.0 AJAX配信エンドポイントURLを返す方式へ変更。
	 *
	 * @param int $user_id ユーザーID。
	 * @return string 写真配信URL。存在しない場合は空文字。
	 */
	public function get_user_photo_url( int $user_id ): string {
		$meta = $this->get_user_photo_meta( $user_id );

		if ( null === $meta ) {
			return '';
		}

		$url = add_query_arg(
			array(
				'action'  => Selfie_Avatar_Camera_Ajax_Handler::ACTION_SERVE,
				'user_id' => $user_id,
				'v'       => $meta['hash'],
			),
			admin_url( 'admin-ajax.php' )
		);

		if ( $this->is_https_request() ) {
			$url = set_url_scheme( $url, 'https' );
		}

		return $url;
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
		return null !== $this->get_user_photo_meta( $user_id );
	}

	/**
	 * カメラ撮影した画像データを検証・再エンコードしてユーザーメタへ保存する。
	 *
	 * 透過を持つ丸い切り抜き（PNG）はPNGのまま保存し、それ以外はJPEGで保存する。
	 * uploads ディレクトリには一切ファイルを書き込まず、処理用の一時ファイルは即座に削除する。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 透過PNG（丸切り抜きフレーム）保存に対応。
	 * @since 1.6.0 wp_usermeta 保存方式および高解像度制限を追加。
	 * @since 1.8.0 メタ情報と画像データ本体のキー分離保存へ移行。
	 *
	 * @param int   $user_id 対象ユーザーID。
	 * @param array $file    送信された撮影画像データ配列（tmp_name, size, error）。
	 * @return string|WP_Error 保存した画像の配信URL、失敗時はWP_Error。
	 */
	public function save_captured_photo( int $user_id, array $file ): string|WP_Error {
		if ( $user_id <= 0 ) {
			return new WP_Error(
				'selfie_avatar_camera_invalid_user',
				__( '対象ユーザーが不正です。', 'selfie-avatar-camera' )
			);
		}

		$upload_error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$tmp_name     = isset( $file['tmp_name'] ) && is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
		$file_size    = isset( $file['size'] ) ? (int) $file['size'] : 0;

		if ( UPLOAD_ERR_OK !== $upload_error || '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			return new WP_Error(
				'selfie_avatar_camera_invalid_capture',
				__( '撮影した画像データを受け取れませんでした。もう一度撮影してください。', 'selfie-avatar-camera' )
			);
		}

		if ( $file_size <= 0 || $file_size > self::MAX_FILE_SIZE ) {
			return new WP_Error(
				'selfie_avatar_camera_invalid_size',
				__( '撮影画像のサイズが上限 (2MB) を超えているか不正です。', 'selfie-avatar-camera' )
			);
		}

		$detected_mime = wp_get_image_mime( $tmp_name );

		if ( ! is_string( $detected_mime ) || ! in_array( $detected_mime, self::ALLOWED_MIME_TYPES, true ) ) {
			return new WP_Error(
				'selfie_avatar_camera_invalid_mime',
				__( '有効な画像データではありません。', 'selfie-avatar-camera' )
			);
		}

		$raw_size = wp_getimagesize( $tmp_name );

		if ( ! is_array( $raw_size ) || empty( $raw_size[0] ) || empty( $raw_size[1] ) ) {
			return new WP_Error(
				'selfie_avatar_camera_image_dimensions_error',
				__( '画像サイズを読み取れませんでした。', 'selfie-avatar-camera' )
			);
		}

		if ( (int) $raw_size[0] > self::MAX_DIMENSION || (int) $raw_size[1] > self::MAX_DIMENSION ) {
			return new WP_Error(
				'selfie_avatar_camera_image_too_large',
				__( '画像の解像度が上限を超えています。', 'selfie-avatar-camera' )
			);
		}

		$editor = wp_get_image_editor(
			$tmp_name,
			array(
				'mime_type' => $detected_mime,
			)
		);

		if ( is_wp_error( $editor ) ) {
			return new WP_Error(
				'selfie_avatar_camera_image_editor_error',
				__( 'サーバー側で画像を処理できませんでした。', 'selfie-avatar-camera' )
			);
		}

		$dimensions = $editor->get_size();

		if ( empty( $dimensions['width'] ) || empty( $dimensions['height'] ) ) {
			return new WP_Error(
				'selfie_avatar_camera_image_dimensions_error',
				__( '画像サイズを読み取れませんでした。', 'selfie-avatar-camera' )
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
					'selfie_avatar_camera_crop_error',
					__( '画像の正方形トリミングに失敗しました。', 'selfie-avatar-camera' )
				);
			}
		}

		if ( $side > self::IMAGE_SIZE ) {
			$resize_result = $editor->resize( self::IMAGE_SIZE, self::IMAGE_SIZE, true );

			if ( is_wp_error( $resize_result ) ) {
				return new WP_Error(
					'selfie_avatar_camera_resize_error',
					__( '画像のリサイズに失敗しました。', 'selfie-avatar-camera' )
				);
			}
		}

		$save_as_png = 'image/png' === $detected_mime;
		$output_mime = $save_as_png ? 'image/png' : 'image/jpeg';
		$output_ext  = $save_as_png ? 'png' : 'jpg';

		if ( ! $save_as_png ) {
			$editor->set_quality( self::JPEG_QUALITY );
		}

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$temp_base = wp_tempnam( 'selfie-avatar-camera' );

		if ( ! is_string( $temp_base ) || '' === $temp_base ) {
			return new WP_Error(
				'selfie_avatar_camera_temp_file_error',
				__( '一時ファイルの作成に失敗しました。', 'selfie-avatar-camera' )
			);
		}

		$temp_dest  = $temp_base . '.' . $output_ext;
		$saved_path = '';

		try {
			$saved = $editor->save( $temp_dest, $output_mime );

			if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
				return new WP_Error(
					'selfie_avatar_camera_save_error',
					__( '撮影した写真の変換に失敗しました。', 'selfie-avatar-camera' )
				);
			}

			$saved_path = (string) $saved['path'];

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local temporary image file created by wp_get_image_editor().
			$binary = file_get_contents( $saved_path );
		} finally {
			if ( '' !== $saved_path && is_file( $saved_path ) ) {
				wp_delete_file( $saved_path );
			}

			if ( is_string( $temp_dest ) && '' !== $temp_dest && $temp_dest !== $saved_path && is_file( $temp_dest ) ) {
				wp_delete_file( $temp_dest );
			}

			if ( is_file( $temp_base ) ) {
				wp_delete_file( $temp_base );
			}
		}

		if ( ! is_string( $binary ) || '' === $binary || strlen( $binary ) > self::MAX_FILE_SIZE ) {
			return new WP_Error(
				'selfie_avatar_camera_save_error',
				__( '撮影した写真の読み込みに失敗しました。', 'selfie-avatar-camera' )
			);
		}

		try {
			$token = bin2hex( random_bytes( 8 ) );
		} catch ( Exception $exception ) {
			$token = substr( hash( 'sha256', wp_generate_password( 32, true, true ) . $binary ), 0, 16 );
		}

		$meta = array(
			'mime' => $output_mime,
			'hash' => $token,
		);

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding validated image binary for user meta storage.
		update_user_meta( $user_id, self::META_KEY_DATA, base64_encode( $binary ) );
		update_user_meta( $user_id, self::META_KEY_META, $meta );
		delete_user_meta( $user_id, self::META_KEY_LEGACY_PHOTO );
		delete_user_meta( $user_id, self::META_KEY_LEGACY_FILE );

		$photo_url = $this->get_user_photo_url( $user_id );

		if ( '' === $photo_url ) {
			return new WP_Error(
				'selfie_avatar_camera_url_error',
				__( '保存した写真のURL生成に失敗しました。', 'selfie-avatar-camera' )
			);
		}

		return $photo_url;
	}

	/**
	 * ユーザーの撮影済み写真メタを削除する。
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

		delete_user_meta( $user_id, self::META_KEY_META );
		delete_user_meta( $user_id, self::META_KEY_DATA );
		delete_user_meta( $user_id, self::META_KEY_LEGACY_PHOTO );
		delete_user_meta( $user_id, self::META_KEY_LEGACY_FILE );

		return true;
	}

	/**
	 * 写真メタ配列の妥当性を検証する。
	 *
	 * @since 1.8.0
	 *
	 * @param array $meta 検証対象の配列。
	 * @return array{mime: string, hash: string}|null 妥当なら正規化配列、不正ならnull。
	 */
	private function validate_photo_meta( array $meta ): ?array {
		$mime = isset( $meta['mime'] ) && is_string( $meta['mime'] ) ? $meta['mime'] : '';
		$hash = isset( $meta['hash'] ) && is_string( $meta['hash'] ) ? $meta['hash'] : '';

		if (
			! in_array( $mime, self::OUTPUT_MIME_TYPES, true ) ||
			1 !== preg_match( '/^[a-f0-9]{16}$/', $hash )
		) {
			return null;
		}

		return array(
			'mime' => $mime,
			'hash' => $hash,
		);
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
}
