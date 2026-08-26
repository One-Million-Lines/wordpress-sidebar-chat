import { PluginSidebar, PluginSidebarMoreMenuItem } from '@wordpress/editor';
import { registerPlugin } from '@wordpress/plugins';
import { __ } from '@wordpress/i18n';
import Sidebar from './Sidebar';
import './style.scss';

registerPlugin( 'ai-post-editor-chat', {
	render: () => (
		<>
			<PluginSidebarMoreMenuItem
				target="ai-post-editor-chat-sidebar"
				icon="format-chat"
			>
				{ __( 'AI Editor', 'ai-post-editor-chat' ) }
			</PluginSidebarMoreMenuItem>
			<PluginSidebar
				name="ai-post-editor-chat-sidebar"
				title={ __( 'AI Editor', 'ai-post-editor-chat' ) }
				icon="format-chat"
			>
				<Sidebar />
			</PluginSidebar>
		</>
	),
} );
