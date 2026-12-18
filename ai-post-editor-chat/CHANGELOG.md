# Changelog

All notable changes will be documented here. The project follows semantic versioning.

## [Unreleased]

- Project retired and repository archived.
- Use MCP solutions directly from your AI agent instead of this plugin.
- No further maintenance, security updates, or releases are planned.

## [1.2.2] - 2026-12-18

### Changed
- Updated build dependencies: `@wordpress/scripts` 38.x, TypeScript 7.x.

## [1.1.1] - 2026-08-26

- Fixed image generation for `gpt-image-1`: removed the unsupported `response_format` parameter that caused the provider to reject requests.
- Image generation now sends the current post body as context alongside the image prompt so the LLM can generate contextually relevant images.

## [1.1.0] - 2026-08-26

- Preserved the active editor chat state, history, and proposal when switching between sidebar and expanded views.
- Disabled view switching while a provider request is active so an in-flight response cannot be lost.
- Added an administrator-only direct link from the editor sidebar to plugin settings.
- Reduced the expanded modal header height to reserve more space for the conversation.
- Added opt-in, image-only OpenAI GPT Image generation with a capability check, Media Library attachment creation, and Image block insertion.

## [1.0.0] - 2026-08-26

- Added installable WordPress plugin bootstrap and idempotent database migration.
- Added custom capability, role defaults, private chat history, retention cleanup, and uninstall controls.
- Added encrypted API key storage with configuration-constant precedence.
- Added OpenAI and Anthropic adapters behind a provider registry/router.
- Added strict structured response, edit policy, snapshot, rate limit, and generated-content validation.
- Added Gutenberg sidebar with current unsaved snapshots, review/apply/discard, stale protection, Stop, and Undo.
- Added React settings interface, model discovery, connection testing, usage endpoint, documentation, and initial PHP tests.
- Added per-user, configuration-versioned data-transfer acknowledgement and provider privacy links.
- Added persistent proposal applied/discarded status, stale-proposal retry, redacted diagnostics, and release packaging.
