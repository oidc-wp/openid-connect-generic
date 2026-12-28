/**
 * Logs page: ask before a form that deletes log entries is sent.
 *
 * The question comes from the form's data-openid-connect-generic-confirm attribute, already translated.
 */
( function () {
	document.addEventListener( 'submit', function ( event ) {
		var form = event.target;
		if ( ! form.matches || ! form.matches( 'form[data-openid-connect-generic-confirm]' ) ) {
			return;
		}

		if ( ! window.confirm( form.getAttribute( 'data-openid-connect-generic-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
