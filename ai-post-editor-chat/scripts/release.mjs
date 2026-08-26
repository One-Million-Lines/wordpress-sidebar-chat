#!/usr/bin/env node

import { readFile, writeFile } from 'node:fs/promises';
import { spawnSync } from 'node:child_process';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const pluginDir = path.resolve(scriptDir, '..');

const args = process.argv.slice(2);
const bumps = new Set(['patch', 'minor', 'major']);

let bumpType = null;
let releaseDir = null;

for (let i = 0; i < args.length; i += 1) {
	const arg = args[i];

	if (bumps.has(arg)) {
		if (bumpType) {
			fail('Only one version bump is allowed.');
		}
		bumpType = arg;
		continue;
	}

	if (arg === '--release-dir') {
		releaseDir = args[i + 1];
		i += 1;
		if (!releaseDir) {
			fail('Missing value for --release-dir.');
		}
		continue;
	}

	if (arg === '--help' || arg === '-h') {
		printHelp();
		process.exit(0);
	}

	fail(`Unknown argument: ${arg}`);
}

if (bumpType) {
	const currentVersion = await readCurrentVersion();
	const nextVersion = bumpVersion(currentVersion, bumpType);

	await updateVersions(currentVersion, nextVersion);
	console.log(`Bumped ${currentVersion} -> ${nextVersion}`);
}

run('npm', ['run', 'build']);
run('bash', ['scripts/build-release.sh', ...(releaseDir ? [releaseDir] : [])]);

async function readCurrentVersion() {
	const packageJson = await readJson('package.json');
	const pluginPhp = await readText('ai-post-editor-chat.php');
	const pluginMatch = pluginPhp.match(/define\( 'AIPEC_VERSION', '([^']+)' \);/);

	if (!pluginMatch) {
		fail('Unable to find AIPEC_VERSION in ai-post-editor-chat.php.');
	}

	if (packageJson.version !== pluginMatch[1]) {
		fail(`Version mismatch: package.json has ${packageJson.version}, AIPEC_VERSION has ${pluginMatch[1]}.`);
	}

	if (!/^\d+\.\d+\.\d+$/.test(packageJson.version)) {
		fail(`Expected a numeric semver version, got ${packageJson.version}.`);
	}

	return packageJson.version;
}

function bumpVersion(version, type) {
	const parts = version.split('.').map((part) => Number.parseInt(part, 10));

	if (type === 'major') {
		return `${parts[0] + 1}.0.0`;
	}

	if (type === 'minor') {
		return `${parts[0]}.${parts[1] + 1}.0`;
	}

	return `${parts[0]}.${parts[1]}.${parts[2] + 1}`;
}

async function updateVersions(currentVersion, nextVersion) {
	await updateJsonVersion('package.json', nextVersion);
	await updateJsonVersion('package-lock.json', nextVersion);

	await replaceInFile('ai-post-editor-chat.php', [
		[/^ \* Version:\s+.+$/m, ` * Version:           ${nextVersion}`],
		[/define\( 'AIPEC_VERSION', '[^']+' \);/, `define( 'AIPEC_VERSION', '${nextVersion}' );`],
	]);

	await replaceInFile('readme.txt', [
		[/^Stable tag: .+$/m, `Stable tag: ${nextVersion}`],
		[
			/for version \d+\.\d+\.\d+ are available at https:\/\/ai-post-editor-chat\.admin440955\.chatgpt\.site\/downloads\/ai-post-editor-chat-\d+\.\d+\.\d+-source\.zip\./,
			`for version ${nextVersion} are available at https://ai-post-editor-chat.admin440955.chatgpt.site/downloads/ai-post-editor-chat-${nextVersion}-source.zip.`,
		],
	]);

	await replaceInFile('README.md', [
		[/Version `[^`]+` is the current stable release\./, `Version \`${nextVersion}\` is the current stable release.`],
		[/Version \d+\.\d+\.\d+ implements/, `Version ${nextVersion} implements`],
	]);

	await replaceInFile('languages/ai-post-editor-chat.pot', [
		[/Project-Id-Version: AI Post Editor Chat [^\\]+\\n/, `Project-Id-Version: AI Post Editor Chat ${nextVersion}\\n`],
	]);
}

async function updateJsonVersion(relativePath, nextVersion) {
	const filePath = path.join(pluginDir, relativePath);
	const contents = await readFile(filePath, 'utf8');
	const data = JSON.parse(contents);

	data.version = nextVersion;
	if (data.packages?.['']) {
		data.packages[''].version = nextVersion;
	}

	await writeFile(filePath, `${JSON.stringify(data, null, 2)}\n`);
}

async function replaceInFile(relativePath, replacements) {
	let contents = await readText(relativePath);

	for (const [pattern, replacement] of replacements) {
		if (!pattern.test(contents)) {
			fail(`Unable to update ${relativePath}; pattern not found: ${pattern}`);
		}
		contents = contents.replace(pattern, replacement);
	}

	await writeFile(path.join(pluginDir, relativePath), contents);
}

async function readText(relativePath) {
	return readFile(path.join(pluginDir, relativePath), 'utf8');
}

async function readJson(relativePath) {
	return JSON.parse(await readText(relativePath));
}

function run(command, commandArgs) {
	const result = spawnSync(command, commandArgs, {
		cwd: pluginDir,
		stdio: 'inherit',
	});

	if (result.status !== 0) {
		process.exit(result.status ?? 1);
	}
}

function printHelp() {
	console.log(`Usage:
  npm run release
  npm run release -- patch
  npm run release -- minor
  npm run release -- major
  npm run release -- patch --release-dir ../releases`);
}

function fail(message) {
	console.error(message);
	process.exit(1);
}
