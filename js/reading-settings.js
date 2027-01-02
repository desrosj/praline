/**
 * The Reset button in the Praline section of Settings > Reading. It writes
 * bonbon.json without reloading the screen, so what's been typed in the
 * fields but not saved yet stays.
 */
( function ( settings ) {
	const button = document.getElementById( 'praline-reset' );
	const result = document.getElementById( 'praline-reset-result' );
	let waiting = false;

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
