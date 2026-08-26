#!/usr/bin/env bash

set -euo pipefail

plugin_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
workspace_dir="$(cd "${plugin_dir}/.." && pwd)"
release_dir="${1:-${workspace_dir}/releases}"
version="$(sed -n "s/^define( 'AIPEC_VERSION', '\([^']*\)' );/\1/p" "${plugin_dir}/ai-post-editor-chat.php")"

if [[ -z "${version}" ]]; then
	printf 'Unable to determine plugin version.\n' >&2
	exit 1
fi

staging_dir="$(mktemp -d)"
cleanup() {
	rm -rf "${staging_dir}"
}
trap cleanup EXIT

mkdir -p "${release_dir}" "${staging_dir}/ai-post-editor-chat" "${staging_dir}/source/ai-post-editor-chat"
rsync -a --delete --exclude-from="${plugin_dir}/.distignore" "${plugin_dir}/" "${staging_dir}/ai-post-editor-chat/"
rsync -a --delete \
	--exclude='/.git' \
	--exclude='/.phpunit.cache' \
	--exclude='/node_modules' \
	--exclude='/vendor' \
	"${plugin_dir}/" "${staging_dir}/source/ai-post-editor-chat/"
rm -f "${release_dir}/ai-post-editor-chat-${version}.zip"
rm -f "${release_dir}/ai-post-editor-chat-${version}-source.zip"

(
	cd "${staging_dir}"
	zip -q -r "${release_dir}/ai-post-editor-chat-${version}.zip" ai-post-editor-chat
)
(
	cd "${staging_dir}/source"
	zip -q -r "${release_dir}/ai-post-editor-chat-${version}-source.zip" ai-post-editor-chat
)

svn_dir="${release_dir}/wordpress-org-svn"
mkdir -p "${svn_dir}/trunk" "${svn_dir}/tags/${version}" "${svn_dir}/assets"
rsync -a --delete --delete-excluded "${staging_dir}/ai-post-editor-chat/" "${svn_dir}/trunk/"
rsync -a --delete --delete-excluded "${staging_dir}/ai-post-editor-chat/" "${svn_dir}/tags/${version}/"
rsync -a --delete \
	--exclude='README.md' \
	--exclude='*-source.png' \
	"${workspace_dir}/wordpress-org-assets/" "${svn_dir}/assets/"

(
	cd "${release_dir}"
	shasum -a 256 "ai-post-editor-chat-${version}.zip" "ai-post-editor-chat-${version}-source.zip" > SHA256SUMS
	shasum -a 512 "ai-post-editor-chat-${version}.zip" "ai-post-editor-chat-${version}-source.zip" > SHA512SUMS
)

printf 'Built %s\n' "${release_dir}/ai-post-editor-chat-${version}.zip"
