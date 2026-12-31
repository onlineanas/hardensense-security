import { createRoot, useState, useEffect, useRef } from '@wordpress/element';
import { Button, ToggleControl, CheckboxControl, SearchControl, Notice, Spinner, Modal } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { dateI18n, getSettings } from '@wordpress/date';
import { runChange } from './change';
import './style.css';

const api = apiFetch.default || apiFetch;
const config = window.hardensenseConfig;

const RISKS = {
	safe: __( 'Safe', 'hardensense-security' ),
	test_first: __( 'Test first', 'hardensense-security' ),
	advanced: __( 'Advanced', 'hardensense-security' ),
};
const STATUS = {
	open: __( 'Open gap', 'hardensense-security' ),
	closed: __( 'Closed and tested', 'hardensense-security' ),
	ineffective: __( 'On, but not working', 'hardensense-security' ),
	untested: __( 'On, not tested', 'hardensense-security' ),
};
const REASONS = {
	site_check: __( 'a page stopped working', 'hardensense-security' ),
	browser_check: __( 'your browser could not open a page', 'hardensense-security' ),
	no_answer: __( 'your browser did not confirm in time', 'hardensense-security' ),
	write_failed: __( 'the server rules file could not be written', 'hardensense-security' ),
	interrupted: __( 'the change was interrupted', 'hardensense-security' ),
};

const when = ( time ) => {
	const { formats } = getSettings();
	return dateI18n( formats.datetime, time * 1000 );
};

function describe( e ) {
	if ( e.result === 'off_switch' ) {
		return __( 'Emergency off switch used', 'hardensense-security' );
	}
	const on = ( e.on || [] ).length;
	const off = ( e.off || [] ).length;
	const parts = [];
	if ( on ) {
		parts.push( sprintf( /* translators: %d: number of controls. */ _n( 'Turned on %d control', 'Turned on %d controls', on, 'hardensense-security' ), on ) );
	}
	if ( off ) {
		parts.push( sprintf( /* translators: %d: number of controls. */ _n( 'Turned off %d control', 'Turned off %d controls', off, 'hardensense-security' ), off ) );
	}
	if ( 'paused' in e ) {
		parts.push( e.paused ? __( 'Protection paused', 'hardensense-security' ) : __( 'Protection resumed', 'hardensense-security' ) );
	}
	return parts.join( '. ' ) || __( 'Settings changed', 'hardensense-security' );
}

function outcome( e ) {
	const time = when( e.time ) + ( e.user ? ', ' + e.user : '' );
	return e.result === 'rolled_back' ? time + '. ' + sprintf( /* translators: %s: reason. */ __( 'Undone automatically because %s.', 'hardensense-security' ), REASONS[ e.reason ] || e.reason ) : time;
}

function Control( { control, on, onChange, disabled } ) {
	const [ open, setOpen ] = useState( false );
	const { text } = control;
	const pending = on !== control.on;
	const id = 'hardensense-' + control.id;
	return (
		<li className="hardensense-card">
			<div className="hardensense-row">
				<div className="hardensense-grow">
					<h3 id={ id }>{ text.title }</h3>
					<p>{ text.description }</p>
				</div>
				<span className={ 'hardensense-chip is-' + control.risk }>{ RISKS[ control.risk ] }</span>
				<span className={ 'hardensense-status is-' + ( pending ? 'pending' : control.status ) }>
					{ pending ? __( 'Not applied yet', 'hardensense-security' ) : STATUS[ control.status ] }
				</span>
				<ToggleControl label={ <span className="screen-reader-text">{ text.title }</span> } checked={ on } onChange={ onChange } disabled={ disabled } __nextHasNoMarginBottom />
			</div>
			<Button variant="link" aria-expanded={ open } aria-controls={ id + '-more' } onClick={ () => setOpen( ! open ) }>
				{ open ? __( 'Hide details', 'hardensense-security' ) : __( 'What it does, what may break, how to undo it', 'hardensense-security' ) }
			</Button>
			<div id={ id + '-more' } hidden={ ! open }>
				<dl className="hardensense-more">
					<div><dt>{ __( 'What this does', 'hardensense-security' ) }</dt><dd>{ text.does }</dd></div>
					<div><dt>{ __( 'What may break', 'hardensense-security' ) }</dt><dd>{ text.breaks }</dd></div>
					<div><dt>{ __( 'How to undo it', 'hardensense-security' ) }</dt><dd>{ text.undo }</dd></div>
				</dl>
			</div>
			{ control.snippet && on && (
				<div className="hardensense-snippet">
					<p>{ __( 'Hardensense can’t write rules for your web server. Ask your host to add this to the server settings, then choose Test again.', 'hardensense-security' ) }</p>
					<pre tabIndex="0">{ control.snippet }</pre>
				</div>
			) }
		</li>
	);
}

function Hardening( { state, busy, change, retest } ) {
	const [ draft, setDraft ] = useState( {} );
	const [ search, setSearch ] = useState( '' );
	const [ review, setReview ] = useState( false );
	useEffect( () => setDraft( {} ), [ state ] );
	const isOn = ( c ) => ( c.id in draft ? draft[ c.id ] : c.on );
	const changed = state.controls.filter( ( c ) => isOn( c ) !== c.on );
	const shown = state.controls.filter( ( c ) => ( c.text.title + ' ' + c.text.description ).toLowerCase().includes( search.trim().toLowerCase() ) );
	const resumes = state.paused && changed.some( isOn );
	const apply = () => {
		setReview( false );
		// Someone who turns a control on expects it to work, so this also ends a pause. The review says so.
		change( 'apply', { changes: { ...( resumes ? { paused: false } : {} ), modules: Object.fromEntries( changed.map( ( c ) => [ c.id, isOn( c ) ] ) ) } } );
	};
	return (
		<>
			<p className="hardensense-intro">{ __( 'The most serious gaps come first. Nothing changes until you choose Review and apply.', 'hardensense-security' ) }</p>
			<div className="hardensense-row">
				<div className="hardensense-grow">
					<SearchControl label={ __( 'Search controls', 'hardensense-security' ) } value={ search } onChange={ setSearch } __nextHasNoMarginBottom />
				</div>
				<Button variant="secondary" onClick={ retest } disabled={ busy }>{ __( 'Test again', 'hardensense-security' ) }</Button>
			</div>
			<ul className="hardensense-list">
				{ shown.map( ( c ) => (
					<Control key={ c.id } control={ c } on={ isOn( c ) } disabled={ busy || state.off_switch } onChange={ ( on ) => setDraft( { ...draft, [ c.id ]: on } ) } />
				) ) }
			</ul>
			{ ! shown.length && <p>{ __( 'No control matches your search.', 'hardensense-security' ) }</p> }
			{ changed.length > 0 && (
				<div className="hardensense-bar">
					<span className="hardensense-grow">{ sprintf( /* translators: %d: number of changes. */ _n( '%d change waiting', '%d changes waiting', changed.length, 'hardensense-security' ), changed.length ) }</span>
					<Button variant="tertiary" onClick={ () => setDraft( {} ) } disabled={ busy }>{ __( 'Discard', 'hardensense-security' ) }</Button>
					<Button variant="primary" onClick={ () => setReview( true ) } disabled={ busy }>{ __( 'Review and apply', 'hardensense-security' ) }</Button>
				</div>
			) }
			{ review && (
				<Modal title={ __( 'Review your changes', 'hardensense-security' ) } onRequestClose={ () => setReview( false ) }>
					<ul className="hardensense-review">
						{ changed.map( ( c ) => (
							<li key={ c.id }>
								<strong>{ isOn( c ) ? sprintf( /* translators: %s: control. */ __( 'On: %s', 'hardensense-security' ), c.text.title ) : sprintf( /* translators: %s: control. */ __( 'Off: %s', 'hardensense-security' ), c.text.title ) }</strong>
								{ isOn( c ) && <p>{ sprintf( /* translators: %s: what may break. */ __( 'May break: %s', 'hardensense-security' ), c.text.breaks ) }</p> }
							</li>
						) ) }
					</ul>
					{ resumes && <p><strong>{ __( 'This also resumes protection, which is paused now. All controls that are on become active.', 'hardensense-security' ) }</strong></p> }
					<p>{ __( 'Hardensense saves a snapshot, applies the changes and tests your site. If a page breaks, everything is put back. Keep this tab open.', 'hardensense-security' ) }</p>
					<div className="hardensense-row is-end">
						<Button variant="tertiary" onClick={ () => setReview( false ) }>{ __( 'Cancel', 'hardensense-security' ) }</Button>
						<Button variant="primary" onClick={ apply }>{ __( 'Apply and test', 'hardensense-security' ) }</Button>
					</div>
				</Modal>
			) }
		</>
	);
}

function Ring( { part, total } ) {
	const length = 2 * Math.PI * 52;
	return (
		<svg className="hardensense-ring" viewBox="0 0 120 120" aria-hidden="true">
			<circle cx="60" cy="60" r="52" />
			{ part > 0 && <circle className="is-part" cx="60" cy="60" r="52" strokeDasharray={ `${ ( length * part ) / total } ${ length }` } /> }
		</svg>
	);
}

function Dashboard( { state, busy, change, go } ) {
	const closed = state.controls.filter( ( c ) => c.status === 'closed' ).length;
	const total = state.controls.length;
	const next = state.controls.filter( ( c ) => c.status !== 'closed' ).slice( 0, 3 );
	const last = state.history[ 0 ];
	return (
		<>
			<section className="hardensense-card hardensense-hero">
				<div className="hardensense-score">
					<Ring part={ closed } total={ total } />
					<p>{ sprintf( /* translators: 1: closed gaps, 2: all gaps. */ __( '%1$d of %2$d', 'hardensense-security' ), closed, total ) }</p>
				</div>
				<div className="hardensense-grow">
					<h2>{ closed === total ? __( 'Every gap Hardensense covers is closed', 'hardensense-security' ) : sprintf( /* translators: %d: open gaps. */ _n( '%d gap is still open', '%d gaps are still open', total - closed, 'hardensense-security' ), total - closed ) }</h2>
					<p>{ __( 'A gap only counts as closed after it passed a test on your live site.', 'hardensense-security' ) }</p>
					<div className="hardensense-row">
						<Button variant="primary" onClick={ () => go( 'hardening' ) }>{ __( 'Open hardening', 'hardensense-security' ) }</Button>
						<Button variant="secondary" disabled={ busy || state.off_switch } onClick={ () => change( 'apply', { changes: { paused: ! state.paused } } ) }>
							{ state.paused ? __( 'Resume protection', 'hardensense-security' ) : __( 'Pause protection', 'hardensense-security' ) }
						</Button>
					</div>
				</div>
			</section>
			<div className="hardensense-grid">
				<section className="hardensense-card">
					<h2>{ __( 'Do these first', 'hardensense-security' ) }</h2>
					{ next.length ? <ol className="hardensense-steps">{ next.map( ( c ) => <li key={ c.id }><strong>{ c.text.title }</strong><p>{ c.text.description }</p></li> ) }</ol> : <p>{ __( 'Nothing to do right now.', 'hardensense-security' ) }</p> }
				</section>
				<section className="hardensense-card">
					<h2>{ __( 'Last change', 'hardensense-security' ) }</h2>
					{ last ? <><strong>{ describe( last ) }</strong><p>{ outcome( last ) }</p></> : <p>{ __( 'You have not changed anything yet. A snapshot is saved before every change.', 'hardensense-security' ) }</p> }
					<Button variant="link" onClick={ () => go( 'backups' ) }>{ __( 'See all changes', 'hardensense-security' ) }</Button>
				</section>
			</div>
		</>
	);
}

function Backups( { state, busy, change } ) {
	const [ asked, setAsked ] = useState( null );
	const names = Object.fromEntries( state.controls.map( ( c ) => [ c.id, c.text.title ] ) );
	return (
		<>
			<p className="hardensense-intro">{ __( 'A snapshot is saved before every change. It holds your Hardensense settings and server rules files. It is not a full backup of your site.', 'hardensense-security' ) }</p>
			{ ! state.history.length && <p className="hardensense-card">{ __( 'No changes yet.', 'hardensense-security' ) }</p> }
			<ul className="hardensense-list">
				{ state.history.map( ( e, i ) => (
					<li className="hardensense-card hardensense-row" key={ i }>
						<div className="hardensense-grow">
							<h3>{ describe( e ) }</h3>
							<p>{ outcome( e ) }</p>
							{ [ ...( e.on || [] ), ...( e.off || [] ) ].length > 0 && <p>{ [ ...( e.on || [] ), ...( e.off || [] ) ].map( ( id ) => names[ id ] || id ).join( ', ' ) }</p> }
						</div>
						{ e.can_restore && e.result === 'applied' && (
							<Button variant="secondary" disabled={ busy || state.off_switch } onClick={ () => setAsked( e.snapshot ) }>{ __( 'Undo from here', 'hardensense-security' ) }</Button>
						) }
					</li>
				) ) }
			</ul>
			{ asked && (
				<Modal title={ __( 'Go back to before this change?', 'hardensense-security' ) } onRequestClose={ () => setAsked( null ) }>
					<p>{ __( 'This change and all later ones are undone. The result is tested like any other change.', 'hardensense-security' ) }</p>
					<div className="hardensense-row is-end">
						<Button variant="tertiary" onClick={ () => setAsked( null ) }>{ __( 'Cancel', 'hardensense-security' ) }</Button>
						<Button variant="primary" onClick={ () => { change( 'restore', { snapshot: asked } ); setAsked( null ); } }>{ __( 'Go back', 'hardensense-security' ) }</Button>
					</div>
				</Modal>
			) }
		</>
	);
}

function Settings( { state, busy, change, fail } ) {
	const file = useRef();
	const download = async () => {
		try {
			const data = await api( { path: '/hardensense/v1/export' } );
			const link = document.createElement( 'a' );
			link.href = URL.createObjectURL( new Blob( [ JSON.stringify( data, null, 2 ) ], { type: 'application/json' } ) );
			link.download = 'hardensense-settings.json';
			link.click();
			URL.revokeObjectURL( link.href );
		} catch ( e ) {
			fail( e );
		}
	};
	const upload = async ( event ) => {
		const chosen = event.target.files[ 0 ];
		event.target.value = '';
		if ( ! chosen ) {
			return;
		}
		try {
			change( 'import', { data: JSON.parse( await chosen.text() ) } );
		} catch ( e ) {
			fail( { message: __( 'This file is not valid. Nothing was changed.', 'hardensense-security' ) } );
		}
	};
	return (
		<>
			<section className="hardensense-card">
				<h2>{ __( 'Move settings to another site', 'hardensense-security' ) }</h2>
				<p>{ __( 'The file holds your choices only, no passwords or keys.', 'hardensense-security' ) }</p>
				<div className="hardensense-row">
					<Button variant="secondary" onClick={ download }>{ __( 'Export settings', 'hardensense-security' ) }</Button>
					<Button variant="secondary" disabled={ busy || state.off_switch } onClick={ () => file.current.click() }>{ __( 'Import settings', 'hardensense-security' ) }</Button>
					<input ref={ file } type="file" accept="application/json,.json" hidden onChange={ upload } aria-label={ __( 'Settings file', 'hardensense-security' ) } />
				</div>
			</section>
			<section className="hardensense-card">
				<h2>{ __( 'Way back in', 'hardensense-security' ) }</h2>
				<p>{ __( 'If you can’t reach the admin, add this line to wp-config.php, or run “wp hardensense off”. Both turn everything off at once.', 'hardensense-security' ) }</p>
				<pre tabIndex="0">{ "define( 'HARDENSENSE_DISABLE', true );" }</pre>
			</section>
			<section className="hardensense-card">
				<h2>{ __( 'Deleting the plugin', 'hardensense-security' ) }</h2>
				<CheckboxControl label={ __( 'Keep my settings and snapshots when I delete Hardensense', 'hardensense-security' ) } checked={ state.keep_data } disabled={ busy || state.off_switch } onChange={ ( keep_data ) => change( 'apply', { changes: { keep_data } } ) } __nextHasNoMarginBottom />
				<p>{ __( 'Server rules are always removed.', 'hardensense-security' ) }</p>
			</section>
		</>
	);
}

const SCREENS = [
	[ 'dashboard', __( 'Dashboard', 'hardensense-security' ), Dashboard ],
	[ 'hardening', __( 'Hardening', 'hardensense-security' ), Hardening ],
	[ 'backups', __( 'Backups', 'hardensense-security' ), Backups ],
	[ 'settings', __( 'Settings', 'hardensense-security' ), Settings ],
];

function currentScreen() {
	const id = window.location.hash.slice( 2 );
	return SCREENS.some( ( s ) => s[ 0 ] === id ) ? id : 'dashboard';
}

function App() {
	const [ state, setState ] = useState( null );
	const [ busy, setBusy ] = useState( '' );
	const [ message, setMessage ] = useState( null );
	const [ screen, setScreen ] = useState( currentScreen );
	const fail = ( e ) => setMessage( { status: 'error', text: e.code === 'invalid_json' ? __( 'WordPress’s REST API did not answer. Open Settings, Permalinks, choose Save Changes, then reload this page.', 'hardensense-security' ) : e.message || __( 'The site did not answer. Reload this page to see the current state.', 'hardensense-security' ) } );

	useEffect( () => {
		api( { path: '/hardensense/v1/state' } ).then( setState, fail );
		const follow = () => setScreen( currentScreen() );
		window.addEventListener( 'hashchange', follow );
		return () => window.removeEventListener( 'hashchange', follow );
	}, [] );
	useEffect( () => {
		if ( ! busy ) {
			return;
		}
		const warn = ( e ) => e.preventDefault();
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ busy ] );

	useEffect( () => {
		// WordPress printed the menu number when the page loaded, so it needs to follow changes.
		const badge = document.querySelector( '#toplevel_page_hardensense .awaiting-mod' );
		if ( state && badge ) {
			const gaps = state.paused || state.off_switch ? state.controls.length : state.controls.filter( ( c ) => ! c.on ).length;
			badge.hidden = ! gaps;
			badge.firstChild.textContent = gaps;
		}
	}, [ state ] );

	const change = async ( path, data ) => {
		setMessage( null );
		setBusy( __( 'Applying the change and testing your site. Keep this tab open.', 'hardensense-security' ) );
		try {
			const { change: done, state: now } = await runChange( { api, path, data, pages: [ config.home, config.login, config.admin ] } );
			setState( now );
			if ( done.result === 'rolled_back' ) {
				setMessage( {
					status: done.restored ? 'warning' : 'error',
					text: done.restored
						? sprintf( /* translators: %s: reason. */ __( 'The change was undone because %s. Your site is as it was before.', 'hardensense-security' ), REASONS[ done.reason ] || done.reason )
						: __( 'The change failed and could not be undone completely. Copy your server rules file back from the snapshot folder.', 'hardensense-security' ),
				} );
			} else if ( done.ineffective && done.ineffective.length ) {
				setMessage( { status: 'warning', text: __( 'Applied, and your site still works. At least one control has no effect yet. Look for “On, but not working” in Hardening.', 'hardensense-security' ) } );
			} else {
				setMessage( { status: 'success', text: done.result === 'unchanged' ? __( 'Nothing needed to change.', 'hardensense-security' ) : __( 'Applied. Your site passed its tests.', 'hardensense-security' ) } );
			}
		} catch ( e ) {
			fail( e );
			api( { path: '/hardensense/v1/state' } ).then( setState, () => {} );
		}
		setBusy( '' );
	};
	const retest = async () => {
		setMessage( null );
		setBusy( __( 'Testing the controls on your live site.', 'hardensense-security' ) );
		try {
			setState( await api( { path: '/hardensense/v1/verify', method: 'POST' } ) );
			setMessage( { status: 'success', text: __( 'Tests finished.', 'hardensense-security' ) } );
		} catch ( e ) {
			fail( e );
		}
		setBusy( '' );
	};

	const [ , title, Screen ] = SCREENS.find( ( [ id ] ) => id === screen ) || SCREENS[ 0 ];
	return (
		<div className="hardensense">
			<header className="hardensense-row">
				<svg className="hardensense-logo" viewBox="0 0 32 32" aria-hidden="true"><path d="M16 2 28 6v9c0 8-5 13-12 15C9 28 4 23 4 15V6z" /><path className="is-check" d="m10.5 15.5 4 4 7.5-8" /></svg>
				<h1 className="hardensense-grow">{ sprintf( /* translators: %s: screen name. */ __( 'Hardensense: %s', 'hardensense-security' ), title ) }</h1>
			</header>
			<nav aria-label={ __( 'Hardensense screens', 'hardensense-security' ) }>
				{ SCREENS.map( ( [ id, label ] ) => <a key={ id } href={ '#/' + id } aria-current={ id === screen ? 'page' : undefined }>{ label }</a> ) }
			</nav>
			<div role="status" aria-live="polite">
				{ busy && <p className="hardensense-busy"><Spinner />{ busy }</p> }
			</div>
			{ message && <Notice status={ message.status } onRemove={ () => setMessage( null ) }>{ message.text }</Notice> }
			{ state && state.off_switch && <Notice status="warning" isDismissible={ false }>{ __( 'The emergency off switch is on. Nothing is protected. Remove HARDENSENSE_DISABLE from wp-config.php to continue.', 'hardensense-security' ) }</Notice> }
			{ state && state.paused && ! state.off_switch && <Notice status="warning" isDismissible={ false }>{ __( 'Protection is paused. Your choices are kept, but none of them is active.', 'hardensense-security' ) }</Notice> }
			{ state ? <Screen state={ state } busy={ !! busy } change={ change } retest={ retest } fail={ fail } go={ ( id ) => { window.location.hash = '#/' + id; } } /> : ! message && <Spinner /> }
		</div>
	);
}

createRoot( document.getElementById( 'hardensense-app' ) ).render( <App /> );
