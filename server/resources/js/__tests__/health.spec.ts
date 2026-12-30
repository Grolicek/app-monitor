import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import HealthNotice from '@/components/layout/HealthNotice.vue';
import { loadSession } from '@/composables/useSession';
import { answer, type MockScenario } from '@/mocks/server';
import { mountAt } from './setup';

const calls: string[] = [];

async function show(scenario: MockScenario, path?: string) {
    useTransport((url, init) => {
        calls.push(url);

        return Promise.resolve(answer(scenario, new URL(url, 'http://localhost'), init));
    });
    await loadSession();
    const { wrapper } = await mountAt(HealthNotice, { path });
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));

    return wrapper;
}

beforeEach(() => {
    calls.length = 0;
});

describe('the notice about the monitor itself', () => {
    it('is one notice with every finding, the most serious first', async () => {
        const wrapper = await show('unhealthy');

        expect(wrapper.findAll('section')).toHaveLength(1);
        expect(wrapper.findAll('strong').map((title) => title.text())).toEqual([
            'The scheduler is not running.',
            'The queue does not move.',
            'Debug mode is on.',
            'Nobody is notified yet.',
        ]);
        expect(wrapper.text()).toMatch(/It last ran on \d+ \w+/);
        wrapper.unmount();
    });

    it('stays away when all is well', async () => {
        const wrapper = await show('calm');

        expect(calls.some((url) => url.endsWith('/health'))).toBe(true);
        expect(wrapper.find('section').exists()).toBe(false);
        wrapper.unmount();
    });

    it('is not even asked for by people who are no owners', async () => {
        const wrapper = await show('unhealthy', '/side-project/here');

        expect(calls.some((url) => url.endsWith('/health'))).toBe(false);
        expect(wrapper.find('section').exists()).toBe(false);
        wrapper.unmount();
    });
});
