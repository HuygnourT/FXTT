/**
 * Editor: "Hide from search engines" (1.5.0) in the post Summary panel.
 * Saved as post meta fxt_noindex: adds a noindex robots tag and leaves the
 * post out of the XML sitemap.
 */
( function ( wp ) {
	'use strict';

	var cfg = window.fxtNoindex || { meta: 'fxt_noindex' };
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var Info = ( wp.editor && wp.editor.PluginPostStatusInfo ) || ( wp.editPost && wp.editPost.PluginPostStatusInfo );
	if ( ! Info ) {
		return;
	}

	function NoindexToggle() {
		var type = wp.data.useSelect( function ( select ) {
			return select( 'core/editor' ).getCurrentPostType();
		}, [] );
		var entity = wp.coreData.useEntityProp( 'postType', type, 'meta' );
		var meta = entity[ 0 ] || {};
		var setMeta = entity[ 1 ];
		if ( ! ( cfg.meta in meta ) ) {
			return null;
		}
		return el(
			Info,
			{ className: 'fxt-noindex' },
			el( wp.components.CheckboxControl, {
				label: __( 'Hide from search engines', 'fxt-core' ),
				help: cfg.sitemap
					? __( 'Adds a noindex tag and leaves this page out of the XML sitemap.', 'fxt-core' )
					: __( 'Adds a noindex tag to this page.', 'fxt-core' ),
				checked: !! meta[ cfg.meta ],
				onChange: function ( value ) {
					var next = {};
					next[ cfg.meta ] = value;
					setMeta( next );
				},
				__nextHasNoMarginBottom: true,
			} )
		);
	}

	wp.plugins.registerPlugin( 'fxt-noindex', { render: NoindexToggle } );
}( window.wp ) );
