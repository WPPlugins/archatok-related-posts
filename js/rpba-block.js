/**
 * Related Posts by ArchaTok - Gutenberg block registration v1.2.2
 *
 * ES5 only (no build step). The block is server-rendered: the editor shows
 * the real output through ServerSideRender, so editor preview and front end
 * can never drift apart.
 */
( function ( wp ) {
	'use strict';

	var registerBlockType = wp.blocks.registerBlockType;
	var createElement     = wp.element.createElement;
	var el                = wp.element.createElement;
	var __                = ( wp.i18n && wp.i18n.__ ) ? wp.i18n.__ : function ( text ) { return text; };
	var SSR               = wp.serverSideRender || ( wp.components && wp.components.ServerSideRender );

	registerBlockType( 'archatok/related-posts', {
		apiVersion: 2,

		title: __( 'ArchaTok Related Posts', 'archatok-related-posts' ),
		description: __( 'Show related posts with scored matching. Uses the global plugin settings unless overridden here.', 'archatok-related-posts' ),
		icon: 'admin-links',
		category: 'widgets',
		keywords: [ __( 'related posts', 'archatok-related-posts' ), __( 'recommendations', 'archatok-related-posts' ) ],

		attributes: {
			count: { type: 'string', default: '' },
			layout: { type: 'string', default: '' },
			title: { type: 'string', default: '' }
		},

		supports: {
			html: false,
			reusable: true
		},

		edit: function ( props ) {
			var controls = el( 'div', { className: 'rpba-block-controls' } );

			var countField = el( wp.components.TextControl, {
				label: __( 'Number of posts', 'archatok-related-posts' ),
				value: props.attributes.count,
				onChange: function ( value ) {
					props.setAttributes( { count: value } );
				}
			} );

			var layoutField = el( wp.components.SelectControl, {
				label: __( 'Layout', 'archatok-related-posts' ),
				value: props.attributes.layout,
				options: [
					{ value: '', label: __( 'Default (from settings)', 'archatok-related-posts' ) },
					{ value: 'grid', label: __( 'Grid', 'archatok-related-posts' ) },
					{ value: 'list', label: __( 'List', 'archatok-related-posts' ) },
					{ value: 'compact', label: __( 'Compact Text', 'archatok-related-posts' ) },
					{ value: 'overlay', label: __( 'Image Overlay', 'archatok-related-posts' ) }
				],
				onChange: function ( value ) {
					props.setAttributes( { layout: value } );
				}
			} );

			var titleField = el( wp.components.TextControl, {
				label: __( 'Section heading', 'archatok-related-posts' ),
				value: props.attributes.title,
				onChange: function ( value ) {
					props.setAttributes( { title: value } );
				}
			} );

			var preview;

			if ( SSR ) {
				preview = el( 'div', { className: 'rpba-block-preview' },
					el( SSR, {
						block: 'archatok/related-posts',
						attributes: {
							count: props.attributes.count,
							layout: props.attributes.layout,
							title: props.attributes.title
						}
					} )
				);
			} else {
				// Very old editors without ServerSideRender: render on the front end.
				preview = el( wp.components.Placeholder, {
					icon: 'admin-links',
					label: __( 'ArchaTok Related Posts', 'archatok-related-posts' )
				}, __( 'Preview is available in the updated block editor. The block renders correctly on the front end.', 'archatok-related-posts' ) );
			}

			return el( 'div', {}, controls, countField, layoutField, titleField, preview );
		},

		// Front-end rendering is handled by PHP (render_callback).
		save: function () {
			return null;
		}
	} );
}( window.wp ) );
