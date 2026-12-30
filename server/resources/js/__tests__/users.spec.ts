import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import { shortcutsOf, useHotkeys, useShortcutSetting } from '@/composables/useHotkeys';
import { useLeaveQuestion } from '@/composables/useLeaveGuard';
import { loadSession } from '@/composables/useSession';
import { answer } from '@/mocks/server';
import UserPage from '@/pages/users/UserPage.vue';
import UsersPage from '@/pages/users/UsersPage.vue';
import { mountAt } from './setup';

const calls: { call: string; body: string }[] = [];

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

async function openPeter(section: string): Promise<VueWrapper> {
    const { wrapper } = await mountAt(UserPage, { path: `/acme/users/2/${section}` });
    await settle();

    return wrapper;
}

async function choose(wrapper: VueWrapper, label: string): Promise<void> {
    const found = wrapper.findAll('label').find((entry) => entry.text() === label);
    (found?.element as HTMLLabelElement).click();
    await settle();
}

async function save(wrapper: VueWrapper): Promise<Record<string, unknown>> {
    await wrapper.get('form').trigger('submit');
    await settle();

    return JSON.parse(calls.find((entry) => /^(PATCH|POST)/.test(entry.call))?.body ?? '{}') as Record<string, unknown>;
}

beforeEach(async () => {
    calls.length = 0;
    useTransport((url, init) => {
        calls.push({ call: `${init.method ?? 'GET'} ${url}`, body: String(init.body ?? '') });

        return Promise.resolve(answer('broken', new URL(url, 'http://localhost'), init));
    });
    await loadSession();
});

describe('the users', () => {
    it('show where each account comes from and filter by it', async () => {
        const { wrapper } = await mountAt(UsersPage);
        await settle();

        expect(wrapper.findAll('tbody tr')[1]?.text()).toMatch(/Peter Novák.*Directory.*Member.*Shop.*Critical only/s);
        await wrapper
            .findAll('[role="group"] button')
            .find((button) => button.text().startsWith('Single sign on'))
            ?.trigger('click');
        expect(wrapper.findAll('tbody tr').map((row) => row.get('a').text())).toEqual(['Lucia Bieliková']);
        wrapper.unmount();
    });

    it('drop emails about projects that someone may not see', async () => {
        const wrapper = await openPeter('access');
        await choose(wrapper, 'Shop');
        await choose(wrapper, 'Billing');
        const sent = await save(wrapper);

        expect(sent.projectIds).toEqual([2]);
        expect(sent.notifications).toMatchObject({ isEnabled: true, projectIds: [] });
        wrapper.unmount();
    });

    it('give an owner every project', async () => {
        const wrapper = await openPeter('access');
        await choose(wrapper, 'Owner');
        expect(wrapper.text()).not.toContain('Which projects can they see?');

        expect(await save(wrapper)).toMatchObject({ role: 'owner', projectIds: null });
        wrapper.unmount();
    });

    it('can be switched from the directory to a local password', async () => {
        const wrapper = await openPeter('security');
        await choose(wrapper, 'Local');
        expect(wrapper.text()).toContain('the person gets a link to choose a password');

        expect(await save(wrapper)).toEqual({ source: 'local', username: null, isAdministrator: false });
        wrapper.unmount();
    });

    it('ask before unsaved changes are lost', async () => {
        const { wrapper, router } = await mountAt(UserPage, { path: '/acme/users/2/access' });
        await settle();
        await choose(wrapper, 'Viewer');
        const { waiting, answer: reply } = useLeaveQuestion();
        const leaving = router.push('/acme/problems');
        await settle();
        expect(waiting.value).not.toBeNull();
        reply(false);
        await leaving;
        expect(router.currentRoute.value.path).toBe('/acme/users/2/access');
        wrapper.unmount();
    });
});

describe('the list of shortcuts', () => {
    it('holds only what works on the open page', async () => {
        const Page = defineComponent({
            setup() {
                useHotkeys(() => ({ j: { text: 'next', run: () => undefined } }));

                return () => h('div');
            },
        });
        const { wrapper } = await mountAt(Page);
        expect(shortcutsOf('page')).toEqual([{ keys: ['j'], text: 'next' }]);

        useShortcutSetting().choose(false);
        expect(shortcutsOf('page')).toEqual([]);
        useShortcutSetting().choose(true);
        wrapper.unmount();
        expect(shortcutsOf('page')).toEqual([]);
    });
});
