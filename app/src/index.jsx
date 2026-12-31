import { createRoot, useState, useEffect, useRef } from '@wordpress/element';
import { Button, ToggleControl, SelectControl, TextControl, TextareaControl, CheckboxControl, SearchControl, Notice, Spinner, Modal } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { dateI18n, getSettings } from '@wordpress/date';
import { runChange } from './change';
import { Inventory, countLevels } from './inventory';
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
	watching: __( 'Watching, not blocking', 'hardensense-security' ),
	ineffective: __( 'On, but not working', 'hardensense-security' ),
	untested: __( 'On, could not be tested', 'hardensense-security' ),
	elsewhere: __( 'Already closed', 'hardensense-security' ),
	unchecked: __( 'Not checked', 'hardensense-security' ),
};
const GROUPS = {
	users: __( 'Users and login', 'hardensense-security' ),
	server: __( 'Server and files', 'hardensense-security' ),
	rest: __( 'REST API and XML-RPC', 'hardensense-security' ),
	https: __( 'HTTPS and cookies', 'hardensense-security' ),
	info: __( 'Information', 'hardensense-security' ),
};
const statusText = ( c ) => ( ! c.counts && ! c.on && ! c.unavailable && c.status !== 'elsewhere' ? __( 'Off', 'hardensense-security' ) : STATUS[ c.status ] );
const isClosed = ( c ) => c.status === 'closed' || c.status === 'elsewhere';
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
	const tuned = ( e.options || [] ).filter( ( id ) => ! [ ...( e.on || [] ), ...( e.off || [] ) ].includes( id ) ).length;
	if ( tuned ) {
		parts.push( sprintf( /* translators: %d: number of controls. */ _n( 'Changed the options of %d control', 'Changed the options of %d controls', tuned, 'hardensense-security' ), tuned ) );
	}
	return parts.join( '. ' ) || __( 'Settings changed', 'hardensense-security' );
}

function outcome( e ) {
	const time = when( e.time ) + ( e.user ? ', ' + e.user : '' );
	return e.result === 'rolled_back' ? time + '. ' + sprintf( /* translators: %s: reason. */ __( 'Undone automatically because %s.', 'hardensense-security' ), REASONS[ e.reason ] || e.reason ) : time;
}

const lines = ( text ) => text.split( '\n' ).map( ( l ) => l.trim() ).filter( Boolean );

function Option( { option, value, onChange, disabled } ) {
	const shared = { label: option.label, help: option.help, disabled, __nextHasNoMarginBottom: true };
	const [ typed, setTyped ] = useState( null );
	useEffect( () => setTyped( null ), [ value ] );
	switch ( option.type ) {
		case 'select':
			return <SelectControl { ...shared } __next40pxDefaultSize value={ value } options={ option.choices } onChange={ onChange } />;
		case 'multi':
			return (
				<fieldset className="hardensense-ticks">
					<legend>{ option.label }</legend>
					{ option.choices.map( ( c ) => (
						<CheckboxControl key={ c.value } label={ c.label } checked={ value.includes( c.value ) } disabled={ disabled } onChange={ ( on ) => onChange( option.choices.map( ( o ) => o.value ).filter( ( v ) => ( v === c.value ? on : value.includes( v ) ) ) ) } __nextHasNoMarginBottom />
					) ) }
				</fieldset>
			);
		case 'sources': {
			const wrong = lines( null === typed ? '' : typed ).filter( ( l ) => ! new RegExp( option.pattern ).test( l ) );
			return (
				<>
					<TextareaControl { ...shared } rows={ Math.max( 2, value.length + 1 ) } dir="ltr" value={ null === typed ? value.join( '\n' ) : typed } onChange={ setTyped } onBlur={ () => null !== typed && ! wrong.length && onChange( lines( typed ) ) } aria-invalid={ wrong.length > 0 } />
					<div role="alert">{ wrong.length > 0 && <p className="hardensense-wrong">{ sprintf( /* translators: %s: what the user typed. */ __( 'This is not an address you can allow here: %s. Write it like https://example.com.', 'hardensense-security' ), wrong.join( ', ' ) ) }</p> }</div>
				</>
			);
		}
		case 'list':
			// The text stays as typed until the field is left. Splitting it on every key would eat new lines.
			return <TextareaControl { ...shared } dir="ltr" value={ null === typed ? value.join( '\n' ) : typed } onChange={ setTyped } onBlur={ () => null !== typed && onChange( lines( typed ) ) } />;
		default:
			return <TextControl { ...shared } __next40pxDefaultSize maxLength={ 200 } value={ value } onChange={ onChange } />;
	}
}

const KINDS = {
	'script-src': __( 'Script', 'hardensense-security' ),
	'style-src': __( 'Style', 'hardensense-security' ),
	'img-src': __( 'Image', 'hardensense-security' ),
	'font-src': __( 'Font', 'hardensense-security' ),
	'connect-src': __( 'Connection', 'hardensense-security' ),
	'frame-src': __( 'Embedded page', 'hardensense-security' ),
	'media-src': __( 'Video or sound', 'hardensense-security' ),
	'form-action': __( 'Form', 'hardensense-security' ),
	'frame-ancestors': __( 'Site that frames yours', 'hardensense-security' ),
	'object-src': __( 'Browser plug-in', 'hardensense-security' ),
	'base-uri': __( 'Page base address', 'hardensense-security' ),
	'worker-src': __( 'Background script', 'hardensense-security' ),
	'default-src': __( 'Other', 'hardensense-security' ),
};
const SOURCES = {
	inline: [ __( 'written inside the page', 'hardensense-security' ), __( 'Set “Scripts written inside your pages” to Allow if something stops working.', 'hardensense-security' ) ],
	eval: [ __( 'turns text into code (eval)', 'hardensense-security' ), __( 'Set “Scripts that turn text into code” to Allow if something stops working.', 'hardensense-security' ) ],
};
SOURCES[ 'wasm-eval' ] = SOURCES.eval;
const isAllowed = ( r, values ) => ( values[ r.directive ] || [] ).includes( r.source );

function Reports( { control, values, disabled, onOption, clearReports } ) {
	const blocks = control.values.mode === 'enforce';
	const { reports } = control;
	return (
		<div className="hardensense-reports">
			<h4>{ blocks ? __( 'What was blocked', 'hardensense-security' ) : __( 'What would be blocked', 'hardensense-security' ) }</h4>
			{ reports.length ? (
				<>
					<p>{ __( 'Only allow addresses you know. Anyone can send a false report, so nothing is allowed by itself.', 'hardensense-security' ) }</p>
					<ul className="hardensense-results">
						{ reports.map( ( r ) => {
							const [ name, help ] = SOURCES[ r.source ] || [ r.source, null ];
							const added = isAllowed( r, values );
							return (
								<li className="hardensense-row" key={ r.directive + r.source }>
									<span className="hardensense-grow"><strong>{ KINDS[ r.directive ] }</strong>: <bdi>{ name }</bdi><p>{ sprintf( /* translators: %s: date and time. */ __( 'Last seen: %s.', 'hardensense-security' ), when( r.last ) ) }{ help && ' ' + help }</p></span>
									{ r.addable && <Button variant="secondary" disabled={ disabled || added } aria-label={ sprintf( /* translators: 1: kind of content, 2: address. */ __( 'Allow %1$s: %2$s', 'hardensense-security' ), KINDS[ r.directive ], name ) } onClick={ () => onOption( r.directive, [ ...values[ r.directive ], r.source ] ) }>{ added ? __( 'Waiting for apply', 'hardensense-security' ) : __( 'Allow', 'hardensense-security' ) }</Button> }
								</li>
							);
						} ) }
					</ul>
					<Button variant="tertiary" disabled={ disabled } onClick={ clearReports }>{ __( 'Clear all reports', 'hardensense-security' ) }</Button>
				</>
			) : <p>{ __( 'Nothing yet. Open the main pages of your site as a visitor: home, a post, a form, the checkout. Then choose Test again.', 'hardensense-security' ) }</p> }
		</div>
	);
}

function Control( { control, on, values, onChange, onOption, disabled, change, clearReports } ) {
	const [ open, setOpen ] = useState( false );
	const { text } = control;
	const pending = on !== control.on || JSON.stringify( values ) !== JSON.stringify( control.values );
	const id = 'hardensense-' + control.id;
	const option = ( o ) => <Option key={ o.key } option={ o } value={ values[ o.key ] } disabled={ disabled } onChange={ ( v ) => onOption( o.key, v ) } />;
	return (
		<li className="hardensense-card">
			<div className="hardensense-row">
				<div className="hardensense-grow">
					<h3 id={ id }>{ text.title }</h3>
					<p>{ text.description }</p>
				</div>
				<span className={ 'hardensense-chip is-' + control.risk }>{ RISKS[ control.risk ] }</span>
				<span className={ 'hardensense-status is-' + ( pending ? 'pending' : control.status ) }>
					{ pending ? __( 'Not applied yet', 'hardensense-security' ) : control.unavailable ? __( 'Not possible yet', 'hardensense-security' ) : statusText( control ) }
				</span>
				<ToggleControl label={ <span className="screen-reader-text">{ text.title }</span> } checked={ on } onChange={ onChange } disabled={ disabled || ( !! control.unavailable && ! on ) } __nextHasNoMarginBottom />
			</div>
			{ control.unavailable && <p className="hardensense-note">{ control.unavailable }</p> }
			{ on && control.options.length > 0 && (
				<div className="hardensense-options">
					{ control.options.filter( ( o ) => o.type !== 'sources' && ( ! o.when || Object.entries( o.when ).every( ( [ k, v ] ) => values[ k ] === v ) ) ).map( option ) }
					{ control.policy && (
						<details>
							<summary>{ __( 'Allow other addresses', 'hardensense-security' ) }</summary>
							<p>{ __( 'One address on each line, such as https://cdn.example.com or https://*.example.com. Your own site is always allowed.', 'hardensense-security' ) }</p>
							<div className="hardensense-sources">{ control.options.filter( ( o ) => o.type === 'sources' ).map( option ) }</div>
						</details>
					) }
					{ control.policy && control.on && (
						<details>
							<summary>{ __( 'The policy as it is now', 'hardensense-security' ) }</summary>
							<pre tabIndex="0">{ control.policy.replaceAll( '; ', ';\n' ) }</pre>
						</details>
					) }
				</div>
			) }
			{ control.policy && control.on && on && <Reports { ...{ control, values, onOption, clearReports } } disabled={ disabled } /> }
			{ control.policy && control.on && control.values.mode === 'enforce' && (
				<div><Button variant="secondary" disabled={ disabled } onClick={ () => change( 'apply', { changes: { options: { [ control.id ]: { mode: 'report' } } } } ) }>{ __( 'Stop blocking, only watch', 'hardensense-security' ) }</Button></div>
			) }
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
			{ control.snippet && on && control.status !== 'closed' && (
				<div className="hardensense-snippet">
					<p>{ __( 'Your web server only accepts this in its own settings. Ask your host to add this to the server settings, then choose Test again.', 'hardensense-security' ) }</p>
					<pre tabIndex="0">{ control.snippet }</pre>
				</div>
			) }
		</li>
	);
}

function Blocked( { count } ) {
	const text = count < 0
		? __( 'You have not watched your site with this policy yet. We advise to choose “Only watch” for a week first.', 'hardensense-security' )
		: count ? sprintf( /* translators: %d: number of reports. */ _n( '%d thing that your pages load is blocked after this. Check the reports first.', '%d things that your pages load are blocked after this. Check the reports first.', count, 'hardensense-security' ), count ) : __( 'No open reports. Pages that nobody opened yet may still load something that is blocked.', 'hardensense-security' );
	return <p><strong>{ text }</strong></p>;
}

function Review( { changed, isOn, values, resumes, onCancel, onApply } ) {
	return (
		<Modal title={ __( 'Review your changes', 'hardensense-security' ) } onRequestClose={ onCancel }>
			<ul className="hardensense-review">
				{ changed.map( ( c ) => (
					<li key={ c.id }>
						<strong>{ sprintf( isOn( c ) === c.on ? /* translators: %s: control. */ __( 'New options: %s', 'hardensense-security' ) : isOn( c ) ? /* translators: %s: control. */ __( 'On: %s', 'hardensense-security' ) : /* translators: %s: control. */ __( 'Off: %s', 'hardensense-security' ), c.text.title ) }</strong>
						{ isOn( c ) && <p>{ sprintf( /* translators: %s: what may break. */ __( 'May break: %s', 'hardensense-security' ), c.text.breaks ) }</p> }
						{ isOn( c ) && c.policy && values( c ).mode === 'enforce' && <Blocked count={ c.on ? c.reports.filter( ( r ) => ! isAllowed( r, values( c ) ) ).length : -1 } /> }
					</li>
				) ) }
			</ul>
			{ resumes && <p><strong>{ __( 'This also resumes protection, which is paused now. All controls that are on become active.', 'hardensense-security' ) }</strong></p> }
			<p>{ __( 'Hardensense saves a snapshot, applies the changes and tests your site. If a page breaks, everything is put back. Keep this tab open.', 'hardensense-security' ) }</p>
			<div className="hardensense-row is-end">
				<Button variant="tertiary" onClick={ onCancel }>{ __( 'Cancel', 'hardensense-security' ) }</Button>
				<Button variant="primary" onClick={ onApply }>{ __( 'Apply and test', 'hardensense-security' ) }</Button>
			</div>
		</Modal>
	);
}

function Controls( { state, busy, change, retest, clearReports, controls, groups, intro } ) {
	const [ draft, setDraft ] = useState( { modules: {}, options: {} } );
	const [ search, setSearch ] = useState( '' );
	const [ group, setGroup ] = useState( '' );
	const [ openOnly, setOpenOnly ] = useState( false );
	const [ review, setReview ] = useState( false );
	const clear = () => setDraft( { modules: {}, options: {} } );
	useEffect( clear, [ state ] );
	const isOn = ( c ) => ( c.id in draft.modules ? draft.modules[ c.id ] : c.on );
	const values = ( c ) => ( { ...c.values, ...draft.options[ c.id ] } );
	const isChanged = ( c ) => isOn( c ) !== c.on || ( isOn( c ) && JSON.stringify( values( c ) ) !== JSON.stringify( c.values ) );
	const changed = controls.filter( isChanged );
	const shown = controls.filter( ( c ) => ( c.text.title + ' ' + c.text.description + ' ' + c.text.does ).toLowerCase().includes( search.trim().toLowerCase() ) && ( ! group || c.group === group ) && ( ! openOnly || ! isClosed( c ) || isChanged( c ) ) );
	const resumes = state.paused && changed.some( isOn );
	const apply = () => {
		setReview( false );
		// Someone who turns a control on expects it to work, so this also ends a pause. The review says so.
		change( 'apply', { changes: {
			...( resumes ? { paused: false } : {} ),
			modules: Object.fromEntries( changed.map( ( c ) => [ c.id, isOn( c ) ] ) ),
			options: Object.fromEntries( changed.filter( ( c ) => draft.options[ c.id ] ).map( ( c ) => [ c.id, draft.options[ c.id ] ] ) ),
		} } );
	};
	return (
		<>
			<p className="hardensense-intro">{ intro }</p>
			<div className="hardensense-row">
				<div className="hardensense-grow">
					<SearchControl label={ __( 'Search controls', 'hardensense-security' ) } value={ search } onChange={ setSearch } __nextHasNoMarginBottom />
				</div>
				<Button variant="secondary" onClick={ retest } disabled={ busy }>{ __( 'Test again', 'hardensense-security' ) }</Button>
			</div>
			<div className="hardensense-row hardensense-filters">
				{ groups && (
					<div className="hardensense-pills" role="group" aria-label={ __( 'Filter by subject', 'hardensense-security' ) }>
						{ Object.entries( { '': __( 'All', 'hardensense-security' ), ...groups } ).map( ( [ id, label ] ) => <button type="button" key={ id } aria-pressed={ group === id } onClick={ () => setGroup( id ) }>{ label }</button> ) }
					</div>
				) }
				<CheckboxControl label={ __( 'Hide what is closed', 'hardensense-security' ) } checked={ openOnly } onChange={ setOpenOnly } __nextHasNoMarginBottom />
			</div>
			<ul className="hardensense-list">
				{ shown.map( ( c ) => (
					<Control
						key={ c.id }
						control={ c }
						on={ isOn( c ) }
						values={ values( c ) }
						disabled={ busy || state.off_switch }
						change={ change }
						clearReports={ clearReports }
						onChange={ ( on ) => setDraft( { ...draft, modules: { ...draft.modules, [ c.id ]: on } } ) }
						onOption={ ( key, value ) => setDraft( { ...draft, options: { ...draft.options, [ c.id ]: { ...draft.options[ c.id ], [ key ]: value } } } ) }
					/>
				) ) }
			</ul>
			{ ! shown.length && <p className="hardensense-card">{ __( 'No control matches these filters.', 'hardensense-security' ) }</p> }
			{ changed.length > 0 && (
				<div className="hardensense-bar">
					<span className="hardensense-grow">{ sprintf( /* translators: %d: number of changes. */ _n( '%d change waiting', '%d changes waiting', changed.length, 'hardensense-security' ), changed.length ) }</span>
					<Button variant="tertiary" onClick={ clear } disabled={ busy }>{ __( 'Discard', 'hardensense-security' ) }</Button>
					<Button variant="primary" onClick={ () => setReview( true ) } disabled={ busy }>{ __( 'Review and apply', 'hardensense-security' ) }</Button>
				</div>
			) }
			{ review && <Review changed={ changed } isOn={ isOn } values={ values } resumes={ resumes } onCancel={ () => setReview( false ) } onApply={ apply } /> }
		</>
	);
}

const Hardening = ( props ) => <Controls { ...props } groups={ GROUPS } controls={ props.state.controls.filter( ( c ) => c.group in GROUPS ) } intro={ __( 'The most serious gaps come first. Nothing changes until you choose Review and apply.', 'hardensense-security' ) } />;
const HEADER_GROUPS = {
	headers: __( 'Headers', 'hardensense-security' ),
	csp: __( 'Content Security Policy', 'hardensense-security' ),
};
const Headers = ( props ) => <Controls { ...props } groups={ HEADER_GROUPS } controls={ props.state.controls.filter( ( c ) => c.group in HEADER_GROUPS ) } intro={ __( 'Headers tell browsers what your pages may do. HTTPS options are under Hardening. After a change, empty your page cache if you use one.', 'hardensense-security' ) } />;

function Ring( { part, total } ) {
	const length = 2 * Math.PI * 52;
	return (
		<svg className="hardensense-ring" viewBox="0 0 120 120" aria-hidden="true">
			<circle cx="60" cy="60" r="52" />
			{ part > 0 && <circle className="is-part" cx="60" cy="60" r="52" strokeDasharray={ `${ ( length * part ) / total } ${ length }` } /> }
		</svg>
	);
}

function Vulnerabilities( { scanner, go } ) {
	const counts = countLevels( scanner.components );
	const bad = scanner.components.filter( ( c ) => c.found.length ).length;
	const updates = scanner.components.filter( ( c ) => c.update_to ).length;
	const unchecked = scanner.components.filter( ( c ) => c.status === 'unchecked' ).length;
	const serious = counts.critical + counts.high;
	const title = bad
		? sprintf( /* translators: %d: number of plugins, themes or WordPress itself. */ _n( '%d part of your site has a known vulnerability', '%d parts of your site have known vulnerabilities', bad, 'hardensense-security' ), bad )
		: ! scanner.settings.source ? __( 'Vulnerabilities are not checked yet', 'hardensense-security' ) : unchecked ? __( 'Not everything was checked for vulnerabilities', 'hardensense-security' ) : __( 'No known vulnerabilities in the last check', 'hardensense-security' );
	return (
		<section className={ 'hardensense-card hardensense-row' + ( bad ? ' is-bad' : '' ) }>
			<div className="hardensense-grow">
				<h2>{ title }</h2>
				<p>
					{ serious > 0 && sprintf( /* translators: %d: number. */ _n( '%d is critical or high.', '%d are critical or high.', serious, 'hardensense-security' ), serious ) + ' ' }
					{ sprintf( /* translators: %d: number. */ _n( '%d update is waiting.', '%d updates are waiting.', updates, 'hardensense-security' ), updates ) }
					{ scanner.server.support === 'ended' && ' ' + sprintf( /* translators: %s: version. */ __( 'PHP %s gets no more security fixes.', 'hardensense-security' ), scanner.server.php ) }
				</p>
			</div>
			<Button variant={ bad ? 'primary' : 'secondary' } onClick={ () => go( 'inventory' ) }>{ scanner.settings.source ? __( 'Open inventory', 'hardensense-security' ) : __( 'Set up the check', 'hardensense-security' ) }</Button>
		</section>
	);
}

function Dashboard( { state, busy, change, go } ) {
	const gaps = state.controls.filter( ( c ) => c.counts );
	const closed = gaps.filter( isClosed ).length;
	const total = gaps.length;
	const next = gaps.filter( ( c ) => ! isClosed( c ) ).slice( 0, 3 );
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
						{ state.history.length || closed === total
							? <Button variant="primary" onClick={ () => go( 'hardening' ) }>{ __( 'Open hardening', 'hardensense-security' ) }</Button>
							: <Button variant="primary" onClick={ () => go( 'wizard' ) }>{ __( 'Set up in one minute', 'hardensense-security' ) }</Button> }
						<Button variant="secondary" disabled={ busy || state.off_switch } onClick={ () => change( 'apply', { changes: { paused: ! state.paused } } ) }>
							{ state.paused ? __( 'Resume protection', 'hardensense-security' ) : __( 'Pause protection', 'hardensense-security' ) }
						</Button>
					</div>
				</div>
			</section>
			<Vulnerabilities scanner={ state.scanner } go={ go } />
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

const USERNAMES = {
	author_link: __( 'Author links, such as ?author=1', 'hardensense-security' ),
	rest_users: __( 'User list in the REST API', 'hardensense-security' ),
	sitemap: __( 'User sitemap', 'hardensense-security' ),
	embed: __( 'Author details in embeds', 'hardensense-security' ),
	login_message: __( 'Messages on the login page', 'hardensense-security' ),
	display_name: __( 'Public name that is also the login name', 'hardensense-security' ),
	author_slug: __( 'Login name in author page addresses', 'hardensense-security' ),
};
const USERNAME_HELP = {
	display_name: __( 'Choose another “Display name publicly as” in the user’s profile.', 'hardensense-security' ),
	author_slug: __( 'WordPress makes this address from the login name. Use a long password, because the name can be found.', 'hardensense-security' ),
};
const TLS = {
	sslv3: __( 'SSL 3.0', 'hardensense-security' ),
	tls10: __( 'TLS 1.0', 'hardensense-security' ),
	tls11: __( 'TLS 1.1', 'hardensense-security' ),
	broken: __( 'Broken ciphers (RC4, DES, 3DES)', 'hardensense-security' ),
	no_pfs: __( 'Older ciphers without forward secrecy', 'hardensense-security' ),
	tls12: __( 'TLS 1.2', 'hardensense-security' ),
	tls13: __( 'TLS 1.3', 'hardensense-security' ),
};
const MODERN = [ 'tls12', 'tls13' ];
const CIPHERS = 'ECDHE-ECDSA-AES128-GCM-SHA256:ECDHE-RSA-AES128-GCM-SHA256:ECDHE-ECDSA-AES256-GCM-SHA384:ECDHE-RSA-AES256-GCM-SHA384:ECDHE-ECDSA-CHACHA20-POLY1305:ECDHE-RSA-CHACHA20-POLY1305';
const ADVICE = {
	no_https: [ __( 'Your site does not use HTTPS', 'hardensense-security' ), __( 'Ask your host for a free certificate, then change both addresses under Settings, General.', 'hardensense-security' ) ],
	debug_display: [ __( 'PHP errors are shown to everyone', 'hardensense-security' ), __( 'Set WP_DEBUG_DISPLAY to false in wp-config.php.', 'hardensense-security' ) ],
	debug_log: [ __( 'The debug log is in a public folder', 'hardensense-security' ), __( 'In wp-config.php, set WP_DEBUG_LOG to a path outside your website folder. “Block sensitive files” also closes this.', 'hardensense-security' ) ],
	salts: [ __( 'Login keys are missing, short or used twice', 'hardensense-security' ), __( 'Replace the keys and salts in wp-config.php with new ones from api.wordpress.org/secret-key/1.1/salt. Everyone has to log in again.', 'hardensense-security' ) ],
	admin_user: [ __( 'There is a user called “admin”', 'hardensense-security' ), __( 'Bots try this name first. Make a new administrator, log in with it, then delete “admin” and give its posts to the new user.', 'hardensense-security' ) ],
	prefix: [ __( 'The database uses the standard “wp_” prefix', 'hardensense-security' ), __( 'This is a minor point. Changing it on a live site is risky, so we advise leaving it.', 'hardensense-security' ) ],
	config_mode: [ __( 'Other accounts on the server may read or change wp-config.php', 'hardensense-security' ), __( 'Ask your host to set its file mode to 640 or 600.', 'hardensense-security' ) ],
	phpinfo: [ __( 'Files that show your server’s settings', 'hardensense-security' ), __( 'Move them to quarantine under Inventory.', 'hardensense-security' ) ],
	copies: [ __( 'Copies of your site or database in the public folder', 'hardensense-security' ), __( 'Move these files off the web server. Anyone who guesses the name can download them.', 'hardensense-security' ) ],
};

function Result( { label, good, state, was, help } ) {
	return (
		<li className="hardensense-row">
			<span className="hardensense-grow">{ label }{ help && <p>{ help }</p> }</span>
			{ was && <span className="hardensense-chip is-safe">{ was }</span> }
			<span className={ 'hardensense-status is-' + ( null === good ? 'untested' : good ? 'closed' : 'ineffective' ) }>{ state }</span>
		</li>
	);
}

function Test( { state, busy, retest } ) {
	const report = state.report;
	const stale = report && state.history.length > 0 && state.history[ 0 ].time > report.time;
	const before = report && ! stale && report.before;
	const known = { open: __( 'Leaks', 'hardensense-security' ), closed: __( 'Closed', 'hardensense-security' ), unknown: __( 'Could not be tested', 'hardensense-security' ) };
	const better = ( now, then ) => ( now && then ? __( 'Was open', 'hardensense-security' ) : null );
	const bad = report ? Object.keys( report.tls ).filter( ( k ) => ! MODERN.includes( k ) && report.tls[ k ] === 'on' ) : [];
	return (
		<>
			<section className="hardensense-card hardensense-row">
				<div className="hardensense-grow">
					<h2>{ __( 'See your site the way a bot sees it', 'hardensense-security' ) }</h2>
					<p>{ __( 'Hardensense opens your own pages from your own server. Nothing is sent to anyone else, and nothing is changed.', 'hardensense-security' ) }</p>
					{ report && <p>{ sprintf( /* translators: %s: date and time. */ __( 'Last test: %s', 'hardensense-security' ), when( report.time ) ) }</p> }
				</div>
				<Button variant="primary" onClick={ retest } disabled={ busy || state.off_switch }>{ report ? __( 'Test again', 'hardensense-security' ) : __( 'Test my site', 'hardensense-security' ) }</Button>
			</section>
			{ report && ! report.reachable && <Notice status="warning" isDismissible={ false }>{ __( 'Your server could not open its own pages, so most tests have no result. Ask your host to allow “loopback requests”.', 'hardensense-security' ) }</Notice> }
			{ stale && <Notice status="info" isDismissible={ false }>{ __( 'You changed something after this test. Test again to see the result.', 'hardensense-security' ) }</Notice> }
			{ report && (
				<div className="hardensense-grid">
					<div>
					<section className="hardensense-card">
						<h2>{ __( 'Username leaks', 'hardensense-security' ) }</h2>
						<ul className="hardensense-results">
							{ Object.entries( report.usernames ).map( ( [ id, s ] ) => <Result key={ id } label={ USERNAMES[ id ] } good={ s === 'unknown' ? null : s === 'closed' } state={ known[ s ] } was={ better( s === 'closed', before && before.usernames[ id ] === 'open' ) } help={ s === 'open' ? USERNAME_HELP[ id ] : null } /> ) }
						</ul>
						{ [ 'user_enum', 'login_errors' ].some( ( id ) => state.controls.some( ( c ) => c.id === id && ! c.on && c.status === 'open' ) ) && <p>{ __( 'Turn on “Stop username scans” and “Use one message for failed logins” under Hardening to close the first five.', 'hardensense-security' ) }</p> }
					</section>
					<section className="hardensense-card">
						<h2>{ __( 'Encryption (TLS)', 'hardensense-security' ) }</h2>
						{ Object.keys( report.tls ).length ? (
							<ul className="hardensense-results">
								{ Object.keys( TLS ).filter( ( id ) => report.tls[ id ] ).map( ( id ) => {
									const s = report.tls[ id ];
									return <Result key={ id } label={ TLS[ id ] } good={ s === 'unknown' ? null : MODERN.includes( id ) ? s === 'on' : s === 'off' } state={ s === 'unknown' ? known.unknown : s === 'on' ? __( 'On', 'hardensense-security' ) : __( 'Off', 'hardensense-security' ) } />;
								} ) }
							</ul>
						) : <p>{ __( 'This could not be tested. Your site has no HTTPS address, or your server can’t open it.', 'hardensense-security' ) }</p> }
						{ bad.length > 0 && <p>{ __( 'Only your host can turn these off. Send them the lines for your server:', 'hardensense-security' ) }</p> }
						{ ( bad.length > 0 || report.tls.tls12 === 'on' ) && (
							<details open={ bad.length > 0 }>
								<summary>{ __( 'Server settings to copy', 'hardensense-security' ) }</summary>
								<p>{ __( 'Apache and LiteSpeed', 'hardensense-security' ) }</p>
								<pre tabIndex="0">{ 'SSLProtocol -all +TLSv1.2 +TLSv1.3\nSSLCipherSuite ' + CIPHERS }</pre>
								<p>{ __( 'Nginx', 'hardensense-security' ) }</p>
								<pre tabIndex="0">{ 'ssl_protocols TLSv1.2 TLSv1.3;\nssl_ciphers ' + CIPHERS + ';' }</pre>
								{ report.tls.tls13 === 'on' && <p>{ __( 'Advanced: leave out TLSv1.2 to allow only TLS 1.3. This locks out older phones, browsers and some payment services. TLS 1.2 with these ciphers is still safe.', 'hardensense-security' ) }</p> }
							</details>
						) }
					</section>
					<section className="hardensense-card">
						<h2>{ __( 'Advice', 'hardensense-security' ) }</h2>
						<p>{ __( 'Hardensense does not change these by itself.', 'hardensense-security' ) }</p>
						<ul className="hardensense-results">
							{ Object.entries( ADVICE ).filter( ( [ id ] ) => id in report.advice ).map( ( [ id, [ title, help ] ] ) => (
								<li key={ id }><strong>{ title }</strong>{ report.advice[ id ].length > 0 && <> <code>{ report.advice[ id ].join( ', ' ) }</code></> }<p>{ help }</p></li>
							) ) }
							{ ! Object.keys( report.advice ).length && <li>{ __( 'Nothing found.', 'hardensense-security' ) }</li> }
						</ul>
					</section>
					</div>
					<section className="hardensense-card">
						<h2>{ __( 'Gaps and headers', 'hardensense-security' ) }</h2>
						<ul className="hardensense-results">
							{ state.controls.filter( ( c ) => c.counts ).map( ( c ) => <Result key={ c.id } label={ c.text.title } good={ isClosed( c ) ? true : [ 'untested', 'unchecked' ].includes( c.status ) ? null : false } state={ STATUS[ c.status ] } was={ better( isClosed( c ), before && before.controls[ c.id ] === 'ineffective' ) } /> ) }
						</ul>
					</section>
				</div>
			) }
		</>
	);
}

const SITES = {
	blog: [ __( 'Blog', 'hardensense-security' ), __( 'Posts and comments', 'hardensense-security' ), [ 'pingbacks', 'cookies', 'header_frame', 'header_permissions' ] ],
	business: [ __( 'Business', 'hardensense-security' ), __( 'Pages and contact forms', 'hardensense-security' ), [ 'pingbacks', 'xmlrpc', 'cookies', 'header_frame', 'header_permissions' ] ],
	shop: [ __( 'Shop', 'hardensense-security' ), __( 'Orders and payments', 'hardensense-security' ), [ 'pingbacks', 'cookies', 'header_frame' ] ],
	headless: [ __( 'Headless', 'hardensense-security' ), __( 'Another app shows the content', 'hardensense-security' ), [ 'pingbacks', 'xmlrpc' ] ],
};
// A separate front end reads authors and may send batches without logging in.
const NOT_FOR = { headless: [ 'user_enum', 'rest_batch' ] };

function Wizard( { state, busy, change, go } ) {
	const [ site, setSite ] = useState( '' );
	const [ skipped, setSkipped ] = useState( [] );
	const heading = useRef();
	useEffect( () => {
		if ( site ) {
			heading.current.focus();
		}
	}, [ site ] );
	const plan = site ? state.controls.filter( ( c ) => ! c.on && ! isClosed( c ) && ! c.unavailable && ( c.risk === 'safe' || SITES[ site ][ 2 ].includes( c.id ) ) && ! ( NOT_FOR[ site ] || [] ).includes( c.id ) ) : [];
	const chosen = plan.filter( ( c ) => ! skipped.includes( c.id ) );
	if ( ! site ) {
		return (
			<section className="hardensense-card">
				<h2>{ __( 'What kind of site is this?', 'hardensense-security' ) }</h2>
				<p>{ __( 'We use this to suggest controls that fit. Nothing changes yet.', 'hardensense-security' ) }</p>
				<div className="hardensense-sites">
					{ Object.entries( SITES ).map( ( [ id, [ name, about ] ] ) => <button type="button" key={ id } onClick={ () => setSite( id ) }><strong>{ name }</strong><span>{ about }</span></button> ) }
				</div>
				<div className="hardensense-row is-end"><Button variant="tertiary" onClick={ () => go( 'dashboard' ) }>{ __( 'Not now', 'hardensense-security' ) }</Button></div>
			</section>
		);
	}
	return (
		<section className="hardensense-card">
			<h2 ref={ heading } tabIndex="-1">{ plan.length ? __( 'Check the plan', 'hardensense-security' ) : __( 'Nothing left to suggest', 'hardensense-security' ) }</h2>
			<p>{ plan.length ? __( 'Untick anything you don’t want. You can undo all of it later.', 'hardensense-security' ) : __( 'Everything that fits this kind of site is already closed.', 'hardensense-security' ) }</p>
			<ul className="hardensense-results">
				{ plan.map( ( c ) => (
					<li key={ c.id }>
						<CheckboxControl label={ c.text.title } help={ sprintf( /* translators: %s: what may break. */ __( 'May break: %s', 'hardensense-security' ), c.text.breaks ) } checked={ ! skipped.includes( c.id ) } disabled={ busy } onChange={ ( on ) => setSkipped( on ? skipped.filter( ( id ) => id !== c.id ) : [ ...skipped, c.id ] ) } __nextHasNoMarginBottom />
					</li>
				) ) }
			</ul>
			<p>{ __( 'Hardensense saves a snapshot, applies the changes and tests your site. If a page breaks, everything is put back. Keep this tab open.', 'hardensense-security' ) }</p>
			<div className="hardensense-row is-end">
				<Button variant="tertiary" disabled={ busy } onClick={ () => { setSite( '' ); setSkipped( [] ); } }>{ __( 'Back', 'hardensense-security' ) }</Button>
				<Button variant="primary" disabled={ busy || state.off_switch || ! chosen.length } onClick={ async () => ( await change( 'apply', { changes: { paused: false, modules: Object.fromEntries( chosen.map( ( c ) => [ c.id, true ] ) ) } } ) ) && go( 'dashboard' ) }>{ __( 'Apply and test', 'hardensense-security' ) }</Button>
			</div>
		</section>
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
	[ 'headers', __( 'Headers', 'hardensense-security' ), Headers ],
	[ 'inventory', __( 'Inventory', 'hardensense-security' ), Inventory ],
	[ 'test', __( 'Test my site', 'hardensense-security' ), Test ],
	[ 'backups', __( 'Backups', 'hardensense-security' ), Backups ],
	[ 'settings', __( 'Settings', 'hardensense-security' ), Settings ],
	[ 'wizard', __( 'Set-up', 'hardensense-security' ), Wizard ],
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
		api( { path: '/hardensense/v1/state' } ).then( ( now ) => {
			setState( now );
			if ( ! now.report && ! now.off_switch ) {
				retest( true );
			}
		}, fail );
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
			const gaps = state.controls.filter( ( c ) => c.counts && ! isClosed( c ) && ! ( c.on && c.status === 'untested' ) ).length;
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
			return done.result !== 'rolled_back';
		} catch ( e ) {
			fail( e );
			api( { path: '/hardensense/v1/state' } ).then( setState, () => {} );
		} finally {
			setBusy( '' );
		}
		return false;
	};
	const retest = async ( quiet ) => {
		setMessage( null );
		setBusy( __( 'Testing the controls on your live site.', 'hardensense-security' ) );
		try {
			setState( await api( { path: '/hardensense/v1/verify', method: 'POST' } ) );
			setMessage( quiet === true ? null : { status: 'success', text: __( 'Tests finished.', 'hardensense-security' ) } );
		} catch ( e ) {
			fail( e );
		}
		setBusy( '' );
	};

	const post = async ( path, data, doing, done ) => {
		setMessage( null );
		setBusy( doing );
		let ok = true;
		try {
			setState( await api( { path: '/hardensense/v1/' + path, method: 'POST', data } ) );
			setMessage( done ? { status: 'success', text: done } : null );
		} catch ( e ) {
			fail( e );
			ok = false;
		}
		setBusy( '' );
		return ok;
	};
	const clearReports = () => post( 'csp-clear', {}, __( 'Clearing the reports.', 'hardensense-security' ) );
	const scan = async () => {
		setMessage( null );
		setBusy( __( 'Looking for known vulnerabilities. This can take a few minutes. It goes on if you leave this page.', 'hardensense-security' ) );
		let now = null;
		try {
			now = await api( { path: '/hardensense/v1/scan', method: 'POST' } );
		} catch ( e ) {
			// A proxy often gives up before a big download ends. The server goes on, so ask until it is done.
			for ( let i = 0; i < 120 && ( ! now || now.scanner.running ); i++ ) {
				await new Promise( ( r ) => setTimeout( r, 5000 ) );
				now = await api( { path: '/hardensense/v1/state' } ).catch( () => null );
			}
			if ( ! now ) {
				fail( e );
			}
		}
		if ( now ) {
			setState( now );
			setMessage( now.scanner.error || now.scanner.running ? null : { status: 'success', text: __( 'Check finished.', 'hardensense-security' ) } );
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
				{ SCREENS.filter( ( [ id ] ) => id !== 'wizard' ).map( ( [ id, label ] ) => <a key={ id } href={ '#/' + id } aria-current={ id === screen ? 'page' : undefined }>{ label }</a> ) }
			</nav>
			<div role="status" aria-live="polite">
				{ busy && <p className="hardensense-busy"><Spinner />{ busy }</p> }
			</div>
			{ message && <Notice status={ message.status } onRemove={ () => setMessage( null ) }>{ message.text }</Notice> }
			{ state && state.off_switch && <Notice status="warning" isDismissible={ false }>{ __( 'The emergency off switch is on. Nothing is protected. Remove HARDENSENSE_DISABLE from wp-config.php to continue.', 'hardensense-security' ) }</Notice> }
			{ state && state.paused && ! state.off_switch && <Notice status="warning" isDismissible={ false }>{ __( 'Protection is paused. Your choices are kept, but none of them is active.', 'hardensense-security' ) }</Notice> }
			{ state ? <Screen state={ state } busy={ !! busy } change={ change } retest={ retest } clearReports={ clearReports } post={ post } scan={ scan } when={ when } admin={ config.admin } fail={ fail } go={ ( id ) => { window.location.hash = '#/' + id; } } /> : ! message && <Spinner /> }
		</div>
	);
}

createRoot( document.getElementById( 'hardensense-app' ) ).render( <App /> );
