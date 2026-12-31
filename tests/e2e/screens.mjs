// Drives the admin screen in a real browser: node tests/e2e/screens.mjs BASE_URL OUT_DIR
import { createRequire } from 'node:module';
const { chromium } = createRequire( process.env.PLAYWRIGHT_FROM || import.meta.url )( 'playwright' );
const [ , , base, out ] = process.argv;
const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 1280, height: 900 } } );
const problems = [];
// Skipped: pictures this lab can't load, and a warning that WordPress 6.2's own jQuery causes on every admin page.
page.on( 'console', ( m ) => ! /ERR_TUNNEL|gravatar|unload is not allowed/.test( m.text() + m.location().url ) && [ 'error', 'warning' ].includes( m.type() ) && problems.push( m.type() + ': ' + m.text().slice( 0, 300 ) ) );
page.on( 'pageerror', ( e ) => problems.push( 'pageerror: ' + e.message ) );
let failed = 0;
const ok = ( name, cond ) => { failed += cond ? 0 : 1; console.log( ( cond ? 'PASS ' : 'FAIL ' ) + name ); };
const shot = async ( n ) => {
	await page.mouse.move( 640, 5 );
	await page.screenshot( { path: `${ out }/${ n }.png`, fullPage: true } );
};
const tab = ( name ) => page.getByRole( 'navigation', { name: 'Hardensense screens' } ).getByRole( 'link', { name } );

await page.goto( base + '/wp-login.php' );
await page.fill( '#user_login', 'boss' );
await page.fill( '#user_pass', 'lab-pass-1' );
await page.click( '#wp-submit' );
await page.goto( base + '/wp-admin/admin.php?page=hardensense' );
await page.getByRole( 'heading', { name: 'Hardensense: Dashboard' } ).waitFor();
await page.getByText( 'Do these first' ).waitFor();
await shot( 'dashboard' );
await tab( 'Hardening' ).click();
const toggles = page.getByRole( 'checkbox' );
await toggles.first().waitFor();
const total = await toggles.count();
ok( 'every control has a named switch', total >= 4 && ( await page.getByRole( 'checkbox', { name: 'Stop PHP from running in uploads' } ).count() ) === 1 );
for ( let i = 0; i < total; i++ ) {
	await toggles.nth( i ).click();
}
await page.getByRole( 'button', { name: 'What it does, what may break, how to undo it' } ).first().click();
await shot( 'hardening' );
await page.getByRole( 'button', { name: 'Review and apply' } ).click();
await page.getByRole( 'dialog' ).waitFor();
await page.waitForTimeout( 500 );
await shot( 'review' );
await page.getByRole( 'button', { name: 'Apply and test' } ).click();
await page.locator( '.components-notice' ).getByText( 'Applied.' ).waitFor( { timeout: 60000 } );
ok( 'all controls closed after a tested change', ( await page.getByText( 'Closed and tested' ).count() ) === total );
await shot( 'applied' );
await tab( 'Dashboard' ).click();
await shot( 'dashboard-after' );
ok( 'menu number is gone when all is closed', ! ( await page.locator( '#toplevel_page_hardensense .awaiting-mod' ).isVisible() ) );
await tab( 'Backups' ).click();
await shot( 'backups' );
await page.getByRole( 'button', { name: 'Undo from here' } ).first().click();
await page.getByRole( 'button', { name: 'Go back' } ).click();
await page.getByText( `Turned off ${ total } controls` ).first().waitFor( { timeout: 60000 } );
await tab( 'Hardening' ).click();
await toggles.first().waitFor();
ok( 'undo opens the gaps again', ( await page.getByText( 'Open gap', { exact: true } ).count() ) === total );
await tab( 'Settings' ).click();
await shot( 'settings' );
await page.setViewportSize( { width: 390, height: 844 } );
await tab( 'Hardening' ).click();
await shot( 'phone' );
ok( 'no sideways scroll on a phone', await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) );
ok( 'no console errors', problems.length === 0 );
problems.forEach( ( p ) => console.log( '  ' + p ) );
await browser.close();
process.exit( failed ? 1 : 0 );
