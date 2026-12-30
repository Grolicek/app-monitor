import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import ActivityList from '@/components/problems/ActivityList.vue';
import EmailStatus from '@/components/settings/EmailStatus.vue';
import ModuleRecordForm from '@/components/settings/ModuleRecordForm.vue';
import ProfileForm from '@/components/settings/ProfileForm.vue';
import { loadSession } from '@/composables/useSession';
import { proofOf } from '@/lib/links';
import { channels, modules } from '@/mocks/fixtures';
import { answer, type MockScenario } from '@/mocks/server';
import ConfirmEmailPage from '@/pages/guest/ConfirmEmailPage.vue';
import InvitationPage from '@/pages/guest/InvitationPage.vue';
import UsersPage from '@/pages/UsersPage.vue';
import { mountAt } from './setup';

const calls: { call: string; body: string }[] = [];

async function play(scenario: MockScenario, status?: number): Promise<void> {
    calls.length = 0;
    useTransport((url, init) => {
        const method = init.method ?? 'GET';
        calls.push({ call: `${method} ${url}`, body: String(init.body ?? '') });
        const isRefused = status !== undefined && method === 'POST';

        return Promise.resolve(
            isRefused ? new Response('{}', { status }) : answer(scenario, new URL(url, 'http://localhost'), init),
        );
    });
    await loadSession();
}

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

async function chooseFor(wrapper: VueWrapper, menu: string, entry: string): Promise<void> {
    await wrapper.get(`[aria-label="${menu}"]`).trigger('keydown', { key: 'Enter' });
    await settle();
    const found = [...document.querySelectorAll<HTMLElement>('[role="menuitem"]')].find((item) =>
        item.textContent?.includes(entry),
    );
    found?.click();
}

const made = (call: string): string | undefined => calls.find((entry) => entry.call === call)?.body;

beforeEach(() => play('broken'));

describe('the address of an account', () => {
    it('stays until the new one is confirmed', async () => {
        await play('pending');
        const { wrapper } = await mountAt(EmailStatus);

        expect(wrapper.text()).toContain('Confirm jana@example.com');
        expect(wrapper.text()).toContain('Until then you sign in with demo@example.com');
        const [again, cancel] = wrapper.findAll('button');
        await again?.trigger('click');
        await settle();
        await cancel?.trigger('click');
        await settle();
        expect(made('POST /api/v1/email-confirmation/mail')).toBeDefined();
        expect(made('DELETE /api/v1/email-confirmation')).toBeDefined();
        wrapper.unmount();
    });

    it('asks for the password and shows the active address again', async () => {
        const { wrapper } = await mountAt(ProfileForm);
        const email = wrapper.get<HTMLInputElement>('input[type="email"]');
        await email.setValue('Demo@Example.com');
        expect(wrapper.find('input[type="password"]').exists()).toBe(false);
        await email.setValue('new@example.com');
        await wrapper.get('input[type="password"]').setValue('secret');
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(made('PUT /user/profile-information')).toContain('"current_password":"secret"');
        expect(email.element.value).toBe('demo@example.com');
        wrapper.unmount();
    });

    it('cannot be changed while the server cannot send mail', async () => {
        await play('nomail');
        const { wrapper } = await mountAt(ProfileForm);

        expect(wrapper.get('input[type="email"]').attributes('readonly')).toBeDefined();
        expect(wrapper.text()).toContain('It can be changed after mail is set up');
        wrapper.unmount();
    });

    it('is confirmed by a press and not by opening the page', async () => {
        const path = '/acme/here?address=a1&expires=5&signature=b2&utm=x';
        const { wrapper } = await mountAt(ConfirmEmailPage, { path });
        await settle();
        expect(calls.some(({ call }) => call.startsWith('POST'))).toBe(false);
        await wrapper.get('button').trigger('click');
        await settle();

        expect(made('POST /api/v1/email-confirmation?address=a1&expires=5&signature=b2')).toBeDefined();
        wrapper.unmount();
    });

    it('explains a link that does not work', async () => {
        await play('broken', 410);
        const { wrapper } = await mountAt(ConfirmEmailPage);
        await wrapper.get('button').trigger('click');
        await settle();

        expect(wrapper.get('h1').text()).toBe('This link does not work');
        wrapper.unmount();
    });
});

describe('an invitation', () => {
    async function open(scenario: MockScenario, id: string) {
        await play(scenario);
        const mounted = await mountAt(InvitationPage, {
            path: `/acme/invitation/${id}?expires=5&mailed=c3&signature=b2`,
        });
        await settle();

        return mounted;
    }

    it('lets a new person choose a password', async () => {
        const { wrapper } = await open('guest', '3');
        expect(wrapper.find('input[type="password"]').exists()).toBe(true);
        expect(calls.some(({ call }) => call.endsWith('/invitations/3?expires=5&mailed=c3&signature=b2'))).toBe(true);
        wrapper.unmount();
    });

    it('sends a guest with an account to the sign in and back', async () => {
        const { wrapper } = await open('guest', '4');
        expect(wrapper.find('form').exists()).toBe(false);
        expect(decodeURIComponent(wrapper.get('a').attributes('href') ?? '')).toContain('next=/acme/invitation/4');
        wrapper.unmount();
    });

    it('is accepted by the signed in person with one press', async () => {
        const { wrapper } = await open('broken', '4');
        await wrapper.get('button').trigger('click');
        await settle();
        expect(made('POST /api/v1/invitations/4?expires=5&mailed=c3&signature=b2')).toBe('{}');
        wrapper.unmount();
    });

    it('is not accepted by somebody else', async () => {
        const { wrapper } = await open('broken', '5');
        expect(wrapper.text()).toContain('is for eva@example.com, but you are signed in as demo@example.com');
        expect(wrapper.findAll('button').map((button) => button.text())).toEqual(['Sign out']);
        wrapper.unmount();
    });

    it('shows a link only when the server cannot send mail, and says what it does', async () => {
        await play('nomail');
        const { wrapper } = await mountAt(UsersPage);
        await settle();
        await chooseFor(wrapper, 'More for Eva Horváthová', 'New link');
        await settle();
        expect(document.body.textContent).toContain('This link gives access.');
        wrapper.unmount();

        await play('broken');
        const mailed = await mountAt(UsersPage);
        await settle();
        await chooseFor(mailed.wrapper, 'More for Eva Horváthová', 'Send again');
        await settle();
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        mailed.wrapper.unmount();
    });
});

describe('a stored secret', () => {
    it('is asked for again when the address changes', async () => {
        const saved = channels[0] ?? null;
        const { wrapper } = await mountAt(ModuleRecordForm, {
            props: {
                modules: modules.channels,
                saved,
                action: 'Save',
                typeLabel: 'Type',
                enabledLabel: 'issue.enabled',
                save: () => Promise.resolve(),
            },
        });
        const address = wrapper.get<HTMLInputElement>('input[type="url"]');
        expect(wrapper.text()).toContain('Leave this empty to keep it');
        await address.setValue(`${address.element.value}/`);
        expect(wrapper.text()).toContain('Leave this empty to keep it');
        await address.setValue('https://other.example.com');
        expect(wrapper.text()).toContain('Enter this again, because the address changed');
        await wrapper.get('form').trigger('submit');
        await settle();
        expect(wrapper.get('[role="alert"]').text()).toContain('Bot secret');
        wrapper.unmount();
    });
});

describe('the history', () => {
    it('keeps the link of an unlinked issue and shows no other address', async () => {
        const entry = (id: number, url: string) => ({
            id,
            type: 'issue_unlinked',
            user: null,
            data: { url, externalId: '7' },
            createdAt: '2026-01-01T00:00:00Z',
        });
        const { wrapper } = await mountAt(ActivityList, {
            props: { activities: [entry(1, 'https://git.example.com/issues/7'), entry(2, 'javascript:alert(1)')] },
        });

        expect(wrapper.text()).toContain('Issue unlinked, the connection leads elsewhere');
        expect(wrapper.findAll('a').map((link) => link.attributes('href'))).toEqual([
            'https://git.example.com/issues/7',
        ]);
        wrapper.unmount();
    });
});

it('passes only the signed values of a link on', () => {
    expect(proofOf({ signature: 'b', utm: 'x', expires: '5', address: ['a', 'b'] })).toEqual({
        expires: '5',
        signature: 'b',
    });
    expect(Object.keys(proofOf({ signature: 'b', mailed: 'm', expires: '5' }))).toEqual([
        'expires',
        'mailed',
        'signature',
    ]);
});
