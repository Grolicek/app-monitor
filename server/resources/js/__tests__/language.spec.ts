import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { useTransport } from '@/api/client';
import LanguageList from '@/components/settings/LanguageList.vue';
import LanguageMenu from '@/components/layout/LanguageMenu.vue';
import { useNotice } from '@/composables/useNotice';
import { forgetUser, loadSession, useSession } from '@/composables/useSession';
import { i18n } from '@/i18n';
import { bestLanguage, LANGUAGES, type Language } from '@/i18n/languages';
import { pluralForms, pluralRule } from '@/i18n/plural';
import { answer } from '@/mocks/server';
import LanguagePage from '@/pages/account/LanguagePage.vue';
import { mountAt } from './setup';

const calls: { call: string; body: string }[] = [];
const FEW = LANGUAGES.filter(({ code }) => ['en', 'sk'].includes(code));
const PATIENCE = { timeout: 3000 };
const { notices } = useNotice();
let isRefused = false;
const rowOf = (wrapper: { findAll: (selector: string) => { text: () => string }[] }, name: string) =>
    wrapper.findAll('button').find((button) => button.text().includes(name)) as unknown as {
        trigger: (event: string) => Promise<void>;
        attributes: (name: string) => string | undefined;
    };

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

beforeEach(async () => {
    calls.length = 0;
    isRefused = false;
    localStorage.clear();
    useTransport((url, init) => {
        calls.push({ call: `${init.method ?? 'GET'} ${url}`, body: String(init.body ?? '') });

        return Promise.resolve(
            isRefused && init.method === 'PUT'
                ? new Response('{}', { status: 500 })
                : answer('broken', new URL(url, 'http://localhost'), init),
        );
    });
    await loadSession();
});

describe('the language page', () => {
    it('changes the language at once and keeps it in the account', async () => {
        const { wrapper } = await mountAt(LanguagePage);
        expect(rowOf(wrapper, 'English').attributes('aria-current')).toBe('true');
        expect(wrapper.text()).toContain('Slovak');

        await rowOf(wrapper, 'Slovenčina').trigger('click');
        await vi.waitFor(() => expect(wrapper.text()).toContain('Angličtina'), PATIENCE);

        const sent = calls.find(({ call }) => call === 'PUT /user/profile-information');
        expect(JSON.parse(sent?.body ?? '{}')).toMatchObject({ email: 'demo@example.com', locale: 'sk' });
        expect(document.documentElement.lang).toBe('sk');
        expect(useSession().user.value?.locale).toBe('sk');
        wrapper.unmount();
    });

    it('stays in the present language when the server refuses', async () => {
        isRefused = true;
        const { wrapper } = await mountAt(LanguagePage);
        await rowOf(wrapper, 'Slovenčina').trigger('click');
        await vi.waitFor(() => expect(notices.value.at(-1)?.tone).toBe('problem'), PATIENCE);

        expect(i18n.global.locale.value).toBe('en');
        expect(rowOf(wrapper, 'English').attributes('aria-current')).toBe('true');
        wrapper.unmount();
    });

    it('offers a search once the list is long', async () => {
        const many: Language[] = ['de', 'fr', 'it', 'es', 'pl', 'hu', 'nl'].map((code) => ({
            code: code as Language['code'],
            name: new Intl.DisplayNames([code], { type: 'language' }).of(code) ?? code,
            format: code,
            readers: [],
        }));
        const short = await mountAt(LanguageList, { props: { current: 'en', pending: null } });
        expect(short.wrapper.find('input').exists()).toBe(false);
        short.wrapper.unmount();

        const { wrapper } = await mountAt(LanguageList, {
            props: { current: 'en', pending: null, languages: [...FEW, ...many] },
        });
        await wrapper.get('input').setValue('german');
        await new Promise((resolve) => setTimeout(resolve, 350));
        expect(wrapper.findAll('button').map((button) => button.text())).toHaveLength(1);
        expect(wrapper.text()).toContain('Deutsch');
        wrapper.unmount();
    });
});

describe('the language of a guest', () => {
    it('is chosen from a menu and kept in the browser', async () => {
        forgetUser();
        const { wrapper } = await mountAt(LanguageMenu);
        const trigger = wrapper.get('button');
        expect(trigger.attributes('aria-label')).toBe('Language: English');

        await trigger.trigger('keydown', { key: 'Enter' });
        await settle();
        const entries = [...document.querySelectorAll<HTMLElement>('[role="menuitem"]')];
        const slovak = entries.find((entry) => entry.textContent.includes('Slovenčina'));
        expect(entries).toHaveLength(LANGUAGES.length);
        expect(slovak?.textContent).toContain('Slovak');
        slovak?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        await vi.waitFor(() => expect(localStorage.getItem('locale')).toBe('sk'), PATIENCE);
        expect(calls.some(({ call }) => call.startsWith('PUT'))).toBe(false);
        wrapper.unmount();
    });

    it.each([
        [['sk-SK'], 'sk'],
        [['de-DE', 'en-US', 'sk'], 'en'],
        [['cs-CZ', 'en'], 'sk'],
        [['de'], undefined],
    ])('starts from the browser with %j', (wanted, found) => {
        expect(bestLanguage(wanted, FEW)?.code).toBe(found);
    });
});

describe('the plural forms', () => {
    it('come from the language itself', () => {
        expect(pluralForms('en')).toEqual(['one', 'other']);
        expect(pluralForms('sk')).toEqual(['one', 'few', 'other']);
        expect(pluralForms('pl')).toEqual(['one', 'few', 'many']);
        expect(pluralForms('ja')).toEqual(['other']);
        expect([1, 3, 5, 22].map((amount) => pluralRule('pl')(amount, 3))).toEqual([0, 1, 2, 1]);
        expect([1, 2, 5, 1.5].map((amount) => pluralRule('sk')(amount, 3))).toEqual([0, 1, 2, 2]);
    });
});
