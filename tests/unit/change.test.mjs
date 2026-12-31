import test from 'node:test';
import assert from 'node:assert/strict';
import { newChangeId, runChange, siteWorks } from '../../app/src/change.js';

globalThis.window = globalThis;
const wait = () => new Promise( ( done ) => setTimeout( done, 1 ) );

/** A stand-in for the server that keeps the change open until the browser answers. */
function server( { answerWithin = 200 } = {} ) {
	const calls = [];
	let release;
	const answered = new Promise( ( done ) => ( release = done ) );
	const api = async ( { path, data } ) => {
		calls.push( path );
		if ( path.includes( 'pulse' ) ) {
			return { phase: 'verifying' };
		}
		if ( path.includes( 'confirm' ) ) {
			release( data.ok );
			return {};
		}
		const ok = await Promise.race( [ answered, new Promise( ( done ) => setTimeout( () => done( null ), answerWithin ) ) ] );
		return { result: ok ? 'applied' : 'rolled_back' };
	};
	return { api, calls };
}
const change = ( api, check ) => runChange( { api, path: 'apply', data: {}, pages: [], check, wait } );

test( 'change ids are 32 hex characters and differ', () => {
	assert.match( newChangeId( globalThis.crypto ), /^[0-9a-f]{32}$/ );
	assert.notEqual( newChangeId( globalThis.crypto ), newChangeId( globalThis.crypto ) );
} );
test( 'a working site keeps the change and is asked once', async () => {
	const { api, calls } = server();
	assert.equal( ( await change( api, async () => true ) ).result, 'applied' );
	assert.equal( calls.filter( ( c ) => c.includes( 'confirm' ) ).length, 1 );
} );
test( 'a broken site is reported, so the change is rolled back', async () => {
	assert.equal( ( await change( server().api, async () => false ) ).result, 'rolled_back' );
} );
test( 'an error from the server reaches the screen', async () => {
	await assert.rejects( change( async () => { throw new Error( 'refused' ); }, async () => true ), /refused/ );
} );
test( 'a failed pulse is not taken as a yes', async () => {
	const { api } = server( { answerWithin: 30 } );
	const flaky = ( r ) => r.path.includes( 'pulse' ) ? Promise.reject( new Error( 'down' ) ) : api( r );
	assert.equal( ( await change( flaky, async () => true ) ).result, 'rolled_back' );
} );
test( 'site check: 404 is fine, 500 and no answer are not', async () => {
	const answers = ( ...codes ) => async () => { const c = codes.shift(); if ( ! c ) { throw new Error( 'offline' ); } return { status: c }; };
	const pages = [ 'http://localhost/a', 'http://localhost/b' ];
	assert.equal( await siteWorks( pages, answers( 200, 404 ) ), true );
	assert.equal( await siteWorks( pages, answers( 200, 500 ) ), false );
	assert.equal( await siteWorks( pages, answers( 200 ) ), false );
} );
