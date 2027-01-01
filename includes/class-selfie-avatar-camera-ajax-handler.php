<?php
/**
 * 撮影写真の保存・削除・配信用AJAXハンドラクラス。
 *
 * @package Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ユーザー写真の保存・削除・配信AJAXエンドポイントを管理するクラス。
 *
 * @since 1.0.0
 */
class Selfie_Avatar_Camera_Ajax_Handler {

	/**
	 * Nonceアクション名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const NONCE_ACTION = 'selfie_avatar_camera';

	/**
	 * 写真保存用AJAXアクション名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const ACTION_SAVE = 'selfie_avatar_camera_save';

	/**
	 * 写真削除用AJAXアクション名。
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public const ACTION_DELETE = 'selfie_avatar_camera_delete';

	/**
	 * 写真配信用AJAXアクション名。
	 *
	 * @since 1.6.0
	 * @var string
	 */
	public const ACTION_SERVE = 'selfie_avatar_camera_image';

	/**
	 * ストレージ管理インスタンス。
	 *
	 * @since 1.0.0
	 * @var Selfie_Avatar_Camera_Photo_Storage
	 */
	private Selfie_Avatar_Camera_Photo_Storage $storage;

	/**
	 * コンストラクタ。
	 *
	 * @since 1.0.0
	 *
	 * @param Selfie_Avatar_Camera_Photo_Storage $storage ストレージ管理インスタンス。
	 */
	public function __construct( Selfie_Avatar_Camera_Photo_Storage $storage ) {
		$this->storage = $storage;
	}

	/**
	 * AJAXアクションフックを登録する。
	 *
	 * 保存・削除（変更系）はログイン済みユーザー（wp_ajax_）のみ登録し、
	 * 画像表示（配信）はサイト全体のアバター表示のため未ログイン（wp_ajax_nopriv_）にも公開する。
	 *
	 * @since 1.0.0
	 * @since 1.6.0 画像配信エンドポイントを追加。
	 * @since 1.7.0 画像配信エンドポイントを未ログインにも公開（保存・削除のみ認証必須）。
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION_SAVE, array( $this, 'handle_save_photo' ) );
		add_action( 'wp_ajax_' . self::ACTION_DELETE, array( $this, 'handle_delete_photo' ) );
		add_action( 'wp_ajax_' . self::ACTION_SERVE, array( $this, 'handle_serve_photo' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION_SERVE, array( $this, 'handle_serve_photo' ) );
	}

	/**
	 * その場で撮影した自分の写真を保存するAJAXハンドラ。
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function handle_save_photo(): void {
		if ( ! $this->is_post_request() ) {
			wp_send_json_error(
				array(
					'message' => __( '不正なリクエストメソッドです。', 'selfie-avatar-camera' ),
				),
				405
			);
		}

		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! $this->current_user_can_manage_own_photo() ) {
			wp_send_json_error(
				array(
					'message' => __( 'この操作を行う権限がありません。', 'selfie-avatar-camera' ),
				),
				403
			);
		}

		if ( empty( $_FILES['photo'] ) || ! is_array( $_FILES['photo'] ) ) {
			wp_send_json_error(
				array(
					'message' => __( '撮影した写真データが見つかりませんでした。', 'selfie-avatar-camera' ),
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
				'message'   => __( '写真を保存し、アイコンを更新しました。', 'selfie-avatar-camera' ),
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
		if ( ! $this->is_post_request() ) {
			wp_send_json_error(
				array(
					'message' => __( '不正なリクエストメソッドです。', 'selfie-avatar-camera' ),
				),
				405
			);
		}

		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! $this->current_user_can_manage_own_photo() ) {
			wp_send_json_error(
				array(
					'message' => __( 'この操作を行う権限がありません。', 'selfie-avatar-camera' ),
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
				'message'   => __( '写真をリセットし、元のアイコンに戻しました。', 'selfie-avatar-camera' ),
			)
		);
	}

	/**
	 * ユーザーメタに保存された写真を配信するAJAXハンドラ。
	 *
	 * 読み取り専用の公開アバター画像配信のため未ログインでもアクセス可能とし、
	 * 撮影・変更・削除のみ認証・権限を必須とする。
	 *
	 * @since 1.6.0
	 * @since 1.7.0 サイト全体のアバター表示向けに公開キャッシュ配信へ変更。
	 *
	 * @return void
	 */
	public function handle_serve_photo(): void {
		$method = $this->get_request_method();

		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			header( 'Allow: GET, HEAD' );
			header( 'X-Content-Type-Options: nosniff' );
			status_header( 405 );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only avatar image endpoint validated by user_id and unguessable version token.
		$target_user_id = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Version token validated against stored random token via hash_equals().
		$requested_hash = isset( $_GET['v'] ) && is_string( $_GET['v'] ) ? sanitize_text_field( wp_unslash( $_GET['v'] ) ) : '';

		if ( $target_user_id <= 0 || 1 !== preg_match( '/^[a-f0-9]{16}$/', $requested_hash ) ) {
			header( 'X-Content-Type-Options: nosniff' );
			status_header( 404 );
			exit;
		}

		$photo = $this->storage->get_user_photo_binary( $target_user_id );

		if ( null === $photo || ! hash_equals( $photo['hash'], $requested_hash ) ) {
			header( 'X-Content-Type-Options: nosniff' );
			status_header( 404 );
			exit;
		}

		$etag = '"' . $photo['hash'] . '"';

		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && is_string( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) {
			$client_etag = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) );

			if ( $client_etag === $etag || $client_etag === 'W/' . $etag ) {
				header_remove( 'Expires' );
				header_remove( 'Pragma' );
				header( 'ETag: ' . $etag );
				header( 'Cache-Control: public, max-age=31536000, immutable' );
				status_header( 304 );
				exit;
			}
		}

		$ext = 'image/png' === $photo['mime'] ? 'png' : 'jpg';

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		header_remove( 'Expires' );
		header_remove( 'Pragma' );
		status_header( 200 );
		header( 'Content-Type: ' . $photo['mime'] );
		header( 'Content-Length: ' . (string) strlen( $photo['binary'] ) );
		header( 'Content-Disposition: inline; filename="avatar-' . $target_user_id . '.' . $ext . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; sandbox" );
		header( 'ETag: ' . $etag );
		header( 'Cache-Control: public, max-age=31536000, immutable' );

		if ( 'HEAD' !== $method ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw validated image binary with explicit Content-Type and nosniff header.
			echo $photo['binary'];
		}

		exit;
	}

	/**
	 * 現在のHTTPリクエストメソッドを大文字で取得する。
	 *
	 * @since 1.8.0
	 *
	 * @return string HTTPメソッド名（不明時は空文字）。
	 */
	private function get_request_method(): string {
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || ! is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			return '';
		}

		return strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	}

	/**
	 * 現在のリクエストがPOSTか判定する。
	 *
	 * @since 1.6.0
	 *
	 * @return bool POSTリクエストであればtrue。
	 */
	private function is_post_request(): bool {
		return 'POST' === $this->get_request_method();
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
