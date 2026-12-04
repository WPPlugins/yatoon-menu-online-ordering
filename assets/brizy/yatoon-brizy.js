/**
 * Yatoon restaurant elements for the Brizy builder (Brizy third-party element API).
 *
 * Runs in the Brizy editor and in its page compiler and uses only what Brizy provides:
 * - Editor: the real component, rendered on the server through Brizy's dynamic content
 *   (the {{yatoon_component}} placeholder), with native toolbar settings for the widget options.
 * - Published page: the matching shortcode with those options, e.g. [yatoon_menu layout="auto2"],
 *   which WordPress renders live on every page view, so prices, stock and hours are never frozen.
 */
( function ( root ) {
	'use strict';

	var CATEGORY = 'Yatoon Restaurant';
	var DEFAULTS = [
		{ key: 'menu', id: 'Yatoon.Menu', shortcode: 'yatoon_menu', title: 'Restaurant Menu & Ordering', description: 'Your photo menu with cart, checkout and order tracking.' },
		{ key: 'order-status', id: 'Yatoon.OrderStatus', shortcode: 'yatoon_order_status', title: 'Order Tracking', description: 'Customers look up an order by number and email or phone.' },
		{ key: 'reservations', id: 'Yatoon.Reservations', shortcode: 'yatoon_reservations', title: 'Table Reservations', description: 'A table booking request form.' },
		{ key: 'kitchen', id: 'Yatoon.Kitchen', shortcode: 'yatoon_kitchen', title: 'Kitchen Display', description: 'Live order screen for signed-in kitchen staff.' },
		{ key: 'gift-cards', id: 'Yatoon.GiftCards', shortcode: 'yatoon_gift_cards', title: 'Gift Cards', description: 'Sell gift cards and let customers check a balance.' }
	];
	// Field definitions for publishing when the compiler runs without our editor data (labels are English there).
	var WIDTH = { name: 'max_width', type: 'number', label: 'Maximum width (px)', group: 'layout', min: 0, max: 2400 };
	var FIELDS = {
		menu: [
			{ name: 'categories', type: 'text', label: 'Only these categories', group: 'content' },
			{ name: 'hide_hero', type: 'toggle', label: 'Hide the promotion banner', group: 'content' },
			{ name: 'hide_featured', type: 'toggle', label: 'Hide featured dishes', group: 'content' },
			{ name: 'hide_search', type: 'toggle', label: 'Hide the search box', group: 'content' },
			{ name: 'layout', type: 'select', label: 'Columns on wide screens', group: 'layout', choices: [
				{ value: '', label: 'Same as menu settings' }, { value: 'single', label: '1 column' }, { value: 'auto2', label: 'Up to 2 columns' },
				{ value: 'columns3', label: 'Up to 3 columns' }, { value: 'columns4', label: 'Up to 4 columns' }, { value: 'auto3', label: 'Automatic columns' }
			] },
			{ name: 'accent', type: 'color', label: 'Accent color', group: 'colors' },
			{ name: 'button_color', type: 'color', label: 'Button color', group: 'colors' },
			WIDTH
		],
		'order-status': [ WIDTH ],
		reservations: [ WIDTH ],
		'gift-cards': [ WIDTH ],
		kitchen: []
	};
	var LABELS = { settings: 'Restaurant', content: 'Content', layout: 'Layout', colors: 'Colors', customColors: 'Custom colors', loading: 'Loading your restaurant…' };
	var INHERIT = 'inherit'; // Brizy selects need a non-empty value for "same as menu settings".
	var HEX = /^#[0-9a-f]{6}$/i;

	function h() {
		var React = root.React;
		return React.createElement.apply( React, arguments );
	}

	/** Brizy option ID for a widget option: categories -> yatoonCategories. */
	function optionId( name ) {
		return 'yatoon' + String( name ).split( '_' ).map( function ( part ) {
			return part.charAt( 0 ).toUpperCase() + part.slice( 1 );
		} ).join( '' );
	}

	/** Widget options from the element's saved values; only values that differ from the defaults. */
	function attsFromValues( component, v ) {
		var atts = {};
		v = v || {};
		var customColors = v.yatoonCustomColors === 'on';
		( component.fields || [] ).forEach( function ( field ) {
			var id = optionId( field.name );
			var value = v[ id ];
			if ( field.type === 'toggle' ) {
				if ( value === 'on' ) {
					atts[ field.name ] = 1;
				}
			} else if ( field.type === 'number' ) {
				var number = parseInt( value, 10 );
				if ( number > 0 ) {
					atts[ field.name ] = Math.min( field.max || 2400, Math.max( field.min || 0, number ) );
				}
			} else if ( field.type === 'color' ) {
				var hex = v[ id + 'Hex' ];
				if ( customColors && typeof hex === 'string' && HEX.test( hex ) ) {
					atts[ field.name ] = hex.toLowerCase();
				}
			} else if ( field.type === 'select' ) {
				var allowed = ( field.choices || [] ).some( function ( choice ) {
					return choice.value !== '' && choice.value === value;
				} );
				if ( allowed ) {
					atts[ field.name ] = value;
				}
			} else if ( typeof value === 'string' && value.trim() !== '' ) {
				atts[ field.name ] = value.trim().slice( 0, 500 );
			}
		} );
		return atts;
	}

	/** Shortcode with options. Values are reduced to characters that are safe both in HTML and in a shortcode. */
	function shortcodeText( component, atts ) {
		var parts = [ component.shortcode ];
		Object.keys( atts ).forEach( function ( name ) {
			var value = String( atts[ name ] ).replace( /[\[\]"'<>\\\r\n]/g, ' ' ).replace( /&/g, '&amp;' ).replace( /\s+/g, ' ' ).trim();
			if ( /^[a-z_]+$/.test( name ) && value !== '' ) {
				parts.push( name + '="' + value + '"' );
			}
		} );
		return '[' + parts.join( ' ' ) + ']';
	}

	/** base64url of the options' JSON (UTF-8), for a placeholder attribute. */
	function encodeAtts( atts ) {
		var json = JSON.stringify( atts );
		var binary = unescape( encodeURIComponent( json ) );
		return root.btoa( binary ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	}

	function placeholderCard( component, note ) {
		return h(
			'div',
			{ className: 'yatoon-brizy-placeholder', style: { border: '2px dashed #cbd5e1', borderRadius: '12px', padding: '28px 24px', textAlign: 'center', background: '#f8fafc', color: '#0f172a', fontFamily: '-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif' } },
			h( 'p', { style: { margin: '0 0 4px', fontSize: '17px', fontWeight: 700 } }, component.title ),
			h( 'p', { style: { margin: 0, fontSize: '14px', color: '#475569' } }, component.description ),
			h( 'p', { style: { margin: '10px 0 0', fontSize: '12px', color: '#64748b' } }, note )
		);
	}

	function editorView( component, data ) {
		return function YatoonBrizyEditor( props ) {
			props = props || {};
			var live = data.preview && component.preview !== false && typeof props.DynamicContent === 'function' && typeof root.btoa === 'function';
			if ( ! live ) {
				return placeholderCard( component, data.note );
			}
			var key = String( component.key ).replace( /[^a-z0-9-]/g, '' );
			return h( props.DynamicContent, {
				placeholder: "{{yatoon_component key='" + key + "' atts='" + encodeAtts( attsFromValues( component, props ) ) + "'}}",
				placeholderIcon: 'nc-wp-shortcode',
				placeholderHeight: 320,
				blocked: true,
				tagName: 'div',
				className: 'yatoon-brizy-live'
			} );
		};
	}

	function publishedView( component ) {
		return function YatoonBrizyView( props ) {
			return h( 'div', {
				className: 'yatoon-brizy-component',
				'data-yatoon-component': component.key,
				dangerouslySetInnerHTML: { __html: shortcodeText( component, attsFromValues( component, props ) ) }
			} );
		};
	}

	/** Current value of an option inside Brizy's options callback. */
	function readOption( ctx, id ) {
		try {
			var value = ctx && typeof ctx.getValue === 'function' ? ctx.getValue( id ) : undefined;
			return value && typeof value === 'object' && 'value' in value ? value.value : value;
		} catch ( e ) {
			return undefined;
		}
	}

	function readHex( ctx, id ) {
		try {
			var value = ctx && typeof ctx.getValue === 'function' ? ctx.getValue( id ) : undefined;
			return value && typeof value.hex === 'string' && HEX.test( value.hex ) ? value.hex : '';
		} catch ( e ) {
			return '';
		}
	}

	/** Brizy option for one widget option. */
	function toOption( field ) {
		var option = { id: optionId( field.name ), label: field.label, devices: 'desktop' };
		if ( field.help ) {
			option.helper = { content: field.help };
		}
		if ( field.type === 'toggle' ) {
			option.type = 'switch';
		} else if ( field.type === 'select' ) {
			option.type = 'select';
			option.choices = ( field.choices || [] ).map( function ( choice ) {
				return { title: choice.label, value: choice.value === '' ? INHERIT : choice.value };
			} );
		} else if ( field.type === 'number' ) {
			option.type = 'number';
			option.config = { min: field.min || 0, max: field.max || 2400, step: 10, size: 'short' };
		} else if ( field.type === 'color' ) {
			option.type = 'colorPicker';
			option.config = { opacity: false, isPaletteHidden: true };
		} else {
			option.type = 'inputText';
			option.config = { size: 'medium' };
		}
		return option;
	}

	/** Toolbar: a settings popover (content and layout tabs) and a colors popover. */
	function optionsFor( component, labels ) {
		var fields = component.fields || [];
		if ( ! fields.length ) {
			return null;
		}
		return function ( ctx ) {
			var groups = { content: [], layout: [], colors: [] };
			fields.forEach( function ( field ) {
				( groups[ field.group ] || groups.content ).push( { field: field, option: toOption( field ) } );
			} );
			var toolbar = [];
			var tabs = [];
			[ 'content', 'layout' ].forEach( function ( group ) {
				if ( groups[ group ].length ) {
					tabs.push( { id: optionId( 'tab_' + group ), label: labels[ group ], options: groups[ group ].map( function ( entry ) {
						return entry.option;
					} ) } );
				}
			} );
			if ( tabs.length ) {
				toolbar.push( {
					id: 'yatoonToolbarSettings',
					type: 'popover',
					config: { icon: 'nc-cog', title: labels.settings },
					devices: 'desktop',
					position: 10,
					options: tabs.length > 1 ? [ { id: 'yatoonSettingsTabs', type: 'tabs', tabs: tabs } ] : tabs[ 0 ].options
				} );
			}
			if ( groups.colors.length ) {
				var custom = readOption( ctx, 'yatoonCustomColors' ) === 'on';
				var swatch = custom ? readHex( ctx, groups.colors[ 0 ].option.id ) : '';
				toolbar.push( {
					id: 'yatoonToolbarColors',
					type: 'popover',
					config: { size: 'auto', title: labels.colors, icon: { style: { backgroundColor: swatch || '#cbd5e1' } } },
					devices: 'desktop',
					position: 20,
					options: [
						{ id: 'yatoonCustomColors', type: 'switch', label: labels.customColors, devices: 'desktop' },
						{
							id: 'yatoonColorTabs',
							type: 'tabs',
							devices: 'desktop',
							disabled: ! custom,
							tabs: groups.colors.map( function ( entry ) {
								var picker = {};
								Object.keys( entry.option ).forEach( function ( k ) {
									if ( k !== 'label' ) {
										picker[ k ] = entry.option[ k ];
									}
								} );
								return { id: entry.option.id + 'Tab', label: entry.field.label, options: [ picker ] };
							} )
						}
					]
				} );
			}
			return [ { toolbar: toolbar } ];
		};
	}

	/** Same registration steps as Brizy.registerComponent() from @brizy/core. */
	function register( config, component, data ) {
		config.thirdPartyComponents = config.thirdPartyComponents || {};
		if ( config.thirdPartyComponents[ component.id ] ) {
			return;
		}
		config.ui = config.ui || {};
		config.ui.leftSidebar = config.ui.leftSidebar || {};
		var tabs = config.ui.leftSidebar.topTabsOrder = config.ui.leftSidebar.topTabsOrder || [];
		var tab = null;
		for ( var i = 0; i < tabs.length; i++ ) {
			if ( tabs[ i ] && tabs[ i ].id === 'addElements' ) {
				tab = tabs[ i ];
				break;
			}
		}
		if ( ! tab ) {
			tab = { id: 'addElements', type: 'addElements', icon: 'nc-add', title: 'Add Custom Elements', elements: [] };
			tabs.push( tab );
		}
		tab.elements = tab.elements || [];
		var group = null;
		for ( var j = 0; j < tab.elements.length; j++ ) {
			if ( tab.elements[ j ].label === CATEGORY ) {
				group = tab.elements[ j ];
				break;
			}
		}
		if ( group ) {
			group.moduleNames.push( component.id );
		} else {
			tab.elements.push( { label: CATEGORY, moduleNames: [ component.id ] } );
		}
		var element = {
			id: component.id,
			title: component.title,
			category: CATEGORY,
			keywords: 'yatoon restaurant menu order ' + component.key.replace( '-', ' ' ),
			component: { editor: editorView( component, data ), view: publishedView( component ) }
		};
		var options = optionsFor( component, data.labels );
		if ( options ) {
			element.options = options;
		}
		config.thirdPartyComponents[ component.id ] = element;
	}

	function start( config ) {
		var given = config.yatoon || {};
		var data = {
			preview: !! given.preview,
			note: given.note || 'Shown here as a placeholder. Open the published page to see it live.',
			labels: {}
		};
		Object.keys( LABELS ).forEach( function ( key ) {
			data.labels[ key ] = ( given.labels && given.labels[ key ] ) || LABELS[ key ];
		} );
		var list = Array.isArray( given.components ) && given.components.length ? given.components : DEFAULTS;
		list.forEach( function ( component ) {
			if ( ! Array.isArray( component.fields ) ) {
				component = Object.assign( {}, component, { fields: FIELDS[ component.key ] || [] } );
			}
			register( config, component, data );
		} );
	}

	// The editor defines __VISUAL_CONFIG__ before this script; wait briefly in case of a different load order.
	var attempts = 0;
	( function boot() {
		var config = root.__VISUAL_CONFIG__;
		if ( config && typeof config === 'object' ) {
			start( config );
		} else if ( attempts++ < 100 ) {
			setTimeout( boot, 50 );
		}
	}() );
}( typeof globalThis !== 'undefined' ? globalThis : window ) );
