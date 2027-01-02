/**
 * The buttons in the Praline section of Settings > Reading. Import fills in
 * the fields from bonbon.json, without saving them. Reset writes bonbon.json
 * without reloading the screen, so what's in the fields but not saved yet
 * stays.
 */
( function ( settings ) {
	const button = document.getElementById( 'praline-reset' );
	const result = document.getElementById( 'praline-reset-result' );
	const importButton = document.getElementById( 'praline-import' );
	let waiting = false;

	importButton?.addEventListener( 'click', function () {
		const values = JSON.parse( importButton.dataset.values );
		for ( const [ id, value ] of Object.entries( values ) ) {
			document.getElementById( id ).value = value;
		}
		document.getElementById( 'praline-import-result' ).textContent = importButton.dataset.done;
	} );

	button.addEventListener( 'click', async function () {
		if ( waiting || ! window.confirm( settings.question ) ) {
			return;
		}

		waiting = true;
		result.textContent = settings.working;

		let answer = null;
		try {
			const response = await fetch( settings.url, {
				method: 'POST',
				credentials: 'same-origin',
				body: new URLSearchParams( {
					action: settings.action,
					_ajax_nonce: settings.nonce,
				} ),
			} );
			answer = await response.json();
		} catch ( error ) {
			// No answer, or not one in JSON: settings.failed says so.
		}

		if ( answer && answer.success ) {
			document.getElementById( 'praline-file-differs' )?.remove();
		}
		result.textContent = answer?.data?.message || settings.failed;
		waiting = false;
	} );
} )( window.pralineReadingSettings );
