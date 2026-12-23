( function () {
	'use strict';

	const config = window.fasToyamaUserPhotoCamera;

	if ( ! config ) {
		return;
	}

	const i18n = config.i18n || {};
	const imageSize = Number( config.imageSize ) || 256;

	/* =========================================================================
	 * ホバー時の写真拡大プレビュー（ユーザー一覧・プロフィール画面共通）
	 * ========================================================================= */
	const zoomPopover = document.getElementById( 'fas-toyama-photo-zoom' );
	const zoomImage = document.getElementById( 'fas-toyama-photo-zoom-image' );
	const zoomCaption = document.getElementById( 'fas-toyama-photo-zoom-caption' );

	const supportsPopoverApi =
		Boolean( zoomPopover ) &&
		'function' === typeof zoomPopover.showPopover &&
		'function' === typeof zoomPopover.hidePopover;
	const supportsAnchorPosition =
		'undefined' !== typeof CSS &&
		'function' === typeof CSS.supports &&
		CSS.supports( 'position-area: inline-end' );

	let activeZoomTarget = null;
	let zoomHideTimer = 0;
	let zoomContextMenuPinned = false;

	/**
	 * 拡大対象となるアバター画像か判定する。
	 *
	 * @param {EventTarget|null} target イベントターゲット。
	 * @return {HTMLImageElement|null} 対象の画像要素。
	 */
	function findZoomableAvatar( target ) {
		if ( ! ( target instanceof Element ) ) {
			return null;
		}

		const avatar = target.closest( '#the-list img.avatar, .user-profile-picture img.avatar' );

		return avatar instanceof HTMLImageElement ? avatar : null;
	}

	/**
	 * srcsetまたはsrcから拡大表示に最適な画像URLを取得する。
	 *
	 * @param {HTMLImageElement} img 対象画像要素。
	 * @return {string} 画像URL。
	 */
	function resolveZoomImageUrl( img ) {
		const srcset = img.getAttribute( 'srcset' );

		if ( srcset ) {
			const candidates = srcset
				.split( ',' )
				.map( function ( entry ) {
					const parts = entry.trim().split( /\s+/ );
					const url = parts[ 0 ] || '';
					const descriptor = parts[ 1 ] || '1x';
					const weight = parseFloat( descriptor ) || 1;
					return { url: url, weight: weight };
				} )
				.filter( function ( item ) {
					return Boolean( item.url );
				} )
				.sort( function ( a, b ) {
					return b.weight - a.weight;
				} );

			if ( candidates.length > 0 ) {
				return candidates[ 0 ].url;
			}
		}

		return img.currentSrc || img.src || '';
	}

	/**
	 * アバターに紐づくユーザー名キャプションを取得する。
	 *
	 * @param {HTMLImageElement} img 対象画像要素。
	 * @return {string} 表示名。
	 */
	function resolveZoomCaption( img ) {
		const row = img.closest( 'tr' );

		if ( row && row.id && 0 === row.id.indexOf( 'user-' ) ) {
			const nameCell = row.querySelector( '.username strong' );

			if ( nameCell && nameCell.textContent ) {
				return nameCell.textContent.trim();
			}
		}

		const displayNameEl = document.getElementById( 'display_name' );

		if ( displayNameEl instanceof HTMLSelectElement && displayNameEl.selectedOptions.length > 0 ) {
			return displayNameEl.selectedOptions[ 0 ].textContent.trim();
		}

		const userLoginEl = document.getElementById( 'user_login' );

		if ( userLoginEl instanceof HTMLInputElement && userLoginEl.value ) {
			return userLoginEl.value.trim();
		}

		return '';
	}

	/**
	 * Anchor Positioning 非対応ブラウザ向けに拡大カードの座標を計算して配置する。
	 *
	 * @param {HTMLImageElement} anchorImg 基準となるアバター画像要素。
	 */
	function positionZoomFallback( anchorImg ) {
		if ( ! zoomPopover ) {
			return;
		}

		const gap = 12;
		const margin = 12;
		const anchorRect = anchorImg.getBoundingClientRect();
		const cardWidth = zoomPopover.offsetWidth || 246;
		const cardHeight = zoomPopover.offsetHeight || 276;

		let left = anchorRect.right + gap;

		if ( left + cardWidth > window.innerWidth - margin ) {
			left = anchorRect.left - cardWidth - gap;
		}

		if ( left < margin ) {
			left = Math.max( margin, Math.min( anchorRect.left, window.innerWidth - cardWidth - margin ) );
		}

		let top = anchorRect.top;

		if ( top + cardHeight > window.innerHeight - margin ) {
			top = window.innerHeight - cardHeight - margin;
		}

		if ( top < margin ) {
			top = margin;
		}

		zoomPopover.classList.add( 'is-js-positioned' );
		zoomPopover.style.left = Math.round( left ) + 'px';
		zoomPopover.style.top = Math.round( top ) + 'px';
	}

	/**
	 * 拡大プレビューの非表示予約を解除する。
	 */
	function cancelZoomHide() {
		if ( zoomHideTimer ) {
			window.clearTimeout( zoomHideTimer );
			zoomHideTimer = 0;
		}
	}

	/**
	 * 拡大プレビューを即座に閉じる。
	 */
	function hidePhotoZoom() {
		cancelZoomHide();
		zoomContextMenuPinned = false;

		if ( activeZoomTarget ) {
			activeZoomTarget.classList.remove( 'is-fas-toyama-zoom-anchor' );
			activeZoomTarget = null;
		}

		if ( ! zoomPopover ) {
			return;
		}

		if ( supportsPopoverApi ) {
			try {
				if ( zoomPopover.matches( ':popover-open' ) ) {
					zoomPopover.hidePopover();
				}
			} catch ( error ) {
				// すでに閉じている場合は無視する。
			}
		} else {
			zoomPopover.classList.remove( 'is-open' );
		}
	}

	/**
	 * ポインター移動時のちらつきを防ぐため、わずかな猶予を設けて閉じる。
	 */
	function scheduleZoomHide() {
		if ( zoomContextMenuPinned ) {
			return;
		}

		cancelZoomHide();
		zoomHideTimer = window.setTimeout( hidePhotoZoom, 120 );
	}

	/**
	 * 指定されたアバター画像を拡大プレビュー表示する。
	 *
	 * @param {HTMLImageElement} img 対象アバター画像。
	 */
	function showPhotoZoom( img ) {
		if ( ! zoomPopover || ! zoomImage ) {
			return;
		}

		const dialogEl = document.getElementById( 'fas-toyama-camera-dialog' );

		if ( dialogEl && dialogEl.open ) {
			return;
		}

		const zoomUrl = resolveZoomImageUrl( img );

		if ( ! zoomUrl ) {
			return;
		}

		cancelZoomHide();

		if ( activeZoomTarget && activeZoomTarget !== img ) {
			activeZoomTarget.classList.remove( 'is-fas-toyama-zoom-anchor' );
		}

		activeZoomTarget = img;
		zoomImage.src = zoomUrl;

		if ( zoomCaption ) {
			zoomCaption.textContent = resolveZoomCaption( img );
		}

		if ( supportsAnchorPosition ) {
			zoomPopover.classList.remove( 'is-js-positioned' );
			zoomPopover.style.left = '';
			zoomPopover.style.top = '';
			img.classList.add( 'is-fas-toyama-zoom-anchor' );
		}

		if ( supportsPopoverApi ) {
			try {
				if ( ! zoomPopover.matches( ':popover-open' ) ) {
					zoomPopover.showPopover();
				}
			} catch ( error ) {
				zoomPopover.classList.add( 'is-open' );
			}
		} else {
			zoomPopover.classList.add( 'is-open' );
		}

		if ( ! supportsAnchorPosition ) {
			positionZoomFallback( img );
		}
	}

	if ( zoomPopover && zoomImage ) {
		document.addEventListener( 'pointerover', function ( event ) {
			if ( 'touch' === event.pointerType ) {
				return;
			}

			const avatar = findZoomableAvatar( event.target );

			if ( avatar ) {
				showPhotoZoom( avatar );
			}
		} );

		document.addEventListener( 'pointerout', function ( event ) {
			if ( 'touch' === event.pointerType ) {
				return;
			}

			const avatar = findZoomableAvatar( event.target );

			if ( ! avatar ) {
				return;
			}

			const related = event.relatedTarget;

			if ( related instanceof Node && ( avatar.contains( related ) || zoomPopover.contains( related ) ) ) {
				return;
			}

			scheduleZoomHide();
		} );

		zoomPopover.addEventListener( 'pointerenter', cancelZoomHide );
		zoomPopover.addEventListener( 'contextmenu', function () {
			zoomContextMenuPinned = true;
			cancelZoomHide();
		} );
		zoomPopover.addEventListener( 'pointerleave', function ( event ) {
			const related = event.relatedTarget;

			if ( related instanceof Node && activeZoomTarget && activeZoomTarget.contains( related ) ) {
				return;
			}

			scheduleZoomHide();
		} );

		document.addEventListener( 'pointerdown', function ( event ) {
			if ( ! zoomContextMenuPinned ) {
				return;
			}

			const target = event.target;

			if ( target instanceof Node && zoomPopover.contains( target ) ) {
				return;
			}

			hidePhotoZoom();
		} );

		window.addEventListener( 'blur', function () {
			if ( zoomContextMenuPinned ) {
				zoomContextMenuPinned = false;
			}
		} );

		// WCAG 1.4.13: Escapeキーでホバー中も即座に拡大プレビューを閉じられるようにする。
		document.addEventListener( 'keydown', function ( event ) {
			if ( 'Escape' === event.key && activeZoomTarget ) {
				hidePhotoZoom();
			}
		} );

		window.addEventListener(
			'scroll',
			function () {
				if ( activeZoomTarget && ! supportsAnchorPosition ) {
					hidePhotoZoom();
				}
			},
			true
		);
	}

	/* =========================================================================
	 * カメラ撮影モーダル・リアルタイムフレーム＆メガネ合成
	 * ========================================================================= */
	const dialog = document.getElementById( 'fas-toyama-camera-dialog' );
	const stageEl = dialog ? dialog.querySelector( '.fas-toyama-camera-stage' ) : null;
	const videoEl = document.getElementById( 'fas-toyama-camera-video' );
	const overlayEl = document.getElementById( 'fas-toyama-camera-overlay' );
	const previewEl = document.getElementById( 'fas-toyama-camera-preview' );
	const canvasEl = document.getElementById( 'fas-toyama-camera-canvas' );
	const statusEl = document.getElementById( 'fas-toyama-camera-status' );
	const pageStatusEl = document.getElementById( 'fas-toyama-page-status' );
	const framePicker = document.getElementById( 'fas-toyama-frame-picker' );
	const captureBtn = document.getElementById( 'fas-toyama-capture-button' );
	const saveBtn = document.getElementById( 'fas-toyama-save-button' );
	const retakeBtn = document.getElementById( 'fas-toyama-retake-button' );
	const deleteBtn = document.getElementById( 'fas-toyama-delete-button' );

	if (
		! dialog ||
		! stageEl ||
		! videoEl ||
		! overlayEl ||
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

	const rawCaptureCanvas = document.createElement( 'canvas' );
	rawCaptureCanvas.width = imageSize;
	rawCaptureCanvas.height = imageSize;

	let activeStream = null;
	let capturedBlob = null;
	let capturedMimeType = 'image/jpeg';
	let hasRawCapture = false;
	let isBusy = false;
	let hasPhoto = Boolean( config.hasPhoto );
	let selectedFrame = 'none';
	let cameraSessionId = 0;

	/**
	 * 今日の日付を YYYY.MM.DD 形式で返す（写真フレーム用）。
	 *
	 * @return {string} 日付文字列。
	 */
	function formatTodayStamp() {
		const now = new Date();
		const year = String( now.getFullYear() );
		const month = String( now.getMonth() + 1 ).padStart( 2, '0' );
		const day = String( now.getDate() ).padStart( 2, '0' );

		return year + '.' + month + '.' + day;
	}

	/**
	 * 角丸矩形のパスを作成する。
	 *
	 * @param {CanvasRenderingContext2D} ctx    2Dコンテキスト。
	 * @param {number}                   x      左上X。
	 * @param {number}                   y      左上Y。
	 * @param {number}                   width  幅。
	 * @param {number}                   height 高さ。
	 * @param {number}                   radius 角丸半径。
	 */
	function traceRoundedRect( ctx, x, y, width, height, radius ) {
		const r = Math.min( radius, width / 2, height / 2 );
		ctx.beginPath();
		ctx.moveTo( x + r, y );
		ctx.lineTo( x + width - r, y );
		ctx.quadraticCurveTo( x + width, y, x + width, y + r );
		ctx.lineTo( x + width, y + height - r );
		ctx.quadraticCurveTo( x + width, y + height, x + width - r, y + height );
		ctx.lineTo( x + r, y + height );
		ctx.quadraticCurveTo( x, y + height, x, y + height - r );
		ctx.lineTo( x, y + r );
		ctx.quadraticCurveTo( x, y, x + r, y );
		ctx.closePath();
	}

	/**
	 * 4芒星のキラキラを描画する。
	 *
	 * @param {CanvasRenderingContext2D} ctx    2Dコンテキスト。
	 * @param {number}                   cx     中心X。
	 * @param {number}                   cy     中心Y。
	 * @param {number}                   outerR 外半径。
	 * @param {number}                   innerR 内半径。
	 * @param {string}                   color  塗りつぶし色。
	 */
	function drawSparkle( ctx, cx, cy, outerR, innerR, color ) {
		ctx.save();
		ctx.beginPath();

		for ( let i = 0; i < 8; i += 1 ) {
			const angle = ( i * Math.PI ) / 4 - Math.PI / 2;
			const r = 0 === i % 2 ? outerR : innerR;
			const px = cx + Math.cos( angle ) * r;
			const py = cy + Math.sin( angle ) * r;

			if ( 0 === i ) {
				ctx.moveTo( px, py );
			} else {
				ctx.lineTo( px, py );
			}
		}

		ctx.closePath();
		ctx.fillStyle = color;
		ctx.fill();
		ctx.restore();
	}

	/**
	 * 写真フレーム（ポラロイド風）のウィンドウ領域を返す。
	 *
	 * @param {number} size キャンバス1辺サイズ。
	 * @return {{x: number, y: number, w: number, h: number}} 写真表示領域。
	 */
	function getPhotoFrameWindow( size ) {
		const sideMargin = Math.round( size * 0.075 );
		const topMargin = Math.round( size * 0.07 );
		const bottomMargin = Math.round( size * 0.21 );

		return {
			x: sideMargin,
			y: topMargin,
			w: size - sideMargin * 2,
			h: size - topMargin - bottomMargin,
		};
	}

	/**
	 * 派手フレームを描画する。
	 *
	 * @param {CanvasRenderingContext2D} ctx  2Dコンテキスト。
	 * @param {number}                   size キャンバスサイズ。
	 */
	function drawFlashyFrame( ctx, size ) {
		const borderWidth = Math.max( 10, Math.round( size * 0.065 ) );
		const gradient = ctx.createLinearGradient( 0, 0, size, size );
		gradient.addColorStop( 0, '#ff2e93' );
		gradient.addColorStop( 0.22, '#ff9900' );
		gradient.addColorStop( 0.45, '#ffe600' );
		gradient.addColorStop( 0.68, '#00e5a0' );
		gradient.addColorStop( 0.85, '#00b7ff' );
		gradient.addColorStop( 1, '#9b51e0' );

		// 外周レインボー枠。
		ctx.save();
		ctx.lineWidth = borderWidth;
		ctx.strokeStyle = gradient;
		ctx.strokeRect(
			borderWidth / 2,
			borderWidth / 2,
			size - borderWidth,
			size - borderWidth
		);

		// 内側のゴールドアクセント線。
		const innerOffset = borderWidth + 2;
		ctx.lineWidth = Math.max( 2, size * 0.012 );
		ctx.strokeStyle = '#ffd700';
		ctx.strokeRect(
			innerOffset,
			innerOffset,
			size - innerOffset * 2,
			size - innerOffset * 2
		);

		// 四隅のキラキラ星。
		const corner = borderWidth * 1.15;
		drawSparkle( ctx, corner, corner, size * 0.068, size * 0.022, '#fff7b2' );
		drawSparkle( ctx, corner, corner, size * 0.044, size * 0.014, '#ffffff' );

		drawSparkle( ctx, size - corner, corner, size * 0.064, size * 0.02, '#ffe600' );
		drawSparkle( ctx, size - corner, corner, size * 0.038, size * 0.012, '#ffffff' );

		drawSparkle( ctx, corner, size - corner, size * 0.06, size * 0.02, '#ff6ec7' );
		drawSparkle( ctx, corner, size - corner, size * 0.036, size * 0.012, '#ffffff' );

		drawSparkle( ctx, size - corner, size - corner, size * 0.068, size * 0.022, '#5ce1e6' );
		drawSparkle( ctx, size - corner, size - corner, size * 0.042, size * 0.014, '#ffffff' );

		// 周囲のパーティーコンフェッティ（顔の中央は遮らない外周配置）。
		const confetti = [
			[ 0.25, 0.04, 0.018, '#ffffff' ],
			[ 0.5, 0.045, 0.022, '#fff066' ],
			[ 0.74, 0.04, 0.017, '#ff6ec7' ],
			[ 0.96, 0.28, 0.018, '#ffe600' ],
			[ 0.955, 0.52, 0.02, '#ffffff' ],
			[ 0.96, 0.74, 0.017, '#ff2e93' ],
			[ 0.75, 0.96, 0.019, '#fff066' ],
			[ 0.5, 0.955, 0.022, '#ffffff' ],
			[ 0.26, 0.96, 0.018, '#00e5a0' ],
			[ 0.04, 0.72, 0.018, '#5ce1e6' ],
			[ 0.045, 0.48, 0.02, '#fff066' ],
			[ 0.04, 0.26, 0.017, '#ffffff' ],
		];

		confetti.forEach( function ( dot ) {
			ctx.beginPath();
			ctx.arc( size * dot[ 0 ], size * dot[ 1 ], size * dot[ 2 ], 0, Math.PI * 2 );
			ctx.fillStyle = dot[ 3 ];
			ctx.fill();
		} );

		// 小さなアクセント星。
		drawSparkle( ctx, size * 0.16, size * 0.14, size * 0.032, size * 0.011, '#ffffff' );
		drawSparkle( ctx, size * 0.85, size * 0.15, size * 0.028, size * 0.01, '#fff066' );
		drawSparkle( ctx, size * 0.84, size * 0.84, size * 0.03, size * 0.01, '#ffffff' );

		ctx.restore();
	}

	/**
	 * リアルタイムメガネオーバーレイを描画する。
	 *
	 * @param {CanvasRenderingContext2D} ctx  2Dコンテキスト。
	 * @param {number}                   size キャンバスサイズ。
	 */
	function drawGlassesOverlay( ctx, size ) {
		const cx = size * 0.5;
		const cy = size * 0.44;
		const lensW = size * 0.255;
		const lensH = size * 0.168;
		const bridgeW = size * 0.072;
		const leftX = cx - bridgeW / 2 - lensW;
		const rightX = cx + bridgeW / 2;
		const topY = cy - lensH / 2;
		const radius = size * 0.038;
		const strokeW = Math.max( 4, size * 0.025 );

		ctx.save();

		// 左右のテンプル（つる）をさりげなく外側へ伸ばす。
		ctx.strokeStyle = '#181b20';
		ctx.lineWidth = Math.max( 3, size * 0.018 );
		ctx.lineCap = 'round';

		ctx.beginPath();
		ctx.moveTo( leftX, topY + lensH * 0.26 );
		ctx.lineTo( leftX - size * 0.095, topY + lensH * 0.16 );
		ctx.moveTo( rightX + lensW, topY + lensH * 0.26 );
		ctx.lineTo( rightX + lensW + size * 0.095, topY + lensH * 0.16 );
		ctx.stroke();

		// レンズ（透け感＋斜めハイライト）＋黒ぶちフレームを描画。
		[ leftX, rightX ].forEach( function ( lx ) {
			ctx.save();
			traceRoundedRect( ctx, lx, topY, lensW, lensH, radius );
			ctx.fillStyle = 'rgba(30, 58, 95, 0.18)';
			ctx.fill();

			// レンズ内側の斜め光沢反射。
			ctx.clip();
			ctx.fillStyle = 'rgba(255, 255, 255, 0.42)';
			ctx.beginPath();
			ctx.moveTo( lx + lensW * 0.16, topY );
			ctx.lineTo( lx + lensW * 0.34, topY );
			ctx.lineTo( lx + lensW * 0.14, topY + lensH );
			ctx.lineTo( lx - lensW * 0.04, topY + lensH );
			ctx.closePath();
			ctx.fill();

			ctx.fillStyle = 'rgba(255, 255, 255, 0.24)';
			ctx.beginPath();
			ctx.moveTo( lx + lensW * 0.42, topY );
			ctx.lineTo( lx + lensW * 0.5, topY );
			ctx.lineTo( lx + lensW * 0.3, topY + lensH );
			ctx.lineTo( lx + lensW * 0.22, topY + lensH );
			ctx.closePath();
			ctx.fill();
			ctx.restore();

			// フレーム本体。
			traceRoundedRect( ctx, lx, topY, lensW, lensH, radius );
			ctx.lineWidth = strokeW;
			ctx.strokeStyle = '#181b20';
			ctx.stroke();

			// フレーム上部の控えめなツヤ線。
			ctx.beginPath();
			ctx.moveTo( lx + radius * 0.8, topY + 1 );
			ctx.lineTo( lx + lensW - radius * 0.8, topY + 1 );
			ctx.lineWidth = Math.max( 1.5, size * 0.007 );
			ctx.strokeStyle = 'rgba(255, 255, 255, 0.32)';
			ctx.stroke();
		} );

		// 鼻あてブリッジ。
		ctx.beginPath();
		ctx.moveTo( leftX + lensW - 1, topY + lensH * 0.36 );
		ctx.quadraticCurveTo( cx, topY + lensH * 0.16, rightX + 1, topY + lensH * 0.36 );
		ctx.lineWidth = strokeW;
		ctx.strokeStyle = '#181b20';
		ctx.stroke();

		// 外側コーナーのシルバーリベット飾り。
		ctx.fillStyle = '#dcdcde';
		ctx.beginPath();
		ctx.arc( leftX + size * 0.012, topY + lensH * 0.22, size * 0.007, 0, Math.PI * 2 );
		ctx.arc( rightX + lensW - size * 0.012, topY + lensH * 0.22, size * 0.007, 0, Math.PI * 2 );
		ctx.fill();

		ctx.restore();
	}

	/**
	 * 丸い切り抜きフレームのリング枠を描画する。
	 *
	 * @param {CanvasRenderingContext2D} ctx    2Dコンテキスト。
	 * @param {number}                   size   キャンバスサイズ。
	 * @param {boolean}                  isLive ライブプレビュー用マスクを含めるか。
	 */
	function drawCircleFrame( ctx, size, isLive ) {
		const cx = size / 2;
		const cy = size / 2;
		const radius = size * 0.46;

		ctx.save();

		if ( isLive ) {
			ctx.beginPath();
			ctx.rect( 0, 0, size, size );
			ctx.arc( cx, cy, radius, 0, Math.PI * 2, true );
			ctx.fillStyle = 'rgba(29, 35, 39, 0.78)';
			ctx.fill( 'evenodd' );
		}

		// 白の外リングとブルーの内アクセントリング。
		ctx.beginPath();
		ctx.arc( cx, cy, radius, 0, Math.PI * 2 );
		ctx.lineWidth = Math.max( 5, size * 0.032 );
		ctx.strokeStyle = '#ffffff';
		ctx.stroke();

		ctx.beginPath();
		ctx.arc( cx, cy, radius + size * 0.015, 0, Math.PI * 2 );
		ctx.lineWidth = Math.max( 2, size * 0.01 );
		ctx.strokeStyle = '#2271b1';
		ctx.stroke();

		ctx.restore();
	}

	/**
	 * 写真フレーム（ポラロイド風）の枠と日付を描画する。
	 *
	 * @param {CanvasRenderingContext2D} ctx  2Dコンテキスト。
	 * @param {number}                   size キャンバスサイズ。
	 */
	function drawPhotoFrameBorder( ctx, size ) {
		const win = getPhotoFrameWindow( size );

		ctx.save();

		// ポラロイド台紙部分（写真窓をくり抜いた外側）。
		ctx.beginPath();
		ctx.rect( 0, 0, size, size );
		ctx.rect( win.x, win.y, win.w, win.h );
		ctx.fillStyle = '#faf8f5';
		ctx.fill( 'evenodd' );

		// 外周の微細な縁取り。
		ctx.strokeStyle = '#d8d2c8';
		ctx.lineWidth = Math.max( 2, size * 0.012 );
		ctx.strokeRect( 1, 1, size - 2, size - 2 );

		// 写真窓の内側シャドウライン。
		ctx.strokeStyle = 'rgba(0, 0, 0, 0.16)';
		ctx.lineWidth = Math.max( 1.5, size * 0.008 );
		ctx.strokeRect( win.x, win.y, win.w, win.h );

		// 下部余白に撮影日の日付スタンプ。
		const dateY = win.y + win.h + ( size - ( win.y + win.h ) ) * 0.56;
		ctx.fillStyle = '#5c574f';
		ctx.font = '600 ' + Math.round( size * 0.056 ) + 'px ui-monospace, SFMono-Regular, Menlo, monospace';
		ctx.textAlign = 'center';
		ctx.textBaseline = 'middle';
		ctx.fillText( formatTodayStamp(), size / 2, dateY );

		ctx.restore();
	}

	/**
	 * ライブカメラプレビュー上に選択中フレーム／メガネをリアルタイム描画する。
	 *
	 * @param {string} frameId フレームID。
	 */
	function renderLiveOverlay( frameId ) {
		overlayEl.width = imageSize;
		overlayEl.height = imageSize;

		const ctx = overlayEl.getContext( '2d' );

		if ( ! ctx ) {
			return;
		}

		ctx.clearRect( 0, 0, imageSize, imageSize );

		if ( 'circle' === frameId ) {
			drawCircleFrame( ctx, imageSize, true );
		} else if ( 'photo' === frameId ) {
			drawPhotoFrameBorder( ctx, imageSize );
		} else if ( 'flashy' === frameId ) {
			drawFlashyFrame( ctx, imageSize );
		} else if ( 'glasses' === frameId ) {
			drawGlassesOverlay( ctx, imageSize );
		}
	}

	/**
	 * rawCaptureCanvas のスナップショットに選択中フレームを合成し、Blobを生成する。
	 *
	 * @param {string}   frameId  フレームID。
	 * @param {Function} callback 生成完了コールバック (blob, mimeType)。
	 */
	function compositeCapturedFrame( frameId, callback ) {
		canvasEl.width = imageSize;
		canvasEl.height = imageSize;

		const ctx = canvasEl.getContext( '2d' );

		if ( ! ctx ) {
			callback( null, 'image/jpeg' );
			return;
		}

		ctx.clearRect( 0, 0, imageSize, imageSize );

		if ( 'circle' === frameId ) {
			const radius = imageSize * 0.46;
			ctx.save();
			ctx.beginPath();
			ctx.arc( imageSize / 2, imageSize / 2, radius, 0, Math.PI * 2 );
			ctx.clip();
			ctx.drawImage( rawCaptureCanvas, 0, 0, imageSize, imageSize );
			ctx.restore();
			drawCircleFrame( ctx, imageSize, false );
		} else if ( 'photo' === frameId ) {
			const win = getPhotoFrameWindow( imageSize );
			const srcRatio = 1;
			const winRatio = win.w / win.h;
			let srcX = 0;
			let srcY = 0;
			let srcW = imageSize;
			let srcH = imageSize;

			if ( winRatio > srcRatio ) {
				srcH = imageSize / winRatio;
				srcY = ( imageSize - srcH ) / 2;
			} else {
				srcW = imageSize * winRatio;
				srcX = ( imageSize - srcW ) / 2;
			}

			ctx.fillStyle = '#faf8f5';
			ctx.fillRect( 0, 0, imageSize, imageSize );
			ctx.drawImage( rawCaptureCanvas, srcX, srcY, srcW, srcH, win.x, win.y, win.w, win.h );
			drawPhotoFrameBorder( ctx, imageSize );
		} else {
			ctx.drawImage( rawCaptureCanvas, 0, 0, imageSize, imageSize );

			if ( 'flashy' === frameId ) {
				drawFlashyFrame( ctx, imageSize );
			} else if ( 'glasses' === frameId ) {
				drawGlassesOverlay( ctx, imageSize );
			}
		}

		const isTransparentFrame = 'circle' === frameId;
		const targetMime = isTransparentFrame ? 'image/png' : 'image/jpeg';
		const quality = isTransparentFrame ? undefined : 0.88;
		let dataUrl = '';

		try {
			dataUrl = canvasEl.toDataURL( targetMime, quality );
		} catch ( error ) {
			dataUrl = '';
		}

		canvasEl.toBlob(
			function ( blob ) {
				callback( blob, targetMime, dataUrl );
			},
			targetMime,
			quality
		);
	}

	/**
	 * ダイアログ内のステータスメッセージを更新する。
	 *
	 * @param {string}  message  表示するメッセージ。
	 * @param {string}  type     'info' | 'error' | 'success'。
	 * @param {boolean} announce スクリーンリーダーにライブ通知する場合は true。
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
	 * ページ上の完了ステータスを更新する（モーダルを閉じた後に呼ぶ）。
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
	 * 実行中フラグに応じて操作ボタンとフレーム選択の活性状態を切り替える。
	 *
	 * @param {boolean} busy 通信・処理中なら true。
	 */
	function setBusy( busy ) {
		isBusy = busy;
		saveBtn.disabled = busy || ! capturedBlob;
		retakeBtn.disabled = busy;
		deleteBtn.disabled = busy;
		saveBtn.setAttribute( 'aria-busy', busy ? 'true' : 'false' );

		document.querySelectorAll( '[data-fas-toyama-reset-photo]' ).forEach( function ( button ) {
			button.disabled = busy;
			button.setAttribute( 'aria-busy', busy ? 'true' : 'false' );
		} );

		if ( framePicker ) {
			framePicker.querySelectorAll( 'input[type="radio"]' ).forEach( function ( input ) {
				input.disabled = busy;
			} );
		}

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
	 * 撮影プレビュー用のBlobと表示要素を初期化する。
	 */
	function clearCapturedPreview() {
		capturedBlob = null;
		capturedMimeType = 'image/jpeg';
		hasRawCapture = false;
		previewEl.removeAttribute( 'src' );
		previewEl.hidden = true;
		canvasEl.hidden = true;
		stageEl.classList.remove( 'is-preview-mode' );
	}

	/**
	 * ライブ撮影モードのUI表示へ切り替える。
	 */
	function showLiveMode() {
		clearCapturedPreview();
		videoEl.hidden = false;
		overlayEl.hidden = false;
		renderLiveOverlay( selectedFrame );
		captureBtn.hidden = false;
		captureBtn.disabled = true;
		saveBtn.hidden = true;
		retakeBtn.hidden = true;
		deleteBtn.hidden = ! hasPhoto;
	}

	/**
	 * 撮影後プレビューモードのUI表示へ切り替える。
	 * 右クリックから画像を保存できるよう data URL の img で表示し、読み込み失敗時は canvas へフォールバックする。
	 *
	 * @param {Blob}    blob      キャプチャ済み画像Blob。
	 * @param {string}  mimeType  画像のMIMEタイプ。
	 * @param {string}  dataUrl   プレビュー表示用 Data URL。
	 * @param {boolean} moveFocus 保存ボタンへフォーカス移動する場合は true。
	 */
	function showPreviewMode( blob, mimeType, dataUrl, moveFocus ) {
		capturedBlob = blob;
		capturedMimeType = mimeType;

		if ( dataUrl ) {
			previewEl.src = dataUrl;
			previewEl.hidden = false;
			canvasEl.hidden = true;
		} else {
			previewEl.removeAttribute( 'src' );
			previewEl.hidden = true;
			canvasEl.hidden = false;
		}

		stageEl.classList.add( 'is-preview-mode' );
		videoEl.hidden = true;
		overlayEl.hidden = true;
		captureBtn.hidden = true;
		saveBtn.hidden = false;
		saveBtn.disabled = false;
		retakeBtn.hidden = false;
		retakeBtn.disabled = false;
		deleteBtn.hidden = ! hasPhoto;
		setStatus( i18n.previewReady || '', 'info', true );

		if ( moveFocus ) {
			saveBtn.focus();
		}
	}

	previewEl.addEventListener( 'error', function () {
		if ( ! previewEl.hidden && hasRawCapture ) {
			previewEl.hidden = true;
			canvasEl.hidden = false;
		}
	} );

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
	 * 現在のカメラ映像をプレビューと同一向き（鏡像）で正方形キャプチャし、選択フレームを合成する。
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

		const rawCtx = rawCaptureCanvas.getContext( '2d' );

		if ( ! rawCtx ) {
			setStatus( i18n.captureFailed || '', 'error', true );
			return;
		}

		// ライブプレビュー（scaleX(-1)）とメガネ位置が完全一致するよう水平反転して記録する。
		rawCtx.save();
		rawCtx.clearRect( 0, 0, imageSize, imageSize );
		rawCtx.translate( imageSize, 0 );
		rawCtx.scale( -1, 1 );
		rawCtx.drawImage( videoEl, sx, sy, side, side, 0, 0, imageSize, imageSize );
		rawCtx.restore();

		hasRawCapture = true;

		compositeCapturedFrame( selectedFrame, function ( blob, mimeType, dataUrl ) {
			if ( ! blob ) {
				hasRawCapture = false;
				setStatus( i18n.captureFailed || '', 'error', true );
				return;
			}

			stopCamera();
			showPreviewMode( blob, mimeType, dataUrl, true );
		} );
	}

	/**
	 * ユーザー一覧の自分の行アクションにある「写真をリセット」リンクを同期する。
	 *
	 * @param {boolean} nextHasPhoto 写真設定済みかどうか。
	 */
	function syncRowResetAction( nextHasPhoto ) {
		if ( ! config.currentUserId ) {
			return;
		}

		const userRow = document.getElementById( 'user-' + String( config.currentUserId ) );

		if ( ! userRow ) {
			return;
		}

		const rowActions = userRow.querySelector( '.row-actions' );

		if ( ! rowActions ) {
			return;
		}

		const existingResetSpan = rowActions.querySelector( '.fas_toyama_reset' );
		const cameraSpan = rowActions.querySelector( '.fas_toyama_camera' );

		if ( nextHasPhoto ) {
			if ( existingResetSpan || ! cameraSpan ) {
				return;
			}

			if ( ! /\|\s*$/.test( cameraSpan.textContent || '' ) ) {
				cameraSpan.appendChild( document.createTextNode( ' | ' ) );
			}

			const resetSpan = document.createElement( 'span' );
			resetSpan.className = 'fas_toyama_reset';

			const resetBtn = document.createElement( 'button' );
			resetBtn.type = 'button';
			resetBtn.className = 'button-link button-link-delete fas-toyama-row-reset-button';
			resetBtn.setAttribute( 'data-fas-toyama-reset-photo', '' );
			resetBtn.textContent = i18n.resetLabel || '';

			resetSpan.appendChild( resetBtn );
			cameraSpan.insertAdjacentElement( 'afterend', resetSpan );
		} else if ( existingResetSpan ) {
			const prevSpan = existingResetSpan.previousElementSibling;
			existingResetSpan.remove();

			if ( prevSpan && ! prevSpan.nextElementSibling ) {
				const lastNode = prevSpan.lastChild;

				if ( lastNode && Node.TEXT_NODE === lastNode.nodeType ) {
					lastNode.textContent = ( lastNode.textContent || '' ).replace( /\s*\|\s*$/, '' );
				}
			}
		}
	}

	/**
	 * ユーザー一覧画面およびプロフィール画面のアイコン画像とボタン文言を即時更新する。
	 *
	 * @param {string}  avatarUrl    更新後のアバターURL。
	 * @param {boolean} nextHasPhoto 写真設定済みかどうか。
	 */
	function updateAvatarUi( avatarUrl, nextHasPhoto ) {
		hasPhoto = Boolean( nextHasPhoto );
		deleteBtn.hidden = ! hasPhoto;

		document.querySelectorAll( '.fas-toyama-reset-photo-button' ).forEach( function ( button ) {
			button.hidden = ! hasPhoto;
		} );

		syncRowResetAction( hasPhoto );

		if ( avatarUrl ) {
			const targets = [];

			if ( config.currentUserId ) {
				const userRow = document.getElementById( 'user-' + String( config.currentUserId ) );

				if ( userRow ) {
					userRow.querySelectorAll( 'img.avatar' ).forEach( function ( img ) {
						targets.push( img );
					} );
				}
			}

			document.querySelectorAll( '.user-profile-picture img.avatar' ).forEach( function ( img ) {
				targets.push( img );
			} );

			let resolvedAvatarUrl = avatarUrl;

			try {
				const parsedUrl = new URL( avatarUrl, window.location.href );

				if ( 'https:' === window.location.protocol && 'http:' === parsedUrl.protocol && parsedUrl.host === window.location.host ) {
					parsedUrl.protocol = 'https:';
					resolvedAvatarUrl = parsedUrl.toString();
				}
			} catch ( urlError ) {
				resolvedAvatarUrl = avatarUrl;
			}

			targets.forEach( function ( img ) {
				img.src = resolvedAvatarUrl;
				img.setAttribute( 'srcset', resolvedAvatarUrl + ' 2x' );
			} );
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

		const filename = 'image/png' === capturedMimeType ? 'camera-capture.png' : 'camera-capture.jpg';
		const formData = new FormData();
		formData.append( 'action', config.saveAction );
		formData.append( 'nonce', config.nonce );
		formData.append( 'photo', capturedBlob, filename );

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
			updateAvatarUi( data.avatarUrl || '', true );
			dialog.close( 'saved' );
			setPageStatus( data.message || '' );
		} catch ( error ) {
			setStatus( i18n.saveFailed || '', 'error', true );
		} finally {
			setBusy( false );
		}
	}

	/**
	 * 撮影済み写真をリセットしてデフォルトアイコンへ戻す。
	 */
	async function deletePhoto() {
		if ( isBusy || ! hasPhoto ) {
			return;
		}

		const wasDialogOpen = dialog.open;

		setBusy( true );

		if ( wasDialogOpen ) {
			setStatus( i18n.deleting || '', 'info', false );
		}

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

				if ( wasDialogOpen ) {
					setStatus( errorMessage, 'error', true );
				} else {
					setPageStatus( errorMessage );
				}

				return;
			}

			const data = payload.data || {};
			updateAvatarUi( data.avatarUrl || '', false );

			if ( dialog.open ) {
				dialog.close( 'deleted' );
			}

			setPageStatus( data.message || '' );
		} catch ( error ) {
			if ( wasDialogOpen ) {
				setStatus( i18n.deleteFailed || '', 'error', true );
			} else {
				setPageStatus( i18n.deleteFailed || '' );
			}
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

		hidePhotoZoom();
		setStatus( '', 'info', false );
		dialog.showModal();
		startCamera();
	}

	// フレーム変更時はライブプレビューおよび撮影済みプレビューへ即時反映する。
	if ( framePicker ) {
		framePicker.addEventListener( 'change', function ( event ) {
			const target = event.target;

			if ( ! ( target instanceof HTMLInputElement ) || 'fas_toyama_frame' !== target.name ) {
				return;
			}

			selectedFrame = target.value || 'none';

			if ( hasRawCapture && ( ! previewEl.hidden || ! canvasEl.hidden ) ) {
				compositeCapturedFrame( selectedFrame, function ( blob, mimeType, dataUrl ) {
					if ( blob ) {
						showPreviewMode( blob, mimeType, dataUrl, false );
					}
				} );
			} else {
				renderLiveOverlay( selectedFrame );
			}
		} );
	}

	// 撮影モーダル起動・閉じる・写真リセットボタンのクリック処理。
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

		const resetTrigger = target.closest( '[data-fas-toyama-reset-photo]' );

		if ( resetTrigger ) {
			event.preventDefault();
			deletePhoto();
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
