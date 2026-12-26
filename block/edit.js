/*
 * The Region map block's editor side. The block has one setting, which saved map to show. The preview is the
 * same box the page prints for visitors, fetched from the server and drawn by the visitor's own script.
 * Written by hand with no build step, so it reads as shipped.
 */
( function ( wp, win ) {
	var el = wp.element.createElement;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var useState = wp.element.useState;
	var __ = wp.i18n.__;
	var data = win.PlainmapBlock || { maps: [], newUrl: '', listUrl: '' };

	function mapOptions() {
		return [ { value: 0, label: __( 'Choose a map', 'plainmap' ) } ].concat(
			data.maps.map( function ( m ) {
				return { value: m.id, label: m.title + ' (' + m.type + ')' };
			} )
		);
	}

	// Draws the server's box for one saved map inside the editor's page.
	function Preview( props ) {
		var ref = useRef( null );
		var state = useState( 'loading' );
		var status = state[ 0 ];
		var setStatus = state[ 1 ];

		useEffect(
			function () {
				var stopped = false;
				var tries = 0;
				setStatus( 'loading' );
				wp.apiFetch( { path: '/plainmap/v1/maps/' + props.mapId + '/box' } ).then(
					function ( r ) {
						if ( stopped || ! ref.current ) {
							return;
						}
						ref.current.innerHTML = r.html;
						setStatus( r.html ? 'ready' : 'empty' );
						// The visitor's script and the outline load beside the editor; wait for them.
						( function draw() {
							if ( stopped || ! ref.current ) {
								return;
							}
							if ( win.Plainmap ) {
								win.Plainmap.init( ref.current, { navigate: function () {} } );
							}
							if ( ! ref.current.querySelector( '.plainmap-on' ) && tries++ < 40 ) {
								setTimeout( draw, 150 );
							}
						} )();
					},
					function () {
						if ( ! stopped ) {
							setStatus( 'error' );
						}
					}
				);
				return function () {
					stopped = true;
				};
			},
			[ props.mapId ]
		);

		return el(
			'div',
			null,
			status === 'loading' ? el( wp.components.Spinner ) : null,
			status === 'error' ? el( 'p', null, __( 'This map could not be loaded. It may have been deleted.', 'plainmap' ) ) : null,
			status === 'empty' ? el( 'p', null, __( 'This map was deleted or does not exist.', 'plainmap' ) ) : null,
			el( 'div', { ref: ref } )
		);
	}

	function Edit( props ) {
		var mapId = props.attributes.mapId;
		var blockProps = wp.blockEditor.useBlockProps();
		var picker = el( wp.components.SelectControl, {
			label: __( 'Map', 'plainmap' ),
			value: mapId,
			options: mapOptions(),
			onChange: function ( v ) {
				props.setAttributes( { mapId: parseInt( v, 10 ) || 0 } );
			},
			__nextHasNoMarginBottom: true,
		} );
		var make = el( 'a', { href: data.newUrl, target: '_blank', rel: 'noopener' }, __( 'Make a new map', 'plainmap' ) );
		var manage = mapId ? el( 'a', { href: data.listUrl, target: '_blank', rel: 'noopener' }, __( 'Edit your maps', 'plainmap' ) ) : null;

		return el(
			'div',
			blockProps,
			el(
				wp.blockEditor.InspectorControls,
				null,
				el( wp.components.PanelBody, { title: __( 'Region map', 'plainmap' ), initialOpen: true }, picker, el( 'p', null, make, manage ? ' | ' : '', manage ) )
			),
			mapId
				? el( Preview, { mapId: mapId } )
				: el(
						wp.components.Placeholder,
						{ icon: 'location-alt', label: __( 'Region map', 'plainmap' ), instructions: data.maps.length ? __( 'Choose one of your saved maps.', 'plainmap' ) : __( 'You have no saved maps yet.', 'plainmap' ) },
						data.maps.length ? picker : null,
						el( 'p', null, make )
				  )
		);
	}

	wp.blocks.registerBlockType( 'plainmap/region-map', {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp, window );
