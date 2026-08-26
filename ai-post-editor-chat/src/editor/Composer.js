import {
	Button,
	CheckboxControl,
	Notice,
	TextareaControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const QUICK_ACTIONS = [
	__( 'Improve writing', 'ai-post-editor-chat' ),
	__( 'Make shorter', 'ai-post-editor-chat' ),
	__( 'Improve title', 'ai-post-editor-chat' ),
	__( 'Add FAQ', 'ai-post-editor-chat' ),
	__( 'Add CTA', 'ai-post-editor-chat' ),
];

export default function Composer( {
	value,
	onChange,
	onSend,
	onStop,
	busy,
	limit,
	quickActions,
	imageAvailable,
	imageMode,
	onImageModeChange,
	imageUnavailableReason,
} ) {
	const nearLimit = value.length > limit * 0.8;
	return (
		<div className="aipec-composer">
			{ imageAvailable && (
				<CheckboxControl
					className="aipec-image-mode"
					label={ __(
						'Generate an image instead of editing the post',
						'ai-post-editor-chat'
					) }
					help={ __(
						'This sends your image prompt and the selected post text, or the entire post when no text is selected. It adds a new Media Library attachment and inserts an Image block at the current insertion point.',
						'ai-post-editor-chat'
					) }
					checked={ imageMode }
					onChange={ onImageModeChange }
					disabled={ busy }
				/>
			) }
			{ imageUnavailableReason && (
				<Notice status="info" isDismissible={ false }>
					{ imageUnavailableReason }
				</Notice>
			) }
			{ quickActions && (
				<div
					className="aipec-quick-actions"
					aria-label={ __( 'Quick actions', 'ai-post-editor-chat' ) }
				>
					{ QUICK_ACTIONS.map( ( action ) => (
						<Button
							key={ action }
							variant="tertiary"
							size="small"
							onClick={ () => onChange( action ) }
							disabled={ busy }
						>
							{ action }
						</Button>
					) ) }
				</div>
			) }
			<TextareaControl
				label={
					imageMode
						? __(
								'Describe the image to create',
								'ai-post-editor-chat'
						  )
						: __( 'Ask AI Editor', 'ai-post-editor-chat' )
				}
				value={ value }
				onChange={ onChange }
				disabled={ busy }
				help={
					nearLimit
						? `${ value.length.toLocaleString() } / ${ limit.toLocaleString() }`
						: undefined
				}
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' && ! event.shiftKey ) {
						event.preventDefault();
						onSend();
					}
				} }
			/>
			<div className="aipec-composer__actions">
				{ busy ? (
					<Button
						variant="secondary"
						isDestructive
						onClick={ onStop }
					>
						{ __( 'Stop', 'ai-post-editor-chat' ) }
					</Button>
				) : (
					<Button
						variant="primary"
						onClick={ onSend }
						disabled={ ! value.trim() || value.length > limit }
					>
						{ __( 'Send', 'ai-post-editor-chat' ) }
					</Button>
				) }
			</div>
		</div>
	);
}
