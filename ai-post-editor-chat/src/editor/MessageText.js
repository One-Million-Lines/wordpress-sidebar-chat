import { Fragment } from '@wordpress/element';

const LINK_PATTERN = /(https?:\/\/[^\s<]+)/g;

export default function MessageText( { text } ) {
	return String( text || '' )
		.split( /\n{2,}/ )
		.map( ( paragraph, index ) => (
			<p key={ index }>
				{ paragraph.split( LINK_PATTERN ).map( ( part, partIndex ) =>
					/^https?:\/\//.test( part ) ? (
						<a
							key={ partIndex }
							href={ part }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ part }
						</a>
					) : (
						<Fragment key={ partIndex }>{ part }</Fragment>
					)
				) }
			</p>
		) );
}
