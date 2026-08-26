import { getBlockType, parse, serialize } from '@wordpress/blocks';

const MAX_BLOCKS = 2000;
const MAX_DEPTH = 20;

function countAndValidate( blocks, depth = 0 ) {
	if ( depth > MAX_DEPTH ) {
		throw new Error( 'Generated block nesting is too deep.' );
	}
	let count = 0;
	for ( const block of blocks ) {
		count += 1;
		if ( ! getBlockType( block.name ) ) {
			throw new Error(
				`The response uses an unavailable block type: ${ block.name }.`
			);
		}
		if ( block.isValid === false ) {
			throw new Error(
				`The response contains an invalid ${ block.name } block.`
			);
		}
		count += countAndValidate( block.innerBlocks || [], depth + 1 );
	}
	return count;
}

export function parseAndValidateBlocks( markup ) {
	const blocks = parse( markup );
	if ( ! blocks.length ) {
		throw new Error(
			'The response did not contain any valid Gutenberg blocks.'
		);
	}
	if ( countAndValidate( blocks ) > MAX_BLOCKS ) {
		throw new Error( 'The response contains too many blocks.' );
	}
	const roundTripped = parse( serialize( blocks ) );
	if ( roundTripped.length !== blocks.length ) {
		throw new Error(
			'The generated blocks failed a serialization round trip.'
		);
	}
	countAndValidate( roundTripped );
	return roundTripped;
}

export function validateProposalBlocks( result ) {
	if ( result.edit_mode === 'replace_all' ) {
		parseAndValidateBlocks( result.full_content );
	}
	if ( result.edit_mode === 'patch' ) {
		result.operations.forEach( ( operation ) => {
			if ( operation.type !== 'delete_block' ) {
				parseAndValidateBlocks( operation.content );
			}
		} );
	}
	return result;
}
