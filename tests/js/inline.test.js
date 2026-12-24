const { letterFor, messageFor } = require( '../../assets/src/inline.js' );

describe( 'letterFor', () => {
	test.each( [ [ 0.2, 'a' ], [ 0.5, 'b' ], [ 0.7, 'b' ] ] )( 'draw %s is %s', ( draw, letter ) => {
		expect( letterFor( draw ) ).toBe( letter );
	} );
} );

describe( 'messageFor', () => {
	test( 'late', () => {
		expect( messageFor( 57, true, 1, 1, '' ) ).toEqual( { t: 57, e: 'late' } );
	} );
	test( 'missing without an A mark or a B mark', () => {
		expect( messageFor( 57, false, 0, 1, 'b' ) ).toEqual( { t: 57, e: 'missing' } );
		expect( messageFor( 57, false, 1, 0, 'a' ) ).toEqual( { t: 57, e: 'missing' } );
	} );
	test( 'view with the letter', () => {
		expect( messageFor( 57, false, 2, 1, 'b' ) ).toEqual( { t: 57, e: 'view', v: 'b' } );
	} );
} );
