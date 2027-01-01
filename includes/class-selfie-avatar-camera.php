<?php
/**
 * ユーザー一覧・プロフィール画面のフック統合・UI出力クラス。
 *
 * @package Selfie_Avatar_Camera
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ユーザー一覧およびプロフィール画面のアイコン差し替え・撮影モーダル・ホバー拡大を制御するメインクラス。
 *
 * @since 1.0.0
 */
class Selfie_Avatar_Camera {

	/**
	 * ストレージ管理インスタンス。
	 *
	 * @since 1.0.0
	 * @var Selfie_Avatar_Camera_Photo_Storage
	 */
	private Selfie_Avatar_Camera_Photo_Storage $storage;

	/**
	 * AJAXハンドラインスタンス。
	 *
	 * @since 1.0.0
	 * @var Selfie_Avatar_Camera_Ajax_Handler
	 */
	private Selfie_Avatar_Camera_Ajax_Handler $ajax_handler;

	/**
	 * コンストラクタ。
	 *
	 * @since 1.0.0
	 *
	 * @param Selfie_Avatar_Camera_Photo_Storage $storage      ストレージ管理インスタンス。
	 * @param Selfie_Avatar_Camera_Ajax_Handler  $ajax_handler AJAXハンドラインスタンス。
	 */
	public function __construct(
		Selfie_Avatar_Camera_Photo_Storage $storage,
		Selfie_Avatar_Camera_Ajax_Handler $ajax_handler
	) {
		$this->storage      = $storage;
		$this->ajax_handler = $ajax_handler;
	}

	/**
	 * 各種WordPressフックを登録する。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 プロフィール画面・ホバー拡大用のフックを追加。
	 * @since 1.7.0 サイト全体のアバター差し替えに対応。
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pre_get_avatar_data', array( $this, 'filter_avatar_data' ), 99, 2 );

		if ( ! is_admin() ) {
			return;
		}

		$this->ajax_handler->register();

		add_action( 'manage_users_extra_tablenav', array( $this, 'handle_users_tablenav' ), 10, 1 );

		add_filter( 'user_row_actions', array( $this, 'add_user_row_action' ), 10, 2 );
		add_filter( 'user_profile_picture_description', array( $this, 'add_profile_picture_camera_button' ), 10, 2 );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_footer-users.php', array( $this, 'render_footer_overlays' ) );
		add_action( 'admin_footer-profile.php', array( $this, 'render_footer_overlays' ) );
		add_action( 'admin_footer-user-edit.php', array( $this, 'render_footer_overlays' ) );
	}

	/**
	 * ユーザー一覧のタブナビ上部へ撮影ボタンを出力する。
	 *
	 * @since 1.0.0
	 *
	 * @param string $which タブナビ位置（'top' または 'bottom'）。
	 * @return void
	 */
	public function handle_users_tablenav( string $which ): void {
		if ( ! $this->is_users_screen() || 'top' !== $which ) {
			return;
		}

		if ( $this->current_user_can_manage_own_photo() && current_user_can( 'list_users' ) ) {
			$has_photo    = $this->storage->has_user_photo( get_current_user_id() );
			$button_label = $has_photo
				? __( '自分の写真を撮り直す', 'selfie-avatar-camera' )
				: __( '自分の写真を撮影', 'selfie-avatar-camera' );
			?>
			<div class="alignleft actions selfie-avatar-camera-toolbar-actions">
				<button
					type="button"
					class="button selfie-avatar-camera-open-camera-button"
					data-selfie-avatar-camera-open-camera
				>
					<?php echo esc_html( $button_label ); ?>
				</button>
				<span
					id="selfie-avatar-camera-page-status"
					class="selfie-avatar-camera-page-status"
					role="status"
					aria-live="polite"
				></span>
			</div>
			<?php
		}
	}

	/**
	 * 撮影済み写真が登録されているユーザーのアバターを差し替える。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 プロフィール画面のプロフィール写真欄にも対応。
	 * @since 1.7.0 サイト全体（管理バー・フロントエンド・コメント等を含む）のget_avatar()へ適用。
	 *
	 * @param array $args        アバターデータ配列。
	 * @param mixed $id_or_email ユーザーID・WP_User・WP_Post・WP_Comment・メールアドレス等。
	 * @return array 差し替え後のアバターデータ配列。
	 */
	public function filter_avatar_data( array $args, mixed $id_or_email ): array {
		if ( ! empty( $args['force_default'] ) ) {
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
		if ( ! $this->is_users_screen() || ! current_user_can( 'list_users' ) || ! $this->current_user_can_manage_own_photo() ) {
			return $actions;
		}

		$current_user_id = get_current_user_id();

		if ( $current_user_id !== (int) $user_object->ID ) {
			return $actions;
		}

		$has_photo = $this->storage->has_user_photo( $current_user_id );
		$label     = $has_photo
			? __( '写真を撮り直す', 'selfie-avatar-camera' )
			: __( '写真を撮る', 'selfie-avatar-camera' );

		$actions['selfie_avatar_camera'] = sprintf(
			'<button type="button" class="button-link selfie-avatar-camera-row-camera-button" data-selfie-avatar-camera-open-camera>%s</button>',
			esc_html( $label )
		);

		return $actions;
	}

	/**
	 * プロフィール画面の「プロフィール写真」欄に自分の写真撮影ボタンを追加する。
	 *
	 * @since 1.1.0
	 *
	 * @param string  $description  既存のプロフィール写真説明文。
	 * @param WP_User $profile_user 表示対象ユーザーオブジェクト。
	 * @return string ボタンを追加した説明HTML。
	 */
	public function add_profile_picture_camera_button( string $description, WP_User $profile_user ): string {
		if ( ! $this->is_profile_screen() || ! $this->current_user_can_manage_own_photo() ) {
			return $description;
		}

		$current_user_id = get_current_user_id();

		if ( $current_user_id !== (int) $profile_user->ID ) {
			return $description;
		}

		$has_photo    = $this->storage->has_user_photo( $current_user_id );
		$button_label = $has_photo
			? __( '自分の写真を撮り直す', 'selfie-avatar-camera' )
			: __( '自分の写真を撮影', 'selfie-avatar-camera' );

		$reset_hidden = $has_photo ? '' : ' hidden';
		$controls     = sprintf(
			'<span class="selfie-avatar-camera-profile-controls"><button type="button" class="button selfie-avatar-camera-open-camera-button" data-selfie-avatar-camera-open-camera>%1$s</button><button type="button" class="button button-link-delete selfie-avatar-camera-reset-photo-button" data-selfie-avatar-camera-reset-photo%2$s>%3$s</button><span id="selfie-avatar-camera-page-status" class="selfie-avatar-camera-page-status" role="status" aria-live="polite"></span></span>',
			esc_html( $button_label ),
			$reset_hidden,
			esc_html__( '写真をリセット', 'selfie-avatar-camera' )
		);

		if ( '' === $description ) {
			return $controls;
		}

		return $controls . $description;
	}

	/**
	 * ユーザー一覧・プロフィール画面用のCSSと素のJavaScriptを読み込む。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 profile.php と user-edit.php にも対応。
	 *
	 * @param string $hook_suffix 現在の管理画面フックサフィックス。
	 * @return void
	 */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		$allowed_hooks = array( 'users.php', 'profile.php', 'user-edit.php' );

		if ( ! in_array( $hook_suffix, $allowed_hooks, true ) ) {
			return;
		}

		if ( 'users.php' === $hook_suffix && ! current_user_can( 'list_users' ) ) {
			return;
		}

		if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
			return;
		}

		$handle = 'selfie-avatar-camera-admin';

		wp_enqueue_style(
			$handle,
			SELFIE_AVATAR_CAMERA_URL . 'assets/css/selfie-avatar-camera.css',
			array(),
			SELFIE_AVATAR_CAMERA_VERSION
		);

		wp_enqueue_script(
			$handle,
			SELFIE_AVATAR_CAMERA_URL . 'assets/js/selfie-avatar-camera.js',
			array(),
			SELFIE_AVATAR_CAMERA_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$current_user_id   = get_current_user_id();
		$can_manage_camera = $this->can_manage_camera_on_hook( $hook_suffix );
		$config            = array(
			'ajaxUrl'       => $can_manage_camera ? admin_url( 'admin-ajax.php' ) : '',
			'nonce'         => $can_manage_camera ? wp_create_nonce( Selfie_Avatar_Camera_Ajax_Handler::NONCE_ACTION ) : '',
			'saveAction'    => $can_manage_camera ? Selfie_Avatar_Camera_Ajax_Handler::ACTION_SAVE : '',
			'deleteAction'  => $can_manage_camera ? Selfie_Avatar_Camera_Ajax_Handler::ACTION_DELETE : '',
			'currentUserId' => $current_user_id,
			'hasPhoto'      => $can_manage_camera ? $this->storage->has_user_photo( $current_user_id ) : false,
			'imageSize'     => Selfie_Avatar_Camera_Photo_Storage::IMAGE_SIZE,
			'screen'        => $hook_suffix,
			'i18n'          => array(
				'toolbarTake'      => __( '自分の写真を撮影', 'selfie-avatar-camera' ),
				'toolbarRetake'    => __( '自分の写真を撮り直す', 'selfie-avatar-camera' ),
				'rowTake'          => __( '写真を撮る', 'selfie-avatar-camera' ),
				'rowRetake'        => __( '写真を撮り直す', 'selfie-avatar-camera' ),
				'resetLabel'       => __( '写真をリセット', 'selfie-avatar-camera' ),
				'zoomOpenHint'     => __( 'プロフィール写真を拡大表示', 'selfie-avatar-camera' ),
				'cameraStarting'   => __( 'カメラを起動しています...', 'selfie-avatar-camera' ),
				'cameraReady'      => __( 'カメラの準備ができました。フレームを選んで「撮影する」を押してください。', 'selfie-avatar-camera' ),
				'previewReady'     => __( 'この写真でよければ「この写真を保存」を押してください。', 'selfie-avatar-camera' ),
				'saving'           => __( '保存しています...', 'selfie-avatar-camera' ),
				'deleting'         => __( '写真をリセットしています...', 'selfie-avatar-camera' ),
				'insecureContext'  => __( 'カメラは HTTPS または localhost 環境でのみ利用できます。', 'selfie-avatar-camera' ),
				'unsupported'      => __( 'このブラウザーはカメラ撮影に対応していません。', 'selfie-avatar-camera' ),
				'permissionDenied' => __( 'カメラの使用が許可されませんでした。ブラウザーのカメラ権限 (埋め込み表示の場合は iframe の許可設定) を確認してください。', 'selfie-avatar-camera' ),
				'cameraNotFound'   => __( '利用できるカメラが見つかりませんでした。カメラの接続を確認してください。', 'selfie-avatar-camera' ),
				'cameraInUse'      => __( 'カメラが他のアプリで使用中のため起動できませんでした。', 'selfie-avatar-camera' ),
				'cameraFailed'     => __( 'カメラの起動に失敗しました。環境を確認してもう一度お試しください。', 'selfie-avatar-camera' ),
				'captureFailed'    => __( '写真のキャプチャに失敗しました。もう一度撮影してください。', 'selfie-avatar-camera' ),
				'saveFailed'       => __( '写真の保存に失敗しました。時間をおいて再度お試しください。', 'selfie-avatar-camera' ),
				'deleteFailed'     => __( '写真のリセットに失敗しました。時間をおいて再度お試しください。', 'selfie-avatar-camera' ),
				'sessionExpired'   => __( 'ページの有効期限が切れました。再読み込みしてからもう一度お試しください。', 'selfie-avatar-camera' ),
			),
		);

		wp_add_inline_script(
			$handle,
			'window.selfieAvatarCamera = ' . wp_json_encode( $config, JSON_HEX_TAG ) . ';',
			'before'
		);
	}

	/**
	 * フッターへホバー拡大用ポップオーバーおよびカメラ撮影モーダルを出力する。
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function render_footer_overlays(): void {
		if ( ! $this->is_supported_screen() || ! is_user_logged_in() ) {
			return;
		}

		$this->render_hover_zoom_popover();

		if ( $this->can_render_camera_dialog_on_current_screen() ) {
			$this->render_camera_dialog();
		}
	}

	/**
	 * 写真クリック拡大表示用のネイティブdialog要素を出力する。
	 *
	 * @since 1.1.0
	 * @since 1.3.0 ホバーポップオーバーからクリック起動モーダルdialogへ変更。
	 *
	 * @return void
	 */
	private function render_hover_zoom_popover(): void {
		?>
		<dialog
			id="selfie-avatar-camera-photo-zoom"
			class="selfie-avatar-camera-photo-zoom"
			closedby="any"
			aria-labelledby="selfie-avatar-camera-photo-zoom-title"
		>
			<div class="selfie-avatar-camera-photo-zoom__inner">
				<header class="selfie-avatar-camera-photo-zoom__header">
					<h2 id="selfie-avatar-camera-photo-zoom-title" class="selfie-avatar-camera-photo-zoom__title">
						<?php esc_html_e( 'プロフィール写真', 'selfie-avatar-camera' ); ?>
					</h2>
					<button
						type="button"
						class="selfie-avatar-camera-camera-dialog__close"
						data-selfie-avatar-camera-zoom-close
						aria-label="<?php esc_attr_e( '閉じる', 'selfie-avatar-camera' ); ?>"
						autofocus
					>
						<span aria-hidden="true">&times;</span>
					</button>
				</header>
				<div class="selfie-avatar-camera-photo-zoom__body">
					<div class="selfie-avatar-camera-photo-zoom__frame">
						<img
							id="selfie-avatar-camera-photo-zoom-image"
							class="selfie-avatar-camera-photo-zoom__image"
							alt="<?php esc_attr_e( '拡大したプロフィール写真', 'selfie-avatar-camera' ); ?>"
						/>
					</div>
					<p class="selfie-avatar-camera-photo-zoom__hint">
						<?php esc_html_e( '画像を右クリックして保存できます。', 'selfie-avatar-camera' ); ?>
					</p>
				</div>
			</div>
		</dialog>
		<?php
	}

	/**
	 * カメラ撮影用ネイティブdialog要素（フレーム選択・リアルタイムプレビュー付き）を出力する。
	 *
	 * @since 1.0.0
	 * @since 1.1.0 フレーム選択およびリアルタイムオーバーレイキャンバスを追加。
	 *
	 * @return void
	 */
	private function render_camera_dialog(): void {
		$has_photo       = $this->storage->has_user_photo( get_current_user_id() );
		$frames          = $this->get_frame_options();
		$can_show_reset  = $this->is_profile_screen();
		?>
		<dialog
			id="selfie-avatar-camera-camera-dialog"
			class="selfie-avatar-camera-camera-dialog"
			closedby="any"
			aria-labelledby="selfie-avatar-camera-camera-dialog-title"
		>
			<div class="selfie-avatar-camera-camera-dialog__inner">
				<header class="selfie-avatar-camera-camera-dialog__header">
					<h2 id="selfie-avatar-camera-camera-dialog-title" class="selfie-avatar-camera-camera-dialog__title">
						<?php esc_html_e( '自分の写真を撮影', 'selfie-avatar-camera' ); ?>
					</h2>
					<button
						type="button"
						class="selfie-avatar-camera-camera-dialog__close"
						data-selfie-avatar-camera-close
						aria-label="<?php esc_attr_e( '閉じる', 'selfie-avatar-camera' ); ?>"
					>
						<span aria-hidden="true">&times;</span>
					</button>
				</header>

				<div class="selfie-avatar-camera-camera-dialog__body">
					<p
						id="selfie-avatar-camera-camera-status"
						class="selfie-avatar-camera-camera-dialog__status"
						role="status"
						aria-live="polite"
					></p>

					<div class="selfie-avatar-camera-camera-stage">
						<video
							id="selfie-avatar-camera-camera-video"
							class="selfie-avatar-camera-camera-stage__video"
							autoplay
							playsinline
							muted
						></video>
						<canvas
							id="selfie-avatar-camera-camera-overlay"
							class="selfie-avatar-camera-camera-stage__overlay"
							width="<?php echo esc_attr( (string) Selfie_Avatar_Camera_Photo_Storage::IMAGE_SIZE ); ?>"
							height="<?php echo esc_attr( (string) Selfie_Avatar_Camera_Photo_Storage::IMAGE_SIZE ); ?>"
							aria-hidden="true"
						></canvas>
						<img
							id="selfie-avatar-camera-camera-preview"
							class="selfie-avatar-camera-camera-stage__preview"
							alt="<?php esc_attr_e( '撮影した自分の写真のプレビュー', 'selfie-avatar-camera' ); ?>"
							hidden
						/>
						<canvas
							id="selfie-avatar-camera-camera-canvas"
							class="selfie-avatar-camera-camera-stage__preview"
							width="<?php echo esc_attr( (string) Selfie_Avatar_Camera_Photo_Storage::IMAGE_SIZE ); ?>"
							height="<?php echo esc_attr( (string) Selfie_Avatar_Camera_Photo_Storage::IMAGE_SIZE ); ?>"
							role="img"
							aria-label="<?php esc_attr_e( '撮影した自分の写真のプレビュー', 'selfie-avatar-camera' ); ?>"
							hidden
						></canvas>
					</div>

					<fieldset id="selfie-avatar-camera-frame-picker" class="selfie-avatar-camera-frame-picker">
						<legend class="selfie-avatar-camera-frame-picker__legend">
							<?php esc_html_e( 'フレーム・エフェクトを選択', 'selfie-avatar-camera' ); ?>
						</legend>
						<div class="selfie-avatar-camera-frame-picker__options">
							<?php foreach ( $frames as $frame_id => $frame_label ) : ?>
								<label class="selfie-avatar-camera-frame-option">
									<input
										type="radio"
										name="selfie_avatar_camera_frame"
										value="<?php echo esc_attr( $frame_id ); ?>"
										class="selfie-avatar-camera-frame-option__input"
										<?php checked( 'none', $frame_id ); ?>
									/>
									<span class="selfie-avatar-camera-frame-option__label">
										<?php echo esc_html( $frame_label ); ?>
									</span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>

					<p class="selfie-avatar-camera-camera-dialog__hint">
						<?php esc_html_e( 'その場でカメラ撮影した写真のみアイコンに設定できます (選択したフレームやメガネがリアルタイムで反映されます)。', 'selfie-avatar-camera' ); ?>
					</p>
				</div>

				<footer class="selfie-avatar-camera-camera-dialog__footer">
					<div class="selfie-avatar-camera-camera-dialog__actions-primary">
						<button
							type="button"
							class="button button-primary"
							id="selfie-avatar-camera-capture-button"
							disabled
						>
							<?php esc_html_e( '撮影する', 'selfie-avatar-camera' ); ?>
						</button>
						<button
							type="button"
							class="button button-primary"
							id="selfie-avatar-camera-save-button"
							hidden
						>
							<?php esc_html_e( 'この写真を保存', 'selfie-avatar-camera' ); ?>
						</button>
						<button
							type="button"
							class="button"
							id="selfie-avatar-camera-retake-button"
							hidden
						>
							<?php esc_html_e( '撮り直す', 'selfie-avatar-camera' ); ?>
						</button>
					</div>

					<div class="selfie-avatar-camera-camera-dialog__actions-secondary">
						<?php if ( $can_show_reset ) : ?>
							<button
								type="button"
								class="button button-link-delete"
								id="selfie-avatar-camera-delete-button"
								data-selfie-avatar-camera-reset-photo
								<?php echo $has_photo ? '' : 'hidden'; ?>
							>
								<?php esc_html_e( '写真をリセット', 'selfie-avatar-camera' ); ?>
							</button>
						<?php endif; ?>
						<button
							type="button"
							class="button"
							data-selfie-avatar-camera-close
							autofocus
						>
							<?php esc_html_e( 'キャンセル', 'selfie-avatar-camera' ); ?>
						</button>
					</div>
				</footer>
			</div>
		</dialog>
		<?php
	}

	/**
	 * 撮影時に選択可能なフレーム一覧を返す。
	 *
	 * @since 1.1.0
	 *
	 * @return array<string, string> フレームID => 表示ラベルの連想配列。
	 */
	private function get_frame_options(): array {
		return array(
			'none'    => __( 'なし', 'selfie-avatar-camera' ),
			'circle'  => __( '丸い切り抜き', 'selfie-avatar-camera' ),
			'photo'   => __( '写真フレーム', 'selfie-avatar-camera' ),
			'flashy'  => __( '派手', 'selfie-avatar-camera' ),
			'glasses' => __( 'メガネ付き', 'selfie-avatar-camera' ),
		);
	}

	/**
	 * ログイン中ユーザーが自分の写真を操作できるか判定する。
	 *
	 * @since 1.1.0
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

	/**
	 * 指定フックサフィックスの画面で自分のカメラ撮影UIを有効化すべきか判定する。
	 *
	 * 他ユーザーの編集画面（user-edit.php?user_id=他人）では不要なNonceや撮影モーダルを出さない。
	 *
	 * @since 1.8.0
	 *
	 * @param string $hook_suffix 管理画面フックサフィックス。
	 * @return bool 有効化すべきであればtrue。
	 */
	private function can_manage_camera_on_hook( string $hook_suffix ): bool {
		if ( ! $this->current_user_can_manage_own_photo() ) {
			return false;
		}

		if ( 'users.php' === $hook_suffix ) {
			return current_user_can( 'list_users' );
		}

		if ( 'profile.php' === $hook_suffix ) {
			return true;
		}

		if ( 'user-edit.php' === $hook_suffix ) {
			return $this->is_editing_own_user_id();
		}

		return false;
	}

	/**
	 * 現在の画面でカメラ撮影モーダルを出力すべきか判定する。
	 *
	 * @since 1.8.0
	 *
	 * @return bool 出力すべきであればtrue。
	 */
	private function can_render_camera_dialog_on_current_screen(): bool {
		if ( ! $this->current_user_can_manage_own_photo() ) {
			return false;
		}

		if ( $this->is_users_screen() ) {
			return current_user_can( 'list_users' );
		}

		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen instanceof WP_Screen ) {
			return false;
		}

		if ( 'profile' === $screen->id ) {
			return true;
		}

		if ( 'user-edit' === $screen->id ) {
			return $this->is_editing_own_user_id();
		}

		return false;
	}

	/**
	 * user-edit.php で表示中の対象ユーザーがログイン中ユーザー本人か判定する。
	 *
	 * @since 1.8.0
	 *
	 * @return bool 本人であればtrue。
	 */
	private function is_editing_own_user_id(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Comparing current screen target user_id for conditional UI output only.
		$edited_user_id = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0;

		return $edited_user_id > 0 && $edited_user_id === get_current_user_id();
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
	 * 現在表示中の管理画面がプロフィール編集画面か判定する。
	 *
	 * @since 1.1.0
	 *
	 * @return bool profile または user-edit 画面であればtrue。
	 */
	private function is_profile_screen(): bool {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		return $screen instanceof WP_Screen && in_array( $screen->id, array( 'profile', 'user-edit' ), true );
	}

	/**
	 * 本プラグインの対象画面（ユーザー一覧またはプロフィール画面）か判定する。
	 *
	 * @since 1.1.0
	 *
	 * @return bool 対象画面であればtrue。
	 */
	private function is_supported_screen(): bool {
		return $this->is_users_screen() || $this->is_profile_screen();
	}

	/**
	 * pre_get_avatar_dataの引数からユーザーIDを安全に取り出す。
	 *
	 * @since 1.0.0
	 * @since 1.7.0 WP_Post・WP_Comment・メールアドレスからの解決に対応。
	 *
	 * @param mixed $id_or_email ユーザーID・WP_User・WP_Post・WP_Comment・メール等。
	 * @return int ユーザーID（取得できない場合は0）。
	 */
	private function extract_user_id( mixed $id_or_email ): int {
		if ( is_numeric( $id_or_email ) ) {
			return absint( $id_or_email );
		}

		if ( $id_or_email instanceof WP_User ) {
			return absint( $id_or_email->ID );
		}

		if ( $id_or_email instanceof WP_Post ) {
			return absint( $id_or_email->post_author );
		}

		if ( $id_or_email instanceof WP_Comment ) {
			if ( ! empty( $id_or_email->user_id ) ) {
				return absint( $id_or_email->user_id );
			}

			if ( ! empty( $id_or_email->comment_author_email ) && is_email( $id_or_email->comment_author_email ) ) {
				$user = get_user_by( 'email', $id_or_email->comment_author_email );
				return $user instanceof WP_User ? absint( $user->ID ) : 0;
			}

			return 0;
		}

		if ( is_string( $id_or_email ) && is_email( $id_or_email ) ) {
			$user = get_user_by( 'email', $id_or_email );
			return $user instanceof WP_User ? absint( $user->ID ) : 0;
		}

		return 0;
	}
}
