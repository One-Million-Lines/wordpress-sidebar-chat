import { Button, Notice } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

export default function Proposal( {
	proposal,
	onApply,
	onDiscard,
	onRetry,
	applying,
	stale,
} ) {
	const result = proposal.result;
	const changes = [];
	if ( result.change_title ) {
		changes.push( __( 'Title', 'ai-post-editor-chat' ) );
	}
	if ( result.edit_mode === 'replace_all' ) {
		changes.push( __( 'Entire body', 'ai-post-editor-chat' ) );
	}
	if ( result.edit_mode === 'patch' ) {
		changes.push(
			sprintf(
				/* translators: %d: number of Gutenberg block operations. */
				_n(
					'%d block operation',
					'%d block operations',
					result.operations.length,
					'ai-post-editor-chat'
				),
				result.operations.length
			)
		);
	}
	return (
		<section
			className="aipec-proposal"
			aria-label={ __( 'Proposed changes', 'ai-post-editor-chat' ) }
		>
			<h3>{ __( 'Proposed changes', 'ai-post-editor-chat' ) }</h3>
			{ stale && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The post changed while AI was responding. Review the same request against the latest post, or discard this proposal.',
						'ai-post-editor-chat'
					) }
					<Button variant="secondary" onClick={ onRetry }>
						{ __( 'Review against latest', 'ai-post-editor-chat' ) }
					</Button>
				</Notice>
			) }
			<p>{ result.change_summary || changes.join( ', ' ) }</p>
			{ result.change_title && (
				<div className="aipec-title-preview">
					<span>{ __( 'New title', 'ai-post-editor-chat' ) }</span>
					<strong>{ result.new_title }</strong>
				</div>
			) }
			<ul>
				{ changes.map( ( change ) => (
					<li key={ change }>{ change }</li>
				) ) }
			</ul>
			<div className="aipec-proposal__actions">
				<Button
					variant="primary"
					onClick={ onApply }
					disabled={ applying || stale }
				>
					{ __( 'Apply', 'ai-post-editor-chat' ) }
				</Button>
				<Button
					variant="secondary"
					onClick={ onDiscard }
					disabled={ applying }
				>
					{ __( 'Discard', 'ai-post-editor-chat' ) }
				</Button>
			</div>
		</section>
	);
}
