/**
 * Aisle — the block, in the editor (S-24).
 *
 * Plain JavaScript, not JSX. `wp.element.createElement` is what JSX
 * compiles to, so this is the same block a build step would produce —
 * without the build step. The plugin has no bundler, and this block's
 * editor interface is a preview and one control; a toolchain would be
 * machinery to maintain for no gain here.
 *
 * The preview is drawn rather than server-rendered. `ServerSideRender`
 * would fetch through the REST API, where the assistant has no
 * conversation, no cart and no session — so it would render an empty
 * panel and a spinner, and a merchant would reasonably conclude the
 * block was broken. A static preview showing the real chrome, in the
 * store's real colours, is the more honest answer to "what will this
 * look like".
 */
( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el                  = wp.element.createElement;
	var __                  = wp.i18n ? wp.i18n.__ : function ( text ) { return text; };
	var useBlockProps       = wp.blockEditor.useBlockProps;
	var InspectorControls   = wp.blockEditor.InspectorControls;
	var PanelBody           = wp.components.PanelBody;
	var RangeControl        = wp.components.RangeControl;
	var ExternalLink        = wp.components.ExternalLink;

	/* Printed by PHP alongside the editor script. Falls back rather
	   than throwing, so a stale cached copy of this file degrades to a
	   plain preview instead of breaking the editor. */
	var cfg = window.AISLE_BLOCK || {};

	wp.blocks.registerBlockType( 'aisle/assistant', {

		edit: function ( props ) {

			var height = props.attributes.height || 560;

			var blockProps = useBlockProps( {
				className: 'aisle-block-preview',
				style: { minHeight: height + 'px' },
			} );

			var inspector = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Assistant', 'webtech-solutions-guided-shopping-assistant' ), initialOpen: true },
					el( RangeControl, {
						label: __( 'Height', 'webtech-solutions-guided-shopping-assistant' ),
						value: height,
						min: 320,
						max: 1200,
						step: 20,
						onChange: function ( value ) {
							props.setAttributes( { height: value || 560 } );
						},
					} ),
					el(
						'p',
						{ className: 'aisle-block-preview__note' },
						__( 'Colours, the panel title and the greeting come from your Shopping Assistant settings, so every placement stays consistent.', 'webtech-solutions-guided-shopping-assistant' )
					),
					cfg.settingsUrl
						? el(
							ExternalLink,
							{ href: cfg.settingsUrl },
							__( 'Open Shopping Assistant settings', 'webtech-solutions-guided-shopping-assistant' )
						)
						: null
				)
			);

			/* The same chrome the front end renders, drawn statically.
			   Class names are deliberately the block's own rather than
			   the assistant's, so nothing here inherits the fixed
			   positioning that would drop a floating panel into the
			   editor canvas. */
			var preview = el(
				'div',
				{ className: 'aisle-block-preview__panel' },
				el(
					'div',
					{ className: 'aisle-block-preview__head' },
					cfg.title || __( 'Shopping assistant', 'webtech-solutions-guided-shopping-assistant' )
				),
				el(
					'div',
					{ className: 'aisle-block-preview__body' },
					el(
						'span',
						{ className: 'aisle-block-preview__bot' },
						cfg.greeting || __( 'What are you looking for?', 'webtech-solutions-guided-shopping-assistant' )
					),
					el(
						'div',
						{ className: 'aisle-block-preview__chips' },
						( cfg.options || [] ).map( function ( label, index ) {
							return el( 'span', { className: 'aisle-block-preview__chip', key: index }, label );
						} )
					)
				),
				el(
					'div',
					{ className: 'aisle-block-preview__foot' },
					__( 'The live assistant appears here when the page is viewed.', 'webtech-solutions-guided-shopping-assistant' )
				)
			);

			return el( 'div', blockProps, inspector, preview );
		},

		/* Server-rendered. The markup is a mount point and the palette
		   is resolved per request, so a colour change reaches pages
		   that were saved months ago. Saving markup here would freeze
		   the theme at the moment the page was written. */
		save: function () {
			return null;
		},
	} );

} )( window.wp );
