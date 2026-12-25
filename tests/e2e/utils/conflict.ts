import { testsCli } from './debug-log';

// Helpers of the nightly conflict specs (SPEC F7, §11, §12). The plugins they need are put in the
// tests site by the nightly stack (factory QUALITY §6); nothing is downloaded from a PR run.

/** Is a plugin folder on the site? */
export function pluginInstalled( slug: string ): boolean {
	return testsCli( `test -d wp-content/plugins/${ slug } && echo yes || echo no` ).trim() === 'yes';
}

export function wp( command: string ): string {
	return testsCli( `wp ${ command }` );
}

/** The counts of one test, from the counts table. */
export function countsOf( testId: number ): Record< string, number > {
	const out = testsCli( `wp eval 'echo wp_json_encode( \\Performant\\AbTesting\\Counts::for_test( ${ testId } ) );'` );
	return JSON.parse( out.trim().split( '\n' ).pop() as string );
}

/** Fail with the setting's own name when a value read back is not the one the spec wrote. */
export function expectSetting( what: string, actual: string, expected: string[] ): void {
	if ( ! expected.includes( actual.trim() ) ) {
		throw new Error( `${ what } is ${ actual.trim() || '(empty)' }, expected ${ expected.join( ' or ' ) }` );
	}
}

/** The head of an HTML page, up to </head>. */
export function headOf( html: string ): string {
	return html.slice( 0, html.indexOf( '</head>' ) );
}
