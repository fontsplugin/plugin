/**
 * Regression test: changing the font must reset the weight.
 */
jest.mock( '@wordpress/i18n', () => ( { __: ( text ) => text } ), { virtual: true } );
jest.mock( '@wordpress/element', () => require( 'react' ), { virtual: true } );
jest.mock( '@wordpress/components', () => ( {
	SelectControl: 'select-control',
	RangeControl: 'range-control',
	PanelBody: 'panel-body',
} ), { virtual: true } );
jest.mock( '@wordpress/block-editor', () => ( {
	RichText: 'rich-text',
	InspectorControls: 'inspector-controls',
	BlockControls: 'block-controls',
	AlignmentToolbar: 'alignment-toolbar',
	PanelColorSettings: 'panel-color-settings',
} ), { virtual: true } );

import GoogleFontsBlock from '../edit';

function findByLabel( element, label ) {
	if ( Array.isArray( element ) ) {
		return element.map( ( child ) => findByLabel( child, label ) ).find( Boolean );
	}
	if ( ! element || ! element.props ) {
		return undefined;
	}
	return element.props.label === label ? element : findByLabel( element.props.children, label );
}

function setup() {
	global.ogf_custom_fonts = {};
	global.ogf_typekit_fonts = {};
	const attributes = Object.freeze( { fontID: 'Roboto', variant: '700', blockType: 'p' } );
	const setAttributes = jest.fn();
	const block = new GoogleFontsBlock( { attributes, setAttributes } );
	block.props = { attributes, setAttributes };
	return { block, setAttributes };
}

test( 'changing the font resets the weight in the same update', () => {
	const { block, setAttributes } = setup();
	findByLabel( block.render(), 'Font' ).props.onChange( 'Abel' );
	expect( setAttributes ).toHaveBeenCalledTimes( 1 );
	expect( setAttributes ).toHaveBeenCalledWith( { fontID: 'Abel', variant: '0' } );
} );

test( 'changing the weight leaves the font alone', () => {
	const { block, setAttributes } = setup();
	findByLabel( block.render(), 'Font Variant' ).props.onChange( '400' );
	expect( setAttributes ).toHaveBeenCalledWith( { variant: '400' } );
} );
