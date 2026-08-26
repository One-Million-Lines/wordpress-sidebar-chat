# Release checklist

## Automated

- [ ] `npm ci && npm run build && npm run lint:js && npm run lint:css`
- [ ] `composer install && composer lint && composer test`
- [ ] `npm audit --omit=dev` reports no production dependencies or vulnerabilities
- [ ] Translation template regenerated
- [ ] Release ZIP rebuilt and SHA-256/SHA-512 checksums verified
- [ ] ZIP contains one top-level `ai-post-editor-chat/` directory and no development dependencies

## WordPress verification

- [ ] Clean installs on WordPress 6.8, 7.0, and 7.1 with PHP 8.1+
- [ ] Network activation/deactivation smoke test on multisite
- [ ] Official Plugin Check has no errors
- [ ] Administrator can configure each provider without exposing a key
- [ ] First-use acknowledgement blocks network requests until accepted
- [ ] Complete current unsaved post reaches the selected provider without silent truncation
- [ ] Review, stale retry, apply, discard, Stop, and conflict-safe Undo work
- [ ] Chat history remains private to user/post; retention and deletion work
- [ ] Plugin never saves, publishes, schedules, or loads remote admin assets
- [ ] Uninstall preference behaves as described

## Marketplace and public source

- [ ] WordPress.org contributor username, public repository URL, support URL, and private security contact finalized
- [ ] `readme.txt`, screenshots, banner, icon, privacy text, and changelog reviewed
- [ ] Signed source tag and release notes published
- [ ] Fresh install from the published ZIP and WordPress.org package verified
