/**
 * Yatoon blocks in the block editor. The blocks are rendered on the server from the
 * restaurant shortcodes; the editor shows a summary card instead of the live app.
 */
( function ( wp, data ) {
	'use strict';
	if ( ! wp || ! wp.blocks || ! wp.element || ! data || ! Array.isArray( data.blocks ) ) {
		return;
	}
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var useBlockProps = wp.blockEditor && wp.blockEditor.useBlockProps;
	var Placeholder = wp.components.Placeholder;
	var Button = wp.components.Button;
	var InspectorControls = wp.blockEditor && wp.blockEditor.InspectorControls;
	var c = wp.components;
	var links = data.links || {};
	var summary = data.summary || {};

	function groupTitle( group ) {
		if ( group === 'layout' ) {
			return __( 'Layout', 'yatoon-menu-online-ordering' );
		}
		if ( group === 'colors' ) {
			return __( 'Colors', 'yatoon-menu-online-ordering' );
		}
		return __( 'Content', 'yatoon-menu-online-ordering' );
	}

	function themeColors() {
		try {
			var settings = wp.data.select( 'core/block-editor' ).getSettings();
			return Array.isArray( settings.colors ) ? settings.colors : [];
		} catch ( e ) {
			return [];
		}
	}

	/** One sidebar control for a widget option (same options as the shortcode attributes). */
	function control( field, attributes, setAttributes ) {
		var value = attributes[ field.name ];
		var set = function ( next ) {
			var patch = {};
			patch[ field.name ] = next;
			setAttributes( patch );
		};
		var common = { key: field.name, label: field.label, help: field.help || undefined, __nextHasNoMarginBottom: true };
		if ( field.type === 'toggle' && c.ToggleControl ) {
			return el( c.ToggleControl, Object.assign( {}, common, { checked: !! value, onChange: function ( on ) { set( !! on ); } } ) );
		}
		if ( field.type === 'select' && c.SelectControl ) {
			return el( c.SelectControl, Object.assign( {}, common, { value: value || '', options: ( field.choices || [] ).map( function ( choice ) {
				return { value: choice.value, label: choice.label };
			} ), onChange: set } ) );
		}
		if ( field.type === 'number' && c.RangeControl ) {
			return el( c.RangeControl, Object.assign( {}, common, { value: value || 0, min: field.min || 0, max: field.max || 2400, step: 10, allowReset: true, resetFallbackValue: 0, onChange: function ( next ) {
				set( Math.max( field.min || 0, Math.min( field.max || 2400, parseInt( next || 0, 10 ) || 0 ) ) );
			} } ) );
		}
		if ( field.type === 'color' && c.ColorPalette && c.BaseControl ) {
			return el( c.BaseControl, { key: field.name, label: field.label, help: field.help || undefined, id: 'yatoon-' + field.name, __nextHasNoMarginBottom: true },
				el( c.ColorPalette, { colors: themeColors(), value: value || undefined, clearable: true, onChange: function ( next ) { set( next || '' ); } } )
			);
		}
		return el( c.TextControl, Object.assign( {}, common, { value: value || '', onChange: set } ) );
	}

	function inspector( block, attributes, setAttributes ) {
		var fields = Array.isArray( block.fields ) ? block.fields : [];
		if ( ! InspectorControls || ! fields.length || ! c.PanelBody ) {
			return null;
		}
		var groups = [];
		fields.forEach( function ( field ) {
			var group = field.group || 'content';
			var entry = groups.filter( function ( g ) { return g.id === group; } )[ 0 ];
			if ( ! entry ) {
				entry = { id: group, fields: [] };
				groups.push( entry );
			}
			entry.fields.push( field );
		} );
		return el( InspectorControls, { key: 'inspector' }, groups.map( function ( group, index ) {
			return el( c.PanelBody, { key: group.id, title: groupTitle( group.id ), initialOpen: index === 0 }, group.fields.map( function ( field ) {
				return control( field, attributes, setAttributes );
			} ) );
		} ) );
	}

	function details( key, attributes ) {
		var lines = [];
		if ( key === 'menu' && attributes && attributes.categories ) {
			lines.push( sprintf( __( 'Showing only: %s', 'yatoon-menu-online-ordering' ), attributes.categories ) );
		}
		if ( key === 'menu' ) {
			lines.push( sprintf( __( '%d dishes on the menu', 'yatoon-menu-online-ordering' ), summary.dishes || 0 ) );
			if ( summary.hidden ) {
				lines.push( sprintf( __( '%d hidden dishes', 'yatoon-menu-online-ordering' ), summary.hidden ) );
			}
			lines.push( summary.ordering ? __( 'Online ordering is on.', 'yatoon-menu-online-ordering' ) : __( 'Online ordering is off: customers can browse but not order.', 'yatoon-menu-online-ordering' ) );
		}
		if ( key === 'kitchen' ) {
			lines.push( __( 'Only signed-in kitchen staff see live orders. Use it on a private page.', 'yatoon-menu-online-ordering' ) );
		}
		lines.push( __( 'Use one per page. Open the published page to see it live.', 'yatoon-menu-online-ordering' ) );
		return lines;
	}

	function actions( key ) {
		var buttons = [];
		var target = { menu: 'dishes', reservations: 'reservations', kitchen: 'kitchen' }[ key ];
		if ( target && links[ target ] ) {
			buttons.push( el( Button, { key: 'manage', variant: 'secondary', href: links[ target ], target: '_blank' }, key === 'menu' ? __( 'Edit dishes', 'yatoon-menu-online-ordering' ) : __( 'Open in dashboard', 'yatoon-menu-online-ordering' ) ) );
		}
		if ( links.settings ) {
			buttons.push( el( Button, { key: 'settings', variant: 'tertiary', href: links.settings, target: '_blank' }, __( 'Restaurant settings', 'yatoon-menu-online-ordering' ) ) );
		}
		return buttons;
	}

	data.blocks.forEach( function ( block ) {
		wp.blocks.registerBlockType( block.name, {
			edit: function ( editProps ) {
				var props = useBlockProps ? useBlockProps() : {};
				var attributes = ( editProps && editProps.attributes ) || {};
				return el(
					'div',
					props,
					inspector( block, attributes, editProps && editProps.setAttributes ? editProps.setAttributes : function () {} ),
					el(
						Placeholder,
						{ icon: block.icon, label: block.title, instructions: block.description },
						el(
							'div',
							{ style: { width: '100%' } },
							el( 'ul', { style: { margin: '0 0 12px', paddingLeft: '18px' } }, details( block.key, attributes ).map( function ( line, i ) {
								return el( 'li', { key: i }, line );
							} ) ),
							el( 'div', { style: { display: 'flex', gap: '8px', flexWrap: 'wrap' } }, actions( block.key ) )
						)
					)
				);
			},
			save: function () {
				return null;
			}
		} );
	} );
}( window.wp, window.yatoonBlocks ) );
