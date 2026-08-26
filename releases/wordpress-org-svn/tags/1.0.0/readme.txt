=== AI Post Editor Chat ===
Contributors: alexandrurada
Tags: ai, gutenberg, writing, editor, openai
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A safe, provider-neutral AI writing assistant in the Gutenberg post and page editor.

== Description ==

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

= Where can I get the complete source code? =

The preferred-form PHP, JavaScript, styles, tests, build configuration, and contributor documentation for version 1.0.0 are available at https://ai-post-editor-chat.admin440955.chatgpt.site/downloads/ai-post-editor-chat-1.0.0-source.zip.

== Privacy ==

When an editor sends a request, the current unsaved title, complete body, selected-block details, the prompt, and recent visible chat are transferred to the selected AI provider. If configured failover is enabled after a transient error, the same data may be transferred to the secondary provider. Review the provider's terms and do not submit content you are not permitted to share.

API requests originate from WordPress/PHP. Keys are never sent to editor JavaScript. OpenAI requests set `store: false`. This plugin does not load remote scripts, fonts, tracking pixels, or analytics.

Each editor must acknowledge the active provider configuration before the first request. Administrators can manage provider privacy-policy links and require a new acknowledgement whenever that configuration changes.

== Changelog ==

= 1.0.0 =

* First stable release with provider-neutral OpenAI and Anthropic support, private history, consent-gated data transfer, structured block edits, strict validation, review/apply/discard, stale protection, and Undo.

== Upgrade Notice ==

= 1.0.0 =

First stable release. Back up your site and test provider/model compatibility on staging before enabling it for editors.
