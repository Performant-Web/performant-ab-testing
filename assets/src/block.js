/**
 * The block editor part of the A/B Test block (SPEC F2). Not loaded on the front end.
 */
import { registerBlockType } from '@wordpress/blocks';
import { InnerBlocks, InspectorControls, useBlockProps } from '@wordpress/block-editor';
import { Notice, PanelBody, SelectControl } from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';

const VERSIONS = [
	[ 'performant/ab-version', { version: 'a' } ],
	[ 'performant/ab-version', { version: 'b' } ],
];

/**
 * The tests of this page, or null while they load.
 *
 * @param {number} postId The page being edited.
 */
function useTests( postId ) {
	const [ tests, setTests ] = useState( null );
	useEffect( () => {
		if ( ! postId ) {
			return;
		}
		let live = true;
		apiFetch( { path: '/performant-ab/v1/tests?post=' + postId } )
			.then( ( list ) => live && setTests( list ) )
			.catch( () => live && setTests( [] ) );
		return () => {
			live = false;
		};
	}, [ postId ] );
	return tests;
}

function Edit( { attributes, setAttributes } ) {
	const postId = useSelect( ( select ) => select( 'core/editor' ).getCurrentPostId(), [] );
	const tests = useTests( postId );
	const test = attributes.test;

	let notice = null;
	if ( tests ) {
		if ( ! test ) {
			notice = __( 'Choose a test', 'performant-ab-testing' );
		} else if ( ! tests.some( ( t ) => t.id === test ) ) {
			notice = __( 'This test was deleted or belongs to another page. Choose a test.', 'performant-ab-testing' );
		}
	}
	const options = [ { value: 0, label: __( 'Choose a test', 'performant-ab-testing' ) } ].concat(
		( tests || [] ).map( ( t ) => ( { value: t.id, label: t.name } ) )
	);

	return (
		<div { ...useBlockProps() }>
			<InspectorControls>
				<PanelBody title={ __( 'A/B Test', 'performant-ab-testing' ) }>
					<SelectControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						label={ __( 'Test', 'performant-ab-testing' ) }
						value={ test }
						options={ options }
						onChange={ ( value ) => setAttributes( { test: parseInt( value, 10 ) || 0 } ) }
					/>
				</PanelBody>
			</InspectorControls>
			{ notice && (
				<Notice status="warning" isDismissible={ false }>
					{ notice }
				</Notice>
			) }
			<InnerBlocks allowedBlocks={ [ 'performant/ab-version' ] } template={ VERSIONS } templateLock="all" />
		</div>
	);
}

function VersionEdit( { attributes } ) {
	const label = 'b' === attributes.version ? __( 'B', 'performant-ab-testing' ) : __( 'A (original)', 'performant-ab-testing' );
	return (
		<div { ...useBlockProps() }>
			<strong>{ label }</strong>
			<InnerBlocks templateLock={ false } />
		</div>
	);
}

registerBlockType( 'performant/ab-test', {
	edit: Edit,
	save: () => (
		<div { ...useBlockProps.save() }>
			<InnerBlocks.Content />
		</div>
	),
} );

registerBlockType( 'performant/ab-version', {
	edit: VersionEdit,
	save: ( { attributes } ) => (
		<div { ...useBlockProps.save() } data-perfab-version={ attributes.version } hidden={ 'b' === attributes.version ? true : undefined }>
			<InnerBlocks.Content />
		</div>
	),
} );
