=== AI Post Editor Chat ===
Contributors: alexandrurada
Tags: ai, gutenberg, writing, editor, openai
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A safe, provider-neutral AI writing assistant in the Gutenberg post and page editor.

== Description ==

IMPORTANT: This plugin is obsolete and no longer maintained. It will receive no bug fixes, security updates, or new releases. Use MCP solutions directly from your AI agent instead. Existing users may continue to use the plugin at their own risk.

AI Post Editor Chat adds an AI Editor sidebar to the WordPress block editor. It sends the current unsaved title, complete serialized Gutenberg body, the user's request, and recent visible chat messages to an administrator-configured OpenAI or Anthropic account.

The assistant returns a conversational reply and a separate structured edit proposal. Focused edits use block-level operations so unrelated blocks and formatting remain untouched. The default mode requires review before applying. Applied edits change only the open editor state: this plugin never saves, schedules, or publishes a post.

Features:

* OpenAI Responses API and Anthropic Messages API through one provider-neutral router.
* Current unsaved editor content and selected-block context.
* Title-only, block patch, whole-draft, and no-edit responses.
* Review, apply, discard, stale-response protection, Stop, and one-step Undo.
* Private per-user, per-post chat threads with configurable retention.
* Encrypted database key storage or preferred wp-config.php constants.
* Capability, ownership, rate-limit, sanitization, and strict structured-response checks.
* Per-user acknowledgement before the first provider data transfer.
* Optional, administrator-enabled OpenAI image generation that inserts a Media Library image at the editor insertion point.
* No remote JavaScript, tracking, provider tools, automatic saving, or publishing.

== Installation ==

1. Upload the `ai-post-editor-chat` folder to `/wp-content/plugins/`, or install its release ZIP.
2. Activate **AI Post Editor Chat**.
3. Open **Settings > AI Post Editor**.
4. Enable a provider, enter a compatible model ID, and configure its API key.
5. Open a post or page in the block editor and choose **AI Editor** from the More menu.

For production, define keys in `wp-config.php`:

`define( 'AIPEC_OPENAI_API_KEY', '...' );`

`define( 'AIPEC_ANTHROPIC_API_KEY', '...' );`

Constants take precedence and are never returned to the browser.

== Frequently Asked Questions ==

= Does the plugin save or publish AI content? =

No. It only updates the open Gutenberg editor through public data-store actions. You retain control of preview, save, scheduling, and publishing.

= Is the complete post sent to the provider? =

Yes. Version 1's normal mode includes the complete current title and body. If it exceeds configured limits, the request stops before contacting the provider; content is never silently truncated.

= Where are post contents stored? =

Submitted title/body snapshots are not stored in plugin chat tables or logs. Visible prompts, replies, and optionally generated proposal data are retained according to the configured history policy.

= Does this plugin include an AI SDK? =

No. The provider-neutral router serves the LiteLLM-like role, and the adapters use WordPress's HTTP API. This keeps the runtime small and uses WordPress proxy, TLS, timeout, and transport behavior.

= Can editors generate images? =

An administrator can enable OpenAI image generation in **Settings > AI Post Editor > Providers** after configuring a supported GPT Image model. Editors then choose **Generate an image instead of editing the post** and submit an image-only prompt. The plugin sends that prompt plus selected post text, or the complete post body when no text is selected, creates a Media Library attachment, and inserts an Image block at the current insertion point. The attachment is created immediately; the post remains unsaved until the editor uses WordPress's normal save controls.

= Where can I get the complete source code? =

The preferred-form PHP, JavaScript, styles, tests, build configuration, and contributor documentation for version 1.2.1 are available at https://ai-post-editor-chat.admin440955.chatgpt.site/downloads/ai-post-editor-chat-1.2.1-source.zip.

== Privacy ==

When an editor sends an editing request, the current unsaved title, complete body, selected-block details, the prompt, and recent visible chat are transferred to the selected AI provider. Optional image requests send the image prompt and selected post text to the configured OpenAI image model, or the complete post body when no text is selected; the generated image is stored in the WordPress Media Library. If configured failover is enabled after a transient error, the same editing data may be transferred to the secondary provider. Review the provider's terms and do not submit content you are not permitted to share.

API requests originate from WordPress/PHP. Keys are never sent to editor JavaScript. OpenAI requests set `store: false`. This plugin does not load remote scripts, fonts, tracking pixels, or analytics.

Each editor must acknowledge the active provider configuration before the first request. Administrators can manage provider privacy-policy links and require a new acknowledgement whenever that configuration changes.

== Changelog ==

= 1.1.1 =

* Fix image generation for gpt-image-1: remove the unsupported `response_format` parameter that caused the API to reject requests.
* Send the current post body as context with the image prompt so the model can generate more relevant images.

= 1.1.0 =

* Preserve the active chat session and proposal when switching between the sidebar and expanded view.
* Disable view switching while an AI request is in progress, and provide a direct Settings link for administrators.
* Add opt-in, image-only OpenAI GPT Image requests that create a Media Library attachment and insert an Image block.
* Reduce the expanded editor header height to leave more room for the conversation.

= 1.0.0 =

* First stable release with provider-neutral OpenAI and Anthropic support, private history, consent-gated data transfer, structured block edits, strict validation, review/apply/discard, stale protection, and Undo.

== Upgrade Notice ==

= 1.1.1 =

Bug fix: image generation with gpt-image-1 now works correctly. Post content is now included as context for image prompts.

= 1.1.0 =

Optional OpenAI image generation creates Media Library attachments immediately. Review the new provider setting before enabling it for editors.

= 1.0.0 =

First stable release. Back up your site and test provider/model compatibility on staging before enabling it for editors.
