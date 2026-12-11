/**
 * 画像を入れるページの動き（選ぶ・ドロップ・貼り付け → 送る）.
 */
( function () {
	const root = document.querySelector( '[data-image-request]' );
	if ( ! root ) {
		return;
	}
	const config = JSON.parse( root.dataset.imageRequest );
	const slots = Array.from( root.querySelectorAll( '[data-slot]' ) );
	const maxSide = 2560;
	let activeSlot = null;

	/**
	 * 枠の状態と、枠の下の文を変える.
	 *
	 * @param {HTMLElement} slot   枠.
	 * @param {string}      state  uploading・filled・error のどれか.
	 * @param {string}      status 枠の下に出す文.
	 */
	function setState( slot, state, status ) {
		slot.classList.toggle( 'is-uploading', state === 'uploading' );
		slot.classList.toggle( 'is-error', state === 'error' );
		if ( state === 'filled' ) {
			slot.classList.add( 'is-filled' );
		}
		slot.querySelector( '.image-request__input' ).disabled =
			state === 'uploading';
		slot.querySelector( '.image-request__status' ).textContent = status;
	}

	/**
	 * キャンバスの中身を画像ファイルの形にする.
	 *
	 * @param {HTMLCanvasElement} canvas キャンバス.
	 * @param {string}            type   画像の形式.
	 * @return {Promise<Blob|null>} 画像.
	 */
	function toBlob( canvas, type ) {
		return new Promise( ( resolve ) =>
			canvas.toBlob( resolve, type, 0.9 )
		);
	}

	/**
	 * 大きすぎる画像・サイトが受け付けない形式の画像を、送れる形に直す.
	 *
	 * @param {Blob} file 元の画像.
	 * @return {Promise<Blob>} 送る画像.
	 */
	async function prepare( file ) {
		const supported = config.types.includes( file.type );

		// 動く GIF を止めないよう、GIF はそのまま送る.
		if ( file.type === 'image/gif' && supported ) {
			return file;
		}

		let bitmap;
		try {
			bitmap = await createImageBitmap( file );
		} catch ( error ) {
			throw new Error( 'unsupported' );
		}
		const scale = Math.min(
			1,
			maxSide / Math.max( bitmap.width, bitmap.height )
		);
		if ( supported && scale === 1 && file.size <= config.maxBytes ) {
			bitmap.close();
			return file;
		}

		// 縮めて描き直す. 上限に収まらなければ、さらに縮める.
		const canvas = document.createElement( 'canvas' );
		const context = canvas.getContext( '2d' );
		let ratio = scale;
		let blob = null;
		for ( let i = 0; i < 4; i++ ) {
			canvas.width = Math.max( 1, Math.round( bitmap.width * ratio ) );
			canvas.height = Math.max( 1, Math.round( bitmap.height * ratio ) );
			context.drawImage( bitmap, 0, 0, canvas.width, canvas.height );

			// 透明な部分を残せるよう、PNG と WebP は元の形式を先に試す.
			const type =
				supported && file.type !== 'image/jpeg' ? file.type : 'image/jpeg';
			blob = await toBlob( canvas, type );
			if ( blob && blob.size <= config.maxBytes ) {
				break;
			}
			ratio *= 0.7;
		}
		bitmap.close();
		if ( ! blob ) {
			throw new Error( 'unsupported' );
		}
		return blob;
	}

	/**
	 * サイトから返ったエラーを、画面に出す文の種類にする.
	 *
	 * @param {Response} response 応答.
	 * @return {Promise<string>} config.text のキー.
	 */
	async function getErrorKey( response ) {
		const data = await response.json().catch( () => ( {} ) );
		const code = String( data.code || '' );
		if ( code.endsWith( 'image_too_large' ) || response.status === 413 ) {
			return 'tooLarge';
		}
		if ( response.status === 415 ) {
			return 'unsupported';
		}
		if ( /(invalid_image_request|too_many_images|cannot_upload|ai_operation_denied)$/.test( code ) ) {
			return 'expired';
		}
		return 'failed';
	}

	/**
	 * 画像を枠に入れる.
	 *
	 * @param {HTMLElement} slot 枠.
	 * @param {Blob}        file 画像.
	 */
	async function upload( slot, file ) {
		if ( slot.classList.contains( 'is-uploading' ) ) {
			return;
		}
		setState( slot, 'uploading', config.text.uploading );
		try {
			const image = await prepare( file );
			if ( image.size > config.maxBytes ) {
				throw new Error( 'tooLarge' );
			}
			const response = await fetch( config.endpoint + slot.dataset.slot, {
				method: 'POST',
				headers: { 'Content-Type': 'application/octet-stream' },
				body: image,
			} );
			if ( ! response.ok ) {
				throw new Error( await getErrorKey( response ) );
			}

			// 入れた画像を枠に表示する.
			const preview = slot.querySelector( '.image-request__preview' );
			if ( preview.src.startsWith( 'blob:' ) ) {
				URL.revokeObjectURL( preview.src );
			}
			preview.src = URL.createObjectURL( image );
			preview.hidden = false;
			setState( slot, 'filled', config.text.added );
		} catch ( error ) {
			setState(
				slot,
				'error',
				config.text[ error.message ] || config.text.failed
			);
		}
	}

	/**
	 * 貼り付け先になる枠を決めて、目立たせる.
	 *
	 * @param {HTMLElement|null} slot 枠.
	 */
	function setActive( slot ) {
		activeSlot = slot;
		slots.forEach( ( item ) =>
			item.classList.toggle( 'is-active', item === slot )
		);
	}

	slots.forEach( ( slot ) => {
		const input = slot.querySelector( '.image-request__input' );
		if ( ! slot.querySelector( '.image-request__preview' ).hidden ) {
			slot.classList.add( 'is-filled' );
		}

		// 選んだ画像を送る. 同じ画像を選び直せるよう、選択は消しておく.
		input.addEventListener( 'change', () => {
			const file = input.files[ 0 ];
			input.value = '';
			if ( file ) {
				upload( slot, file );
			}
		} );

		// マウスを載せた枠・選んだ枠を、貼り付け先にする.
		slot.addEventListener( 'pointerenter', () => setActive( slot ) );
		slot.addEventListener( 'focusin', () => setActive( slot ) );
	} );

	// 枠の外に落としても、ブラウザが画像を開いてページを離れないようにする.
	document.addEventListener( 'dragover', ( event ) => {
		event.preventDefault();
		setActive( event.target.closest( '[data-slot]' ) );
	} );
	document.addEventListener( 'drop', ( event ) => {
		event.preventDefault();
		const slot = event.target.closest( '[data-slot]' );
		const file = event.dataTransfer.files[ 0 ];
		if ( slot && file ) {
			upload( slot, file );
		}
	} );

	// 貼り付けた画像を、貼り付け先の枠（無ければ最初の空いた枠）に入れる.
	document.addEventListener( 'paste', ( event ) => {
		const file = Array.from( event.clipboardData.files )[ 0 ];
		const slot =
			activeSlot ||
			slots.find( ( item ) => ! item.classList.contains( 'is-filled' ) );
		if ( file && slot ) {
			event.preventDefault();
			upload( slot, file );
		}
	} );
} )();
