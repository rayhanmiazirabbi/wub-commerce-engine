#!/usr/bin/env node
/**
 * Builds the distributable plugin zip, its update manifest and a checksum.
 *
 * Usage:
 *   composer install --no-dev --optimize-autoloader
 *   node bin/build-dist.mjs [--tag v1.2.3] [--repo owner/name] [--out dist]
 *
 * Output (in --out, default dist/):
 *   wub-commerce-engine-<version>.zip          root folder "wub-commerce-engine/"
 *   wub-commerce-engine-<version>.zip.sha256   "<hash>  <file>"
 *   info.json | info-beta.json                 update manifest (beta for pre-releases)
 *   release-notes.md                           CHANGELOG.md section for this version
 *
 * Only git-tracked files are packaged, plus vendor/ (runtime dependencies,
 * which must come from `composer install --no-dev`). .distignore removes
 * development files. The zip writer is built in so paths never get Windows
 * backslashes, and timestamps come from the commit for reproducible archives.
 */
/* eslint-disable no-console, no-bitwise -- CLI output; the zip writer packs binary headers. */
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import {
	existsSync,
	mkdirSync,
	readFileSync,
	readdirSync,
	writeFileSync,
} from 'node:fs';
import { join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { crc32, deflateRawSync } from 'node:zlib';

const SLUG = 'wub-commerce-engine';
const MAIN_FILE = `${ SLUG }.php`;
const VERSION_CONSTANT = 'WUB_ENGINE_VERSION';
const ROOT = fileURLToPath( new URL( '..', import.meta.url ) );
const REQUIRED = [
	MAIN_FILE,
	'LICENSE',
	'vendor/autoload.php',
	'vendor/wub/updater/src/Updater.php',
];
const FORBIDDEN =
	/^(tests|bin|node_modules|\.github|dist)\/|(^|\/)\.env(\.|$)|^vendor\/bin\//;

/**
 * Stop with an error message.
 *
 * @param {string} message Reason.
 */
function fail( message ) {
	console.error( `build-dist: ${ message }` );
	process.exit( 1 );
}

/**
 * Parse --key value / --key=value arguments.
 *
 * @param {string[]} argv Arguments.
 * @return {Record<string,string>} Options.
 */
function parseArgs( argv ) {
	const out = {};
	for ( let i = 0; i < argv.length; i++ ) {
		const match = /^--([a-z-]+)(?:=(.*))?$/.exec( argv[ i ] );
		if ( ! match ) {
			fail( `unknown argument "${ argv[ i ] }"` );
		}
		out[ match[ 1 ] ] = match[ 2 ] ?? argv[ ++i ] ?? '';
	}
	return out;
}

/**
 * Run git in the plugin root.
 *
 * @param {...string} args Git arguments.
 * @return {string} Stdout.
 */
function git( ...args ) {
	return execFileSync( 'git', args, { cwd: ROOT, encoding: 'utf8' } );
}

/**
 * Read a WordPress file header value.
 *
 * @param {string} text File contents.
 * @param {string} name Header name.
 * @return {string} Value or ''.
 */
function header( text, name ) {
	const re = new RegExp( `^[ \\t/*#@]*${ name }:(.*)$`, 'mi' );
	return ( re.exec( text )?.[ 1 ] ?? '' ).trim();
}

/**
 * Compile .distignore patterns to regular expressions.
 *
 * @param {string} file Path to .distignore.
 * @return {RegExp[]} Matchers for slash-separated relative paths.
 */
function loadIgnore( file ) {
	if ( ! existsSync( file ) ) {
		return [];
	}
	return readFileSync( file, 'utf8' )
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( ( line ) => line && ! line.startsWith( '#' ) )
		.map( ( pattern ) => {
			const anchored = pattern.startsWith( '/' );
			const dir = pattern.endsWith( '/' );
			const body = pattern
				.replace( /^\/|\/$/g, '' )
				.replace( /[.+^${}()|[\]\\]/g, '\\$&' )
				.replace( /\*\*/g, '\u0000' )
				.replace( /\*/g, '[^/]*' )
				.replace( /\?/g, '[^/]' )
				.replace( /\u0000/g, '.*' );
			return new RegExp(
				`${ anchored ? '^' : '(^|/)' }${ body }${ dir ? '/' : '($|/)' }`
			);
		} );
}

/**
 * List files below a directory as slash-separated paths relative to ROOT.
 *
 * @param {string} dir Absolute directory.
 * @return {string[]} Paths.
 */
function walk( dir ) {
	return readdirSync( dir, { withFileTypes: true } ).flatMap( ( entry ) => {
		const full = join( dir, entry.name );
		if ( entry.isDirectory() ) {
			return walk( full );
		}
		return entry.isFile()
			? [ relative( ROOT, full ).split( sep ).join( '/' ) ]
			: [];
	} );
}

/**
 * Extract the CHANGELOG.md section for a version.
 *
 * @param {string} version Version.
 * @return {string} Markdown body or ''.
 */
function changelogSection( version ) {
	const file = join( ROOT, 'CHANGELOG.md' );
	if ( ! existsSync( file ) ) {
		return '';
	}
	const lines = readFileSync( file, 'utf8' ).split( /\r?\n/ );
	const escaped = version.replace( /[.+-]/g, '\\$&' );
	const start = lines.findIndex( ( line ) =>
		new RegExp( `^## \\[?${ escaped }\\]?(\\s|$)` ).test( line )
	);
	if ( start < 0 ) {
		return '';
	}
	const end = lines.findIndex(
		( line, i ) => i > start && /^## /.test( line )
	);
	return lines
		.slice( start + 1, end < 0 ? undefined : end )
		.join( '\n' )
		.trim();
}

/**
 * Minimal Markdown to HTML for changelog bodies (### headings, - lists, `code`).
 *
 * @param {string} version  Version.
 * @param {string} markdown Section body.
 * @return {string} HTML.
 */
function changelogHtml( version, markdown ) {
	const esc = ( s ) =>
		s
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /`([^`]+)`/g, '<code>$1</code>' );
	let html = `<h4>${ esc( version ) }</h4>`;
	let open = false;
	let item = null;
	const flush = () => {
		if ( item !== null ) {
			html += `<li>${ esc( item ) }</li>`;
			item = null;
		}
	};
	for ( const line of markdown.split( '\n' ) ) {
		const bullet = /^\s*[-*]\s+(.*)$/.exec( line );
		if ( bullet ) {
			flush();
			if ( ! open ) {
				html += '<ul>';
				open = true;
			}
			item = bullet[ 1 ];
		} else if ( item !== null && /^\s+\S/.test( line ) ) {
			item += ` ${ line.trim() }`;
		} else {
			flush();
			if ( open ) {
				html += '</ul>';
				open = false;
			}
			const heading = /^###\s+(.*)$/.exec( line );
			if ( heading ) {
				html += `<h5>${ esc( heading[ 1 ] ) }</h5>`;
			} else if ( line.trim() ) {
				html += `<p>${ esc( line.trim() ) }</p>`;
			}
		}
	}
	flush();
	return open ? `${ html }</ul>` : html;
}

/**
 * Build a zip archive in memory.
 *
 * @param {{name:string,data:Buffer|null}[]} entries Sorted entries; data null = directory.
 * @param {Date}                              date    Timestamp for every entry.
 * @return {Buffer} Zip bytes.
 */
function zip( entries, date ) {
	const dosTime =
		( date.getUTCHours() << 11 ) |
		( date.getUTCMinutes() << 5 ) |
		( date.getUTCSeconds() >> 1 );
	const dosDate =
		( ( date.getUTCFullYear() - 1980 ) << 9 ) |
		( ( date.getUTCMonth() + 1 ) << 5 ) |
		date.getUTCDate();
	const locals = [];
	const centrals = [];
	let offset = 0;

	for ( const { name, data } of entries ) {
		const nameBuf = Buffer.from( name, 'utf8' );
		const raw = data ?? Buffer.alloc( 0 );
		const deflated = data ? deflateRawSync( raw, { level: 9 } ) : raw;
		const stored = deflated.length >= raw.length;
		const body = stored ? raw : deflated;
		const method = stored ? 0 : 8;
		const crc = data ? crc32( raw ) : 0;

		const local = Buffer.alloc( 30 );
		local.writeUInt32LE( 0x04034b50, 0 );
		local.writeUInt16LE( 20, 4 );
		local.writeUInt16LE( 0x0800, 6 ); // UTF-8 names.
		local.writeUInt16LE( method, 8 );
		local.writeUInt16LE( dosTime, 10 );
		local.writeUInt16LE( dosDate, 12 );
		local.writeUInt32LE( crc, 14 );
		local.writeUInt32LE( body.length, 18 );
		local.writeUInt32LE( raw.length, 22 );
		local.writeUInt16LE( nameBuf.length, 26 );
		local.writeUInt16LE( 0, 28 );
		locals.push( local, nameBuf, body );

		const central = Buffer.alloc( 46 );
		central.writeUInt32LE( 0x02014b50, 0 );
		central.writeUInt16LE( ( 3 << 8 ) | 20, 4 ); // Made by Unix, v2.0.
		central.writeUInt16LE( 20, 6 );
		central.writeUInt16LE( 0x0800, 8 );
		central.writeUInt16LE( method, 10 );
		central.writeUInt16LE( dosTime, 12 );
		central.writeUInt16LE( dosDate, 14 );
		central.writeUInt32LE( crc, 16 );
		central.writeUInt32LE( body.length, 20 );
		central.writeUInt32LE( raw.length, 24 );
		central.writeUInt16LE( nameBuf.length, 28 );
		central.writeUInt32LE(
			data
				? ( 0o100644 << 16 ) >>> 0
				: ( ( 0o40755 << 16 ) | 0x10 ) >>> 0,
			38
		);
		central.writeUInt32LE( offset, 42 );
		centrals.push( central, nameBuf );

		offset += local.length + nameBuf.length + body.length;
	}

	const centralBuf = Buffer.concat( centrals );
	if ( entries.length > 0xffff || offset + centralBuf.length > 0xffffffff ) {
		fail( 'archive too large for a non-ZIP64 writer' );
	}
	const end = Buffer.alloc( 22 );
	end.writeUInt32LE( 0x06054b50, 0 );
	end.writeUInt16LE( entries.length, 8 );
	end.writeUInt16LE( entries.length, 10 );
	end.writeUInt32LE( centralBuf.length, 12 );
	end.writeUInt32LE( offset, 16 );
	return Buffer.concat( [ ...locals, centralBuf, end ] );
}

// --- Version checks -------------------------------------------------------

const args = parseArgs( process.argv.slice( 2 ) );
const main = readFileSync( join( ROOT, MAIN_FILE ), 'utf8' );
const version = header( main, 'Version' );
if ( ! /^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/.test( version ) ) {
	fail( `${ MAIN_FILE } Version "${ version }" is not SemVer` );
}
const constant = new RegExp(
	`define\\(\\s*'${ VERSION_CONSTANT }',\\s*'([^']+)'\\s*\\)`
).exec( main )?.[ 1 ];
if ( constant !== version ) {
	fail(
		`${ VERSION_CONSTANT } "${ constant }" does not match header Version ${ version }`
	);
}
if ( args.tag !== undefined && args.tag !== `v${ version }` ) {
	fail( `tag "${ args.tag }" does not match header Version ${ version }` );
}
const prerelease = version.includes( '-' );

const notes = changelogSection( version );
if ( ! notes ) {
	const message = `CHANGELOG.md has no "## [${ version }]" section`;
	if ( args.tag !== undefined ) {
		fail( message );
	}
	console.warn( `build-dist: warning: ${ message }` );
}

// --- Runtime dependencies -------------------------------------------------

const installed = join( ROOT, 'vendor/composer/installed.json' );
if ( ! existsSync( installed ) ) {
	fail( 'vendor/ is missing; run "composer install --no-dev" first' );
}
if ( JSON.parse( readFileSync( installed, 'utf8' ) ).dev !== false ) {
	fail(
		'vendor/ contains dev packages; run "composer install --no-dev" first (and plain "composer install" afterwards to restore dev tools)'
	);
}

// --- File list ------------------------------------------------------------

const ignore = loadIgnore( join( ROOT, '.distignore' ) );
const ignored = ( path ) => ignore.some( ( re ) => re.test( path ) );

const tracked = git( 'ls-files', '-z' )
	.split( '\0' )
	.filter( ( path ) => path && existsSync( join( ROOT, path ) ) );

const files = [ ...new Set( [ ...tracked, ...walk( join( ROOT, 'vendor' ) ) ] ) ]
	.filter( ( path ) => ! ignored( path ) )
	.sort();

for ( const path of REQUIRED ) {
	if ( ! files.includes( path ) ) {
		fail( `required file "${ path }" is missing from the package` );
	}
}
const leaked = files.filter( ( path ) => FORBIDDEN.test( path ) );
if ( leaked.length ) {
	fail(
		`development files would ship: ${ leaked.slice( 0, 10 ).join( ', ' ) }`
	);
}

// --- Archive --------------------------------------------------------------

const dirs = new Set( [ `${ SLUG }/` ] );
for ( const path of files ) {
	const parts = path.split( '/' );
	for ( let i = 1; i < parts.length; i++ ) {
		dirs.add( `${ SLUG }/${ parts.slice( 0, i ).join( '/' ) }/` );
	}
}
const entries = [
	...[ ...dirs ].map( ( name ) => ( { name, data: null } ) ),
	...files.map( ( path ) => ( {
		name: `${ SLUG }/${ path }`,
		data: readFileSync( join( ROOT, path ) ),
	} ) ),
].sort( ( a, b ) =>
	Buffer.compare( Buffer.from( a.name ), Buffer.from( b.name ) )
);

const commitTime = Number( git( 'log', '-1', '--format=%ct' ).trim() ) * 1000;
const date = new Date( commitTime );
const archive = zip( entries, date );
const sha256 = createHash( 'sha256' ).update( archive ).digest( 'hex' );

// --- Manifest -------------------------------------------------------------

let repo = args.repo || process.env.GITHUB_REPOSITORY || '';
if ( ! repo ) {
	const remote = git( 'remote', 'get-url', 'origin' ).trim();
	repo = /github\.com[:/](.+?)(\.git)?$/.exec( remote )?.[ 1 ] ?? '';
}
if ( ! /^[\w.-]+\/[\w.-]+$/.test( repo ) ) {
	fail( 'could not determine the GitHub repository; pass --repo owner/name' );
}

const zipName = `${ SLUG }-${ version }.zip`;
const manifest = {
	slug: SLUG,
	name: header( main, 'Plugin Name' ),
	version,
	requires: header( main, 'Requires at least' ),
	tested: header( main, 'Tested up to' ),
	requires_php: header( main, 'Requires PHP' ),
	requires_plugins: header( main, 'Requires Plugins' )
		.split( ',' )
		.map( ( s ) => s.trim() )
		.filter( Boolean ),
	wc_requires: header( main, 'WC requires at least' ),
	wc_tested: header( main, 'WC tested up to' ),
	url: `https://github.com/${ repo }`,
	package: `https://github.com/${ repo }/releases/download/v${ version }/${ zipName }`,
	sha256,
	released: date.toISOString().slice( 0, 10 ),
	changelog_html: notes ? changelogHtml( version, notes ) : '',
};
for ( const key of [ 'tested', 'wc_requires', 'wc_tested' ] ) {
	if ( ! manifest[ key ] ) {
		console.warn(
			`build-dist: warning: manifest "${ key }" is empty; add the matching header to ${ MAIN_FILE }`
		);
	}
}

const out = resolve( ROOT, args.out || 'dist' );
mkdirSync( out, { recursive: true } );
writeFileSync( join( out, zipName ), archive );
writeFileSync(
	join( out, `${ zipName }.sha256` ),
	`${ sha256 }  ${ zipName }\n`
);
writeFileSync(
	join( out, prerelease ? 'info-beta.json' : 'info.json' ),
	`${ JSON.stringify( manifest, null, '\t' ) }\n`
);
writeFileSync( join( out, 'release-notes.md' ), `${ notes }\n` );

const top = {};
for ( const path of files ) {
	const key = path.includes( '/' ) ? `${ path.split( '/' )[ 0 ] }/` : path;
	top[ key ] = ( top[ key ] ?? 0 ) + 1;
}
console.log( `Built ${ relative( ROOT, join( out, zipName ) ) }` );
console.log(
	`  ${ files.length } files, ${ ( archive.length / 1024 ).toFixed(
		1
	) } KiB, sha256 ${ sha256 }`
);
console.log(
	`  ${ Object.entries( top )
		.map( ( [ k, n ] ) => ( n > 1 ? `${ k } (${ n })` : k ) )
		.join( ', ' ) }`
);
console.log(
	`  manifest ${ prerelease ? 'info-beta.json' : 'info.json' } for ${ repo }`
);
