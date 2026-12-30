import { QueryClient, VueQueryPlugin } from '@tanstack/vue-query';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { beforeAll, beforeEach, describe, expect, it } from 'vitest';
import type { Component } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import { useTransport } from '@/api/client';
import { loadSession } from '@/composables/useSession';
import { i18n, setLocale } from '@/i18n';
import { partOf } from '@/lib/modules';
import { channelState, checkState, exportState } from '@/lib/moduleStates';
import { worstStatus } from '@/lib/services';
import { channels, checks, exportList, modules } from '@/mocks/fixtures';
import { answer } from '@/mocks/server';
import ChannelSettings from '@/pages/settings/ChannelSettings.vue';
import ChannelsSettings from '@/pages/settings/ChannelsSettings.vue';
import CheckSettings from '@/pages/settings/CheckSettings.vue';
import EnvironmentSettings from '@/pages/settings/EnvironmentSettings.vue';
import ExportSettings from '@/pages/settings/ExportSettings.vue';
import ProjectSettings from '@/pages/settings/ProjectSettings.vue';
import ProjectsSettings from '@/pages/settings/ProjectsSettings.vue';

const Blank = { template: '<div />' };
const PAGES: [string, string, Component][] = [
    ['settings-channels', 'channels', ChannelsSettings],
    ['settings-channel', 'channels/:channel', ChannelSettings],
    ['settings-exports', 'exports', Blank],
    ['settings-export', 'exports/:export', ExportSettings],
    ['settings-projects', 'projects', ProjectsSettings],
    ['settings-project', 'projects/:project/:section?', ProjectSettings],
    ['settings-environment', 'environments/:environment/:section?', EnvironmentSettings],
    ['settings-check', 'environments/:environment/checks/:check', CheckSettings],
    ['users', 'users', Blank],
    ['home', 'home', Blank],
];
const calls: { call: string; body: string }[] = [];
let replies: Record<string, () => Response> = {};

const json = (data: unknown): Response =>
    new Response(JSON.stringify({ data }), { headers: { 'Content-Type': 'application/json' } });

const LONGEST_ROUNDS = 60;
const QUIET_ROUNDS = 3;

/** Waits for a moment, or until the given state is reached. */
async function settle(until?: () => boolean): Promise<void> {
    for (let round = 0; round < (until === undefined ? QUIET_ROUNDS : LONGEST_ROUNDS); round += 1) {
        await flushPromises();
        await new Promise((resolve) => setTimeout(resolve, 20));

        if (until?.() === true) {
            break;
        }
    }

    await flushPromises();
}

async function open(path: string) {
    await setLocale('en');
    const router = createRouter({
        history: createMemoryHistory(),
        routes: PAGES.map(([name, place, component]) => ({
            path: `/:workspace/${place}`,
            name,
            component,
        })),
    });
    await router.push(`/acme/${path}`);
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const wrapper = mount(
        { template: '<RouterView />' },
        { attachTo: document.body, global: { plugins: [i18n, router, [VueQueryPlugin, { queryClient }]] } },
    );
    await settle();

    return { wrapper, router };
}

function buttonOf(root: ParentNode, text: string): HTMLButtonElement {
    const found = [...root.querySelectorAll('button')].find((button) => button.textContent.trim() === text);

    if (found === undefined) {
        throw new Error(`No button ${text}`);
    }

    return found;
}

async function confirmIn(wrapper: VueWrapper, text: string): Promise<void> {
    buttonOf(wrapper.element.parentElement ?? document.body, text).click();
    await settle();
    const dialog = document.querySelector('[role="dialog"]');

    if (dialog === null) {
        throw new Error('No question');
    }

    buttonOf(dialog, text).click();
}

function first<T>(list: T[], position = 0): T {
    const found = list[position];

    if (found === undefined) {
        throw new Error(`Nothing at position ${position}`);
    }

    return found;
}

const sent = (call: string): string | undefined => calls.find((entry) => entry.call === call)?.body;

beforeAll(async () => {
    Element.prototype.scrollIntoView = () => undefined;
    useTransport((url, init) => {
        const { pathname } = new URL(url, 'http://localhost');
        const call = `${init.method ?? 'GET'} ${pathname.replace('/api/v1/workspaces/acme', '')}`;
        calls.push({ call, body: String(init.body ?? '') });

        return Promise.resolve(replies[call]?.() ?? answer('broken', new URL(url, 'http://localhost'), init));
    });
    await loadSession();
});

beforeEach(() => {
    calls.length = 0;
    replies = {};
});

describe('the states of records', () => {
    it('tell a silent record from a working one', () => {
        const [channel, check, entry] = [first(channels), first(checks), first(exportList)];

        expect(channelState(channel).status).toBe('ok');
        expect(channelState({ ...channel, lastDeliveredAt: null }).status).toBe('unknown');
        expect(channelState({ ...channel, lastError: 'x' }).status).toBe('critical');
        expect(channelState({ ...channel, lastError: 'x', isEnabled: false }).label).toBe('common.off');
        expect(checkState({ ...check, lastStatus: null }).label).toBe('check.waiting');
        expect(exportState({ ...entry, lastReadAt: null }).label).toBe('export.neverRead');
        expect(exportState({ ...entry, lastReadAt: null, config: { pushHost: 'z' } }).status).toBe('ok');
        expect(worstStatus([{ status: 'ok' }, { status: 'silent' }])).toBe('silent');
        expect(worstStatus([])).toBe('unknown');
    });

    it('sort the fields of a module into the parts of the form', () => {
        const parts = first(modules.exporters).fields.map((field) => partOf(field));

        expect(parts).toEqual([...Array<string>(5).fill('content'), ...Array<string>(3).fill('connection')]);
    });
});

describe('the channels', () => {
    it('open from the whole row and have no row buttons', async () => {
        const { wrapper, router } = await open('channels');
        expect(wrapper.findAll('tbody button')).toHaveLength(0);
        await first(wrapper.findAll('tbody tr'), 1).trigger('click');
        await settle();

        expect(router.currentRoute.value.path).toBe('/acme/channels/2');
        expect(wrapper.get('h1').text()).toBe('Developers');
        wrapper.unmount();
    });

    it('offer the first one when there is none', async () => {
        replies['GET /channels'] = () => json([]);
        const { wrapper } = await open('channels');

        expect(wrapper.text()).toContain('Nobody is notified yet');
        expect(wrapper.findAll('a[href="/acme/channels/new"]')).toHaveLength(1);
        wrapper.unmount();
    });

    it('are created on a page of their own that then shows the new one', async () => {
        const created = { ...first(channels, 2), id: 9, name: 'Night watch', lastError: null };
        replies['POST /channels'] = () => {
            replies['GET /channels'] = () => json([...channels, created]);

            return json(created);
        };
        const { wrapper, router } = await open('channels/new');
        const webhook = first(wrapper.findAll<HTMLInputElement>('.choice-card input'), 2);
        await webhook.setValue(true);
        await wrapper.get('input[type="url"]').setValue('https://pager.example.com');
        await wrapper.get('input[type="password"]').setValue('0123456789abcdef');
        await wrapper.get('form').trigger('submit');
        await settle();
        expect(wrapper.get('[role="alert"]').text()).toContain('Enter a name');

        await wrapper.get('input[type="text"]').setValue(' Night watch ');
        await wrapper.get('form').trigger('submit');
        await settle(() => router.currentRoute.value.path === '/acme/channels/9');

        expect(JSON.parse(sent('POST /channels') ?? '{}')).toMatchObject({
            type: 'webhook',
            name: 'Night watch',
            config: { url: 'https://pager.example.com', secret: '0123456789abcdef' },
        });
        expect(wrapper.get('h1').text()).toBe('Night watch');
        expect(wrapper.find('.choice-card').exists()).toBe(false);
        wrapper.unmount();
    });

    it('forget a typed secret after saving and have nothing unsaved', async () => {
        const { wrapper } = await open('channels/3');
        const secret = wrapper.get<HTMLInputElement>('input[type="password"]');
        await secret.setValue('0123456789abcdef');
        expect(wrapper.text()).toContain('Discard');
        await wrapper.get('form').trigger('submit');
        await settle(() => secret.element.value === '' && !wrapper.text().includes('Discard'));

        expect(sent('PATCH /channels/3')).toContain('0123456789abcdef');
        expect(secret.element.value).toBe('');
        expect(wrapper.text()).not.toContain('Discard');
        wrapper.unmount();
    });

    it('keep the reason of a refused test on the page', async () => {
        replies['POST /channels/1/test'] = () =>
            new Response(JSON.stringify({ message: 'The room is gone.' }), { status: 422 });
        const { wrapper } = await open('channels/1');
        buttonOf(document.body, 'Send test').click();
        await settle(() => wrapper.text().includes('The room is gone.'));

        expect(wrapper.text()).toContain('The test message was refused: The room is gone.');
        wrapper.unmount();
    });

    it('say so when the address leads to none', async () => {
        const { wrapper } = await open('channels/77');

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.get('[role="alert"]').text()).not.toBe('');
        wrapper.unmount();
    });
});

describe('tokens', () => {
    it('of a new export stay on its page', async () => {
        const { wrapper, router } = await open('exports/new');
        await wrapper.get('input[type="text"]').setValue('Zabbix');
        await wrapper.get('form').trigger('submit');
        await settle(() => router.currentRoute.value.path === '/acme/exports/1');

        expect(wrapper.text()).toContain('It is shown only this once');
        expect(wrapper.findAll('input').some((input) => input.element.value.startsWith('mon_'))).toBe(true);
        wrapper.unmount();
    });

    it('of an environment are renewed after a question and stay on the page', async () => {
        const { wrapper } = await open('environments/1');
        await confirmIn(wrapper, 'Create new token');
        await settle(() => wrapper.text().includes('It is shown only this once'));

        expect(sent('POST /environments/1/token')).toBeDefined();
        expect(wrapper.find('textarea').element.value).toContain('MONITOR_TOKEN=mon_');
        expect(wrapper.text()).toContain('install the Laravel extension');
        wrapper.unmount();
    });
});

describe('projects, environments and checks', () => {
    it('show the worst state of a project', async () => {
        const { wrapper } = await open('projects');
        expect(wrapper.findAll('tbody tr').length).toBeGreaterThan(1);
        expect(wrapper.get('tbody tr').text()).toContain('Critical');
        wrapper.unmount();
    });

    it('divide a project into tabs', async () => {
        const { wrapper, router } = await open('projects/shop');
        expect(wrapper.findAll('nav a').map((link) => link.text())).toEqual(
            expect.arrayContaining(['General', 'Issues']),
        );
        await router.push('/acme/projects/shop/issues');
        await settle();

        expect(wrapper.find('.choice-card').exists()).toBe(true);
        expect(wrapper.text()).toContain('Remove connection');
        wrapper.unmount();
    });

    it('lead from a check back to the checks of its environment after it is deleted', async () => {
        const { wrapper, router } = await open('environments/1/checks/2');
        expect(wrapper.text()).toContain('Expires in 18 days.');
        await confirmIn(wrapper, 'Delete check');
        await settle(() => router.currentRoute.value.path === '/acme/environments/1/checks');

        expect(sent('DELETE /checks/2')).toBeDefined();
        wrapper.unmount();
    });

    it('show every limit at once and mark a wrong one', async () => {
        const { wrapper } = await open('environments/1/limits');
        const fields = wrapper.findAll('.limit-row input');
        expect(fields.length).toBeGreaterThan(12);
        await first(fields).setValue('soon');
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(wrapper.get('[role="alert"]').text()).toContain('must be a number');
        expect(first(fields).attributes('aria-invalid')).toBe('true');
        wrapper.unmount();
    });
});
