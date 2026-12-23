<?php
/**
 * 撮影写真の保存・削除用AJAXハンドラクラス。
 *
 * @package Fas_Toyama_Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ユーザー写真の保存・削除AJAXエンドポイントを管理するクラス。
 *
 * @since 1.0.0
 */
class Fas_Toyama_Ajax_Handler {

	/**
	 * Nonceアクション名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const NONCE_ACTION = 'fas_toyama_selfie_avatar_camera';

	/**
	 * 写真保存用AJAXアクション名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const ACTION_SAVE = 'fas_toyama_save_selfie_avatar';

	/**
	 * 写真削除用AJAXアクション名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const ACTION_DELETE = 'fas_toyama_delete_selfie_avatar';

	/**
	 * ストレージ管理インスタンス。
	 *
	 * @since 1.0.0
	 * @var Fas_Toyama_Photo_Storage
	 */
	private Fas_Toyama_Photo_Storage $storage;

	/**
	 * コンストラクタ。
	 *
	 * @since 1.0.0
	 *
	 * @param Fas_Toyama_Photo_Storage $storage ストレージ管理インスタンス。
	 */
	public function __construct( Fas_Toyama_Photo_Storage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * AJAXアクションフックを登録する。
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION_SAVE, array( $this, 'handle_save_photo' ) );
		add_action( 'wp_ajax_' . self::ACTION_DELETE, array( $this, 'handle_delete_photo' ) );
	}

	/**
	 * その場で撮影した自分の写真を保存するAJAXハンドラ。
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_save_photo(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! $this->current_user_can_manage_own_photo() ) {
			wp_send_json_error(
				array(
					'message' => __( 'この操作を行う権限がありません。', 'fas-toyama-selfie-avatar-camera' ),
				),
				403
			);
		}

		if ( empty( $_FILES['photo'] ) || ! is_array( $_FILES['photo'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( '撮影した写真データが見つかりませんでした。', 'fas-toyama-selfie-avatar-camera' ),
				),
				400
			);
		}

		$file_data = array(
			'error'    => isset( $_FILES['photo']['error'] ) ? absint( $_FILES['photo']['error'] ) : UPLOAD_ERR_NO_FILE,
			'size'     => isset( $_FILES['photo']['size'] ) ? absint( $_FILES['photo']['size'] ) : 0,
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via is_uploaded_file() and wp_get_image_mime() in storage layer.
			'tmp_name' => isset( $_FILES['photo']['tmp_name'] ) && is_string( $_FILES['photo']['tmp_name'] ) ? $_FILES['photo']['tmp_name'] : '',
		);

		$user_id = get_current_user_id();
		$result  = $this->storage->save_captured_photo( $user_id, $file_data );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				),
				400
			);
		}

		wp_send_json_success(
			array(
				'avatarUrl' => esc_url_raw( $result ),
				'hasPhoto'  => true,
				'message'   => __( '写真を保存し、アイコンを更新しました。', 'fas-toyama-selfie-avatar-camera' ),
			)
		);
	}

	/**
	 * 撮影済みの自分の写真を削除しデフォルトアイコンへ戻すAJAXハンドラ。
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_delete_photo(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! $this->current_user_can_manage_own_photo() ) {
			wp_send_json_error(
				array(
					'message' => __( 'この操作を行う権限がありません。', 'fas-toyama-selfie-avatar-camera' ),
				),
				403
			);
		}

		$user_id = get_current_user_id();

		$this->storage->delete_user_photo( $user_id );

		$default_avatar_url = get_avatar_url(
			$user_id,
			array(
				'size' => 96,
			)
		);

		wp_send_json_success(
			array(
				'avatarUrl' => is_string( $default_avatar_url ) ? esc_url_raw( $default_avatar_url ) : '',
				'hasPhoto'  => false,
				'message'   => __( '写真をリセットし、元のアイコンに戻しました。', 'fas-toyama-selfie-avatar-camera' ),
			)
		);
	}

	/**
	 * ログイン中ユーザーが自分の写真を操作できるか検証する。
	 *
	 * プロフィール画面（profile.php）からも利用できるため、自分のプロフィール編集権限を確認する。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 プロフィール編集画面対応に伴い自分の編集権限チェックへ拡張。
	 *
	 * @return bool 権限があればtrue。
	 */
	private function current_user_can_manage_own_photo(): bool {
		$user_id = get_current_user_id();

		return is_user_logged_in()
			&& $user_id > 0
			&& current_user_can( 'read' )
			&& current_user_can( 'edit_user', $user_id );
	}
}
