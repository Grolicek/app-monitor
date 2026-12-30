import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import type { SetupSuggestions, SystemSection } from '@/api/types';
import SystemSectionForm from '@/components/system/SystemSectionForm.vue';
import en from '@/i18n/en';
import sk from '@/i18n/sk';
import ApplicationStep from '@/components/setup/ApplicationStep.vue';
import { connectSnippets } from '@/lib/connect';
import { takeCodeFromAddress } from '@/lib/setupCode';
import { placeAfter, SETUP_STEPS } from '@/lib/setupSteps';
import { foundValues, withFound } from '@/lib/suggestions';
import { systemDraftOf } from '@/lib/systemSections';
import { session } from '@/mocks/fixtures';
import { answer } from '@/mocks/server';
import { mountAt } from './setup';

const GENERAL: SystemSection = {
    section: 'general',
    values: { name: 'Monitor', url: 'http://localhost', locale: 'en', timezone: 'UTC' },
    secrets: {},
    origins: { name: 'default', url: 'default', locale: 'default', timezone: 'server' },
    updatedAt: null,
    updatedBy: null,
};
const FOUND: SetupSuggestions = {
    general: {
        url: { value: 'https://monitor.example.com', from: 'request' },
        timezone: { value: 'Europe/Bratislava', from: 'browser' },
    },
};
const calls: { method: string; url: string; body: Record<string, unknown> }[] = [];
let tryResult: object = {};

beforeEach(() => {
    calls.length = 0;
    tryResult = { isOk: false, message: 'Nothing answers.', details: [] };
    useTransport((url, init) => {
        const body = JSON.parse(String(init.body ?? '{}')) as Record<string, unknown>;
        calls.push({ method: init.method ?? 'GET', url, body });
        if (url === '/api/v1/session') {
            return Promise.resolve(new Response(JSON.stringify(session)));
        }

        const data = url.endsWith('/test')
            ? tryResult
            : { ...GENERAL, values: body, updatedAt: '2027-01-01T00:00:00Z' };

        return Promise.resolve(new Response(JSON.stringify({ data })));
    });
});

const writes = (): string[] => calls.map(({ method }) => method).filter((method) => method !== 'GET');

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

function mountGeneral(props: object = {}) {
    return mountAt(SystemSectionForm, {
        props: { section: 'general', saved: GENERAL, isSetup: true, suggestions: FOUND, ...props },
    });
}

describe('found values', () => {
    it('fill what nobody chose and never win over the server', () => {
        const found = foundValues('general', GENERAL, FOUND);

        expect(found.url).toEqual({ draft: 'https://monitor.example.com', place: 'request' });
        expect(found.timezone).toEqual({ draft: 'UTC', place: 'server' });
        expect(foundValues('general', { ...GENERAL, updatedAt: '2027-01-01T00:00:00Z' }, FOUND)).toEqual({});
    });

    it('leave alone what a person typed meanwhile', () => {
        const start = systemDraftOf('general', GENERAL.values);
        const found = foundValues('general', GENERAL, FOUND);

        expect(withFound({ ...start, url: 'https://own.example.com' }, start, found).url).toBe(
            'https://own.example.com',
        );
    });

    it('say where they come from until they are changed', async () => {
        const { wrapper } = await mountGeneral();
        const url = wrapper.get<HTMLInputElement>('input[type="url"]');
        const note = wrapper.get(`#${url.attributes('aria-describedby')?.split(' ')[1]}`);

        expect(url.element.value).toBe('https://monitor.example.com');
        expect(note.text()).toBe('The address you have open');
        expect(wrapper.text()).not.toContain('Unsaved changes');
        await url.setValue('https://other.example.com');
        expect(wrapper.text()).not.toContain('The address you have open');
        wrapper.unmount();
    });

    it('arrive late without a change of what was typed', async () => {
        const { wrapper } = await mountGeneral({ suggestions: undefined });
        await wrapper.get('input[type="text"]').setValue('Watch');
        await wrapper.setProps({ suggestions: FOUND });

        expect(wrapper.get<HTMLInputElement>('input[type="text"]').element.value).toBe('Watch');
        expect(wrapper.get<HTMLInputElement>('input[type="url"]').element.value).toBe('https://monitor.example.com');
        wrapper.unmount();
    });
});

describe('the address of the server', () => {
    it('is tried before it is saved, and a second press keeps it anyway', async () => {
        const { wrapper } = await mountGeneral();
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(writes()).toEqual(['POST']);
        expect(calls[0]?.body.input).toEqual({ origin: window.location.origin });
        expect(wrapper.get('[role="alert"]').text()).toContain('Nothing answers. Save again to keep it anyway.');

        await wrapper.get('form').trigger('submit');
        await settle();
        expect(writes()).toEqual(['POST', 'PUT']);
        expect(wrapper.emitted('saved')).toHaveLength(1);
        wrapper.unmount();
    });

    it('is saved at once when it works', async () => {
        tryResult = { isOk: true, message: 'Fine', details: [] };
        const { wrapper } = await mountGeneral();
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(writes()).toEqual(['POST', 'PUT']);
        wrapper.unmount();
    });
});

describe('the setup code', () => {
    it('leaves the address and the history at once', () => {
        window.history.replaceState(null, '', '/setup#code=secret-code');

        expect(takeCodeFromAddress()).toBe('secret-code');
        expect(window.location.href).not.toContain('secret-code');
        expect(takeCodeFromAddress()).toBeNull();
    });
});

describe('the steps', () => {
    it('follow one another and end in the overview', () => {
        expect(placeAfter('administrator')).toEqual({ name: 'setup-step', params: { step: 'general' } });
        expect(placeAfter('application')).toEqual({ name: 'setup-overview' });
        expect(Object.keys(en.setup.step)).toEqual(SETUP_STEPS.map(({ key }) => key));
        expect(Object.keys(en.setup.text)).toEqual(SETUP_STEPS.map(({ key }) => key));
    });
});

describe('the snippets of an application', () => {
    const input = { origin: 'https://monitor.example.com', token: 'mon_1', repository: 'Owner/watch' };

    it('use the names that the receiver reads', () => {
        const first = (platform: string) => connectSnippets({ ...input, platform })[0]?.value;

        expect(first('laravel')).toBe('MONITOR_URL=https://monitor.example.com\nMONITOR_TOKEN=mon_1');
        expect(first('rust')).toContain('MONITOR_SERVER=');
    });

    it('name no image and no repository that is unknown', () => {
        const all = connectSnippets({ ...input, repository: null, platform: 'laravel' });

        expect(all.map(({ key }) => key)).toEqual(['variables', 'proof']);
    });

    it('start the agent before the application proves its connection', () => {
        const all = connectSnippets({ ...input, platform: 'laravel' });

        expect(all.map(({ key }) => key)).toEqual(['variables', 'agent', 'laravel', 'proof']);
        expect(all[1]?.value).toContain('ghcr.io/owner/watch-agent');
    });
});

it('points nobody to documentation', () => {
    for (const texts of [en, sk]) {
        expect(JSON.stringify(texts)).not.toMatch(/docs\/|README|documentation|dokumentáci/i);
    }
});

it('shows the token of a new environment although the list of projects changes at once', async () => {
    useTransport((url, init) => Promise.resolve(answer('fresh', new URL(url, 'http://localhost'), init)));
    const { wrapper } = await mountAt(ApplicationStep);
    await settle();
    await wrapper.get('input[type="text"]').setValue('Shop');
    await wrapper.get('form').trigger('submit');
    await settle();
    expect(wrapper.text()).toContain('Where does Shop run?');

    await wrapper.get('form').trigger('submit');
    await settle();
    expect(wrapper.text()).toContain('Send a first record from a terminal');
    expect(wrapper.text()).toContain('Waiting for the first record');
    wrapper.unmount();
});
