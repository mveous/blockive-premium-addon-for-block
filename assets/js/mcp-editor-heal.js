/**
 * Blockive MCP - editor auto-heal.
 *
 * Loaded only on posts that an AI built or edited over MCP. When the block
 * editor has parsed the post, every Blockive block the editor marks as
 * invalid (its saved HTML differs from what its save() makes now) is
 * replaced by a fresh copy built from its own attributes and inner blocks,
 * so the person never sees "This block contains unexpected or invalid
 * content". Blocks of other plugins are never touched.
 */
( function ( wp, settings ) {
	'use strict';

	if ( ! wp || ! wp.data || ! wp.blocks || ! settings ) {
		return;
	}

	var NS = settings.namespace;
	var done = false;

	function collectInvalid( blocks, out ) {
		blocks.forEach( function ( block ) {
			if ( block.name && 0 === block.name.indexOf( NS ) && false === block.isValid ) {
				out.push( block );
			}
			if ( block.innerBlocks && block.innerBlocks.length ) {
				collectInvalid( block.innerBlocks, out );
			}
		} );
		return out;
	}

	function rebuild( block ) {
		return wp.blocks.createBlock(
			block.name,
			block.attributes,
			( block.innerBlocks || [] ).map( function ( inner ) {
				return false === inner.isValid && inner.name && 0 === inner.name.indexOf( NS ) ? rebuild( inner ) : inner;
			} )
		);
	}

	function heal() {
		if ( done ) {
			return true;
		}
		var editor = wp.data.select( 'core/block-editor' );
		var blocks = editor && editor.getBlocks ? editor.getBlocks() : [];
		if ( ! blocks.length ) {
			return false;
		}
		done = true;

		var invalid = collectInvalid( blocks, [] );
		if ( ! invalid.length ) {
			return true;
		}

		var dispatch = wp.data.dispatch( 'core/block-editor' );
		var healed = 0;
		invalid.forEach( function ( block ) {
			// An invalid parent already rebuilt its invalid children.
			if ( ! editor.getBlock( block.clientId ) ) {
				return;
			}
			try {
				dispatch.replaceBlock( block.clientId, rebuild( block ) );
				healed++;
			} catch ( e ) {
				// Leave it for the editor's own "Attempt recovery" button.
			}
		} );

		if ( healed && wp.data.dispatch( 'core/notices' ) ) {
			wp.data.dispatch( 'core/notices' ).createNotice( 'info', settings.message.replace( '%d', healed ), {
				type: 'snackbar',
				isDismissible: true,
			} );
		}
		return true;
	}

	var unsubscribe = wp.data.subscribe( function () {
		if ( heal() ) {
			unsubscribe();
		}
	} );
	setTimeout( function () {
		if ( ! done ) {
			heal();
			unsubscribe();
		}
	}, 15000 );
} )( window.wp, window.bpafbMcpHeal );
