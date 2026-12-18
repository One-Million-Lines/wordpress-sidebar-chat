# Security policy and threat model

> [!WARNING]
> **This project is obsolete and no longer maintained.** No security reports
> can be investigated, and no security fixes will be issued. Use MCP solutions
> directly from your AI agent instead. Continued use of this plugin is at your
> own risk.

## Reporting

The project is closed and archived; vulnerability reports will not be
investigated. Do not include credentials or private data in public reports.

## Security boundaries

- **API keys:** Keys remain in PHP. `wp-config.php` constants take precedence. Database values use authenticated encryption derived from WordPress secret material. Keys, authorization headers, and raw provider bodies are excluded from REST output and logs.
- **Authorization:** Chat requires both `use_ai_post_editor_chat` and `edit_post` for the current post. Settings require `manage_options`. Thread reads/deletes require ownership plus permission to edit the associated post.
- **Provider egress:** Only fixed official OpenAI and Anthropic HTTPS hosts are accepted. Editor users cannot supply URLs or headers. Provider tools are not enabled.
- **Prompt injection:** The post is placed in a delimited, explicitly untrusted data envelope below non-overridable rules. Provider output is still treated as untrusted and validated regardless of its claims.
- **Unsafe markup:** Newly generated markup is checked for executable elements, event handlers, unsafe schemes, PHP, and new shortcodes, then filtered with a post allowlist. The browser parses, validates registered block types, serializes, and parses again before enabling apply.
- **Stale and partial edits:** The browser and server verify SHA-256 snapshot hashes. Every target and fragment is preflighted before the first editor mutation. A changed post blocks apply. Undo is allowed only while the editor matches the post-apply hash.
- **Publishing:** The plugin does not call `savePost()`, REST post updates, `wp_update_post()` for proposed content, or publish/schedule actions.
- **Logging and persistence:** Chat tables do not store submitted title/body snapshots. Debug logging is off by default and accepts an allowlist of request metadata only. Retention cleanup runs daily.

## Known residual risks

Database encryption does not protect keys after a full WordPress server compromise because the server also has the decryption material. Administrators should prefer `wp-config.php` constants and restrict file/database access. AI providers can retain/process request data according to their own policies despite client-side settings; operators must evaluate those terms.
