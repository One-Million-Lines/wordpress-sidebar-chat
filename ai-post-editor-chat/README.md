# AI Post Editor Chat

> [!WARNING]
> **AI Post Editor Chat is obsolete and no longer maintained.** This repository
> is closed and archived. It will receive no bug fixes, security updates, or new
> releases. Use MCP solutions directly from your AI agent instead.

The existing GPL-licensed plugin source remains available for reference and use
at your own risk. Version 1.2.1 implements the production editor flow described
in [`ai-post-editor-chat-specification.md`](ai-post-editor-chat-specification.md).

The plugin treats Gutenberg formatting as data. Existing-post changes use top-level block operations, while full replacement is limited to blank-post creation and explicit whole-post requests. AI changes stay unsaved until the editor uses WordPress's normal controls.

## Requirements

- WordPress 6.8 or later; WordPress 7.1 is the primary release target.
- PHP 8.1 or later.
- Node.js 20 or later for development.
- An OpenAI and/or Anthropic API key.

## Development (historical)

```sh
npm install
npm run build
npm run lint:js
npm run lint:css

composer install
composer lint
composer test
```

The build uses `@wordpress/scripts` and dependency extraction. WordPress packages, including React, are externalized and loaded from the WordPress installation. Do not commit or ship `node_modules`.

The plugin has no production Composer dependency. Its fallback PSR-4 loader makes the source tree directly installable without `vendor/`.

## Provider architecture

`ProviderRegistry` and `ProviderRouter` are the WordPress/PHP equivalent of a small LiteLLM-style abstraction. Both provider adapters consume one normalized request and return one normalized response. They use fixed official HTTPS endpoints via the WordPress HTTP API:

- OpenAI: `POST https://api.openai.com/v1/responses`
- Anthropic: `POST https://api.anthropic.com/v1/messages`

Neither adapter enables provider tools, browsing, code execution, or persistent provider conversation state.

When explicitly enabled by an administrator, the OpenAI adapter can also make a separate image-only request to the fixed Images API. It sends the image prompt and any selected post text; if no text is selected, it sends the complete post body as context. It then stores the returned PNG as a WordPress Media Library attachment and inserts an Image block into the unsaved editor state.

## Configuration

Use **Settings > AI Post Editor**, or define constants in `wp-config.php`:

```php
define( 'AIPEC_OPENAI_API_KEY', '...' );
define( 'AIPEC_ANTHROPIC_API_KEY', '...' );
```

Constants take precedence over database values. Database keys are encrypted with libsodium secretbox, or AES-256-GCM when OpenSSL is the available fallback.

## Release (historical)

Version `1.2.1` is the current stable release. Install the signed-off ZIP from the project releases, configure a provider, and review the data-transfer notice before the first request. AI output is always treated as untrusted and validated before it can change the open editor.

Run release commands from this directory:

```sh
npm run release
npm run release -- patch
npm run release -- minor
npm run release -- major
```

The no-argument command rebuilds and packages the current version. The `patch`, `minor`, and `major` variants update the plugin version in the PHP header/constant, npm package files, WordPress readme, README, and translation template before rebuilding and packaging.

See [SECURITY.md](SECURITY.md), [PRIVACY.md](PRIVACY.md), [CONTRIBUTING.md](CONTRIBUTING.md), [SUPPORT.md](SUPPORT.md), and [CHANGELOG.md](CHANGELOG.md).
