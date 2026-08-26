# WordPress.org submission guide

## Before submitting

1. Confirm that `alexandrurada` in `readme.txt` is the correct WordPress.org username. Replace it if needed.
2. Create or sign in to the maintainer's WordPress.org account and enable two-factor authentication.
3. Review the plugin name and slug. The prepared slug is `ai-post-editor-chat`; WordPress.org makes the final decision.
4. Install the release ZIP on a clean supported WordPress site and test activation, settings, consent, chat, apply, discard, undo, deactivation, reactivation, and uninstall preferences.
5. Run the official Plugin Check plugin and resolve every error. Record any environment-specific warnings in the release checklist.
6. Re-read the privacy disclosure and the current OpenAI and Anthropic terms before submission.

## Submit

Submit `releases/ai-post-editor-chat-1.0.0.zip` at <https://wordpress.org/plugins/developers/add/>. Use the description from `ai-post-editor-chat/readme.txt`. A human review and slug approval are required; inclusion cannot be automated or guaranteed by this repository.

## After approval

WordPress.org provides an SVN repository. Copy the installable plugin files into `trunk/` and `tags/1.0.0/`, and copy the contents of `wordpress-org-assets/`—excluding `*-source.png` and its README—into SVN `assets/`. Commit source and assets, then verify the public directory page and install from a fresh WordPress site.

The release helper also creates a ready-to-copy SVN tree under `releases/wordpress-org-svn/`.

## Public source launch

Create a public repository from `ai-post-editor-chat/`, enable branch protection and the included CI workflow, add the private vulnerability-reporting contact in `SECURITY.md`, then create a signed `v1.0.0` tag and attach the ZIP plus checksums. Remote repository creation requires the maintainer's chosen hosting account and is intentionally not hard-coded here.
