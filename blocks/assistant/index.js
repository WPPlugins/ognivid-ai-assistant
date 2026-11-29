/* OGNIVID AI Assistant block (editor). The front end is rendered in PHP. */
( function ( blocks, element, blockEditor ) {
	'use strict';
	var el = element.createElement;
	blocks.registerBlockType( 'ognivid-ai/assistant', {
		edit: function () {
			var props = blockEditor.useBlockProps( {
				style: { border: '1px dashed #8c8f94', borderRadius: '8px', padding: '24px', textAlign: 'center', background: '#f6f7f7' }
			} );
			return el( 'div', props,
				el( 'strong', null, 'OGNIVID AI Assistant' ),
				el( 'p', { style: { margin: '6px 0 0', color: '#50575e' } }, 'The AI project assistant will appear here on the published page. Configure it in Settings → OGNIVID AI Assistant.' )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor );
