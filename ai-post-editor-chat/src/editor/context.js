import { select } from '@wordpress/data';
import { serialize } from '@wordpress/blocks';

export function selectedPostText() {
	const editorElement = document.querySelector(
		'.block-editor-rich-text__editable'
	);
	const selection = editorElement?.ownerDocument.defaultView?.getSelection();
	if (
		! selection ||
		selection.isCollapsed ||
		! selection.toString().trim()
	) {
		return '';
	}

	const isEditorText = ( node ) => {
		const element =
			node?.nodeType === window.Node.TEXT_NODE
				? node.parentElement
				: node;
		return Boolean(
			element?.closest?.( '.block-editor-rich-text__editable' )
		);
	};

	return isEditorText( selection.anchorNode ) &&
		isEditorText( selection.focusNode )
		? selection.toString().trim()
		: '';
}

export async function hashSnapshot( title, content ) {
	const bytes = new TextEncoder().encode( `${ title }\n${ content }` );
	const digest = await window.crypto.subtle.digest( 'SHA-256', bytes );
	return Array.from( new Uint8Array( digest ) )
		.map( ( byte ) => byte.toString( 16 ).padStart( 2, '0' ) )
		.join( '' );
}

export async function captureEditorSnapshot() {
	const editor = select( 'core/editor' );
	const blockEditor = select( 'core/block-editor' );
	const title = editor.getEditedPostAttribute( 'title' ) || '';
	const serializedContent = editor.getEditedPostContent() || '';
	const blocks = blockEditor.getBlocks();
	const refToClientId = new Map();
	const clientIdToRef = new Map();
	const blockSnapshots = blocks.map( ( block, index ) => {
		const ref = `b${ String( index + 1 ).padStart( 3, '0' ) }`;
		refToClientId.set( ref, block.clientId );
		clientIdToRef.set( block.clientId, ref );
		return { ref, name: block.name, serialized: serialize( block ) };
	} );

	const selectedClientId = blockEditor.getSelectedBlockClientId();
	let selection = {
		present: false,
		parent_ref: '',
		block_name: '',
		serialized: '',
	};
	if ( selectedClientId ) {
		const selected = blockEditor.getBlock( selectedClientId );
		const parents = blockEditor.getBlockParents( selectedClientId ) || [];
		const topClientId = parents.length ? parents[ 0 ] : selectedClientId;
		if ( selected ) {
			selection = {
				present: true,
				parent_ref: clientIdToRef.get( topClientId ) || '',
				block_name: selected.name || '',
				serialized: serialize( selected ),
			};
		}
	}

	return {
		snapshot: {
			title,
			serialized_content: serializedContent,
			blocks: blockSnapshots,
			selection,
			snapshot_hash: await hashSnapshot( title, serializedContent ),
		},
		refToClientId,
	};
}

export async function currentEditorHash() {
	const editor = select( 'core/editor' );
	return hashSnapshot(
		editor.getEditedPostAttribute( 'title' ) || '',
		editor.getEditedPostContent() || ''
	);
}
