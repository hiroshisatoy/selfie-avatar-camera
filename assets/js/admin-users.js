( function () {
	'use strict';

	const config = window.fasToyamaUserPhotoCamera;

	if ( ! config ) {
		return;
	}

	const dialog = document.getElementById( 'fas-toyama-camera-dialog' );
	const videoEl = document.getElementById( 'fas-toyama-camera-video' );
	const previewEl = document.getElementById( 'fas-toyama-camera-preview' );
	const canvasEl = document.getElementById( 'fas-toyama-camera-canvas' );
	const statusEl = document.getElementById( 'fas-toyama-camera-status' );
	const pageStatusEl = document.getElementById( 'fas-toyama-page-status' );
	const captureBtn = document.getElementById( 'fas-toyama-capture-button' );
	const saveBtn = document.getElementById( 'fas-toyama-save-button' );
	const retakeBtn = document.getElementById( 'fas-toyama-retake-button' );
	const deleteBtn = document.getElementById( 'fas-toyama-delete-button' );

	if (
		! dialog ||
		! videoEl ||
		! previewEl ||
		! canvasEl ||
		! statusEl ||
		! captureBtn ||
		! saveBtn ||
		! retakeBtn ||
		! deleteBtn
	) {
		return;
	}

	const i18n = config.i18n || {};
	const imageSize = Number( config.imageSize ) || 256;

	let activeStream = null;
	let capturedBlob = null;
	let previewObjectUrl = '';
	let isBusy = false;
	let hasPhoto = Boolean( config.hasPhoto );
	let cameraSessionId = 0;

	/**
	 * ダイアログ内のステータスメッセージを更新する。
	 *
	 * @param {string}  message   表示するメッセージ。
	 * @param {string}  type      'info' | 'error' | 'success'。
	 * @param {boolean} announce  スクリーンリーダーにライブ通知する場合は true。
	 */
	function setStatus( message, type, announce ) {
		statusEl.classList.remove( 'is-error', 'is-success' );

		if ( 'error' === type ) {
			statusEl.classList.add( 'is-error' );
		} else if ( 'success' === type ) {
			statusEl.classList.add( 'is-success' );
		}

		statusEl.setAttribute( 'aria-live', announce ? 'polite' : 'off' );
		statusEl.textContent = message || '';
	}

	/**
	 * ページ上部の完了ステータスを更新する（モーダルを閉じた後に呼ぶ）。
	 *
	 * @param {string} message 表示するメッセージ。
	 */
	function setPageStatus( message ) {
		if ( ! pageStatusEl ) {
			return;
		}

		pageStatusEl.textContent = '';

		window.setTimeout( function () {
			pageStatusEl.textContent = message || '';
		}, 50 );
	}

	/**
	 * 実行中フラグに応じて操作ボタンの活性状態を切り替える。
	 *
	 * @param {boolean} busy 通信・処理中なら true。
	 */
	function setBusy( busy ) {
		isBusy = busy;
		saveBtn.disabled = busy || ! capturedBlob;
		retakeBtn.disabled = busy;
		deleteBtn.disabled = busy;
		saveBtn.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		deleteBtn.setAttribute( 'aria-busy', busy ? 'true' : 'false' );

		if ( busy ) {
			captureBtn.disabled = true;
		}
	}

	/**
	 * 稼働中のカメラストリームをすべて停止する。
	 */
	function stopCamera() {
		cameraSessionId += 1;

		if ( activeStream ) {
			activeStream.getTracks().forEach( function ( track ) {
				track.stop();
			} );
			activeStream = null;
		}

		if ( videoEl.srcObject ) {
			videoEl.srcObject = null;
		}
	}

	/**
	 * 撮影プレビュー用のBlobとObjectURLを破棄する。
	 */
	function clearCapturedPreview() {
		capturedBlob = null;

		if ( previewObjectUrl ) {
			URL.revokeObjectURL( previewObjectUrl );
			previewObjectUrl = '';
		}

		previewEl.removeAttribute( 'src' );
		previewEl.hidden = true;
	}

	/**
	 * ライブ撮影モードのUI表示へ切り替える。
	 */
	function showLiveMode() {
		clearCapturedPreview();
		videoEl.hidden = false;
		captureBtn.hidden = false;
		captureBtn.disabled = true;
		saveBtn.hidden = true;
		retakeBtn.hidden = true;
		deleteBtn.hidden = ! hasPhoto;
	}

	/**
	 * 撮影後プレビューモードのUI表示へ切り替える。
	 *
	 * @param {Blob} blob キャプチャ済み画像Blob。
	 */
	function showPreviewMode( blob ) {
		clearCapturedPreview();
		capturedBlob = blob;
		previewObjectUrl = URL.createObjectURL( blob );
		previewEl.src = previewObjectUrl;
		previewEl.hidden = false;
		videoEl.hidden = true;
		captureBtn.hidden = true;
		saveBtn.hidden = false;
		saveBtn.disabled = false;
		retakeBtn.hidden = false;
		retakeBtn.disabled = false;
		deleteBtn.hidden = ! hasPhoto;
		setStatus( i18n.previewReady || '', 'info', true );
		saveBtn.focus();
	}

	/**
	 * カメラエラーを日本語メッセージへ変換する。
	 *
	 * @param {unknown} error 例外オブジェクト。
	 * @return {string} 表示用エラーメッセージ。
	 */
	function resolveCameraErrorMessage( error ) {
		const errorName = error && 'string' === typeof error.name ? error.name : '';

		if ( 'NotAllowedError' === errorName || 'PermissionDeniedError' === errorName || 'SecurityError' === errorName ) {
			return i18n.permissionDenied || '';
		}

		if ( 'NotFoundError' === errorName || 'DevicesNotFoundError' === errorName ) {
			return i18n.cameraNotFound || '';
		}

		if ( 'NotReadableError' === errorName || 'TrackStartError' === errorName ) {
			return i18n.cameraInUse || '';
		}

		return i18n.cameraFailed || '';
	}

	/**
	 * カメラを起動し、ビデオ要素へストリームを接続する。
	 */
	async function startCamera() {
		stopCamera();
		showLiveMode();

		if ( ! window.isSecureContext ) {
			setStatus( i18n.insecureContext || '', 'error', true );
			return;
		}

		if ( ! navigator.mediaDevices || 'function' !== typeof navigator.mediaDevices.getUserMedia ) {
			setStatus( i18n.unsupported || '', 'error', true );
			return;
		}

		const currentSession = cameraSessionId;
		setStatus( i18n.cameraStarting || '', 'info', false );

		let stream = null;

		try {
			stream = await navigator.mediaDevices.getUserMedia( {
				video: {
					facingMode: { ideal: 'user' },
				},
				audio: false,
			} );
		} catch ( primaryError ) {
			if ( primaryError && 'OverconstrainedError' === primaryError.name ) {
				try {
					stream = await navigator.mediaDevices.getUserMedia( {
						video: true,
						audio: false,
					} );
				} catch ( fallbackError ) {
					if ( currentSession === cameraSessionId && dialog.open ) {
						setStatus( resolveCameraErrorMessage( fallbackError ), 'error', true );
					}
					return;
				}
			} else {
				if ( currentSession === cameraSessionId && dialog.open ) {
					setStatus( resolveCameraErrorMessage( primaryError ), 'error', true );
				}
				return;
			}
		}

		if ( currentSession !== cameraSessionId || ! dialog.open ) {
			stream.getTracks().forEach( function ( track ) {
				track.stop();
			} );
			return;
		}

		activeStream = stream;
		videoEl.srcObject = stream;

		try {
			await videoEl.play();
		} catch ( playError ) {
			stopCamera();
			setStatus( i18n.cameraFailed || '', 'error', true );
			return;
		}

		if ( currentSession !== cameraSessionId || ! dialog.open ) {
			stopCamera();
			return;
		}

		captureBtn.disabled = false;
		setStatus( i18n.cameraReady || '', 'info', true );
	}

	/**
	 * 現在のカメラ映像の中央を正方形でキャプチャする。
	 */
	function capturePhoto() {
		if ( isBusy || ! activeStream ) {
			return;
		}

		const videoWidth = videoEl.videoWidth;
		const videoHeight = videoEl.videoHeight;

		if ( ! videoWidth || ! videoHeight ) {
			setStatus( i18n.captureFailed || '', 'error', true );
			return;
		}

		const side = Math.min( videoWidth, videoHeight );
		const sx = Math.floor( ( videoWidth - side ) / 2 );
		const sy = Math.floor( ( videoHeight - side ) / 2 );

		canvasEl.width = imageSize;
		canvasEl.height = imageSize;

		const ctx = canvasEl.getContext( '2d' );

		if ( ! ctx ) {
			setStatus( i18n.captureFailed || '', 'error', true );
			return;
		}

		ctx.clearRect( 0, 0, imageSize, imageSize );
		ctx.drawImage( videoEl, sx, sy, side, side, 0, 0, imageSize, imageSize );

		canvasEl.toBlob(
			function ( blob ) {
				if ( ! blob ) {
					setStatus( i18n.captureFailed || '', 'error', true );
					return;
				}

				stopCamera();
				showPreviewMode( blob );
			},
			'image/jpeg',
			0.85
		);
	}

	/**
	 * ユーザー一覧画面上の自分のアイコン画像とボタン文言を即時更新する。
	 *
	 * @param {string}  avatarUrl 更新後のアバターURL。
	 * @param {boolean} nextHasPhoto 写真設定済みかどうか。
	 */
	function updateUsersListUi( avatarUrl, nextHasPhoto ) {
		hasPhoto = Boolean( nextHasPhoto );
		deleteBtn.hidden = ! hasPhoto;

		if ( avatarUrl && config.currentUserId ) {
			const userRow = document.getElementById( 'user-' + String( config.currentUserId ) );

			if ( userRow ) {
				const avatarImages = userRow.querySelectorAll( 'img.avatar' );

				avatarImages.forEach( function ( img ) {
					img.src = avatarUrl;
					img.setAttribute( 'srcset', avatarUrl + ' 2x' );
				} );
			}
		}

		document.querySelectorAll( '.fas-toyama-open-camera-button' ).forEach( function ( button ) {
			button.textContent = hasPhoto ? ( i18n.toolbarRetake || '' ) : ( i18n.toolbarTake || '' );
		} );

		document.querySelectorAll( '.fas-toyama-row-camera-button' ).forEach( function ( button ) {
			button.textContent = hasPhoto ? ( i18n.rowRetake || '' ) : ( i18n.rowTake || '' );
		} );
	}

	/**
	 * キャプチャ済み写真をサーバーへ送信して保存する。
	 */
	async function savePhoto() {
		if ( isBusy || ! capturedBlob ) {
			return;
		}

		setBusy( true );
		setStatus( i18n.saving || '', 'info', false );

		const formData = new FormData();
		formData.append( 'action', config.saveAction );
		formData.append( 'nonce', config.nonce );
		formData.append( 'photo', capturedBlob, 'camera-capture.jpg' );

		try {
			const response = await fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData,
			} );
			const payload = await response.json();

			if ( ! response.ok || ! payload || ! payload.success ) {
				const errorMessage =
					payload && payload.data && payload.data.message
						? payload.data.message
						: i18n.saveFailed || '';
				setStatus( errorMessage, 'error', true );
				return;
			}

			const data = payload.data || {};
			updateUsersListUi( data.avatarUrl || '', true );
			dialog.close( 'saved' );
			setPageStatus( data.message || '' );
		} catch ( error ) {
			setStatus( i18n.saveFailed || '', 'error', true );
		} finally {
			setBusy( false );
		}
	}

	/**
	 * 撮影済み写真を削除してデフォルトアイコンへ戻す。
	 */
	async function deletePhoto() {
		if ( isBusy || ! hasPhoto ) {
			return;
		}

		setBusy( true );
		setStatus( i18n.deleting || '', 'info', false );

		const formData = new FormData();
		formData.append( 'action', config.deleteAction );
		formData.append( 'nonce', config.nonce );

		try {
			const response = await fetch( config.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: formData,
			} );
			const payload = await response.json();

			if ( ! response.ok || ! payload || ! payload.success ) {
				const errorMessage =
					payload && payload.data && payload.data.message
						? payload.data.message
						: i18n.deleteFailed || '';
				setStatus( errorMessage, 'error', true );
				return;
			}

			const data = payload.data || {};
			updateUsersListUi( data.avatarUrl || '', false );
			dialog.close( 'deleted' );
			setPageStatus( data.message || '' );
		} catch ( error ) {
			setStatus( i18n.deleteFailed || '', 'error', true );
		} finally {
			setBusy( false );
		}
	}

	/**
	 * カメラ撮影モーダルを開く。
	 */
	function openDialog() {
		if ( dialog.open ) {
			return;
		}

		setStatus( '', 'info', false );
		dialog.showModal();
		startCamera();
	}

	// 撮影モーダル起動ボタン（ツールバーおよび自分の行アクション）。
	document.addEventListener( 'click', function ( event ) {
		const target = event.target;

		if ( ! ( target instanceof Element ) ) {
			return;
		}

		const openTrigger = target.closest( '[data-fas-toyama-open-camera]' );

		if ( openTrigger ) {
			event.preventDefault();
			openDialog();
			return;
		}

		const closeTrigger = target.closest( '[data-fas-toyama-close]' );

		if ( closeTrigger && dialog.contains( closeTrigger ) ) {
			event.preventDefault();
			dialog.close( 'cancel' );
		}
	} );

	captureBtn.addEventListener( 'click', capturePhoto );
	saveBtn.addEventListener( 'click', savePhoto );
	retakeBtn.addEventListener( 'click', function () {
		if ( ! isBusy ) {
			startCamera();
		}
	} );
	deleteBtn.addEventListener( 'click', deletePhoto );

	// モーダル終了時はカメラ停止・一時データ破棄・returnValue初期化を必ず行う。
	dialog.addEventListener( 'close', function () {
		stopCamera();
		clearCapturedPreview();
		setBusy( false );
		dialog.returnValue = '';
	} );

	// closedby="any" 非対応ブラウザ向けライトディスミスフォールバック。
	if ( ! ( 'closedBy' in HTMLDialogElement.prototype ) ) {
		let pressedOutside = false;

		const isOutsideDialog = function ( pointerEvent ) {
			const rect = dialog.getBoundingClientRect();
			return (
				pointerEvent.clientX < rect.left ||
				pointerEvent.clientX > rect.right ||
				pointerEvent.clientY < rect.top ||
				pointerEvent.clientY > rect.bottom
			);
		};

		dialog.addEventListener( 'pointerdown', function ( pointerEvent ) {
			pressedOutside = isOutsideDialog( pointerEvent );
		} );

		dialog.addEventListener( 'pointerup', function ( pointerEvent ) {
			if ( pressedOutside && isOutsideDialog( pointerEvent ) && ! isBusy ) {
				dialog.close( 'dismiss' );
			}
			pressedOutside = false;
		} );
	}

	window.addEventListener( 'pagehide', stopCamera );
}() );
