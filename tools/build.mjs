// Builds app/ into build/. WordPress packages are never bundled: they are read from the wp global,
// so the interface always uses the React and components of the site's own WordPress version.
import { build } from 'esbuild';
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';

const used = new Set( [ 'wp-element' ] );
const camel = ( s ) => s.replace( /-([a-z])/g, ( m, c ) => c.toUpperCase() );
const wordpress = {
	name: 'wordpress-globals',
	setup( b ) {
		b.onResolve( { filter: /^@wordpress\// }, ( { path } ) => ( { path, namespace: 'wp' } ) );
		b.onLoad( { filter: /.*/, namespace: 'wp' }, ( { path } ) => {
			const name = path.slice( '@wordpress/'.length );
			used.add( 'wp-' + name );
			return { contents: `module.exports = window.wp.${ camel( name ) };`, loader: 'js' };
		} );
	},
};

await build( {
	entryPoints: { index: 'app/src/index.jsx' },
	outdir: 'build',
	bundle: true,
	format: 'iife',
	target: 'es2019',
	// The older JSX method, because WordPress 6.2 to 6.5 have no JSX runtime script.
	jsx: 'transform',
	jsxFactory: 'wp.element.createElement',
	jsxFragment: 'wp.element.Fragment',
	plugins: [ wordpress ],
	logLevel: 'warning',
} );

const hash = createHash( 'sha256' ).update( readFileSync( 'build/index.js' ) ).update( readFileSync( 'build/index.css' ) ).digest( 'hex' ).slice( 0, 20 );
const deps = [ ...used ].sort().map( ( d ) => `'${ d }'` ).join( ', ' );
writeFileSync( 'build/index.asset.php', `<?php\ndefined( 'ABSPATH' ) || exit;\nreturn array( 'dependencies' => array( ${ deps } ), 'version' => '${ hash }' );\n` );
