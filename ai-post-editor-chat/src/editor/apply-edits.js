import { dispatch, select } from '@wordpress/data';
import { parse } from '@wordpress/blocks';
import { currentEditorHash, hashSnapshot } from './context';
import { parseAndValidateBlocks } from './validation';

export async function applyProposal( response, requestContext ) {
	const currentHash = await currentEditorHash();
	if ( currentHash !== response.snapshot_hash ) {
		const error = new Error( 'The post changed while AI was responding.' );
		error.code = 'stale';
		throw error;
	}

	const editor = select( 'core/editor' );
	const before = {
		title: editor.getEditedPostAttribute( 'title' ) || '',
		serialized_content: editor.getEditedPostContent() || '',
		snapshot_hash: currentHash,
	};
	const blockDispatch = dispatch( 'core/block-editor' );
	let replacementBlocks = null;
	let preparedOperations = [];

	// Complete every fallible parse/target check before the first editor mutation.
	if ( response.result.edit_mode === 'replace_all' ) {
		replacementBlocks = parseAndValidateBlocks(
			response.result.full_content
		);
		if ( typeof blockDispatch.resetBlocks !== 'function' ) {
			throw new Error(
				'This WordPress version does not expose a compatible root block action.'
			);
		}
	}
	if ( response.result.edit_mode === 'patch' ) {
		preparedOperations = response.result.operations.map( ( operation ) => {
			const clientId = requestContext.refToClientId.get(
				operation.target_ref
			);
			if (
				! clientId ||
				! select( 'core/block-editor' ).getBlock( clientId )
			) {
				throw new Error( 'A target block is no longer available.' );
			}
			return {
				...operation,
				clientId,
				blocks:
					operation.type === 'delete_block'
						? []
						: parseAndValidateBlocks( operation.content ),
			};
		} );
	}

	if ( response.result.change_title ) {
		dispatch( 'core/editor' ).editPost( {
			title: response.result.new_title,
		} );
	}
	if ( response.result.edit_mode === 'replace_all' ) {
		blockDispatch.resetBlocks( replacementBlocks );
	}
	if ( response.result.edit_mode === 'patch' ) {
		for ( const operation of preparedOperations ) {
			const { clientId } = operation;
			if ( operation.type === 'replace_block' ) {
				blockDispatch.replaceBlocks( clientId, operation.blocks );
			} else if ( operation.type === 'delete_block' ) {
				blockDispatch.removeBlocks( clientId, false );
			} else {
				const currentBlocks = select( 'core/block-editor' ).getBlocks();
				const targetIndex = currentBlocks.findIndex(
					( block ) => block.clientId === clientId
				);
				if ( targetIndex < 0 ) {
					throw new Error(
						'A target block moved outside the editable root.'
					);
				}
				const index =
					operation.type === 'insert_after'
						? targetIndex + 1
						: targetIndex;
				blockDispatch.insertBlocks( operation.blocks, index );
			}
		}
	}

	const title =
		select( 'core/editor' ).getEditedPostAttribute( 'title' ) || '';
	const content = select( 'core/editor' ).getEditedPostContent() || '';
	return { ...before, applied_hash: await hashSnapshot( title, content ) };
}

export async function undoProposal( undo ) {
	if ( ! undo ) {
		return false;
	}
	if ( ( await currentEditorHash() ) !== undo.applied_hash ) {
		const error = new Error(
			'The post changed after the AI edit. Undo was cancelled to protect newer work.'
		);
		error.code = 'undo_conflict';
		throw error;
	}
	dispatch( 'core/editor' ).editPost( { title: undo.title } );
	dispatch( 'core/block-editor' ).resetBlocks(
		parse( undo.serialized_content )
	);
	return true;
}
