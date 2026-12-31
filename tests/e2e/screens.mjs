// Drives the admin screen in a real browser on a fresh site: node tests/e2e/screens.mjs BASE_URL OUT_DIR
import { createRequire } from 'node:module';
const { chromium } = createRequire( process.env.PLAYWRIGHT_FROM || import.meta.url )( 'playwright' );
const [ , , base, out ] = process.argv;
const browser = await chromium.launch();
const page = await browser.newPage( { viewport: { width: 1280, height: 900 }, ignoreHTTPSErrors: true } );
const problems = [];
// Skipped: pictures this lab can't load, and a warning that WordPress 6.2's own jQuery causes on every admin page.
page.on( 'console', ( m ) => ! /ERR_TUNNEL|gravatar|unload is not allowed/.test( m.text() + m.location().url ) && [ 'error', 'warning' ].includes( m.type() ) && problems.push( m.type() + ': ' + m.text().slice( 0, 300 ) ) );
page.on( 'pageerror', ( e ) => problems.push( 'pageerror: ' + e.message ) );
let failed = 0;
const ok = ( name, cond ) => { failed += cond ? 0 : 1; console.log( ( cond ? 'PASS ' : 'FAIL ' ) + name ); };
const shot = async ( n ) => {
	await page.mouse.move( 640, 5 );
	await page.waitForTimeout( 300 );
	await page.evaluate( () => window.scrollTo( 0, 0 ) );
	await page.screenshot( { path: `${ out }/${ n }.png` } );
	await page.screenshot( { path: `${ out }/${ n }-full.png`, fullPage: true } );
};
const tab = async ( name ) => {
	await page.getByRole( 'navigation', { name: 'Hardensense screens' } ).getByRole( 'link', { name } ).click();
	await page.getByRole( 'heading', { name: 'Hardensense: ' + name } ).waitFor();
};
const button = ( name ) => page.getByRole( 'button', { name, exact: true } );
const notice = ( text ) => page.locator( '.components-notice' ).getByText( text ).waitFor( { timeout: 90000 } );
const applyDraft = async () => {
	await button( 'Review and apply' ).click();
	await button( 'Apply and test' ).click();
	await notice( 'Applied' );
};

await page.goto( base + '/wp-login.php' );
await page.fill( '#user_login', 'boss' );
await page.fill( '#user_pass', 'lab-pass-1' );
await page.click( '#wp-submit' );
await page.goto( base + '/wp-admin/admin.php?page=hardensense' );
await button( 'Set up in one minute' ).waitFor( { timeout: 60000 } );
await page.waitForFunction( () => ! document.querySelector( '.hardensense-busy' ), null, { timeout: 60000 } );
await shot( 'dashboard' );

await button( 'Set up in one minute' ).click();
await page.getByRole( 'heading', { name: 'What kind of site is this?' } ).waitFor();
await shot( 'wizard-1' );
await page.getByRole( 'button', { name: /^Business/ } ).click();
await page.getByRole( 'heading', { name: 'Check the plan' } ).waitFor();
const planned = await page.getByRole( 'checkbox' ).count();
ok( 'wizard suggests controls', planned >= 10 );
await page.getByRole( 'checkbox' ).last().uncheck();
await shot( 'wizard-2' );
await button( 'Apply and test' ).click();
await page.getByRole( 'heading', { name: 'Hardensense: Dashboard' } ).waitFor( { timeout: 90000 } );
await notice( 'Applied. Your site passed its tests.' );
ok( 'wizard applies all but the unticked one', ( await page.getByText( `Turned on ${ planned - 1 } controls` ).count() ) === 1 );
await shot( 'dashboard-after' );

await tab( 'Hardening' );
const toggle = ( name ) => page.getByRole( 'checkbox', { name, exact: true } );
await toggle( 'Stop PHP from running in uploads' ).waitFor();
ok( 'every switch has a name', await page.locator( '.hardensense-list input[type=checkbox]' ).evaluateAll( ( all ) => all.length >= 10 && all.every( ( e ) => e.labels.length && e.labels[ 0 ].innerText.trim() ) ) );
const all = await page.locator( '.hardensense-list > li' ).count();
await button( 'Users and login' ).click();
const some = await page.locator( '.hardensense-list > li' ).count();
ok( 'subject filter works', some > 0 && some < all );
await button( 'All' ).click();
await page.getByRole( 'searchbox' ).or( page.getByPlaceholder( 'Search' ) ).first().fill( 'error pages' );
ok( 'search works', ( await page.locator( '.hardensense-list > li' ).count() ) === 1 );
await page.getByLabel( 'Title', { exact: true } ).fill( 'Sorry, closed' );
await applyDraft();
ok( 'a changed option is saved', ( await page.getByLabel( 'Title', { exact: true } ).inputValue() ) === 'Sorry, closed' );
await tab( 'Dashboard' );
await tab( 'Hardening' );
await toggle( 'Limit the REST API for visitors' ).click();
await page.getByRole( 'button', { name: 'What it does, what may break, how to undo it' } ).first().click();
await shot( 'hardening' );
const list = page.getByLabel( 'Allowed routes' );
await list.click();
await page.keyboard.press( 'Control+End' );
await page.keyboard.type( '\n/my-app/*' );
await button( 'Review and apply' ).click();
await page.waitForTimeout( 400 );
await shot( 'review' );
await button( 'Apply and test' ).click();
await notice( 'Applied' );
ok( 'a list takes new lines', ( await list.inputValue() ).endsWith( '/jetpack/*\n/my-app/*' ) );

await tab( 'Headers' );
await shot( 'headers' );
await tab( 'Test my site' );
ok( 'an old test says so', await page.getByText( 'You changed something after this test.' ).first().isVisible() );
await button( 'Test again' ).click();
await notice( 'Tests finished.' );
ok( 'test shows what was fixed', ( await page.getByText( 'Was open', { exact: true } ).count() ) >= 5 );
await shot( 'test' );
await tab( 'Backups' );
await shot( 'backups' );
await button( 'Undo from here' ).last().click();
await button( 'Go back' ).click();
await page.getByText( /Turned off \d+ controls/ ).first().waitFor( { timeout: 90000 } );
await tab( 'Hardening' );
ok( 'undo turns everything off', ( await page.locator( '.hardensense-list input[type=checkbox]:checked' ).count() ) === 0 );
await tab( 'Settings' );
await shot( 'settings' );
await page.setViewportSize( { width: 390, height: 844 } );
for ( const name of [ 'Dashboard', 'Hardening', 'Headers', 'Test my site', 'Backups', 'Settings' ] ) {
	await tab( name );
	ok( 'no sideways scroll on a phone: ' + name, await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) );
	await shot( 'phone-' + name.toLowerCase().replaceAll( ' ', '-' ) );
}
ok( 'no console errors', problems.length === 0 );
problems.forEach( ( p ) => console.log( '  ' + p ) );
await browser.close();
process.exit( failed ? 1 : 0 );
