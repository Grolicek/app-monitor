import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { createI18n } from 'vue-i18n';
import { describe, expect, it } from 'vitest';
import en from '@/i18n/en';
import { slovakPlural } from '@/i18n/plural';
import sk from '@/i18n/sk';
import { PROBLEM_KINDS } from '@/lib/filters';
import { LIMIT_GROUPS } from '@/lib/limits';

type Tree = { [key: string]: string | Tree };

function flatten(tree: Tree, path = ''): Record<string, string> {
    return Object.entries(tree).reduce<Record<string, string>>((all, [key, value]) => {
        const name = path === '' ? key : `${path}.${key}`;

        return { ...all, ...(typeof value === 'string' ? { [name]: value } : flatten(value, name)) };
    }, {});
}

const english = flatten(en as unknown as Tree);
const slovak = flatten(sk as unknown as Tree);
const root = join(process.cwd(), 'resources/js');
const source = readdirSync(root, { recursive: true, encoding: 'utf8' })
    .filter((file) => /\.(vue|ts)$/.test(file) && !/__tests__|mocks|i18n[\\/](en|sk)/.test(file))
    .map((file) => readFileSync(join(root, file), 'utf8'))
    .join('\n');
const placeholders = (text: string): string[] => [...new Set(text.match(/\{\w+\}/g) ?? [])].sort();

describe('texts', () => {
    it('exist in both languages with the same placeholders', () => {
        expect(Object.keys(slovak)).toEqual(Object.keys(english));

        const different = Object.keys(english).filter(
            (key) =>
                !key.startsWith('count.') &&
                placeholders(english[key] ?? '').join() !== placeholders(slovak[key] ?? '').join(),
        );
        expect(different).toEqual([]);
    });

    it('cover every key used in the source', () => {
        const used = [...source.matchAll(/\b(?:t|counted)\(\s*'([a-zA-Z\d_.-]+)'/g)].map((match) => match[1] ?? '');

        expect(used.length).toBeGreaterThan(300);
        expect([...new Set(used)].filter((key) => !(key in english))).toEqual([]);
    });

    it('name every problem kind and every limit', () => {
        const expected = [
            ...PROBLEM_KINDS.map((kind) => `kind.${kind}`),
            ...LIMIT_GROUPS.flatMap((group) =>
                group.rules.flatMap((rule) => [`limits.rule.${rule.key}.title`, `limits.rule.${rule.key}.text`]),
            ),
        ];

        expect(expected.filter((key) => !(key in english))).toEqual([]);
    });

    it('give every Slovak plural its three forms', () => {
        const plurals = Object.keys(english).filter((key) => english[key]?.includes(' | '));

        expect(plurals.filter((key) => slovak[key]?.split(' | ').length !== 3)).toEqual([]);
    });

    it('choose the right Slovak form', () => {
        const { t } = createI18n({
            legacy: false,
            locale: 'sk',
            messages: { sk },
            pluralRules: { sk: slovakPlural },
        }).global;
        const problems = (n: number): string => t('count.problems', { n }, n);

        expect([1, 2, 4, 5, 0, 22].map(problems)).toEqual([
            '1 otvorený problém',
            '2 otvorené problémy',
            '4 otvorené problémy',
            '5 otvorených problémov',
            '0 otvorených problémov',
            '22 otvorených problémov',
        ]);
    });
});
