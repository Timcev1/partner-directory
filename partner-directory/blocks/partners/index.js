/**
 * Editor script for the Partner Directory block.
 *
 * Written as plain ES5 calling `wp.element.createElement` directly, so the
 * block needs no JSX transform or bundler. The accompanying `index.asset.php`
 * declares the script dependencies that a build step would normally generate.
 *
 * The block is server-rendered: `edit` shows a live `ServerSideRender`
 * preview, and `save` returns null so the post content stays empty and the
 * grid is always rebuilt from current partner data.
 */
( function ( wp ) {
	'use strict';

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var ToggleControl = wp.components.ToggleControl;
	var ServerSideRender = wp.serverSideRender;
	var useSelect = wp.data.useSelect;
	var __ = wp.i18n.__;

	var BLOCK_NAME = 'partner-directory/partners';

	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;

		// Pull category terms so the editor offers a real dropdown rather
		// than asking the author to type a slug by hand.
		var terms = useSelect( function ( select ) {
			return select( 'core' ).getEntityRecords( 'taxonomy', 'partner_category', {
				per_page: 100,
				orderby: 'name',
				order: 'asc'
			} );
		}, [] );

		var categoryOptions = [ { label: __( 'All categories', 'partner-directory' ), value: '' } ];
		if ( terms ) {
			terms.forEach( function ( term ) {
				categoryOptions.push( { label: term.name, value: term.slug } );
			} );
		}

		var inspector = el(
			InspectorControls,
			null,
			el(
				PanelBody,
				{ title: __( 'Display settings', 'partner-directory' ), initialOpen: true },
				el( SelectControl, {
					label: __( 'Category', 'partner-directory' ),
					value: attributes.category,
					options: categoryOptions,
					help: __( 'Limit the grid to a single category.', 'partner-directory' ),
					onChange: function ( value ) {
						setAttributes( { category: value } );
					}
				} ),
				el( RangeControl, {
					label: __( 'Columns', 'partner-directory' ),
					value: attributes.columns,
					min: 1,
					max: 6,
					onChange: function ( value ) {
						setAttributes( { columns: value } );
					}
				} ),
				el( ToggleControl, {
					label: __( 'Show category filter', 'partner-directory' ),
					help: __( 'Let visitors filter the grid by category.', 'partner-directory' ),
					checked: attributes.showFilter,
					onChange: function ( value ) {
						setAttributes( { showFilter: value } );
					}
				} )
			)
		);

		var preview = el( ServerSideRender, {
			block: BLOCK_NAME,
			attributes: attributes
		} );

		return el( Fragment, null, inspector, preview );
	}

	registerBlockType( BLOCK_NAME, {
		edit: Edit,
		save: function () {
			return null;
		}
	} );
} )( window.wp );
