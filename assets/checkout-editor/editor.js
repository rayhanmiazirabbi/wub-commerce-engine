/**
 * WUB Checkout Editor admin app. Plain wp.element, no build step.
 * Loaded only on WooCommerce → Checkout Editor. Saves through wub-engine/v1/checkout-editor.
 */
( function ( wp, boot ) {
	'use strict';

	if ( ! wp || ! boot ) {
		return;
	}

	const { createElement: h, Fragment, useState, useMemo, useEffect, useRef, createRoot, render } = wp.element;
	const {
		Button,
		CheckboxControl,
		FormTokenField,
		Notice,
		Panel,
		PanelBody,
		SelectControl,
		Spinner,
		TabPanel,
		TextControl,
		TextareaControl,
		ToggleControl,
		DropdownMenu,
		MenuGroup,
		MenuItem,
	} = wp.components;
	const apiFetch = wp.apiFetch;
	const { __, sprintf } = wp.i18n;

	const D = 'wub-commerce-engine';
	const ROUTE = '/wub-engine/v1/checkout-editor';

	const clone = ( value ) => JSON.parse( JSON.stringify( value ) );
	const same = ( a, b ) => JSON.stringify( a ) === JSON.stringify( b );

	const VISIBILITY = {
		'': __( 'WooCommerce default', D ),
		hidden: __( 'Hidden', D ),
		optional: __( 'Optional', D ),
		required: __( 'Required', D ),
	};
	const TYPES = {
		text: __( 'Text', D ),
		select: __( 'Dropdown', D ),
		checkbox: __( 'Checkbox', D ),
		date: __( 'Date', D ),
	};
	const LOCATIONS = {
		contact: __( 'Contact', D ),
		address: __( 'Address (shipping and billing)', D ),
		order: __( 'Additional order information', D ),
	};
	const PRESETS = {
		'phone-first': [ __( 'Phone first', D ), __( 'Phone required and moved up; company and address line 2 hidden; last name and postcode optional. For cash-on-delivery stores.', D ) ],
		minimal: [ __( 'Minimal', D ), __( 'Company and address line 2 hidden; phone optional.', D ) ],
		b2b: [ __( 'Business (B2B)', D ), __( 'Company and phone required.', D ) ],
	};

	const countryName = ( code ) => boot.countries[ code ] || code;
	const countryByName = ( () => {
		const map = {};
		Object.keys( boot.countries ).forEach( ( code ) => {
			map[ boot.countries[ code ] ] = code;
		} );
		return ( name ) => map[ name ] || ( /^[A-Za-z]{2}$/.test( name ) ? name.toUpperCase() : '' );
	} )();

	const slugify = ( text ) =>
		String( text || '' )
			.toLowerCase()
			.normalize( 'NFKD' )
			.replace( /[\u0300-\u036f]/g, '' )
			.replace( /[^a-z0-9_-]+/g, '_' )
			.replace( /^_+|_+$/g, '' )
			.slice( 0, 40 );

	const patternError = ( pattern ) => {
		if ( ! pattern ) {
			return '';
		}
		try {
			new RegExp( '^(?:' + pattern + ')$', 'u' ); // eslint-disable-line no-new
			return '';
		} catch ( e ) {
			return e.message;
		}
	};

	const emptyConditions = () => ( {
		countries: [],
		shipping_methods: [],
		payment_methods: [],
		products: [],
		needs_shipping: '',
		local_pickup: '',
		min_total: null,
	} );

	const newField = ( index ) => ( {
		slug: '',
		label: '',
		type: 'text',
		location: 'order',
		required: 'no',
		visibility: 'always',
		conditions: emptyConditions(),
		placeholder: '',
		options: [],
		pattern: '',
		error_message: '',
		min_length: null,
		max_length: null,
		date_min: null,
		date_max: null,
		confirmation: true,
		_key: 'new-' + Date.now() + '-' + index,
		_open: true,
	} );

	const hasConditions = ( c ) =>
		!! c &&
		( c.countries.length ||
			c.shipping_methods.length ||
			c.payment_methods.length ||
			c.products.length ||
			c.needs_shipping ||
			c.local_pickup ||
			( c.min_total !== null && c.min_total !== '' ) );

	/** Strip UI-only keys before sending. */
	const toPayload = ( config ) => {
		const out = clone( config );
		out.fields = out.fields.map( ( f ) => {
			delete f._key;
			delete f._open;
			return f;
		} );
		return out;
	};

	const withKeys = ( config ) => {
		const out = clone( config );
		out.fields = out.fields.map( ( f ) => Object.assign( f, { _key: f.id, _open: false } ) );
		return out;
	};

	/** Problems that would make the server drop or change something. */
	const validate = ( config ) => {
		const problems = [];
		const seen = {};
		if ( config.country_rules.some( ( r ) => ! r.country ) ) {
			problems.push( __( 'Country rules: choose a country for every rule.', D ) );
		}
		config.fields.forEach( ( f, i ) => {
			const name = f.label || sprintf( __( 'Field %d', D ), i + 1 );
			if ( ! f.label ) {
				problems.push( sprintf( __( '%s: a label is required.', D ), name ) );
			}
			if ( ! f.slug ) {
				problems.push( sprintf( __( '%s: a key is required.', D ), name ) );
			} else if ( seen[ f.slug ] ) {
				problems.push( sprintf( __( '%s: the key “%s” is used twice.', D ), name, f.slug ) );
			}
			seen[ f.slug ] = true;
			if ( f.type === 'select' && ! f.options.some( ( o ) => o.value || o.label ) ) {
				problems.push( sprintf( __( '%s: add at least one option.', D ), name ) );
			}
			if ( f.type === 'text' && patternError( f.pattern ) ) {
				problems.push( sprintf( __( '%s: the pattern is not a valid regular expression.', D ), name ) );
			}
			if ( ( f.visibility === 'conditional' || f.required === 'conditional' ) && ! hasConditions( f.conditions ) ) {
				problems.push( sprintf( __( '%s: set at least one condition, or stop using conditions.', D ), name ) );
			}
		} );
		return problems;
	};

	/* ------------------------------------------------------------------ */
	/* Small building blocks                                               */
	/* ------------------------------------------------------------------ */

	const options = ( map ) => Object.keys( map ).map( ( value ) => ( { value, label: map[ value ] } ) );

	function MoveButtons( { index, length, onMove, label } ) {
		return h(
			'span',
			{ className: 'wub-ce-move' },
			h( Button, {
				icon: 'arrow-up-alt2',
				label: sprintf( __( 'Move %s up', D ), label ),
				size: 'small',
				disabled: index === 0,
				onClick: () => onMove( index, index - 1 ),
			} ),
			h( Button, {
				icon: 'arrow-down-alt2',
				label: sprintf( __( 'Move %s down', D ), label ),
				size: 'small',
				disabled: index === length - 1,
				onClick: () => onMove( index, index + 1 ),
			} )
		);
	}

	/** Native drag and drop for a list; buttons cover keyboard users. */
	function useDrag( onMove ) {
		const from = useRef( null );
		const [ over, setOver ] = useState( null );
		return {
			over,
			props: ( index ) => ( {
				draggable: true,
				onDragStart: ( e ) => {
					from.current = index;
					e.dataTransfer.effectAllowed = 'move';
					e.dataTransfer.setData( 'text/plain', String( index ) );
				},
				onDragOver: ( e ) => {
					e.preventDefault();
					setOver( index );
				},
				onDragLeave: () => setOver( null ),
				onDrop: ( e ) => {
					e.preventDefault();
					setOver( null );
					if ( from.current !== null && from.current !== index ) {
						onMove( from.current, index );
					}
					from.current = null;
				},
				onDragEnd: () => setOver( null ),
			} ),
		};
	}

	const move = ( list, from, to ) => {
		const next = list.slice();
		const [ item ] = next.splice( from, 1 );
		next.splice( to, 0, item );
		return next;
	};

	/* ------------------------------------------------------------------ */
	/* Core fields tab                                                     */
	/* ------------------------------------------------------------------ */

	const ADDRESS_KEYS = Object.keys( boot.core ).filter( ( k ) => ! boot.contact.includes( k ) );

	/** What a visibility choice means for the store, shown under the row. */
	function coreWarning( key, visibility ) {
		if ( key === 'email' && ( visibility === 'hidden' || visibility === 'optional' ) ) {
			const parts = [
				__( 'Orders without an email get no order emails and no saved address book entry. Signed-in shoppers keep their account email.', D ),
				__( 'Card and wallet gateways usually need an email; use with cash on delivery or manual payments.', D ),
			];
			if ( boot.accounts ) {
				parts.push( __( 'Account creation at checkout is on: shoppers who create an account must still enter an email.', D ) );
			}
			return parts.join( ' ' );
		}
		if ( key === 'country' && visibility === 'hidden' ) {
			return boot.sellCount > 1
				? sprintf( __( 'You sell to %1$d countries, but shoppers can no longer choose: every order uses your store country (%2$s).', D ), boot.sellCount, countryName( boot.baseCountry ) )
				: sprintf( __( 'Every order uses your store country (%s).', D ), countryName( boot.baseCountry ) );
		}
		if ( key === 'address_1' && visibility === 'hidden' ) {
			return __( 'Without a street address, courier labels and address-based shipping rates may not work.', D );
		}
		return '';
	}

	function CoreRow( { fieldKey, config, update, rowProps, index, length, onMove } ) {
		const meta = boot.core[ fieldKey ];
		const row = config.core[ fieldKey ];
		const set = ( prop ) => ( value ) => update( ( c ) => ( c.core[ fieldKey ][ prop ] = value ) );
		const warning = coreWarning( fieldKey, row.visibility );
		const movable = typeof index === 'number';

		return h(
			'li',
			Object.assign( { className: 'wub-ce-core__row' + ( movable ? '' : ' is-fixed' ) }, rowProps || {} ),
			movable ? h( 'span', { className: 'wub-ce-handle dashicons dashicons-menu', 'aria-hidden': true } ) : h( 'span' ),
			h(
				'div',
				{ className: 'wub-ce-core__name' },
				h( 'strong', null, meta.label ),
				h( 'code', null, fieldKey ),
				row.visibility === 'hidden' && h( 'span', { className: 'wub-ce-badge' }, __( 'Hidden', D ) )
			),
			h( TextControl, {
				label: __( 'Label', D ),
				value: row.label,
				placeholder: meta.label,
				onChange: set( 'label' ),
				__nextHasNoMarginBottom: true,
			} ),
			h( TextControl, {
				label: __( 'Placeholder', D ),
				value: row.placeholder,
				onChange: set( 'placeholder' ),
				__nextHasNoMarginBottom: true,
			} ),
			h( SelectControl, {
				label: __( 'Visibility', D ),
				value: row.visibility,
				options: [ { value: '', label: VISIBILITY[ '' ] } ].concat( meta.allowed.map( ( v ) => ( { value: v, label: VISIBILITY[ v ] } ) ) ),
				onChange: set( 'visibility' ),
				__nextHasNoMarginBottom: true,
			} ),
			movable ? h( MoveButtons, { index, length, onMove, label: meta.label } ) : h( 'span' ),
			warning && h( 'p', { className: 'wub-ce-core__warning' }, h( 'span', { className: 'dashicons dashicons-warning', 'aria-hidden': true } ), warning )
		);
	}

	function CoreFields( { config, update } ) {
		const onMove = ( from, to ) => update( ( c ) => ( c.order = move( c.order, from, to ) ) );
		const drag = useDrag( onMove );
		const reordered = ! same( config.order, ADDRESS_KEYS );

		return h(
			Fragment,
			null,
			h( 'h3', { className: 'wub-ce-subhead' }, __( 'Contact', D ) ),
			h(
				'ol',
				{ className: 'wub-ce-core' },
				boot.contact.map( ( key ) => h( CoreRow, { key, fieldKey: key, config, update } ) )
			),
			h( 'h3', { className: 'wub-ce-subhead' }, __( 'Address', D ) ),
			h(
				'p',
				{ className: 'description' },
				__( 'Address fields appear in both the shipping and billing address. Drag rows or use the arrows to change their order. Blank text keeps the WooCommerce wording, which can differ by country.', D )
			),
			reordered &&
				h(
					Button,
					{ variant: 'link', onClick: () => update( ( c ) => ( c.order = ADDRESS_KEYS.slice() ) ) },
					__( 'Restore default order', D )
				),
			h(
				'ol',
				{ className: 'wub-ce-core' },
				config.order.map( ( key, index ) =>
					h( CoreRow, {
						key,
						fieldKey: key,
						config,
						update,
						index,
						length: config.order.length,
						onMove,
						rowProps: Object.assign( {}, drag.props( index ), drag.over === index ? { className: 'wub-ce-core__row is-drop-target' } : {} ),
					} )
				)
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Custom fields tab                                                   */
	/* ------------------------------------------------------------------ */

	function OptionsEditor( { field, setField } ) {
		const set = ( i, prop, value ) =>
			setField( ( f ) => {
				f.options[ i ][ prop ] = value;
			} );
		return h(
			'fieldset',
			{ className: 'wub-ce-options' },
			h( 'legend', null, __( 'Options', D ) ),
			field.options.map( ( o, i ) =>
				h(
					'div',
					{ className: 'wub-ce-options__row', key: i },
					h( TextControl, {
						label: __( 'Label', D ),
						value: o.label,
						onChange: ( v ) => set( i, 'label', v ),
						__nextHasNoMarginBottom: true,
					} ),
					h( TextControl, {
						label: __( 'Stored value', D ),
						help: i === 0 ? __( 'Blank uses the label.', D ) : undefined,
						value: o.value,
						onChange: ( v ) => set( i, 'value', v ),
						__nextHasNoMarginBottom: true,
					} ),
					h( Button, {
						icon: 'no-alt',
						label: __( 'Remove option', D ),
						isDestructive: true,
						onClick: () => setField( ( f ) => f.options.splice( i, 1 ) ),
					} )
				)
			),
			h(
				Button,
				{ variant: 'secondary', size: 'small', onClick: () => setField( ( f ) => f.options.push( { value: '', label: '' } ) ) },
				__( 'Add option', D )
			)
		);
	}

	function CheckList( { label, map, value, onChange } ) {
		const keys = Object.keys( map );
		if ( ! keys.length ) {
			return null;
		}
		return h(
			'fieldset',
			{ className: 'wub-ce-checklist' },
			h( 'legend', null, label ),
			keys.map( ( key ) =>
				h( CheckboxControl, {
					key,
					label: map[ key ],
					checked: value.includes( key ),
					onChange: ( on ) => onChange( on ? value.concat( key ) : value.filter( ( k ) => k !== key ) ),
					__nextHasNoMarginBottom: true,
				} )
			)
		);
	}

	function Conditions( { field, setField } ) {
		const c = field.conditions;
		const set = ( prop ) => ( value ) => setField( ( f ) => ( f.conditions[ prop ] = value ) );
		const tri = { '': __( 'Any', D ), yes: __( 'Yes', D ), no: __( 'No', D ) };
		return h(
			'div',
			{ className: 'wub-ce-conditions' },
			h( 'p', { className: 'description' }, __( 'All conditions you set must match. Checked live in the browser and again when the order is placed.', D ) ),
			h( FormTokenField, {
				label: field.location === 'address' ? __( 'Country of this address', D ) : __( 'Shipping country', D ),
				value: c.countries.map( countryName ),
				suggestions: Object.values( boot.countries ),
				onChange: ( names ) => set( 'countries' )( names.map( countryByName ).filter( Boolean ) ),
				__experimentalExpandOnFocus: true,
				__nextHasNoMarginBottom: true,
			} ),
			h( CheckList, { label: __( 'Shipping method', D ), map: boot.shipping, value: c.shipping_methods, onChange: set( 'shipping_methods' ) } ),
			h( CheckList, { label: __( 'Payment method', D ), map: boot.payments, value: c.payment_methods, onChange: set( 'payment_methods' ) } ),
			h(
				'div',
				{ className: 'wub-ce-grid' },
				h( SelectControl, {
					label: __( 'Cart needs shipping', D ),
					value: c.needs_shipping,
					options: options( tri ),
					onChange: set( 'needs_shipping' ),
					__nextHasNoMarginBottom: true,
				} ),
				h( SelectControl, {
					label: __( 'Local pickup chosen', D ),
					value: c.local_pickup,
					options: options( tri ),
					onChange: set( 'local_pickup' ),
					__nextHasNoMarginBottom: true,
				} ),
				h( TextControl, {
					label: sprintf( __( 'Order total at least (%s)', D ), boot.currency ),
					type: 'number',
					min: 0,
					step: 'any',
					value: c.min_total === null ? '' : c.min_total,
					onChange: ( v ) => set( 'min_total' )( v === '' ? null : v ),
					__nextHasNoMarginBottom: true,
				} ),
				h( TextControl, {
					label: __( 'Cart contains product IDs', D ),
					help: __( 'Comma separated. Use variation IDs for variations.', D ),
					value: c.products.join( ', ' ),
					onChange: ( v ) =>
						set( 'products' )(
							v
								.split( /[\s,]+/ )
								.map( ( n ) => parseInt( n, 10 ) )
								.filter( ( n ) => n > 0 )
						),
					__nextHasNoMarginBottom: true,
				} )
			)
		);
	}

	function FieldCard( { field, index, count, saved, setField, onMove, onRemove, onDuplicate, dragProps, isOver } ) {
		const set = ( prop ) => ( value ) => setField( ( f ) => ( f[ prop ] = value ) );
		const title = field.label || __( '(untitled field)', D );
		const usesConditions = field.visibility === 'conditional' || field.required === 'conditional';
		const patternProblem = field.type === 'text' ? patternError( field.pattern ) : '';

		return h(
			'li',
			Object.assign( { className: 'wub-ce-card' + ( isOver ? ' is-drop-target' : '' ) }, dragProps ),
			h(
				'div',
				{ className: 'wub-ce-card__head' },
				h( 'span', { className: 'wub-ce-handle dashicons dashicons-menu', 'aria-hidden': true } ),
				h(
					Button,
					{
						className: 'wub-ce-card__toggle',
						'aria-expanded': !! field._open,
						onClick: () => setField( ( f ) => ( f._open = ! f._open ) ),
					},
					h( 'strong', null, title ),
					h( 'span', { className: 'wub-ce-card__meta' }, TYPES[ field.type ] + ' · ' + LOCATIONS[ field.location ].split( ' (' )[ 0 ] ),
					field.required !== 'no' && h( 'span', { className: 'wub-ce-badge' }, field.required === 'yes' ? __( 'Required', D ) : __( 'Required if…', D ) ),
					field.visibility === 'conditional' && h( 'span', { className: 'wub-ce-badge' }, __( 'Conditional', D ) )
				),
				h( MoveButtons, { index, length: count, onMove, label: title } ),
				h( Button, { icon: 'admin-page', label: __( 'Duplicate', D ), onClick: onDuplicate, disabled: count >= boot.limits.fields } ),
				h( Button, { icon: 'trash', label: __( 'Delete', D ), isDestructive: true, onClick: onRemove } )
			),
			field._open &&
				h(
					'div',
					{ className: 'wub-ce-card__body' },
					h(
						'div',
						{ className: 'wub-ce-grid' },
						h( TextControl, {
							label: __( 'Label', D ),
							value: field.label,
							onChange: ( v ) =>
								setField( ( f ) => {
									if ( ! saved && ( ! f.slug || f.slug === slugify( f.label ) ) ) {
										f.slug = slugify( v );
									}
									f.label = v;
								} ),
							__nextHasNoMarginBottom: true,
						} ),
						h( TextControl, {
							label: __( 'Key', D ),
							help: saved
								? __( 'Locked: orders store values under this key.', D )
								: __( 'Stored as wub/<key>. Cannot change after saving.', D ),
							value: field.slug,
							disabled: saved,
							onChange: ( v ) => set( 'slug' )( slugify( v ) ),
							__nextHasNoMarginBottom: true,
						} ),
						h( SelectControl, {
							label: __( 'Type', D ),
							value: field.type,
							options: options( TYPES ),
							disabled: saved,
							help: saved ? __( 'Locked after saving.', D ) : undefined,
							onChange: ( v ) =>
								setField( ( f ) => {
									f.type = v;
									if ( v === 'select' && ! f.options.length ) {
										f.options = [ { value: '', label: '' } ];
									}
									if ( v === 'checkbox' && f.required === 'conditional' ) {
										f.required = 'yes';
									}
								} ),
							__nextHasNoMarginBottom: true,
						} ),
						h( SelectControl, {
							label: __( 'Section', D ),
							value: field.location,
							options: options( LOCATIONS ),
							disabled: saved,
							onChange: set( 'location' ),
							__nextHasNoMarginBottom: true,
						} ),
						h( SelectControl, {
							label: __( 'Required', D ),
							value: field.required,
							options: [
								{ value: 'no', label: __( 'Optional', D ) },
								{ value: 'yes', label: __( 'Always required', D ) },
							].concat( field.type === 'checkbox' ? [] : [ { value: 'conditional', label: __( 'Required when conditions match', D ) } ] ),
							onChange: set( 'required' ),
							__nextHasNoMarginBottom: true,
						} ),
						h( SelectControl, {
							label: __( 'Show', D ),
							value: field.visibility,
							options: [
								{ value: 'always', label: __( 'Always', D ) },
								{ value: 'conditional', label: __( 'Only when conditions match', D ) },
							],
							onChange: set( 'visibility' ),
							__nextHasNoMarginBottom: true,
						} )
					),
					field.type === 'select' &&
						h(
							Fragment,
							null,
							h( TextControl, {
								label: __( 'Placeholder (first, empty choice)', D ),
								value: field.placeholder,
								onChange: set( 'placeholder' ),
								__nextHasNoMarginBottom: true,
							} ),
							h( OptionsEditor, { field, setField } )
						),
					field.type === 'text' &&
						h(
							'div',
							{ className: 'wub-ce-grid' },
							h( TextControl, {
								label: __( 'Pattern (regular expression)', D ),
								help: patternProblem || __( 'Whole value must match, e.g. [0-9]{11} for an 11-digit number.', D ),
								className: patternProblem ? 'has-error' : '',
								value: field.pattern,
								onChange: set( 'pattern' ),
								__nextHasNoMarginBottom: true,
							} ),
							h( TextControl, {
								label: __( 'Minimum length', D ),
								type: 'number',
								min: 1,
								max: 500,
								value: field.min_length === null ? '' : field.min_length,
								onChange: ( v ) => set( 'min_length' )( v === '' ? null : parseInt( v, 10 ) ),
								__nextHasNoMarginBottom: true,
							} ),
							h( TextControl, {
								label: __( 'Maximum length', D ),
								type: 'number',
								min: 1,
								max: 500,
								value: field.max_length === null ? '' : field.max_length,
								onChange: ( v ) => set( 'max_length' )( v === '' ? null : parseInt( v, 10 ) ),
								__nextHasNoMarginBottom: true,
							} ),
							h( TextControl, {
								label: __( 'Error message', D ),
								help: __( 'Shown when the pattern or length check fails.', D ),
								value: field.error_message,
								onChange: set( 'error_message' ),
								__nextHasNoMarginBottom: true,
							} )
						),
					field.type === 'checkbox' &&
						field.required === 'yes' &&
						h( TextControl, {
							label: __( 'Error message when not ticked', D ),
							value: field.error_message,
							onChange: set( 'error_message' ),
							__nextHasNoMarginBottom: true,
						} ),
					field.type === 'date' &&
						h(
							'div',
							{ className: 'wub-ce-grid' },
							h( TextControl, {
								label: __( 'Earliest date (days from today)', D ),
								help: __( '0 = today, 1 = tomorrow, -7 = a week ago. Blank = no limit.', D ),
								type: 'number',
								value: field.date_min === null ? '' : field.date_min,
								onChange: ( v ) => set( 'date_min' )( v === '' ? null : parseInt( v, 10 ) ),
								__nextHasNoMarginBottom: true,
							} ),
							h( TextControl, {
								label: __( 'Latest date (days from today)', D ),
								type: 'number',
								value: field.date_max === null ? '' : field.date_max,
								onChange: ( v ) => set( 'date_max' )( v === '' ? null : parseInt( v, 10 ) ),
								__nextHasNoMarginBottom: true,
							} )
						),
					h( ToggleControl, {
						label: __( 'Show on the order confirmation page and emails', D ),
						checked: !! field.confirmation,
						onChange: set( 'confirmation' ),
						__nextHasNoMarginBottom: true,
					} ),
					usesConditions && h( Conditions, { field, setField } )
				)
		);
	}

	function CustomFields( { config, update, savedIds } ) {
		const fields = config.fields;
		const onMove = ( from, to ) => update( ( c ) => ( c.fields = move( c.fields, from, to ) ) );
		const drag = useDrag( onMove );
		const full = fields.length >= boot.limits.fields;

		return h(
			Fragment,
			null,
			h(
				'p',
				{ className: 'description' },
				__( 'Saved on the order by WooCommerce and shown in order admin, emails, My Account and the Store API. Deleting a field hides it at checkout; values already on orders are kept.', D )
			),
			fields.length
				? h(
						'ol',
						{ className: 'wub-ce-cards' },
						fields.map( ( field, index ) =>
							h( FieldCard, {
								key: field._key,
								field,
								index,
								count: fields.length,
								saved: savedIds.includes( field.id ),
								isOver: drag.over === index,
								dragProps: drag.props( index ),
								onMove,
								setField: ( fn ) => update( ( c ) => fn( c.fields[ index ] ) ),
								onRemove: () => {
									// eslint-disable-next-line no-alert
									if ( window.confirm( sprintf( __( 'Delete “%s”? Values already saved on orders are kept.', D ), field.label || field.slug ) ) ) {
										update( ( c ) => c.fields.splice( index, 1 ) );
									}
								},
								onDuplicate: () =>
									update( ( c ) => {
										const copy = clone( field );
										copy.slug = slugify( field.slug + '_copy' );
										copy.id = '';
										copy.label = field.label + ' ' + __( '(copy)', D );
										copy._key = 'new-' + Date.now();
										copy._open = true;
										c.fields.splice( index + 1, 0, copy );
									} ),
							} )
						)
				  )
				: h( 'p', { className: 'wub-ce-empty' }, __( 'No custom fields yet.', D ) ),
			h(
				Button,
				{
					variant: 'secondary',
					icon: 'plus-alt2',
					disabled: full,
					onClick: () => update( ( c ) => c.fields.push( newField( c.fields.length ) ) ),
				},
				full ? sprintf( __( 'Limit of %d fields reached', D ), boot.limits.fields ) : __( 'Add field', D )
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Country rules tab                                                   */
	/* ------------------------------------------------------------------ */

	function CountryRules( { config, update } ) {
		const fieldsWithRules = boot.ruleFields;
		const countryOptions = [ { value: '', label: __( 'Choose a country', D ) } ].concat(
			Object.keys( boot.countries ).map( ( code ) => ( { value: code, label: boot.countries[ code ] } ) )
		);
		const rules = config.country_rules;
		const set = ( i, prop ) => ( value ) =>
			update( ( c ) => {
				c.country_rules[ i ][ prop ] = value;
				const allowed = boot.core[ c.country_rules[ i ].field ].allowed;
				if ( ! allowed.includes( c.country_rules[ i ].rule ) ) {
					c.country_rules[ i ].rule = allowed[ allowed.length - 1 ];
				}
			} );

		return h(
			Fragment,
			null,
			h(
				'p',
				{ className: 'description' },
				__( 'Override a field for one country, e.g. make the postcode optional where postcodes are not used. Country rules win over the Address fields tab.', D )
			),
			rules.length
				? h(
						'table',
						{ className: 'widefat striped wub-ce-rules' },
						h(
							'thead',
							null,
							h( 'tr', null, h( 'th', null, __( 'Country', D ) ), h( 'th', null, __( 'Field', D ) ), h( 'th', null, __( 'Make it', D ) ), h( 'td', null ) )
						),
						h(
							'tbody',
							null,
							rules.map( ( rule, i ) =>
								h(
									'tr',
									{ key: i },
									h(
										'td',
										null,
										h( SelectControl, {
											label: __( 'Country', D ),
											hideLabelFromVision: true,
											value: rule.country,
											options: countryOptions,
											onChange: set( i, 'country' ),
											__nextHasNoMarginBottom: true,
										} )
									),
									h(
										'td',
										null,
										h( SelectControl, {
											label: __( 'Field', D ),
											hideLabelFromVision: true,
											value: rule.field,
											options: fieldsWithRules.map( ( k ) => ( { value: k, label: boot.core[ k ].label } ) ),
											onChange: set( i, 'field' ),
											__nextHasNoMarginBottom: true,
										} )
									),
									h(
										'td',
										null,
										h( SelectControl, {
											label: __( 'Make it', D ),
											hideLabelFromVision: true,
											value: rule.rule,
											options: boot.core[ rule.field ].allowed.map( ( v ) => ( { value: v, label: VISIBILITY[ v ] } ) ),
											onChange: set( i, 'rule' ),
											__nextHasNoMarginBottom: true,
										} )
									),
									h(
										'td',
										null,
										h( Button, {
											icon: 'trash',
											label: __( 'Remove rule', D ),
											isDestructive: true,
											onClick: () => update( ( c ) => c.country_rules.splice( i, 1 ) ),
										} )
									)
								)
							)
						)
				  )
				: h( 'p', { className: 'wub-ce-empty' }, __( 'No country rules.', D ) ),
			h(
				Button,
				{
					variant: 'secondary',
					icon: 'plus-alt2',
					disabled: rules.length >= boot.limits.rules,
					onClick: () => update( ( c ) => c.country_rules.push( { country: '', field: 'postcode', rule: 'optional' } ) ),
				},
				__( 'Add rule', D )
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Other settings tab                                                  */
	/* ------------------------------------------------------------------ */

	function OtherSettings( { config, update } ) {
		return h(
			Fragment,
			null,
			h( SelectControl, {
				label: __( 'Order notes', D ),
				value: config.order_notes,
				options: [
					{ value: '', label: __( 'Keep as set in the Checkout block', D ) },
					{ value: 'hidden', label: __( 'Hide', D ) },
				],
				help: __( 'Hiding removes the “Add a note to your order” box.', D ),
				onChange: ( v ) => update( ( c ) => ( c.order_notes = v ) ),
				__nextHasNoMarginBottom: true,
			} ),
			h( TextareaControl, {
				label: __( 'Terms and conditions text', D ),
				help: __( 'Use [terms] and [privacy] for links to the pages set in WooCommerce and WordPress settings. Links, bold and italic are allowed. Blank keeps the block text.', D ),
				value: config.terms.text,
				rows: 3,
				onChange: ( v ) => update( ( c ) => ( c.terms.text = v ) ),
				__nextHasNoMarginBottom: true,
			} ),
			( ( /\[terms\]/.test( config.terms.text ) && ! boot.termsPage ) || ( /\[privacy\]/.test( config.terms.text ) && ! boot.privacyPage ) ) &&
				h(
					Notice,
					{ status: 'warning', isDismissible: false },
					__( 'No Terms and Conditions or Privacy Policy page is set, so these show as plain text. ', D ),
					h( 'a', { href: boot.pagesUrl }, __( 'Set the pages', D ) )
				),
			h( SelectControl, {
				label: __( 'Terms checkbox', D ),
				value: config.terms.checkbox,
				options: [
					{ value: '', label: __( 'Keep as set in the Checkout block', D ) },
					{ value: 'yes', label: __( 'Shopper must tick a checkbox', D ) },
					{ value: 'no', label: __( 'Text only, no checkbox', D ) },
				],
				onChange: ( v ) => update( ( c ) => ( c.terms.checkbox = v ) ),
				__nextHasNoMarginBottom: true,
			} ),
			h(
				'p',
				null,
				__( 'Guest checkout and account creation are WooCommerce settings: ', D ),
				h( 'a', { href: boot.settingsUrl }, __( 'Accounts & Privacy', D ) ),
				'. ',
				__( 'Checkout layout, the focused header and trust line are theme options under Appearance.', D )
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* Live preview                                                        */
	/* ------------------------------------------------------------------ */

	function PreviewInput( { label, required, type, field } ) {
		const text = required ? label : sprintf( __( '%s (optional)', D ), label );
		if ( type === 'checkbox' ) {
			return h( 'div', { className: 'wub-ce-pv__check' }, h( 'span', { className: 'wub-ce-pv__box' } ), label );
		}
		return h(
			'div',
			{ className: 'wub-ce-pv__input' + ( type === 'select' ? ' is-select' : '' ) },
			h( 'span', null, text ),
			type === 'date' && h( 'span', { className: 'dashicons dashicons-calendar-alt' } ),
			field && field.visibility === 'conditional' && h( 'em', { className: 'wub-ce-pv__cond' }, __( 'conditional', D ) )
		);
	}

	function customFor( config, location ) {
		return config.fields
			.filter( ( f ) => f.location === location && f.label )
			.map( ( f ) => h( PreviewInput, { key: f._key, label: f.label, required: f.required !== 'no', type: f.type, field: f } ) );
	}

	function Preview( { config } ) {
		const coreInput = ( key ) => {
			const meta = boot.core[ key ];
			const row = config.core[ key ];
			if ( row.visibility === 'hidden' ) {
				return null;
			}
			const required = row.visibility ? row.visibility === 'required' : meta.required;
			return h( PreviewInput, { key, label: row.label || meta.label, required, type: key === 'country' || key === 'state' ? 'select' : 'text' } );
		};
		const address = config.order.map( coreInput );

		const terms = config.terms.text
			? config.terms.text.replace( /<[^>]+>/g, '' ).replace( '[terms]', __( 'Terms and Conditions', D ) ).replace( '[privacy]', __( 'Privacy Policy', D ) )
			: __( 'By proceeding with your purchase you agree to our Terms and Conditions and Privacy Policy', D );

		return h(
			'div',
			{ className: 'wub-ce-pv', 'aria-label': __( 'Checkout preview', D ), role: 'region' },
			h( 'p', { className: 'wub-ce-pv__note' }, __( 'Preview of field order and wording. Styling comes from your theme.', D ) ),
			h( 'h3', null, __( 'Contact information', D ) ),
			coreInput( 'email' ),
			customFor( config, 'contact' ),
			h( 'h3', null, __( 'Shipping address', D ) ),
			h( 'div', { className: 'wub-ce-pv__address' }, address, customFor( config, 'address' ) ),
			h( 'h3', null, __( 'Payment options', D ) ),
			h( 'div', { className: 'wub-ce-pv__pay' } ),
			customFor( config, 'order' ).length > 0 && h( 'h3', null, __( 'Additional order information', D ) ),
			customFor( config, 'order' ),
			config.order_notes !== 'hidden' && h( 'div', { className: 'wub-ce-pv__check' }, h( 'span', { className: 'wub-ce-pv__box' } ), __( 'Add a note to your order', D ) ),
			h(
				'div',
				{ className: 'wub-ce-pv__terms' },
				config.terms.checkbox === 'yes' && h( 'span', { className: 'wub-ce-pv__box' } ),
				terms
			),
			h( 'div', { className: 'wub-ce-pv__button' }, __( 'Place order', D ) )
		);
	}

	/* ------------------------------------------------------------------ */
	/* App                                                                 */
	/* ------------------------------------------------------------------ */

	function App() {
		const [ saved, setSaved ] = useState( () => withKeys( boot.config ) );
		const [ config, setConfig ] = useState( () => withKeys( boot.config ) );
		const [ busy, setBusy ] = useState( false );
		const [ notice, setNotice ] = useState( null );
		const fileInput = useRef( null );

		const dirty = ! same( toPayload( config ), toPayload( saved ) );
		const savedIds = useMemo( () => saved.fields.map( ( f ) => f.id ), [ saved ] );
		const problems = useMemo( () => validate( config ), [ config ] );

		useEffect( () => {
			const warn = ( e ) => {
				if ( dirty ) {
					e.preventDefault();
					e.returnValue = '';
				}
			};
			window.addEventListener( 'beforeunload', warn );
			return () => window.removeEventListener( 'beforeunload', warn );
		}, [ dirty ] );

		const update = ( fn ) =>
			setConfig( ( current ) => {
				const next = clone( current );
				fn( next );
				return next;
			} );

		const save = () => {
			if ( problems.length ) {
				setNotice( { status: 'error', text: __( 'Fix the problems listed above before saving.', D ) } );
				return;
			}
			setBusy( true );
			setNotice( null );
			apiFetch( { path: ROUTE, method: 'POST', data: { config: toPayload( config ) } } )
				.then( ( stored ) => {
					const next = withKeys( stored );
					// Keep open cards open.
					next.fields.forEach( ( f ) => {
						const before = config.fields.find( ( b ) => b.slug === f.slug );
						f._open = !! ( before && before._open );
					} );
					setSaved( withKeys( stored ) );
					setConfig( next );
					setNotice( { status: 'success', text: __( 'Checkout saved. Changes are live.', D ) } );
				} )
				.catch( ( error ) => setNotice( { status: 'error', text: ( error && error.message ) || __( 'Could not save.', D ) } ) )
				.finally( () => setBusy( false ) );
		};

		const applyPreset = ( preset ) => {
			setBusy( true );
			apiFetch( { path: ROUTE + '/preset', method: 'POST', data: { preset, config: toPayload( config ) } } )
				.then( ( draft ) => {
					const next = withKeys( draft );
					next.fields.forEach( ( f, i ) => ( f._key = config.fields[ i ] ? config.fields[ i ]._key : f._key ) );
					setConfig( next );
					setNotice( { status: 'info', text: sprintf( __( '“%s” applied. Review, then save.', D ), PRESETS[ preset ][ 0 ] ) } );
				} )
				.catch( ( error ) => setNotice( { status: 'error', text: ( error && error.message ) || __( 'Could not apply the preset.', D ) } ) )
				.finally( () => setBusy( false ) );
		};

		const exportJson = () => {
			const blob = new Blob( [ JSON.stringify( toPayload( config ), null, 2 ) ], { type: 'application/json' } );
			const link = document.createElement( 'a' );
			link.href = URL.createObjectURL( blob );
			link.download = 'wub-checkout-editor.json';
			link.click();
			setTimeout( () => URL.revokeObjectURL( link.href ), 1000 );
		};

		const importJson = ( event ) => {
			const file = event.target.files && event.target.files[ 0 ];
			event.target.value = '';
			if ( ! file ) {
				return;
			}
			file.text()
				.then( ( text ) => {
					const data = JSON.parse( text );
					if ( ! data || typeof data !== 'object' ) {
						throw new Error( 'not an object' );
					}
					// Sanitise on the server (preset "none") without saving, so the draft has the full shape.
					return apiFetch( { path: ROUTE + '/preset', method: 'POST', data: { preset: 'none', config: data } } );
				} )
				.then( ( draft ) => {
					const next = withKeys( draft );
					next.fields.forEach( ( f ) => ( f._key = 'import-' + f.slug ) );
					setConfig( next );
					setNotice( { status: 'info', text: __( 'Imported. Review, then save.', D ) } );
				} )
				.catch( () => setNotice( { status: 'error', text: __( 'That file is not a checkout editor export.', D ) } ) );
		};

		const tabs = [
			{ name: 'core', title: __( 'Address fields', D ) },
			{ name: 'custom', title: sprintf( __( 'Custom fields (%d)', D ), config.fields.length ) },
			{ name: 'countries', title: sprintf( __( 'Country rules (%d)', D ), config.country_rules.length ) },
			{ name: 'other', title: __( 'Notes & terms', D ) },
		];

		return h(
			'div',
			{ className: 'wub-ce' },
			h(
				'div',
				{ className: 'wub-ce-bar' },
				h(
					'div',
					{ className: 'wub-ce-bar__status', 'aria-live': 'polite' },
					busy ? h( Spinner ) : null,
					dirty ? h( 'span', { className: 'wub-ce-dirty' }, __( 'Unsaved changes', D ) ) : h( 'span', null, __( 'All changes saved', D ) )
				),
				h(
					DropdownMenu,
					{ icon: 'admin-generic', label: __( 'Presets and tools', D ), text: __( 'Presets & tools', D ), toggleProps: { variant: 'secondary' } },
					( { onClose } ) =>
						h(
							Fragment,
							null,
							h(
								MenuGroup,
								{ label: __( 'Presets (applied as a draft)', D ) },
								Object.keys( PRESETS ).map( ( key ) =>
									h( MenuItem, { key, info: PRESETS[ key ][ 1 ], onClick: () => ( applyPreset( key ), onClose() ) }, PRESETS[ key ][ 0 ] )
								)
							),
							h(
								MenuGroup,
								{ label: __( 'Configuration', D ) },
								h( MenuItem, { icon: 'download', onClick: () => ( exportJson(), onClose() ) }, __( 'Export JSON', D ) ),
								h( MenuItem, { icon: 'upload', onClick: () => ( fileInput.current.click(), onClose() ) }, __( 'Import JSON', D ) ),
								h(
									MenuItem,
									{
										icon: 'undo',
										isDestructive: true,
										onClick: () => {
											onClose();
											// eslint-disable-next-line no-alert
											if ( window.confirm( __( 'Reset every setting to WooCommerce defaults? Custom fields are removed from checkout (order data is kept). Nothing changes until you save.', D ) ) ) {
												setConfig( withKeys( boot.defaults ) );
											}
										},
									},
									__( 'Reset to defaults', D )
								),
								dirty &&
									h(
										MenuItem,
										{ icon: 'backup', onClick: () => ( setConfig( clone( saved ) ), onClose() ) },
										__( 'Discard unsaved changes', D )
									)
							)
						)
				),
				boot.checkoutUrl && h( Button, { variant: 'tertiary', href: boot.checkoutUrl, target: '_blank', icon: 'external' }, __( 'View checkout', D ) ),
				h( Button, { variant: 'primary', onClick: save, isBusy: busy, disabled: busy || ! dirty }, __( 'Save changes', D ) ),
				h( 'input', { type: 'file', accept: 'application/json,.json', ref: fileInput, hidden: true, onChange: importJson } )
			),
			boot.notices.map( ( n, i ) => h( Notice, { key: i, status: n.type, isDismissible: false }, n.text ) ),
			notice && h( Notice, { status: notice.status, onRemove: () => setNotice( null ) }, notice.text ),
			problems.length > 0 &&
				h(
					Notice,
					{ status: 'warning', isDismissible: false },
					h( 'strong', null, __( 'Needs attention before saving:', D ) ),
					h( 'ul', null, problems.map( ( p, i ) => h( 'li', { key: i }, p ) ) )
				),
			h(
				'div',
				{ className: 'wub-ce-layout' },
				h(
					'div',
					{ className: 'wub-ce-main' },
					h( TabPanel, { className: 'wub-ce-tabs', tabs }, ( tab ) =>
						h(
							'div',
							{ className: 'wub-ce-tab' },
							tab.name === 'core' && h( CoreFields, { config, update } ),
							tab.name === 'custom' && h( CustomFields, { config, update, savedIds } ),
							tab.name === 'countries' && h( CountryRules, { config, update } ),
							tab.name === 'other' && h( OtherSettings, { config, update } )
						)
					)
				),
				h(
					'aside',
					{ className: 'wub-ce-side' },
					h( Panel, null, h( PanelBody, { title: __( 'Live preview', D ), initialOpen: true }, h( Preview, { config } ) ) )
				)
			)
		);
	}

	const mount = () => {
		const root = document.getElementById( 'wub-checkout-editor' );
		if ( ! root ) {
			return;
		}
		if ( createRoot ) {
			createRoot( root ).render( h( App ) );
		} else {
			render( h( App ), root );
		}
	};

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', mount );
	} else {
		mount();
	}
} )( window.wp, window.wubCheckoutEditor );
