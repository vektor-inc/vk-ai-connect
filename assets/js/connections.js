/**
 * 「ユーザー > AI との接続」画面: アドレスのコピーと、接続を切る前の確認。
 */
( function () {
	'use strict';

	// アドレスのコピー。結果は読み上げ領域に出す。
	var copyButton = document.querySelector( '.vk-ai-connect-copy' );
	if ( copyButton ) {
		copyButton.addEventListener( 'click', function () {
			var input = document.getElementById( 'vk-ai-connect-address' );
			var status = document.querySelector( '.vk-ai-connect-copy-status' );
			var show = function ( message ) {
				if ( status ) {
					status.textContent = message;
				}
			};
			input.focus();
			input.select();

			if ( navigator.clipboard && navigator.clipboard.writeText ) {
				navigator.clipboard.writeText( input.value ).then(
					function () {
						show( copyButton.dataset.copied );
					},
					function () {
						show( copyButton.dataset.failed );
					}
				);
				return;
			}

			// clipboard API が使えない環境（http のサイトなど）の代わり。
			try {
				show( document.execCommand( 'copy' ) ? copyButton.dataset.copied : copyButton.dataset.failed );
			} catch ( e ) {
				show( copyButton.dataset.failed );
			}
		} );
	}

	// 接続を切る前の確認。キャンセルしたら送信しない。
	document.querySelectorAll( 'form[data-confirm]' ).forEach( function ( form ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( ! window.confirm( form.dataset.confirm ) ) {
				event.preventDefault();
			}
		} );
	} );
} )();
