import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { LANGUAGES } from '@/i18n/languages';
import { LIMIT_GROUPS } from '@/lib/limits';

type Tree = { [key: string]: string | Tree };

/** Names of the server and the text of the interface that shows the same thing. */
const SAME_WORDS: Record<string, string> = {
    'validation:email': 'field.email',
    'validation:password': 'field.password',
    'validation:current_password': 'field.currentPassword',
    'validation:code': 'field.code',
    'validation:recovery_code': 'field.recoveryCode',
    'validation:workspaceName': 'setup.workspace',
    'validation:locale': 'account.language',
    'validation:timezone': 'workspace.timezone',
    'validation:digestTime': 'workspace.digest',
    'validation:platform': 'project.platform',
    'validation:observeOnly': 'project.observe',
    'validation:isProduction': 'environment.production',
    'validation:isEscalation': 'channel.escalation',
    'validation:minimumSeverity': 'filter.severity',
    'validation:serviceId': 'check.service',
    'validation:intervalSeconds': 'check.interval',
    'validation:expectedEverySeconds': 'service.expected',
    'validation:dependsOn': 'service.needs',
    'validation:text': 'comment.label',
    'validation:userId': 'filter.owner',
    'validation:name': 'module.label',
    'fields:project': 'project.name',
    'fields:environment': 'environment.name',
    'fields:service': 'service.name',
    'fields:member': 'field.name',
    'fields:self': 'field.yourName',
    'fields:workspace': 'setup.workspace',
};

function section(locale: string, file: string, name: string): Record<string, string> {
    const source = readFileSync(join(process.cwd(), 'lang', locale, `${file}.php`), 'utf8');
    const body = new RegExp(`'${name}' => \\[\\n([\\s\\S]*?)\\n {4}\\],`).exec(source)?.[1] ?? '';

    return Object.fromEntries(
        [...body.matchAll(/^ {8}'([^']+)' => '((?:[^'\\]|\\.)*)',$/gm)].map((match) => [match[1], match[2]]),
    );
}

function read(tree: Tree, path: string): string | Tree | undefined {
    return path
        .split('.')
        .reduce<string | Tree | undefined>((node, key) => (typeof node === 'object' ? node[key] : undefined), tree);
}

const files = import.meta.glob<{ default: Tree }>('../i18n/*/index.ts', { eager: true });

describe.each(LANGUAGES.map(({ code }) => [code, files[`../i18n/${code}/index.ts`]?.default ?? {}] as [string, Tree]))(
    'the words of the server in %s',
    (locale, texts) => {
        const attributes = section(locale, 'validation', 'attributes');
        const names = section(locale, 'fields', 'name');
        const moduleFields = section(locale, 'fields', 'module');

        it('are the labels of the forms', () => {
            const different = Object.entries(SAME_WORDS).filter(([key, path]) => {
                const [file, name = ''] = key.split(':');

                return (file === 'fields' ? names : attributes)[name] !== read(texts, path);
            });

            expect(different).toEqual([]);
        });

        it('are the labels of the system settings', () => {
            const source = readFileSync(join(process.cwd(), 'lang', locale, 'fields.php'), 'utf8');
            const body = /\n {4}'system' => \[\n([\s\S]*?)\n {4}\],/.exec(source)?.[1] ?? '';
            const labels = Object.fromEntries(
                [...body.matchAll(/^ {8}'(\w+)' => \[\n([\s\S]*?)\n {8}\],/gm)].map((group) => [
                    group[1],
                    Object.fromEntries(
                        [...(group[2] ?? '').matchAll(/^ {12}'(\w+)' => '((?:[^'\\]|\\.)*)',$/gm)].map((field) => [
                            field[1],
                            field[2],
                        ]),
                    ),
                ]),
            );

            expect(labels).toEqual(read(texts, 'system.field'));
        });

        it('are the labels of modules and limits', () => {
            const single = Object.fromEntries(Object.entries(moduleFields).filter(([name]) => !name.includes('*')));
            const limits = Object.entries(attributes).filter(([name]) => name.startsWith('limits.'));

            expect(single).toEqual(read(texts, 'module.field'));
            expect(limits.length).toBeGreaterThan(15);
            const shown = Object.fromEntries(
                LIMIT_GROUPS.flatMap((group) => group.rules).flatMap((rule) =>
                    rule.fields.map((field) => [
                        `limits.${field.name}`,
                        `${String(read(texts, `limits.rule.${rule.key}.title`))}, ${String(read(texts, `limits.slot.${field.slot}`)).toLowerCase()}`,
                    ]),
                ),
            );
            expect(Object.fromEntries(limits)).toEqual(shown);
        });
    },
);
