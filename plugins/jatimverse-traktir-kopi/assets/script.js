( function () {
	'use strict';

	var dialog = document.getElementById( 'jvtk-dialog' );
	var tpl = document.getElementById( 'jvtk-tpl' );
	var meta = document.querySelector( '.art .art__meta' );

	// Tema tidak menyediakan hook di baris penulis, jadi tombol dipasang di sini.
	if ( meta && tpl && tpl.content ) {
		meta.appendChild( tpl.content.cloneNode( true ) );
	}

	// Peramban lama tanpa <dialog>: tautan tetap membuka gambar QRIS.
	if ( ! dialog || typeof dialog.showModal !== 'function' ) {
		return;
	}

	// Klik pada latar gelap juga bertarget dialog; bedakan dari klik pada tepi dalamnya.
	function diLuar( e ) {
		var r = dialog.getBoundingClientRect();
		return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
	}

	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest( '[data-jvtk-open]' ) ) {
			if ( e.ctrlKey || e.metaKey || e.shiftKey ) {
				return;
			}
			e.preventDefault();
			dialog.showModal();
		} else if ( e.target.closest( '[data-jvtk-close]' ) || ( e.target === dialog && diLuar( e ) ) ) {
			dialog.close();
		}
	} );
}() );
