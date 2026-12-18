# Contributing

AI Post Editor Chat is obsolete, closed, and no longer maintained. The
repository is archived and does not accept contributions, issues, or pull
requests. Use MCP solutions directly from your AI agent instead.

The following notes are retained only for historical reference.

1. Discuss significant product or schema changes before implementation.
2. Keep changes scoped to Gutenberg posts/pages and the normalized provider contract.
3. Never add automatic save/publish behavior, arbitrary provider URLs, provider tools, remote admin assets, or browser-visible secrets.
4. Add or update tests for validation, permissions, provider payloads, block preservation, and editor mutations.
5. Run `npm run build`, `npm run lint:js`, `npm run lint:css`, `composer lint`, and `composer test`.
6. Do not commit secrets, raw provider payloads, post fixtures containing private content, `node_modules`, or development `vendor` packages.

By contributing, you agree that your contribution is licensed under GPL-2.0-or-later.
