import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const REPOSITORY = new URL('../', import.meta.url);
const RELEASE = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-[0-9A-Za-z.-]+)?$/;

function notesOf(version) {
    const changelog = readFileSync(new URL('CHANGELOG.md', REPOSITORY), 'utf8').replaceAll('\r\n', '\n');
    const section = changelog.split(/^## /m).find((part) => part.split('\n', 1)[0].trim() === version);

    return section?.split('\n').slice(1).join('\n').trim() ?? '';
}

function tagsOf(version) {
    const [, major, minor, , preRelease] = RELEASE.exec(version);

    return preRelease === undefined ? [version, `${major}.${minor}`, major, 'stable'] : [version];
}

const version = (process.argv[2] ?? '').replace(/^v/, '');

if (!RELEASE.test(version)) {
    console.error('Name a version such as v1.2.3');
    process.exit(1);
}

const notes = notesOf(version);

if (notes === '') {
    console.error(`CHANGELOG.md has no section for ${version}`);
    process.exit(1);
}

const release = { version, notes, publishedAt: new Date().toISOString() };
writeFileSync(fileURLToPath(new URL('release.json', REPOSITORY)), `${JSON.stringify(release, null, 4)}\n`);
console.log(`version=${version}`);
console.log(`created=${release.publishedAt}`);
console.log(`tags=${tagsOf(version).join(' ')}`);
