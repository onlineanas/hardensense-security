// What does a blocking policy stop on pages of a popular plugin? node csp-plugins.mjs BASE_URL contact-form-7|woocommerce|elementor PATHS.json
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const { chromium } = createRequire( process.env.PLAYWRIGHT_FROM || import.meta.url )( 'playwright' );
const [ , , base, plugin, file ] = process.argv;
const at = JSON.parse( readFileSync( file, 'utf8' ) );
const browser = await chromium.launch();
const context = await browser.newContext();
const stopped = new Set();
const broken = new Set();
let page;
const open = async ( path ) => {
	page = page || await context.newPage();
	page.removeAllListeners();
	page.on( 'console', ( m ) => /violates the following Content Security Policy|because it violates/.test( m.text() ) && stopped.add( path.split( '&' )[ 0 ] + ' | ' + m.text().slice( 0, 230 ) ) );
	page.on( 'pageerror', ( e ) => broken.add( path.split( '&' )[ 0 ] + ' | ' + e.message.slice( 0, 160 ) ) );
	const answer = await page.goto( base + path, { waitUntil: 'load' } );
	await page.waitForTimeout( 1500 );
	return ( answer.headers()[ 'content-security-policy' ] || '' ).includes( 'script-src' );
};
let failed = 0;
const ok = ( name, cond ) => { failed += cond ? 0 : 1; console.log( ( cond ? 'PASS ' : 'FAIL ' ) + plugin + ': ' + name ); };
const login = async () => {
	await open( '/wp-login.php' );
	await page.fill( '#user_login', 'boss' );
	await page.fill( '#user_pass', 'lab-pass-1' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
};
if ( plugin === 'contact-form-7' ) {
	ok( 'the policy is blocking', await open( at.form ) );
	await page.fill( '[name=your-name]', 'A' );
	await page.fill( '[name=your-email]', 'not-an-address' );
	await page.click( '.wpcf7-submit' );
	await page.locator( '.wpcf7-not-valid-tip' ).first().waitFor( { timeout: 15000 } );
	ok( 'the form checks what a visitor types', true );
}
if ( plugin === 'woocommerce' ) {
	ok( 'the policy is blocking', await open( at.variable ) );
	await page.locator( '.variations select' ).selectOption( 'Red' );
	await page.waitForTimeout( 800 );
	const works = await page.locator( '.single_variation .price' ).isVisible().catch( () => false );
	ok( at.eval ? 'choosing a colour shows the price' : 'choosing a colour needs eval, and the policy reports that', at.eval ? works : ! works && [ ...stopped, ...broken ].some( ( t ) => /eval/.test( t ) ) );
	await open( at.simple );
	await page.locator( '.single_add_to_cart_button' ).click();
	await page.waitForTimeout( 1500 );
	await open( at.cart );
	ok( 'the cart holds the product', await page.getByText( 'Cup' ).first().isVisible() );
	await open( at.checkout );
	ok( 'the checkout opens', await page.locator( '#billing_first_name, form.checkout, .wc-block-checkout' ).first().isVisible() );
}
if ( plugin === 'elementor' ) {
	ok( 'the policy is blocking', await open( at.page ) );
	await login();
	await open( at.editor );
	const ready = await page.locator( '#elementor-panel-inner, #elementor-panel-category-basic, .elementor-element-wrapper' ).first().waitFor( { timeout: 40000 } ).then( () => true, () => false );
	const frame = ready && await page.frameLocator( '#elementor-preview-iframe' ).locator( '.elementor-edit-area' ).first().waitFor( { timeout: 30000 } ).then( () => true, () => false );
	ok( 'the editor opens with its preview', frame );
}
console.log( stopped.size ? '     stopped:' : '     nothing stopped' );
[ ...stopped ].slice( 0, 12 ).forEach( ( t ) => console.log( '       ' + t ) );
if ( broken.size ) { console.log( '     script errors:' ); [ ...broken ].slice( 0, 6 ).forEach( ( t ) => console.log( '       ' + t ) ); }
await browser.close();
process.exit( failed ? 1 : 0 );
