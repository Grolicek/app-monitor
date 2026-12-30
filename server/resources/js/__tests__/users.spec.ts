import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import { shortcutsOf, useHotkeys, useShortcutSetting } from '@/composables/useHotkeys';
import { loadSession } from '@/composables/useSession';
import { answer } from '@/mocks/server';
import UsersPage from '@/pages/UsersPage.vue';
import { mountAt } from './setup';

const calls: { call: string; body: string }[] = [];

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

async function editPeter(wrapper: VueWrapper): Promise<HTMLElement> {
    await wrapper.get('[aria-label="Edit Peter Novák"]').trigger('click');
    await settle();

    const dialog = document.querySelector<HTMLElement>('[role="dialog"]');

    if (dialog === null) {
        throw new Error('The dialog did not open');
    }

    return dialog;
}

function press(dialog: HTMLElement, label: string): void {
    const found = [...dialog.querySelectorAll('label')].filter((entry) => entry.textContent.trim() === label);
    found[0]?.click();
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
    it('show access and personal emails, and never let people edit themselves', async () => {
        const { wrapper } = await mountAt(UsersPage);
        await settle();

        expect(wrapper.findAll('tbody tr')[1]?.text()).toMatch(/Peter Novák.*Member.*Shop.*Critical only/s);
        expect(wrapper.find('[aria-label="Edit Jana Demo"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('drop emails about projects that someone may not see', async () => {
        const { wrapper } = await mountAt(UsersPage);
        await settle();
        const dialog = await editPeter(wrapper);
        press(dialog, 'Shop');
        await settle();
        press(dialog, 'Billing');
        await settle();
        dialog.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }));
        await settle();

        const sent = JSON.parse(calls.find((entry) => entry.call.startsWith('PATCH'))?.body ?? '{}') as {
            projectIds: number[];
            notifications: { isEnabled: boolean; projectIds: number[] };
        };
        expect(sent.projectIds).toEqual([2]);
        expect(sent.notifications).toMatchObject({ isEnabled: true, projectIds: [] });
        wrapper.unmount();
    });

    it('give an owner every project', async () => {
        const { wrapper } = await mountAt(UsersPage);
        await settle();
        const dialog = await editPeter(wrapper);
        press(dialog, 'Owner');
        await settle();
        expect(dialog.textContent).not.toContain('Which projects can they see?');
        dialog.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }));
        await settle();

        expect(calls.find((entry) => entry.call.startsWith('PATCH'))?.body).toContain(
            '"role":"owner","projectIds":null',
        );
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
