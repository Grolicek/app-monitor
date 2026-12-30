import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import { isPageFailing } from '@/composables/usePageFailure';
import { loadSession } from '@/composables/useSession';
import { answer } from '@/mocks/server';
import UsersPage from '@/pages/users/UsersPage.vue';
import { mountAt } from './setup';

let isBroken = false;

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

beforeEach(async () => {
    isBroken = false;
    useTransport((url, init) =>
        Promise.resolve(
            isBroken && url.includes('/members')
                ? new Response('{}', { status: 500 })
                : answer('broken', new URL(url, 'http://localhost'), init),
        ),
    );
    await loadSession();
});

describe('a page whose content cannot be loaded', () => {
    it('shows one message in its place and comes back after another try', async () => {
        isBroken = true;
        const { wrapper } = await mountAt(UsersPage);
        await settle();
        expect(wrapper.findAll('h1').map((title) => title.text())).toEqual(['This could not be loaded']);
        expect(isPageFailing.value).toBe(true);

        await wrapper.get('[role="alert"] button').trigger('click');
        await settle();
        expect(wrapper.get('[role="alert"] button').text()).toContain('Still not working');

        isBroken = false;
        await wrapper.get('[role="alert"] button').trigger('click');
        await settle();
        expect(wrapper.get('h1').text()).toBe('Users');
        expect(wrapper.findAll('tbody tr')).toHaveLength(7);
        expect(isPageFailing.value).toBe(false);
        wrapper.unmount();
    });
});
