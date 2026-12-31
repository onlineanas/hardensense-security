import { useState, useEffect } from '@wordpress/element';
import { Button, TextControl, CheckboxControl, RadioControl, SearchControl, Notice, Modal, ExternalLink } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

const day = ( date ) => ( date ? dateI18n( getSettings().formats.date, date + 'T12:00:00Z' ) : '' );

const LEVELS = {
	critical: __( 'Critical', 'hardensense-security' ),
	high: __( 'High', 'hardensense-security' ),
	medium: __( 'Medium', 'hardensense-security' ),
	low: __( 'Low', 'hardensense-security' ),
	unrated: __( 'No rating', 'hardensense-security' ),
};
const STATUS = {
	vulnerable: __( 'Vulnerable', 'hardensense-security' ),
	clear: __( 'No known issue', 'hardensense-security' ),
	unknown: __( 'No data about it', 'hardensense-security' ),
	unchecked: __( 'Not checked', 'hardensense-security' ),
};
const TYPES = {
	core: __( 'WordPress', 'hardensense-security' ),
	plugin: __( 'Plugin', 'hardensense-security' ),
	theme: __( 'Theme', 'hardensense-security' ),
	mu: __( 'Must-use plugin', 'hardensense-security' ),
	dropin: __( 'Drop-in', 'hardensense-security' ),
};
const FILTERS = {
	'': __( 'All', 'hardensense-security' ),
	core: __( 'WordPress', 'hardensense-security' ),
	plugin: __( 'Plugins', 'hardensense-security' ),
	theme: __( 'Themes', 'hardensense-security' ),
};
const PROVIDERS = {
	wordfence: {
		name: 'Wordfence Intelligence',
		help: __( 'Recommended. Downloads the whole list, about 120 MB, at most once a day by itself. Wordfence gets your key and your server’s address, but never learns what you have installed.', 'hardensense-security' ),
		key: 'https://www.wordfence.com/help/wordfence-intelligence/v3-accessing-and-consuming-the-vulnerability-data-feed/',
		where: __( 'Get a free key at Wordfence: make an account, then open Integrations.', 'hardensense-security' ),
		terms: 'https://www.wordfence.com/wordfence-intelligence-terms-and-conditions/',
	},
	wpscan: {
		name: 'WPScan',
		help: __( 'Sends the names of your plugins and themes and your WordPress version, with your key. The free plan covers 25 questions a day and is only for non-commercial use.', 'hardensense-security' ),
		key: 'https://wpscan.com/register/',
		where: __( 'Get a free key at WPScan: make an account, then copy the API token from your profile.', 'hardensense-security' ),
		terms: 'https://wpscan.com/terms/',
	},
};
const ERRORS = {
	no_key: __( 'There is no key, or it can’t be read any more because the login keys in wp-config.php changed. Enter it again.', 'hardensense-security' ),
	bad_key: __( 'The service refused your key. Check it in the scanner settings.', 'hardensense-security' ),
	limit: __( 'The service’s limit is reached. What is listed as not checked has to wait.', 'hardensense-security' ),
	no_answer: __( 'The service did not answer, or the download stopped. Your server needs access to it and about 200 MB of free disk space.', 'hardensense-security' ),
	bad_answer: __( 'The service gave an answer that Hardensense can’t read. Try again later.', 'hardensense-security' ),
	incomplete: __( 'The list arrived incomplete, so it was not used. Try again later.', 'hardensense-security' ),
	no_space: __( 'Your server has no folder for temporary files. Ask your host.', 'hardensense-security' ),
	died: __( 'The last check stopped half way, often because the server allows too little time. Try again, or use “wp hardensense scan”.', 'hardensense-security' ),
};

function advice( c ) {
	const fixes = c.found.map( ( f ) => f.fix ).filter( Boolean );
	const gone = c.in_wporg || {};
	switch ( c.advice ) {
		case 'update':
			return sprintf( /* translators: %s: version. */ __( 'Update to %s.', 'hardensense-security' ), c.update_to );
		case 'wait':
			return __( 'Update WordPress as soon as a new version appears under Dashboard, Updates.', 'hardensense-security' );
		case 'vendor':
			return sprintf( /* translators: %s: versions. */ __( 'Fixed in %s, but WordPress does not offer that update here. Get it from the maker, or check your licence. Until then, turn it off if you can.', 'hardensense-security' ), [ ...new Set( fixes ) ].join( ', ' ) );
		case 'delete':
			return __( 'You don’t use it. Delete it, because even files of an inactive plugin or theme can be attacked.', 'hardensense-security' );
		case 'replace':
			return gone.state === 'closed'
				? sprintf( /* translators: %s: reason. */ __( 'WordPress.org closed this plugin, so it gets no more updates. Replace it. Reason: %s', 'hardensense-security' ), gone.reason || __( 'not given', 'hardensense-security' ) )
				: __( 'There is no fix yet. Turn it off and look for a replacement.', 'hardensense-security' );
		case 'watch':
			return sprintf( /* translators: %s: date. */ __( 'No update since %s. Think about a replacement.', 'hardensense-security' ), day( gone.updated ) );
	}
	return '';
}

function Setup( { scanner, busy, save, onClose } ) {
	const [ source, setSource ] = useState( scanner.settings.source || 'wordfence' );
	const [ key, setKey ] = useState( '' );
	const [ ticks, setTicks ] = useState( scanner.settings.source ? scanner.settings : { directory: true, daily: true, email: false } );
	const has = scanner.keys[ source ];
	const provider = PROVIDERS[ source ];
	const tick = ( name, label, help ) => <CheckboxControl label={ label } help={ help } checked={ ticks[ name ] } onChange={ ( on ) => setTicks( { ...ticks, [ name ]: on } ) } __nextHasNoMarginBottom />;
	const submit = async ( e ) => {
		e.preventDefault();
		const { directory, daily, email } = ticks;
		if ( await save( { source, directory, daily, email, ...( key ? { key } : {} ) } ) ) {
			setKey( '' );
			onClose();
		}
	};
	return (
		<section className="hardensense-card">
			<h2>{ __( 'Choose where to look', 'hardensense-security' ) }</h2>
			<p>{ __( 'Nothing is sent before you save this. You need your own free key, because a key shared by everyone would soon stop working.', 'hardensense-security' ) }</p>
			<form className="hardensense-setup" onSubmit={ submit }>
				<RadioControl
					label={ __( 'Vulnerability list', 'hardensense-security' ) }
					selected={ source }
					onChange={ setSource }
					options={ [ ...Object.keys( PROVIDERS ).map( ( id ) => ( { value: id, label: PROVIDERS[ id ].name } ) ), { value: '', label: __( 'None', 'hardensense-security' ) } ] }
				/>
				{ provider && (
					<>
						<p>{ provider.help } <ExternalLink href={ provider.terms }>{ __( 'Terms', 'hardensense-security' ) }</ExternalLink></p>
						{ has === 'fixed' ? <p>{ __( 'The key comes from wp-config.php.', 'hardensense-security' ) }</p> : (
							<TextControl type="password" autoComplete="off" dir="ltr" label={ __( 'Your API key', 'hardensense-security' ) } placeholder={ has ? __( 'Saved. Type a new one to replace it.', 'hardensense-security' ) : '' } value={ key } onChange={ setKey } help={ <>{ provider.where } <ExternalLink href={ provider.key }>{ __( 'Open the website', 'hardensense-security' ) }</ExternalLink></> } __nextHasNoMarginBottom __next40pxDefaultSize />
						) }
					</>
				) }
				{ tick( 'directory', __( 'Also ask WordPress.org', 'hardensense-security' ), __( 'Finds closed and forgotten plugins, and lets you check files. Sends plugin names and versions.', 'hardensense-security' ) ) }
				{ tick( 'daily', __( 'Check once a day', 'hardensense-security' ) ) }
				{ tick( 'email', __( 'Email the site admin when something new is found', 'hardensense-security' ) ) }
				<div className="hardensense-row">
					<Button variant="primary" type="submit" disabled={ busy || ( !! source && ! has && ! key ) }>{ __( 'Save', 'hardensense-security' ) }</Button>
					{ scanner.settings.source && <Button variant="tertiary" onClick={ onClose }>{ __( 'Cancel', 'hardensense-security' ) }</Button> }
					{ provider && has === 'saved' && <Button variant="tertiary" isDestructive disabled={ busy } onClick={ () => save( { source, key: '' } ) }>{ __( 'Delete the saved key', 'hardensense-security' ) }</Button> }
				</div>
			</form>
		</section>
	);
}

export const countLevels = ( components ) => {
	const counts = { critical: 0, high: 0, medium: 0, low: 0, unrated: 0 };
	components.forEach( ( c ) => c.found.forEach( ( f ) => counts[ f.severity ]++ ) );
	return counts;
};

function Summary( { scanner, busy, scan, when, onSetup, level, setLevel } ) {
	const counts = countLevels( scanner.components );
	const unchecked = scanner.components.filter( ( c ) => c.status === 'unchecked' ).length;
	const waits = scanner.retry_at * 1000 > Date.now();
	const looked = scanner.time > 0;
	return (
		<section className="hardensense-card">
			<div className="hardensense-row">
				<div className="hardensense-grow">
					<h2>{ __( 'Known vulnerabilities', 'hardensense-security' ) }</h2>
					<p>
						{ looked ? sprintf( /* translators: 1: name of a service, 2: date and time. */ __( 'Checked with %1$s: %2$s.', 'hardensense-security' ), PROVIDERS[ scanner.settings.source ].name, when( scanner.time ) ) : __( 'Not checked yet.', 'hardensense-security' ) }
						{ null !== scanner.left && ' ' + sprintf( /* translators: %d: number. */ _n( '%d question left today.', '%d questions left today.', scanner.left, 'hardensense-security' ), scanner.left ) }
						{ waits && ' ' + sprintf( /* translators: %s: date and time. */ __( 'You can check again from %s.', 'hardensense-security' ), when( scanner.retry_at ) ) }
					</p>
				</div>
				<Button variant="tertiary" disabled={ busy } onClick={ onSetup }>{ __( 'Scanner settings', 'hardensense-security' ) }</Button>
				<Button variant="primary" disabled={ busy || waits || scanner.running } onClick={ scan }>{ __( 'Check now', 'hardensense-security' ) }</Button>
			</div>
			{ scanner.error && ERRORS[ scanner.error ] && <Notice status="warning" isDismissible={ false }>{ ERRORS[ scanner.error ] }{ looked && ' ' + __( 'You see the last good result.', 'hardensense-security' ) }</Notice> }
			{ scanner.stale && <Notice status="warning" isDismissible={ false }>{ __( 'This result is more than three days old, so it no longer says that something is fine. Check again.', 'hardensense-security' ) }</Notice> }
			{ looked && (
				<>
					<div className="hardensense-levels" role="group" aria-label={ __( 'Filter by severity', 'hardensense-security' ) }>
						{ Object.keys( LEVELS ).map( ( id ) => (
							<button type="button" key={ id } className={ 'is-' + id + ( counts[ id ] ? '' : ' is-none' ) } aria-pressed={ level === id } disabled={ ! counts[ id ] && level !== id } onClick={ () => setLevel( level === id ? '' : id ) }><strong>{ counts[ id ] }</strong>{ LEVELS[ id ] }</button>
						) ) }
					</div>
					{ unchecked > 0 && <p>{ sprintf( /* translators: %d: number. */ _n( '%d item was not checked. Don’t read that as safe.', '%d items were not checked. Don’t read that as safe.', unchecked, 'hardensense-security' ), unchecked ) }</p> }
				</>
			) }
		</section>
	);
}

function Server( { server } ) {
	const php = {
		ok: [ 'closed', sprintf( /* translators: %s: date. */ __( 'Gets security fixes until %s', 'hardensense-security' ), day( server.until ) ) ],
		ends_soon: [ 'watching', sprintf( /* translators: %s: date. */ __( 'Security fixes end on %s. Plan an upgrade with your host.', 'hardensense-security' ), day( server.until ) ) ],
		ended: [ 'ineffective', sprintf( /* translators: %s: date. */ __( 'No security fixes since %s. Ask your host for PHP 8.4 or newer, and test your site on a copy first.', 'hardensense-security' ), day( server.until ) ) ],
		unknown: [ 'untested', __( 'Not a version that Hardensense knows', 'hardensense-security' ) ],
	}[ server.support ];
	return (
		<section className="hardensense-card">
			<h2>{ __( 'Your server', 'hardensense-security' ) }</h2>
			<ul className="hardensense-results">
				<li className="hardensense-row"><span className="hardensense-grow"><strong>PHP { server.php }</strong></span><span className={ 'hardensense-status is-' + php[ 0 ] }>{ php[ 1 ] }</span></li>
				<li><strong>{ server.database }</strong></li>
				{ server.server && <li><strong><bdi>{ server.server }</bdi></strong></li> }
			</ul>
			<p>{ __( 'The vulnerability lists don’t cover PHP, the database or the web server. Your host has to keep these up to date.', 'hardensense-security' ) }</p>
		</section>
	);
}

function Files( { result } ) {
	if ( result.error ) {
		return <p>{ result.error === 'none' ? __( 'WordPress.org has no checksums for this version, so its files can’t be checked.', 'hardensense-security' ) : __( 'WordPress.org did not answer. The files were not checked.', 'hardensense-security' ) }</p>;
	}
	const lists = [ [ __( 'Changed', 'hardensense-security' ), result.changed ], [ __( 'Missing', 'hardensense-security' ), result.missing ], [ __( 'Not part of the original', 'hardensense-security' ), result.extra ] ].filter( ( l ) => l[ 1 ].length );
	return lists.length ? (
		<>
			<p className="hardensense-wrong">{ sprintf( /* translators: %d: number of files. */ _n( '%d file differs from the original.', '%d files differ from the original.', result.count, 'hardensense-security' ), result.count ) } { __( 'If you did not change it yourself, install a fresh copy of the same version and check your users.', 'hardensense-security' ) }</p>
			{ lists.map( ( [ label, files ] ) => <div key={ label }><strong>{ label }</strong><pre tabIndex="0">{ files.join( '\n' ) }</pre></div> ) }
		</>
	) : <p>{ __( 'All files match the originals from WordPress.org.', 'hardensense-security' ) }</p>;
}

function Component( { item, scanner, busy, post, when, admin } ) {
	const [ open, setOpen ] = useState( false );
	const id = 'hardensense-c-' + item.key.replace( /[^a-z0-9]/gi, '-' );
	const files = scanner.files[ item.key ];
	const current = files && files.version === item.version;
	const checkable = scanner.settings.directory && ( item.type === 'core' || ( item.type === 'plugin' && item.directory ) );
	const text = advice( item );
	const bad = item.status === 'vulnerable';
	return (
		<li className={ 'hardensense-card' + ( bad ? ' is-bad' : '' ) }>
			<div className="hardensense-row">
				<div className="hardensense-grow">
					<h3 id={ id }><bdi>{ item.name }</bdi> <small>{ item.version }</small></h3>
					<p>{ item.type === 'core' ? __( 'The system itself', 'hardensense-security' ) : TYPES[ item.type ] }{ ! item.active && ', ' + __( 'not active', 'hardensense-security' ) }</p>
				</div>
				{ bad && <span className={ 'hardensense-chip is-' + item.worst }>{ LEVELS[ item.worst ] }</span> }
				<span className={ 'hardensense-status is-' + ( { vulnerable: 'ineffective', clear: 'closed' }[ item.status ] || 'untested' ) }>
					{ bad ? sprintf( /* translators: %d: number. */ _n( '%d known vulnerability', '%d known vulnerabilities', item.found.length, 'hardensense-security' ), item.found.length ) : STATUS[ item.status ] }
				</span>
			</div>
			{ text && (
				<div className="hardensense-row hardensense-advice">
					<p className="hardensense-grow">{ text }</p>
					{ [ 'update', 'wait' ].includes( item.advice ) && <Button variant="secondary" href={ admin + 'update-core.php' }>{ __( 'Open updates', 'hardensense-security' ) }</Button> }
					{ [ 'delete', 'replace' ].includes( item.advice ) && <Button variant="secondary" href={ admin + ( item.type === 'theme' ? 'themes.php' : 'plugins.php' ) }>{ item.type === 'theme' ? __( 'Open themes', 'hardensense-security' ) : __( 'Open plugins', 'hardensense-security' ) }</Button> }
				</div>
			) }
			{ ( bad || checkable ) && (
				<Button variant="link" aria-expanded={ open } aria-controls={ id + '-more' } aria-describedby={ id } onClick={ () => setOpen( ! open ) }>{ open ? __( 'Hide details', 'hardensense-security' ) : __( 'Show details', 'hardensense-security' ) }</Button>
			) }
			<div id={ id + '-more' } hidden={ ! open }>
				{ bad && (
					<ul className="hardensense-results">
						{ item.found.map( ( f ) => (
							<li key={ f.id }>
								<span className={ 'hardensense-chip is-' + f.severity }>{ LEVELS[ f.severity ] }{ null !== f.score && ' ' + f.score }</span> <strong><bdi>{ f.title }</bdi></strong>
								<p>
									{ f.fix ? sprintf( /* translators: %s: version. */ __( 'Fixed in %s.', 'hardensense-security' ), f.fix ) : __( 'No fix is known.', 'hardensense-security' ) } { f.cve } { f.link && <ExternalLink href={ f.link }>{ sprintf( /* translators: %s: name of a service. */ __( 'Read more at %s', 'hardensense-security' ), PROVIDERS[ scanner.settings.source ].name ) }</ExternalLink> }
								</p>
								{ f.notices.map( ( n ) => <p className="hardensense-small" key={ n }>{ n }</p> ) }
							</li>
						) ) }
					</ul>
				) }
				{ checkable && (
					<div className="hardensense-files">
						<h4>{ __( 'File check', 'hardensense-security' ) }</h4>
						{ current ? <><Files result={ files } /><p className="hardensense-small">{ sprintf( /* translators: %s: date and time. */ __( 'Files checked: %s.', 'hardensense-security' ), when( files.time ) ) }</p></> : <p>{ __( 'Compares each file with the original from WordPress.org. Changes nothing.', 'hardensense-security' ) }</p> }
						<Button variant="secondary" disabled={ busy } onClick={ () => post( 'files', { component: item.key }, __( 'Checking the files.', 'hardensense-security' ) ) }>{ current ? __( 'Check files again', 'hardensense-security' ) : __( 'Check files', 'hardensense-security' ) }</Button>
					</div>
				) }
			</div>
		</li>
	);
}

function Quarantine( { scanner, busy, post, when } ) {
	const [ asked, setAsked ] = useState( null );
	const away = Object.entries( scanner.quarantine );
	if ( ! away.length && ! scanner.phpinfo.length ) {
		return null;
	}
	return (
		<section className="hardensense-card">
			<h2>{ __( 'Files that show your server’s settings', 'hardensense-security' ) }</h2>
			<p>{ __( 'These phpinfo files tell attackers which software and paths you use. Quarantine moves a file to a private folder, and you can put it back.', 'hardensense-security' ) }</p>
			<ul className="hardensense-results">
				{ scanner.phpinfo.map( ( name ) => (
					<li className="hardensense-row" key={ name }>
						<strong className="hardensense-grow"><bdi>{ name }</bdi></strong>
						<Button variant="secondary" disabled={ busy } aria-label={ sprintf( /* translators: %s: file name. */ __( 'Quarantine %s', 'hardensense-security' ), name ) } onClick={ () => setAsked( name ) }>{ __( 'Quarantine', 'hardensense-security' ) }</Button>
					</li>
				) ) }
				{ away.map( ( [ id, f ] ) => (
					<li className="hardensense-row" key={ id }>
						<span className="hardensense-grow"><strong><bdi>{ f.name }</bdi></strong><p>{ sprintf( /* translators: %s: date and time. */ __( 'In quarantine since %s', 'hardensense-security' ), when( f.time ) ) }</p></span>
						<Button variant="tertiary" disabled={ busy } aria-label={ sprintf( /* translators: %s: file name. */ __( 'Put %s back', 'hardensense-security' ), f.name ) } onClick={ () => post( 'unquarantine', { id }, __( 'Moving the file.', 'hardensense-security' ) ) }>{ __( 'Put back', 'hardensense-security' ) }</Button>
					</li>
				) ) }
			</ul>
			{ away.length > 0 && <p>{ __( 'Deleting Hardensense also deletes the files in quarantine, unless you chose to keep its data.', 'hardensense-security' ) }</p> }
			{ asked && (
				<Modal title={ sprintf( /* translators: %s: file name. */ __( 'Move %s to quarantine?', 'hardensense-security' ), asked ) } onRequestClose={ () => setAsked( null ) }>
					<p>{ __( 'The file is no longer reachable on your website. If a tool of your host needs it, put it back here.', 'hardensense-security' ) }</p>
					<div className="hardensense-row is-end">
						<Button variant="tertiary" onClick={ () => setAsked( null ) }>{ __( 'Cancel', 'hardensense-security' ) }</Button>
						<Button variant="primary" onClick={ () => { post( 'quarantine', { name: asked }, __( 'Moving the file.', 'hardensense-security' ) ); setAsked( null ); } }>{ __( 'Move it', 'hardensense-security' ) }</Button>
					</div>
				</Modal>
			) }
		</section>
	);
}

export function Inventory( { state, busy, post, scan, when, admin } ) {
	const { scanner } = state;
	const [ setup, setSetup ] = useState( false );
	const [ search, setSearch ] = useState( '' );
	const [ type, setType ] = useState( '' );
	const [ level, setLevel ] = useState( '' );
	const [ issues, setIssues ] = useState( false );
	useEffect( () => setLevel( '' ), [ scanner.time ] );
	const save = ( data ) => post( 'scanner', data, __( 'Saving.', 'hardensense-security' ), __( 'Saved. Choose Check now to look for vulnerabilities.', 'hardensense-security' ) );
	const shown = scanner.components.filter( ( c ) =>
		( c.name + ' ' + c.slug ).toLowerCase().includes( search.trim().toLowerCase() ) &&
		( ! type || c.type === type || ( type === 'plugin' && [ 'mu', 'dropin' ].includes( c.type ) ) ) &&
		( ! level || c.found.some( ( f ) => f.severity === level ) ) &&
		( ! issues || c.found.length || c.advice ) );
	return (
		<>
			{ setup || ! scanner.settings.source ? <Setup { ...{ scanner, busy, save } } onClose={ () => setSetup( false ) } /> : <Summary { ...{ scanner, busy, scan, when, level, setLevel } } onSetup={ () => setSetup( true ) } /> }
			<Quarantine { ...{ scanner, busy, post, when } } />
			<Server server={ scanner.server } />
			<h2>{ __( 'What is installed', 'hardensense-security' ) }</h2>
			<SearchControl label={ __( 'Search plugins and themes', 'hardensense-security' ) } value={ search } onChange={ setSearch } __nextHasNoMarginBottom />
			<div className="hardensense-row hardensense-filters">
				<div className="hardensense-pills" role="group" aria-label={ __( 'Filter by kind', 'hardensense-security' ) }>
					{ Object.entries( FILTERS ).map( ( [ id, label ] ) => <button type="button" key={ id } aria-pressed={ type === id } onClick={ () => setType( id ) }>{ label }</button> ) }
				</div>
				<CheckboxControl label={ __( 'Show only what needs attention', 'hardensense-security' ) } checked={ issues } onChange={ setIssues } __nextHasNoMarginBottom />
			</div>
			<ul className="hardensense-list">
				{ shown.map( ( c ) => <Component key={ c.key } item={ c } { ...{ scanner, busy, post, when, admin } } /> ) }
			</ul>
			{ ! shown.length && <p className="hardensense-card">{ issues && ! search && ! level ? __( 'Nothing on this list needs attention. Items that were not checked are hidden.', 'hardensense-security' ) : __( 'Nothing matches these filters.', 'hardensense-security' ) }</p> }
		</>
	);
}
