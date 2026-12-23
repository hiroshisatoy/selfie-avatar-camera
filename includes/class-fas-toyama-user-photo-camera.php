<?php
/**
 * ユーザー一覧画面のフック統合・UI出力クラス。
 *
 * @package Fas_Toyama_User_Photo_Camera
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ユーザー一覧画面のアイコン差し替えおよび撮影モーダルを制御するメインクラス。
 *
 * @since 1.0.0
 */
class Fas_Toyama_User_Photo_Camera {

	/**
	 * ストレージ管理インスタンス。
	 *
	 * @since 1.0.0
	 * @var Fas_Toyama_Photo_Storage
	 */
	private Fas_Toyama_Photo_Storage $storage;

	/**
	 * AJAXハンドラインスタンス。
	 *
	 * @since 1.0.0
	 * @var Fas_Toyama_Ajax_Handler
	 */
	private Fas_Toyama_Ajax_Handler $ajax_handler;

	/**
	 * ユーザー一覧テーブル描画中フラグ。
	 *
	 * @since 1.0.0
	 * @var bool
	 */
	private bool $in_users_table = false;

	/**
	 * コンストラクタ。
	 *
	 * @since 1.0.0
	 *
	 * @param Fas_Toyama_Photo_Storage $storage      ストレージ管理インスタンス。
	 * @param Fas_Toyama_Ajax_Handler  $ajax_handler AJAXハンドラインスタンス。
	 */
	public function __construct(
		Fas_Toyama_Photo_Storage $storage,
		Fas_Toyama_Ajax_Handler $ajax_handler
	) {
		$this->storage      = $storage;
		$this->ajax_handler = $ajax_handler;
	}

	/**
	 * 各種WordPressフックを登録する。
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register(): void {
		$this->ajax_handler->register();

		add_action( 'manage_users_extra_tablenav', array( $this, 'handle_users_tablenav' ), 10, 1 );
		add_filter( 'pre_get_avatar_data', array( $this, 'filter_users_list_avatar' ), 10, 2 );
		add_filter( 'user_row_actions', array( $this, 'add_user_row_action' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_footer-users.php', array( $this, 'render_camera_dialog' ) );
	}

	/**
	 * ユーザー一覧の前後タブナビを検知し、上部へ撮影ボタンを出力する。
	 *
	 * @since 1.0.0
	 *
	 * @param string $which タブナビ位置（'top' または 'bottom'）。
	 * @return void
	 */
	public function handle_users_tablenav( string $which ): void {
		if ( ! $this->is_users_screen() ) {
			return;
		}

		if ( 'top' === $which ) {
			$this->in_users_table = true;

			if ( is_user_logged_in() && current_user_can( 'list_users' ) ) {
				$has_photo    = $this->storage->has_user_photo( get_current_user_id() );
				$button_label = $has_photo
					? __( '自分の写真を撮り直す', 'fas-toyama-user-photo-camera' )
					: __( '自分の写真を撮影', 'fas-toyama-user-photo-camera' );
				?>
				<div class="alignleft actions fas-toyama-toolbar-actions">
					<button
						type="button"
						class="button fas-toyama-open-camera-button"
						data-fas-toyama-open-camera
					>
						<?php echo esc_html( $button_label ); ?>
					</button>
					<span
						id="fas-toyama-page-status"
						class="fas-toyama-page-status"
						role="status"
						aria-live="polite"
					></span>
				</div>
				<?php
			}

			return;
		}

		if ( 'bottom' === $which ) {
			$this->in_users_table = false;
		}
	}

	/**
	 * ユーザー一覧テーブル描画中のみ、撮影済み写真のURLへアバターを差し替える。
	 *
	 * @since 1.0.0
	 *
	 * @param array $args        アバターデータ配列。
	 * @param mixed $id_or_email ユーザーID・WP_User・メールアドレス等。
	 * @return array 差し替え後のアバターデータ配列。
	 */
	public function filter_users_list_avatar( array $args, mixed $id_or_email ): array {
		if ( ! $this->in_users_table || ! $this->is_users_screen() ) {
			return $args;
		}

		$user_id = $this->extract_user_id( $id_or_email );

		if ( $user_id <= 0 ) {
			return $args;
		}

		$photo_url = $this->storage->get_user_photo_url( $user_id );

		if ( '' === $photo_url ) {
			return $args;
		}

		$args['url']          = $photo_url;
		$args['found_avatar'] = true;

		return $args;
	}

	/**
	 * ユーザー一覧の自分の行に撮影アクションを追加する。
	 *
	 * @since 1.0.0
	 *
	 * @param array   $actions     既存の行アクション配列。
	 * @param WP_User $user_object 行の対象ユーザーオブジェクト。
	 * @return array 変更後の行アクション配列。
	 */
	public function add_user_row_action( array $actions, WP_User $user_object ): array {
		if ( ! $this->is_users_screen() || ! current_user_can( 'list_users' ) ) {
			return $actions;
		}

		$current_user_id = get_current_user_id();

		if ( $current_user_id <= 0 || $current_user_id !== (int) $user_object->ID ) {
			return $actions;
		}

		$has_photo = $this->storage->has_user_photo( $current_user_id );
		$label     = $has_photo
			? __( '写真を撮り直す', 'fas-toyama-user-photo-camera' )
			: __( '写真を撮る', 'fas-toyama-user-photo-camera' );

		$actions['fas_toyama_camera'] = sprintf(
			'<button type="button" class="button-link fas-toyama-row-camera-button" data-fas-toyama-open-camera>%s</button>',
			esc_html( $label )
		);

		return $actions;
	}

	/**
	 * ユーザー一覧画面用のCSSと素のJavaScriptを読み込む。
	 *
	 * @since 1.0.0
	 *
	 * @param string $hook_suffix 現在の管理画面フックサフィックス。
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( 'users.php' !== $hook_suffix || ! current_user_can( 'list_users' ) ) {
			return;
		}

		$handle = 'fas-toyama-user-photo-camera-admin';

		wp_enqueue_style(
			$handle,
			FAS_TOYAMA_USER_PHOTO_CAMERA_URL . 'assets/css/admin-users.css',
			array(),
			FAS_TOYAMA_USER_PHOTO_CAMERA_VERSION
		);

		wp_enqueue_script(
			$handle,
			FAS_TOYAMA_USER_PHOTO_CAMERA_URL . 'assets/js/admin-users.js',
			array(),
			FAS_TOYAMA_USER_PHOTO_CAMERA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$current_user_id = get_current_user_id();
		$config          = array(
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'nonce'         => wp_create_nonce( Fas_Toyama_Ajax_Handler::NONCE_ACTION ),
			'saveAction'    => Fas_Toyama_Ajax_Handler::ACTION_SAVE,
			'deleteAction'  => Fas_Toyama_Ajax_Handler::ACTION_DELETE,
			'currentUserId' => $current_user_id,
			'hasPhoto'      => $this->storage->has_user_photo( $current_user_id ),
			'imageSize'     => Fas_Toyama_Photo_Storage::IMAGE_SIZE,
			'i18n'          => array(
				'toolbarTake'      => __( '自分の写真を撮影', 'fas-toyama-user-photo-camera' ),
				'toolbarRetake'    => __( '自分の写真を撮り直す', 'fas-toyama-user-photo-camera' ),
				'rowTake'          => __( '写真を撮る', 'fas-toyama-user-photo-camera' ),
				'rowRetake'        => __( '写真を撮り直す', 'fas-toyama-user-photo-camera' ),
				'cameraStarting'   => __( 'カメラを起動しています...', 'fas-toyama-user-photo-camera' ),
				'cameraReady'      => __( 'カメラの準備ができました。「撮影する」を押してください。', 'fas-toyama-user-photo-camera' ),
				'previewReady'     => __( 'この写真でよければ「この写真を保存」を押してください。', 'fas-toyama-user-photo-camera' ),
				'saving'           => __( '保存しています...', 'fas-toyama-user-photo-camera' ),
				'deleting'         => __( '元のアイコンに戻しています...', 'fas-toyama-user-photo-camera' ),
				'insecureContext'  => __( 'カメラは HTTPS または localhost 環境でのみ利用できます。', 'fas-toyama-user-photo-camera' ),
				'unsupported'      => __( 'このブラウザはカメラ撮影に対応していません。', 'fas-toyama-user-photo-camera' ),
				'permissionDenied' => __( 'カメラの使用が許可されませんでした。ブラウザのカメラ権限（埋め込み表示の場合はiframeの許可設定）を確認してください。', 'fas-toyama-user-photo-camera' ),
				'cameraNotFound'   => __( '利用できるカメラが見つかりませんでした。カメラの接続を確認してください。', 'fas-toyama-user-photo-camera' ),
				'cameraInUse'      => __( 'カメラが他のアプリで使用中のため起動できませんでした。', 'fas-toyama-user-photo-camera' ),
				'cameraFailed'     => __( 'カメラの起動に失敗しました。環境を確認してもう一度お試しください。', 'fas-toyama-user-photo-camera' ),
				'captureFailed'    => __( '写真のキャプチャに失敗しました。もう一度撮影してください。', 'fas-toyama-user-photo-camera' ),
				'saveFailed'       => __( '写真の保存に失敗しました。時間をおいて再度お試しください。', 'fas-toyama-user-photo-camera' ),
				'deleteFailed'     => __( '元のアイコンに戻せませんでした。時間をおいて再度お試しください。', 'fas-toyama-user-photo-camera' ),
			),
		);

		wp_add_inline_script(
			$handle,
			'window.fasToyamaUserPhotoCamera = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}

	/**
	 * ユーザー一覧画面フッターへカメラ撮影用ネイティブdialog要素を出力する。
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function render_camera_dialog(): void {
		if ( ! current_user_can( 'list_users' ) ) {
			return;
		}

		$has_photo = $this->storage->has_user_photo( get_current_user_id() );
		?>
		<dialog
			id="fas-toyama-camera-dialog"
			class="fas-toyama-camera-dialog"
			closedby="any"
			aria-labelledby="fas-toyama-camera-dialog-title"
		>
			<div class="fas-toyama-camera-dialog__inner">
				<header class="fas-toyama-camera-dialog__header">
					<h1 id="fas-toyama-camera-dialog-title" class="fas-toyama-camera-dialog__title">
						<?php esc_html_e( '自分の写真を撮影', 'fas-toyama-user-photo-camera' ); ?>
					</h1>
					<button
						type="button"
						class="fas-toyama-camera-dialog__close"
						data-fas-toyama-close
						aria-label="<?php esc_attr_e( '閉じる', 'fas-toyama-user-photo-camera' ); ?>"
					>
						<span aria-hidden="true">&times;</span>
					</button>
				</header>

				<div class="fas-toyama-camera-dialog__body">
					<p
						id="fas-toyama-camera-status"
						class="fas-toyama-camera-dialog__status"
						role="status"
						aria-live="polite"
					></p>

					<div class="fas-toyama-camera-stage">
						<video
							id="fas-toyama-camera-video"
							class="fas-toyama-camera-stage__video"
							autoplay
							playsinline
							muted
						></video>
						<img
							id="fas-toyama-camera-preview"
							class="fas-toyama-camera-stage__preview"
							alt="<?php esc_attr_e( '撮影した自分の写真のプレビュー', 'fas-toyama-user-photo-camera' ); ?>"
							hidden
						/>
						<canvas
							id="fas-toyama-camera-canvas"
							class="fas-toyama-camera-stage__canvas"
							width="<?php echo esc_attr( (string) Fas_Toyama_Photo_Storage::IMAGE_SIZE ); ?>"
							height="<?php echo esc_attr( (string) Fas_Toyama_Photo_Storage::IMAGE_SIZE ); ?>"
							hidden
						></canvas>
					</div>

					<p class="fas-toyama-camera-dialog__hint">
						<?php esc_html_e( 'その場でカメラ撮影した写真のみアイコンに設定できます（中央を正方形に自動トリミングします）。', 'fas-toyama-user-photo-camera' ); ?>
					</p>
				</div>

				<footer class="fas-toyama-camera-dialog__footer">
					<div class="fas-toyama-camera-dialog__actions-primary">
						<button
							type="button"
							class="button button-primary"
							id="fas-toyama-capture-button"
							disabled
						>
							<?php esc_html_e( '撮影する', 'fas-toyama-user-photo-camera' ); ?>
						</button>
						<button
							type="button"
							class="button button-primary"
							id="fas-toyama-save-button"
							hidden
						>
							<?php esc_html_e( 'この写真を保存', 'fas-toyama-user-photo-camera' ); ?>
						</button>
						<button
							type="button"
							class="button"
							id="fas-toyama-retake-button"
							hidden
						>
							<?php esc_html_e( '撮り直す', 'fas-toyama-user-photo-camera' ); ?>
						</button>
					</div>

					<div class="fas-toyama-camera-dialog__actions-secondary">
						<button
							type="button"
							class="button button-link-delete"
							id="fas-toyama-delete-button"
							<?php echo $has_photo ? '' : 'hidden'; ?>
						>
							<?php esc_html_e( '元のアイコンに戻す', 'fas-toyama-user-photo-camera' ); ?>
						</button>
						<button
							type="button"
							class="button"
							data-fas-toyama-close
							autofocus
						>
							<?php esc_html_e( 'キャンセル', 'fas-toyama-user-photo-camera' ); ?>
						</button>
					</div>
				</footer>
			</div>
		</dialog>
		<?php
	}

	/**
	 * 現在表示中の管理画面がユーザー一覧画面か判定する。
	 *
	 * @since 1.0.0
	 *
	 * @return bool ユーザー一覧画面であればtrue。
	 */
	private function is_users_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		return $screen instanceof WP_Screen && 'users' === $screen->id;
	}

	/**
	 * pre_get_avatar_dataの引数からユーザーIDを安全に取り出す。
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $id_or_email ユーザーID・WP_User・メール等。
	 * @return int ユーザーID（取得できない場合は0）。
	 */
	private function extract_user_id( mixed $id_or_email ): int {
		if ( is_numeric( $id_or_email ) ) {
			return absint( $id_or_email );
		}

		if ( $id_or_email instanceof WP_User ) {
			return absint( $id_or_email->ID );
		}

		return 0;
	}
}
