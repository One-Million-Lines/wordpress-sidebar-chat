import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TabPanel,
	TextareaControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import './style.scss';

const API = '/ai-post-editor-chat/v1';

function ProviderCard( {
	id,
	label,
	settings,
	secrets,
	updateSetting,
	onStatus,
} ) {
	const [ key, setKey ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ models, setModels ] = useState( [] );
	const enabled = settings.enabled_providers.includes( id );
	const status = secrets[ id ] || {};
	const run = async ( action ) => {
		setBusy( true );
		try {
			if ( action === 'save' ) {
				await apiFetch( {
					path: `${ API }/settings/secrets`,
					method: 'POST',
					data: { provider: id, action: 'set', api_key: key },
				} );
				setKey( '' );
			} else if ( action === 'delete' ) {
				await apiFetch( {
					path: `${ API }/settings/secrets`,
					method: 'POST',
					data: { provider: id, action: 'delete' },
				} );
			} else {
				await apiFetch( {
					path: `${ API }/settings/test`,
					method: 'POST',
					data: { provider: id },
				} );
			}
			onStatus(
				'success',
				action === 'test'
					? __( 'Connection succeeded.', 'ai-post-editor-chat' )
					: __( 'API key updated.', 'ai-post-editor-chat' )
			);
		} catch ( error ) {
			onStatus( 'error', error.message );
		} finally {
			setBusy( false );
		}
	};
	const loadModels = async () => {
		setBusy( true );
		try {
			const response = await apiFetch( {
				path: `${ API }/models/${ id }?refresh=1`,
			} );
			setModels( response.models || [] );
			onStatus(
				'success',
				__( 'Compatible models refreshed.', 'ai-post-editor-chat' )
			);
		} catch ( error ) {
			onStatus( 'error', error.message );
		} finally {
			setBusy( false );
		}
	};
	return (
		<section className="aipec-settings-card">
			<h2>{ label }</h2>
			<ToggleControl
				label={ __( 'Enabled', 'ai-post-editor-chat' ) }
				checked={ enabled }
				onChange={ ( checked ) =>
					updateSetting(
						'enabled_providers',
						checked
							? [ ...settings.enabled_providers, id ]
							: settings.enabled_providers.filter(
									( item ) => item !== id
							  )
					)
				}
			/>
			<p>
				{ status.configured
					? `${ __( 'Configured', 'ai-post-editor-chat' ) } (${
							status.source
					  }, ••••${ status.lastFour })`
					: __( 'No API key saved.', 'ai-post-editor-chat' ) }
			</p>
			{ status.source === 'constant' ? (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'This key is controlled by wp-config.php and is never revealed here.',
						'ai-post-editor-chat'
					) }
				</Notice>
			) : (
				<>
					<TextControl
						label={ __( 'New API key', 'ai-post-editor-chat' ) }
						type="password"
						autoComplete="new-password"
						value={ key }
						onChange={ setKey }
					/>
					<div className="aipec-settings-actions">
						<Button
							variant="secondary"
							onClick={ () => run( 'save' ) }
							disabled={ busy || ! key }
						>
							{ __( 'Save key', 'ai-post-editor-chat' ) }
						</Button>
						{ status.configured && (
							<Button
								isDestructive
								variant="tertiary"
								onClick={ () => run( 'delete' ) }
								disabled={ busy }
							>
								{ __( 'Delete key', 'ai-post-editor-chat' ) }
							</Button>
						) }
					</div>
				</>
			) }
			{ models.length ? (
				<SelectControl
					label={ __( 'Compatible model', 'ai-post-editor-chat' ) }
					value={ settings.provider_models[ id ] || '' }
					options={ [
						...models.map( ( item ) => ( {
							label: item.label || item.id,
							value: item.id,
						} ) ),
						...( models.some(
							( item ) =>
								item.id === settings.provider_models[ id ]
						)
							? []
							: [
									{
										label: settings.provider_models[ id ],
										value: settings.provider_models[ id ],
									},
							  ] ),
					] }
					onChange={ ( value ) =>
						updateSetting( 'provider_models', {
							...settings.provider_models,
							[ id ]: value,
						} )
					}
				/>
			) : (
				<TextControl
					label={ __( 'Model ID', 'ai-post-editor-chat' ) }
					value={ settings.provider_models[ id ] || '' }
					onChange={ ( value ) =>
						updateSetting( 'provider_models', {
							...settings.provider_models,
							[ id ]: value,
						} )
					}
					help={ __(
						'A custom model must support strict JSON Schema output.',
						'ai-post-editor-chat'
					) }
				/>
			) }
			<Button
				variant="tertiary"
				onClick={ loadModels }
				disabled={ busy || ! status.configured }
			>
				{ __( 'Refresh models', 'ai-post-editor-chat' ) }
			</Button>
			<TextControl
				label={ __( 'Maximum output tokens', 'ai-post-editor-chat' ) }
				type="number"
				min="256"
				max="32000"
				value={ settings.max_output_tokens[ id ] }
				onChange={ ( value ) =>
					updateSetting( 'max_output_tokens', {
						...settings.max_output_tokens,
						[ id ]: Number( value ),
					} )
				}
			/>
			<Button
				variant="secondary"
				onClick={ () => run( 'test' ) }
				disabled={ busy || ! status.configured }
			>
				{ busy ? (
					<Spinner />
				) : (
					__( 'Test connection', 'ai-post-editor-chat' )
				) }
			</Button>
		</section>
	);
}

function ImageGenerationCard( { settings, secrets, updateSetting } ) {
	const openaiConfigured = Boolean( secrets.openai?.configured );
	return (
		<section className="aipec-settings-card">
			<h2>{ __( 'Image generation', 'ai-post-editor-chat' ) }</h2>
			<Notice status="info" isDismissible={ false }>
				{ __(
					'Image generation is a separate OpenAI-only request. It sends the image prompt and selected post text, or the entire post when no text is selected, creates a media-library attachment, and inserts an Image block without saving the post.',
					'ai-post-editor-chat'
				) }
			</Notice>
			<ToggleControl
				label={ __(
					'Allow editors to generate images with OpenAI',
					'ai-post-editor-chat'
				) }
				checked={ settings.image_generation_enabled }
				disabled={ ! openaiConfigured }
				onChange={ ( value ) =>
					updateSetting( 'image_generation_enabled', value )
				}
				help={
					openaiConfigured
						? __(
								'Your OpenAI organization may need image-model access or verification. The request is rejected safely if the configured model is unavailable.',
								'ai-post-editor-chat'
						  )
						: __(
								'Configure an OpenAI API key before enabling image generation.',
								'ai-post-editor-chat'
						  )
				}
			/>
			<SelectControl
				label={ __( 'OpenAI image model', 'ai-post-editor-chat' ) }
				value={ settings.image_model }
				options={ [
					{ label: 'GPT Image 1', value: 'gpt-image-1' },
					{ label: 'GPT Image 1.5', value: 'gpt-image-1.5' },
					{ label: 'GPT Image 2', value: 'gpt-image-2' },
				] }
				onChange={ ( value ) => updateSetting( 'image_model', value ) }
			/>
			<SelectControl
				label={ __( 'Default image size', 'ai-post-editor-chat' ) }
				value={ settings.image_size }
				options={ [
					{ label: 'Square (1024 × 1024)', value: '1024x1024' },
					{ label: 'Landscape (1536 × 1024)', value: '1536x1024' },
					{ label: 'Portrait (1024 × 1536)', value: '1024x1536' },
				] }
				onChange={ ( value ) => updateSetting( 'image_size', value ) }
			/>
			<SelectControl
				label={ __( 'Default image quality', 'ai-post-editor-chat' ) }
				value={ settings.image_quality }
				options={ [
					{ label: __( 'Low', 'ai-post-editor-chat' ), value: 'low' },
					{
						label: __( 'Medium', 'ai-post-editor-chat' ),
						value: 'medium',
					},
					{
						label: __( 'High', 'ai-post-editor-chat' ),
						value: 'high',
					},
				] }
				onChange={ ( value ) =>
					updateSetting( 'image_quality', value )
				}
			/>
		</section>
	);
}

function SettingsApp() {
	const [ settings, setSettings ] = useState( null );
	const [ secrets, setSecrets ] = useState( {} );
	const [ notice, setNotice ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ deleteConfirmation, setDeleteConfirmation ] = useState( '' );
	const load = async () => {
		try {
			const response = await apiFetch( { path: `${ API }/settings` } );
			setSettings( response.settings );
			setSecrets( response.secrets );
		} catch ( error ) {
			setNotice( { status: 'error', message: error.message } );
		}
	};
	useEffect( () => {
		load();
	}, [] );
	if ( ! settings ) {
		return (
			<div className="aipec-settings-loading">
				<Spinner /> { __( 'Loading settings…', 'ai-post-editor-chat' ) }
			</div>
		);
	}
	const update = ( key, value ) =>
		setSettings( ( current ) => ( { ...current, [ key ]: value } ) );
	const status = ( type, message ) => {
		setNotice( { status: type, message } );
		load();
	};
	const save = async () => {
		setSaving( true );
		try {
			const response = await apiFetch( {
				path: `${ API }/settings`,
				method: 'POST',
				data: settings,
			} );
			setSettings( response.settings );
			setNotice( {
				status: 'success',
				message: __( 'Settings saved.', 'ai-post-editor-chat' ),
			} );
		} catch ( error ) {
			setNotice( { status: 'error', message: error.message } );
		} finally {
			setSaving( false );
		}
	};
	const deleteHistory = async () => {
		if ( deleteConfirmation !== 'DELETE ALL AI CHAT HISTORY' ) {
			return;
		}
		try {
			await apiFetch( {
				path: `${ API }/data/history`,
				method: 'DELETE',
				data: { confirmation: 'DELETE ALL AI CHAT HISTORY' },
			} );
			setNotice( {
				status: 'success',
				message: __(
					'All AI chat history was deleted.',
					'ai-post-editor-chat'
				),
			} );
			setDeleteConfirmation( '' );
		} catch ( error ) {
			setNotice( { status: 'error', message: error.message } );
		}
	};
	const downloadDiagnostics = async () => {
		try {
			const diagnostics = await apiFetch( {
				path: `${ API }/diagnostics`,
			} );
			const url = URL.createObjectURL(
				new Blob( [ JSON.stringify( diagnostics, null, 2 ) ], {
					type: 'application/json',
				} )
			);
			const link = document.createElement( 'a' );
			link.href = url;
			link.download = 'ai-post-editor-chat-diagnostics.json';
			link.click();
			URL.revokeObjectURL( url );
		} catch ( error ) {
			setNotice( { status: 'error', message: error.message } );
		}
	};
	const tabs = [
		{ name: 'providers', title: __( 'Providers', 'ai-post-editor-chat' ) },
		{ name: 'routing', title: __( 'Routing', 'ai-post-editor-chat' ) },
		{
			name: 'instructions',
			title: __( 'Instructions', 'ai-post-editor-chat' ),
		},
		{
			name: 'editing',
			title: __( 'Editing behavior', 'ai-post-editor-chat' ),
		},
		{
			name: 'privacy',
			title: __( 'Privacy and data', 'ai-post-editor-chat' ),
		},
		{ name: 'advanced', title: __( 'Advanced', 'ai-post-editor-chat' ) },
	];
	return (
		<div className="aipec-settings">
			<h1>{ __( 'AI Post Editor', 'ai-post-editor-chat' ) }</h1>
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<TabPanel tabs={ tabs }>
				{ ( tab ) => (
					<div className="aipec-settings-panel">
						{ tab.name === 'providers' && (
							<>
								<ProviderCard
									id="openai"
									label="OpenAI"
									settings={ settings }
									secrets={ secrets }
									updateSetting={ update }
									onStatus={ status }
								/>
								<ProviderCard
									id="anthropic"
									label="Anthropic Claude"
									settings={ settings }
									secrets={ secrets }
									updateSetting={ update }
									onStatus={ status }
								/>
								<ImageGenerationCard
									settings={ settings }
									secrets={ secrets }
									updateSetting={ update }
								/>
							</>
						) }
						{ tab.name === 'routing' && (
							<section className="aipec-settings-card">
								<SelectControl
									label={ __(
										'Default provider',
										'ai-post-editor-chat'
									) }
									value={ settings.default_provider }
									options={ [
										{ label: 'OpenAI', value: 'openai' },
										{
											label: 'Anthropic',
											value: 'anthropic',
										},
									] }
									onChange={ ( value ) =>
										update( 'default_provider', value )
									}
								/>
								<ToggleControl
									label={ __(
										'Allow editors to switch provider',
										'ai-post-editor-chat'
									) }
									checked={ settings.allow_provider_switch }
									onChange={ ( value ) =>
										update( 'allow_provider_switch', value )
									}
								/>
								<ToggleControl
									label={ __(
										'Allow editors to switch model',
										'ai-post-editor-chat'
									) }
									checked={ settings.allow_model_switch }
									onChange={ ( value ) =>
										update( 'allow_model_switch', value )
									}
								/>
								<ToggleControl
									label={ __(
										'Fail over to a secondary provider',
										'ai-post-editor-chat'
									) }
									help={ __(
										'When enabled, the same post content may be sent to the secondary provider after a transient failure.',
										'ai-post-editor-chat'
									) }
									checked={ settings.failover_enabled }
									onChange={ ( value ) =>
										update( 'failover_enabled', value )
									}
								/>
								<SelectControl
									label={ __(
										'Secondary provider',
										'ai-post-editor-chat'
									) }
									value={ settings.failover_provider }
									options={ [
										{
											label: __(
												'Select provider',
												'ai-post-editor-chat'
											),
											value: '',
										},
										{ label: 'OpenAI', value: 'openai' },
										{
											label: 'Anthropic',
											value: 'anthropic',
										},
									] }
									onChange={ ( value ) =>
										update( 'failover_provider', value )
									}
								/>
							</section>
						) }
						{ tab.name === 'instructions' && (
							<section className="aipec-settings-card">
								<TextareaControl
									label={ __(
										'Global editorial instruction',
										'ai-post-editor-chat'
									) }
									value={ settings.global_instruction }
									onChange={ ( value ) =>
										update( 'global_instruction', value )
									}
									rows={ 12 }
									help={ `${ settings.global_instruction.length.toLocaleString() } / 12,000` }
								/>
								<Notice status="info" isDismissible={ false }>
									{ __(
										'This instruction is included in every request, after non-overridable security rules. It is visible only to administrators.',
										'ai-post-editor-chat'
									) }
								</Notice>
							</section>
						) }
						{ tab.name === 'editing' && (
							<section className="aipec-settings-card">
								<SelectControl
									label={ __(
										'Apply mode',
										'ai-post-editor-chat'
									) }
									value={ settings.apply_mode }
									options={ [
										{
											label: __(
												'Review before apply',
												'ai-post-editor-chat'
											),
											value: 'review',
										},
										{
											label: __(
												'Auto-apply with Undo',
												'ai-post-editor-chat'
											),
											value: 'auto',
										},
										{
											label: __(
												'Chat only',
												'ai-post-editor-chat'
											),
											value: 'chat_only',
										},
									] }
									onChange={ ( value ) =>
										update( 'apply_mode', value )
									}
								/>
								<CheckboxControl
									label={ __(
										'Include entire current title and body (required in version 1)',
										'ai-post-editor-chat'
									) }
									checked
									disabled
								/>
								<ToggleControl
									label={ __(
										'Include selected block details',
										'ai-post-editor-chat'
									) }
									checked={ settings.include_selection }
									onChange={ ( value ) =>
										update( 'include_selection', value )
									}
								/>
								<ToggleControl
									label={ __(
										'Display quick actions',
										'ai-post-editor-chat'
									) }
									checked={ settings.display_quick_actions }
									onChange={ ( value ) =>
										update( 'display_quick_actions', value )
									}
								/>
								<ToggleControl
									label={ __(
										'Allow Authors to use AI Editor',
										'ai-post-editor-chat'
									) }
									checked={ settings.allow_authors }
									onChange={ ( value ) =>
										update( 'allow_authors', value )
									}
								/>
								<TextControl
									label={ __(
										'Chat history messages sent',
										'ai-post-editor-chat'
									) }
									type="number"
									min="0"
									max="30"
									value={ settings.history_message_limit }
									onChange={ ( value ) =>
										update(
											'history_message_limit',
											Number( value )
										)
									}
								/>
								<TextControl
									label={ __(
										'Prompt character limit',
										'ai-post-editor-chat'
									) }
									type="number"
									value={ settings.prompt_character_limit }
									onChange={ ( value ) =>
										update(
											'prompt_character_limit',
											Number( value )
										)
									}
								/>
								<TextControl
									label={ __(
										'Post body character limit',
										'ai-post-editor-chat'
									) }
									type="number"
									value={ settings.body_character_limit }
									onChange={ ( value ) =>
										update(
											'body_character_limit',
											Number( value )
										)
									}
								/>
							</section>
						) }
						{ tab.name === 'privacy' && (
							<section className="aipec-settings-card">
								<Notice
									status="warning"
									isDismissible={ false }
								>
									{ __(
										'The current unsaved post and recent chat are transferred to the selected provider. API keys stay on the server. Submitted post bodies are not stored in chat history.',
										'ai-post-editor-chat'
									) }
								</Notice>
								<ToggleControl
									label={ __(
										'Require editors to acknowledge AI data transfer',
										'ai-post-editor-chat'
									) }
									checked={
										settings.require_privacy_acknowledgement
									}
									onChange={ ( value ) =>
										update(
											'require_privacy_acknowledgement',
											value
										)
									}
								/>
								<TextControl
									label={ __(
										'OpenAI privacy URL',
										'ai-post-editor-chat'
									) }
									type="url"
									value={
										settings.provider_privacy_urls.openai
									}
									onChange={ ( value ) =>
										update( 'provider_privacy_urls', {
											...settings.provider_privacy_urls,
											openai: value,
										} )
									}
								/>
								<TextControl
									label={ __(
										'Anthropic privacy URL',
										'ai-post-editor-chat'
									) }
									type="url"
									value={
										settings.provider_privacy_urls.anthropic
									}
									onChange={ ( value ) =>
										update( 'provider_privacy_urls', {
											...settings.provider_privacy_urls,
											anthropic: value,
										} )
									}
								/>
								<SelectControl
									label={ __(
										'Chat history retention',
										'ai-post-editor-chat'
									) }
									value={ String(
										settings.history_retention_days
									) }
									options={ [
										{
											label: __(
												'Session only',
												'ai-post-editor-chat'
											),
											value: '0',
										},
										{
											label: __(
												'7 days',
												'ai-post-editor-chat'
											),
											value: '7',
										},
										{
											label: __(
												'30 days',
												'ai-post-editor-chat'
											),
											value: '30',
										},
										{
											label: __(
												'90 days',
												'ai-post-editor-chat'
											),
											value: '90',
										},
										{
											label: __(
												'Indefinite',
												'ai-post-editor-chat'
											),
											value: '-1',
										},
									] }
									onChange={ ( value ) =>
										update(
											'history_retention_days',
											Number( value )
										)
									}
								/>
								<ToggleControl
									label={ __(
										'Store usage metrics',
										'ai-post-editor-chat'
									) }
									checked={ settings.store_usage_metrics }
									onChange={ ( value ) =>
										update( 'store_usage_metrics', value )
									}
								/>
								<ToggleControl
									label={ __(
										'Delete all plugin data on uninstall',
										'ai-post-editor-chat'
									) }
									checked={
										settings.delete_data_on_uninstall
									}
									onChange={ ( value ) =>
										update(
											'delete_data_on_uninstall',
											value
										)
									}
								/>
								<TextControl
									label={ __(
										'Type DELETE ALL AI CHAT HISTORY to confirm',
										'ai-post-editor-chat'
									) }
									value={ deleteConfirmation }
									onChange={ setDeleteConfirmation }
								/>
								<Button
									variant="secondary"
									isDestructive
									onClick={ deleteHistory }
									disabled={
										deleteConfirmation !==
										'DELETE ALL AI CHAT HISTORY'
									}
								>
									{ __(
										'Delete all chat history',
										'ai-post-editor-chat'
									) }
								</Button>
							</section>
						) }
						{ tab.name === 'advanced' && (
							<section className="aipec-settings-card">
								<TextControl
									label={ __(
										'HTTP timeout (seconds)',
										'ai-post-editor-chat'
									) }
									type="number"
									min="15"
									max="180"
									value={ settings.http_timeout }
									onChange={ ( value ) =>
										update(
											'http_timeout',
											Number( value )
										)
									}
								/>
								<TextControl
									label={ __(
										'Retry count',
										'ai-post-editor-chat'
									) }
									type="number"
									min="0"
									max="2"
									value={ settings.retry_count }
									onChange={ ( value ) =>
										update( 'retry_count', Number( value ) )
									}
								/>
								<TextControl
									label={ __(
										'Requests per minute per user',
										'ai-post-editor-chat'
									) }
									type="number"
									min="1"
									max="60"
									value={ settings.requests_per_minute }
									onChange={ ( value ) =>
										update(
											'requests_per_minute',
											Number( value )
										)
									}
								/>
								<TextControl
									label={ __(
										'Daily request limit (0 disables)',
										'ai-post-editor-chat'
									) }
									type="number"
									min="0"
									value={ settings.daily_request_limit }
									onChange={ ( value ) =>
										update(
											'daily_request_limit',
											Number( value )
										)
									}
								/>
								<TextControl
									label={ __(
										'Daily token budget (0 disables)',
										'ai-post-editor-chat'
									) }
									type="number"
									min="0"
									value={ settings.daily_token_budget }
									onChange={ ( value ) =>
										update(
											'daily_token_budget',
											Number( value )
										)
									}
								/>
								<ToggleControl
									label={ __(
										'Metadata-only debug logging',
										'ai-post-editor-chat'
									) }
									checked={ settings.debug_logging }
									onChange={ ( value ) =>
										update( 'debug_logging', value )
									}
								/>
								<Button
									variant="secondary"
									onClick={ downloadDiagnostics }
								>
									{ __(
										'Download redacted diagnostics',
										'ai-post-editor-chat'
									) }
								</Button>
							</section>
						) }
					</div>
				) }
			</TabPanel>
			<div className="aipec-settings-save">
				<Button variant="primary" onClick={ save } disabled={ saving }>
					{ saving ? (
						<Spinner />
					) : (
						__( 'Save settings', 'ai-post-editor-chat' )
					) }
				</Button>
			</div>
		</div>
	);
}

const root = document.getElementById( 'aipec-settings-root' );
if ( root ) {
	createRoot( root ).render( <SettingsApp /> );
}
