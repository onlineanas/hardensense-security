/**
 * Applies a change and tests the site from this browser while the server waits.
 */
const sleep = ( ms ) => new Promise( ( done ) => setTimeout( done, ms ) );

export function newChangeId( crypto = window.crypto ) {
	const bytes = crypto.getRandomValues( new Uint8Array( 16 ) );
	return Array.from( bytes, ( b ) => b.toString( 16 ).padStart( 2, '0' ) ).join( '' );
}

/**
 * Opens the site's pages with the user's own login. Any server error counts as broken.
 */
export async function siteWorks( pages, doFetch = window.fetch.bind( window ) ) {
	const answers = await Promise.all(
		pages.map( async ( page ) => {
			try {
				const url = new URL( page );
				url.searchParams.set( 'hardensense_nocache', String( Date.now() ) );
				const response = await doFetch( url.toString(), { credentials: 'same-origin', cache: 'no-store' } );
				return response.status < 500;
			} catch ( e ) {
				return false;
			}
		} )
	);
	return answers.every( Boolean );
}

/**
 * Sends the change, waits for the server's sign, tests, and answers.
 */
export async function runChange( { api, path, data, pages, id = newChangeId(), check = siteWorks, wait = sleep } ) {
	let finished = false;
	const main = api( { path: '/hardensense/v1/' + path, method: 'POST', data: { ...data, change_id: id } } ).finally( () => {
		finished = true;
	} );
	const watch = ( async () => {
		while ( ! finished ) {
			await wait( 500 );
			if ( finished ) {
				return;
			}
			try {
				const { phase } = await api( { path: '/hardensense/v1/pulse?change_id=' + id } );
				if ( phase === 'verifying' ) {
					const ok = await check( pages );
					await api( { path: '/hardensense/v1/confirm', method: 'POST', data: { change_id: id, ok } } );
					return;
				}
			} catch ( e ) {
				// The site may be broken right now. No answer makes the server undo the change.
			}
		}
	} )();
	const [ result ] = await Promise.all( [ main, watch ] );
	return result;
}
