import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import { readNotes } from '@/lib/notes';
import { systemDraftOf, systemValuesOf } from '@/lib/systemSections';
import { answer, type MockScenario } from '@/mocks/server';
import UpdatesPage from '@/pages/system/UpdatesPage.vue';
import { mountAt } from './setup';

const calls: { call: string; body: string }[] = [];

function play(scenario: MockScenario): void {
    calls.length = 0;
    useTransport((url, init) => {
        calls.push({ call: `${init.method ?? 'GET'} ${url}`, body: String(init.body ?? '') });

        return Promise.resolve(answer(scenario, new URL(url, 'http://localhost'), init));
    });
}

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

beforeEach(() => play('broken'));

describe('the updates', () => {
    it('explain what is missing and offer no button without an updater', async () => {
        play('nomail');
        const { wrapper } = await mountAt(UpdatesPage);
        await settle();

        expect(wrapper.text()).toContain('The updater is not installed');
        expect(wrapper.text()).not.toContain('Update now');
        wrapper.unmount();
    });

    it('start only after a question and then show the steps', async () => {
        const { wrapper } = await mountAt(UpdatesPage);
        await settle();
        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Update now')
            ?.trigger('click');
        await settle();
        expect(calls.some(({ call }) => call.startsWith('POST'))).toBe(false);

        document.querySelector<HTMLElement>('[role="dialog"] .btn-primary')?.click();
        await settle();
        expect(calls.find(({ call }) => call.endsWith('/updates/install'))?.body).toBe('{"version":"1.5.0"}');
        expect(wrapper.text()).toContain('Updating to 1.5.0');
        expect(wrapper.get('[aria-current="step"]').text()).toContain('Download the new version');
        wrapper.unmount();
    });

    it('keep the chosen days in order', () => {
        const draft = systemDraftOf('updates', { days: [5, 1] });

        expect(systemValuesOf('updates', draft).days).toEqual([1, 5]);
    });
});

it('reads notes without ever making markup of them', () => {
    expect(readNotes('## New\n- One\n- <b>Two</b>\n\nText')).toEqual([
        { kind: 'title', text: 'New' },
        { kind: 'list', items: ['One', '<b>Two</b>'] },
        { kind: 'text', text: 'Text' },
    ]);
});
