import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	Modal,
	Notice,
	SelectControl,
	Spinner,
} from '@wordpress/components';
import { dispatch, select, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { createBlock } from '@wordpress/blocks';
import Composer from './Composer';
import MessageText from './MessageText';
import Proposal from './Proposal';
import { applyProposal, undoProposal } from './apply-edits';
import {
	captureEditorSnapshot,
	currentEditorHash,
	selectedPostText,
} from './context';
import { validateProposalBlocks } from './validation';

const config = window.aipecEditorConfig || { settings: {} };

function messageLabel( role ) {
	if ( role === 'user' ) {
		return __( 'You', 'ai-post-editor-chat' );
	}
	if ( role === 'assistant' ) {
		return __( 'AI Editor', 'ai-post-editor-chat' );
	}
	return __( 'Status', 'ai-post-editor-chat' );
}

function ChatContent( { expanded, onToggleExpanded } ) {
	const settings = config.settings || {};
	const editorState = useSelect(
		( registrySelect ) => ( {
			postId: registrySelect( 'core/editor' ).getCurrentPostId(),
			postType: registrySelect( 'core/editor' ).getCurrentPostType(),
			title:
				registrySelect( 'core/editor' ).getEditedPostAttribute(
					'title'
				) || '',
			content:
				registrySelect( 'core/editor' ).getEditedPostContent() || '',
			selectedName:
				registrySelect( 'core/block-editor' ).getSelectedBlock()
					?.name || '',
		} ),
		[]
	);
	const [ messages, setMessages ] = useState( [] );
	const [ command, setCommand ] = useState( '' );
	const [ threadId, setThreadId ] = useState( 0 );
	const [ threads, setThreads ] = useState( [] );
	const [ showHistory, setShowHistory ] = useState( false );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ proposal, setProposal ] = useState( null );
	const [ requestContext, setRequestContext ] = useState( null );
	const [ undo, setUndo ] = useState( null );
	const [ stale, setStale ] = useState( false );
	const [ provider, setProvider ] = useState(
		settings.defaultProvider || ''
	);
	const [ model, setModel ] = useState(
		settings.providerModels?.[ settings.defaultProvider ] || ''
	);
	const [ models, setModels ] = useState( [] );
	const [ privacy, setPrivacy ] = useState( null );
	const [ imageMode, setImageMode ] = useState( false );
	const abortRef = useRef( null );
	const imageSettings = settings.imageGeneration || {};
	const imageAvailable = Boolean(
		imageSettings.enabled && provider === imageSettings.provider
	);
	const imageUnavailableReason =
		imageSettings.enabled && ! imageAvailable
			? sprintf(
					/* translators: %s: AI provider name. */
					__(
						'Image generation is configured for %s. Select that provider to enable it.',
						'ai-post-editor-chat'
					),
					imageSettings.provider === 'openai'
						? 'OpenAI'
						: imageSettings.provider
			  )
			: '';

	const loadThreads = useCallback( async () => {
		if ( ! editorState.postId ) {
			return;
		}
		try {
			setThreads(
				await apiFetch( {
					path: `${ config.restPath }/threads?post_id=${ editorState.postId }`,
				} )
			);
		} catch {
			/* History is non-critical to the active composer. */
		}
	}, [ editorState.postId ] );

	useEffect( () => {
		loadThreads();
	}, [ loadThreads ] );
	useEffect( () => {
		apiFetch( { path: `${ config.restPath }/privacy/acknowledgement` } )
			.then( setPrivacy )
			.catch( ( caught ) => setError( caught.message ) );
	}, [] );
	useEffect( () => {
		setModel( settings.providerModels?.[ provider ] || '' );
		if ( ! settings.allowModelSwitch || ! provider ) {
			setModels( [] );
			return;
		}
		apiFetch( { path: `${ config.restPath }/models/${ provider }` } )
			.then( ( response ) => setModels( response.models || [] ) )
			.catch( () => setModels( [] ) );
	}, [ provider, settings.allowModelSwitch, settings.providerModels ] );
	useEffect( () => {
		if ( ! imageAvailable ) {
			setImageMode( false );
		}
	}, [ imageAvailable ] );
	useEffect( () => {
		if ( ! proposal ) {
			setStale( false );
			return undefined;
		}
		let active = true;
		currentEditorHash().then(
			( hash ) => active && setStale( hash !== proposal.snapshot_hash )
		);
		return () => {
			active = false;
		};
	}, [ proposal, editorState.title, editorState.content ] );

	const updateProposalStatus = async ( currentProposal, status ) => {
		if ( ! currentProposal?.message_id || ! currentProposal?.thread_id ) {
			return;
		}
		try {
			await apiFetch( {
				path: `${ config.restPath }/threads/${ currentProposal.thread_id }/messages/${ currentProposal.message_id }/status`,
				method: 'POST',
				data: { status },
			} );
		} catch {
			/* Status persistence is secondary to preserving the editor action. */
		}
	};

	const insertGeneratedImage = ( image ) => {
		const blockEditor = select( 'core/block-editor' );
		const selectedClientId = blockEditor.getSelectedBlockClientId();
		const rootClientId = selectedClientId
			? blockEditor.getBlockRootClientId( selectedClientId )
			: undefined;
		const index = selectedClientId
			? blockEditor.getBlockIndex( selectedClientId, rootClientId ) + 1
			: undefined;
		dispatch( 'core/block-editor' ).insertBlocks(
			[
				createBlock( 'core/image', {
					id: image.attachment_id,
					url: image.url,
					alt: image.alt,
				} ),
			],
			index,
			rootClientId,
			true
		);
	};

	const generateImage = async ( prompt ) => {
		const imageContext = selectedPostText() || editorState.content;
		setBusy( true );
		setError( '' );
		setMessages( ( current ) => [
			...current,
			{ role: 'user', message: prompt },
		] );
		const controller = new AbortController();
		abortRef.current = controller;
		try {
			const image = await apiFetch( {
				path: `${ config.restPath }/images`,
				method: 'POST',
				data: {
					post_id: editorState.postId,
					prompt,
					post_body: imageContext,
				},
				signal: controller.signal,
			} );
			insertGeneratedImage( image );
			setMessages( ( current ) => [
				...current,
				{
					role: 'assistant',
					message: __(
						'Image generated and inserted at the current editor position. The post has not been saved.',
						'ai-post-editor-chat'
					),
					attachmentUrl: image.url,
					attachmentAlt: image.alt,
				},
			] );
			setCommand( '' );
		} catch ( caught ) {
			if ( caught?.name !== 'AbortError' ) {
				setError(
					caught?.message ||
						__(
							'The image could not be generated. No post changes were made.',
							'ai-post-editor-chat'
						)
				);
			}
		} finally {
			setBusy( false );
			abortRef.current = null;
		}
	};

	const send = async ( commandOverride = '' ) => {
		const trimmed = (
			typeof commandOverride === 'string' && commandOverride
				? commandOverride
				: command
		).trim();
		if ( ! trimmed || busy ) {
			return;
		}
		if ( privacy?.required && ! privacy?.acknowledged ) {
			setError(
				__(
					'Accept the AI data transfer notice before sending.',
					'ai-post-editor-chat'
				)
			);
			return;
		}
		if ( imageMode ) {
			await generateImage( trimmed );
			return;
		}
		setBusy( true );
		setError( '' );
		setProposal( null );
		setMessages( ( current ) => [
			...current,
			{ role: 'user', message: trimmed },
		] );
		const controller = new AbortController();
		abortRef.current = controller;
		try {
			const context = await captureEditorSnapshot();
			if ( ! settings.includeSelection ) {
				context.snapshot.selection = {
					present: false,
					parent_ref: '',
					block_name: '',
					serialized: '',
				};
			}
			if (
				context.snapshot.serialized_content.length >
					settings.bodyLimit ||
				context.snapshot.blocks.length > settings.maxBlocks
			) {
				throw new Error(
					__(
						'The complete post is too large for the configured limit. Nothing was sent.',
						'ai-post-editor-chat'
					)
				);
			}
			setRequestContext( context );
			const response = await apiFetch( {
				path: `${ config.restPath }/chat`,
				method: 'POST',
				data: {
					post_id: editorState.postId,
					post_type: editorState.postType,
					thread_id: threadId || undefined,
					command: trimmed,
					snapshot: context.snapshot,
					provider,
					model,
				},
				signal: controller.signal,
			} );
			validateProposalBlocks( response.result );
			setThreadId( response.thread_id );
			setMessages( ( current ) => [
				...current,
				{
					role: 'assistant',
					message: response.result.assistant_message,
					usage: response.usage,
					provider: response.provider,
					model: response.model,
				},
			] );
			const hasEdits =
				response.result.change_title ||
				response.result.edit_mode !== 'none';
			if ( hasEdits && settings.applyMode !== 'chat_only' ) {
				if ( settings.applyMode === 'auto' ) {
					const undoState = await applyProposal( response, context );
					await updateProposalStatus( response, 'applied' );
					setUndo( undoState );
					setMessages( ( current ) => [
						...current,
						{
							role: 'system_event',
							message: __(
								'AI changes were applied to the editor. The post was not saved.',
								'ai-post-editor-chat'
							),
						},
					] );
				} else {
					setProposal( { ...response, original_command: trimmed } );
				}
			}
			setCommand( '' );
			loadThreads();
		} catch ( caught ) {
			if ( caught?.name !== 'AbortError' ) {
				setError(
					caught?.message ||
						__(
							'The AI request failed. No changes were applied.',
							'ai-post-editor-chat'
						)
				);
			}
		} finally {
			setBusy( false );
			abortRef.current = null;
		}
	};

	const apply = async () => {
		if ( ! proposal || ! requestContext ) {
			return;
		}
		setBusy( true );
		setError( '' );
		try {
			const undoState = await applyProposal( proposal, requestContext );
			await updateProposalStatus( proposal, 'applied' );
			setUndo( undoState );
			setProposal( null );
			setMessages( ( current ) => [
				...current,
				{
					role: 'system_event',
					message: __(
						'Changes applied to the editor. The post has not been saved or published.',
						'ai-post-editor-chat'
					),
				},
			] );
		} catch ( caught ) {
			setError( caught.message );
		} finally {
			setBusy( false );
		}
	};

	const doUndo = async () => {
		try {
			await undoProposal( undo );
			setUndo( null );
			setMessages( ( current ) => [
				...current,
				{
					role: 'system_event',
					message: __(
						'The AI edit was undone.',
						'ai-post-editor-chat'
					),
				},
			] );
		} catch ( caught ) {
			setError( caught.message );
		}
	};

	const openThread = async ( id ) => {
		try {
			const loaded = await apiFetch( {
				path: `${ config.restPath }/threads/${ id }/messages`,
			} );
			setThreadId( Number( id ) );
			setMessages(
				loaded.map( ( item ) => ( {
					role: item.role,
					message: item.message,
					provider: item.provider,
					model: item.model,
				} ) )
			);
			setProposal( null );
			setShowHistory( false );
		} catch ( caught ) {
			setError( caught.message );
		}
	};

	const content = (
		<div
			className={ `aipec-chat${
				expanded ? ' aipec-chat--expanded' : ''
			}` }
		>
			<header className="aipec-header">
				<div>
					<strong>
						{ __( 'AI Editor', 'ai-post-editor-chat' ) }
					</strong>
					<small>
						{ provider ||
							__( 'Not configured', 'ai-post-editor-chat' ) }
					</small>
				</div>
				<div>
					<Button
						size="small"
						variant="tertiary"
						onClick={ () => {
							setThreadId( 0 );
							setMessages( [] );
							setProposal( null );
						} }
						disabled={ busy }
					>
						{ __( 'New', 'ai-post-editor-chat' ) }
					</Button>
					<Button
						size="small"
						variant="tertiary"
						onClick={ () => setShowHistory( ! showHistory ) }
						disabled={ busy }
					>
						{ __( 'History', 'ai-post-editor-chat' ) }
					</Button>
					<Button
						size="small"
						variant="tertiary"
						onClick={ onToggleExpanded }
						disabled={ busy }
					>
						{ expanded
							? __( 'Collapse', 'ai-post-editor-chat' )
							: __( 'Expand', 'ai-post-editor-chat' ) }
					</Button>
					{ config.settingsUrl && (
						<Button
							size="small"
							variant="tertiary"
							href={ config.settingsUrl }
						>
							{ __( 'Settings', 'ai-post-editor-chat' ) }
						</Button>
					) }
				</div>
			</header>
			<div className="aipec-context">
				<strong>
					{ __( 'Entire post included', 'ai-post-editor-chat' ) }
				</strong>
				<span>
					{ sprintf(
						/* translators: 1: post type, 2: title character count, 3: body character count. */
						__(
							'%1$s · %2$d title characters · %3$d body characters',
							'ai-post-editor-chat'
						),
						editorState.postType,
						editorState.title.length,
						editorState.content.length
					) }
				</span>
				{ editorState.selectedName && (
					<span>
						{ sprintf(
							/* translators: %s: selected Gutenberg block name. */
							__( 'Selected: %s', 'ai-post-editor-chat' ),
							editorState.selectedName
						) }
					</span>
				) }
			</div>
			{ settings.allowProviderSwitch && (
				<SelectControl
					label={ __( 'Provider', 'ai-post-editor-chat' ) }
					value={ provider }
					options={ ( settings.enabledProviders || [] ).map(
						( id ) => ( {
							label: id === 'openai' ? 'OpenAI' : 'Anthropic',
							value: id,
						} )
					) }
					onChange={ setProvider }
					disabled={ busy }
				/>
			) }
			{ settings.allowModelSwitch && (
				<SelectControl
					label={ __( 'Model', 'ai-post-editor-chat' ) }
					value={ model }
					options={ [
						...models.map( ( item ) => ( {
							label: item.label || item.id,
							value: item.id,
						} ) ),
						...( models.some( ( item ) => item.id === model )
							? []
							: [ { label: model, value: model } ] ),
					] }
					onChange={ setModel }
					disabled={ busy }
				/>
			) }
			{ showHistory && (
				<div className="aipec-history">
					<h3>{ __( 'Chat history', 'ai-post-editor-chat' ) }</h3>
					{ threads.length ? (
						threads.map( ( thread ) => (
							<Button
								key={ thread.id }
								variant="link"
								onClick={ () => openThread( thread.id ) }
							>
								{ thread.title }
							</Button>
						) )
					) : (
						<p>
							{ __(
								'No previous chats for this post.',
								'ai-post-editor-chat'
							) }
						</p>
					) }
				</div>
			) }
			<div className="aipec-messages" aria-live="polite">
				{ messages.length === 0 && (
					<div className="aipec-empty">
						<p>
							{ __(
								'Ask for a complete draft, a focused block edit, or feedback on the current post.',
								'ai-post-editor-chat'
							) }
						</p>
						<Notice status="info" isDismissible={ false }>
							{ config.privacyNotice }
						</Notice>
					</div>
				) }
				{ messages.map( ( message, index ) => (
					<article
						key={ index }
						className={ `aipec-message aipec-message--${ message.role }` }
					>
						<strong>{ messageLabel( message.role ) }</strong>
						<MessageText text={ message.message } />
						{ message.attachmentUrl && (
							<img
								className="aipec-generated-image"
								src={ message.attachmentUrl }
								alt={ message.attachmentAlt || '' }
							/>
						) }
						{ message.usage?.total_tokens > 0 && (
							<small>
								{ sprintf(
									/* translators: 1: provider name, 2: model ID, 3: total token count. */
									__(
										'%1$s · %2$s · %3$d tokens',
										'ai-post-editor-chat'
									),
									message.provider,
									message.model,
									message.usage.total_tokens
								) }
							</small>
						) }
					</article>
				) ) }
				{ busy && (
					<div className="aipec-processing">
						<Spinner />{ ' ' }
						{ imageMode
							? __(
									'Generating your image…',
									'ai-post-editor-chat'
							  )
							: __(
									'Working with the complete current post…',
									'ai-post-editor-chat'
							  ) }
					</div>
				) }
			</div>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ proposal && (
				<Proposal
					proposal={ proposal }
					onApply={ apply }
					onDiscard={ () => {
						updateProposalStatus( proposal, 'discarded' );
						setProposal( null );
						setMessages( ( current ) => [
							...current,
							{
								role: 'system_event',
								message: __(
									'Proposed changes discarded.',
									'ai-post-editor-chat'
								),
							},
						] );
					} }
					onRetry={ () => send( proposal.original_command ) }
					applying={ busy }
					stale={ stale }
				/>
			) }
			{ undo && (
				<div className="aipec-undo">
					<Button variant="secondary" onClick={ doUndo }>
						{ __( 'Undo AI edit', 'ai-post-editor-chat' ) }
					</Button>
				</div>
			) }
			{ privacy?.required && ! privacy?.acknowledged ? (
				<section className="aipec-privacy-gate">
					<h3>{ __( 'Before you send', 'ai-post-editor-chat' ) }</h3>
					<p>{ config.privacyNotice }</p>
					{ ( privacy.providers || [] ).map( ( item ) => (
						<a
							key={ item.id }
							href={ item.privacy_url }
							target="_blank"
							rel="noreferrer"
						>
							{ sprintf(
								/* translators: %s: AI provider name. */
								__(
									'%s privacy policy',
									'ai-post-editor-chat'
								),
								item.label
							) }
						</a>
					) ) }
					<Button
						variant="primary"
						onClick={ async () => {
							try {
								setPrivacy(
									await apiFetch( {
										path: `${ config.restPath }/privacy/acknowledgement`,
										method: 'POST',
									} )
								);
							} catch ( caught ) {
								setError( caught.message );
							}
						} }
					>
						{ __(
							'I understand and agree',
							'ai-post-editor-chat'
						) }
					</Button>
				</section>
			) : (
				<Composer
					value={ command }
					onChange={ setCommand }
					onSend={ send }
					onStop={ () => abortRef.current?.abort() }
					busy={ busy }
					limit={ settings.promptLimit || 20000 }
					quickActions={ settings.displayQuickActions }
					imageAvailable={ imageAvailable }
					imageMode={ imageMode }
					onImageModeChange={ setImageMode }
					imageUnavailableReason={ imageUnavailableReason }
				/>
			) }
		</div>
	);

	return expanded ? (
		<Modal
			title={ __( 'AI Editor', 'ai-post-editor-chat' ) }
			onRequestClose={ () => {
				if ( ! busy ) {
					onToggleExpanded();
				} else {
					setError(
						__(
							'Wait for the AI request to finish, or use Stop before closing the expanded editor.',
							'ai-post-editor-chat'
						)
					);
				}
			} }
			className="aipec-modal"
		>
			{ content }
		</Modal>
	) : (
		content
	);
}

export default function Sidebar() {
	const [ expanded, setExpanded ] = useState( false );
	return (
		<ChatContent
			expanded={ expanded }
			onToggleExpanded={ () => setExpanded( ( value ) => ! value ) }
		/>
	);
}
