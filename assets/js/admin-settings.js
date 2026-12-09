/* global wfbigblueSettings */
( function () {
	'use strict';

	var button = document.getElementById( 'wfbigblue-test-connection' );
	var result = document.getElementById( 'wfbigblue-test-connection-result' );

	if ( ! button || ! result || 'undefined' === typeof wfbigblueSettings ) {
		return;
	}

	button.addEventListener( 'click', function () {
		var body = new FormData();
		body.append( 'action', wfbigblueSettings.action );
		body.append( 'nonce', wfbigblueSettings.nonce );

		button.disabled = true;
		result.textContent = wfbigblueSettings.testing;
		result.style.color = '';

		fetch( wfbigblueSettings.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( json ) {
				result.textContent = json && json.data && json.data.message ? json.data.message : wfbigblueSettings.failed;
				result.style.color = json && json.success ? '#007017' : '#b32d2e';
			} )
			.catch( function () {
				result.textContent = wfbigblueSettings.failed;
				result.style.color = '#b32d2e';
			} )
			.finally( function () {
				button.disabled = false;
			} );
	} );
}() );
