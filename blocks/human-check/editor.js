( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el } = wp.element;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, TextControl } = wp.components;
	const { __ } = wp.i18n;

	registerBlockType( 'verena/human-check', {
		edit( { attributes, setAttributes } ) {
			return el(
				'div',
				useBlockProps( { className: 'verena-block-preview' } ),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Gate', 'verena-presence' ) },
						el( TextControl, {
							label: __( 'Gate slug (optional)', 'verena-presence' ),
							help: __( 'One entry per device: make the gate in the Verena dashboard.', 'verena-presence' ),
							value: attributes.gate,
							onChange: ( gate ) => setAttributes( { gate } ),
						} )
					)
				),
				el( 'strong', null, __( 'Verena human check', 'verena-presence' ) ),
				el( 'p', null, __( 'Visitors confirm they are a real person here. Check it in PHP with verena_verify_request().', 'verena-presence' ) )
			);
		},
		save: () => null,
	} );
} )( window.wp );
