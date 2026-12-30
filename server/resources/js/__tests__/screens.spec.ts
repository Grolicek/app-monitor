import { flushPromises } from '@vue/test-utils';
import { beforeAll, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import StripSheet from '@/components/charts/StripSheet.vue';
import { markAnswered, markUnreachable } from '@/composables/useConnection';
import { loadSession } from '@/composables/useSession';
import { brokenEnvironments } from '@/mocks/fixtures';
import { answer, type MockScenario } from '@/mocks/server';
import OverviewPage from '@/pages/OverviewPage.vue';
import ProblemsPage from '@/pages/ProblemsPage.vue';
import { mountAt } from './setup';

const calls: string[] = [];

function play(scenario: MockScenario): void {
    calls.length = 0;
    useTransport((url, init) => {
        calls.push(`${init.method ?? 'GET'} ${url}`);

        return Promise.resolve(answer(scenario, new URL(url, 'http://localhost'), init));
    });
}

async function settle(): Promise<void> {
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 20));
    await flushPromises();
}

beforeAll(async () => {
    play('broken');
    await loadSession();
});

describe('the overview', () => {
    it('leads with the number of critical problems and the first one to open', async () => {
        play('broken');
        const { wrapper } = await mountAt(OverviewPage);
        await settle();

        expect(wrapper.get('h1').text()).toBe('2 critical problems');
        expect(wrapper.get('section').classes()).toContain('field-critical');
        expect(wrapper.get('section a').attributes('href')).toBe('/acme/problem');
        wrapper.unmount();
    });

    it('is calm when nothing is wrong', async () => {
        play('calm');
        const { wrapper } = await mountAt(OverviewPage);
        await settle();

        expect(wrapper.get('h1').text()).toBe('Everything is working');
        expect(wrapper.find('.field-critical, .field-warning').exists()).toBe(false);
        wrapper.unmount();
    });
});

describe('the list of problems', () => {
    it('moves with j and k and acknowledges the focused problem with a', async () => {
        play('broken');
        const { wrapper } = await mountAt(ProblemsPage);
        await settle();
        const press = (key: string) => window.dispatchEvent(new KeyboardEvent('keydown', { key }));
        const focused = () => (document.activeElement as HTMLElement).dataset.problem;

        press('j');
        expect(focused()).toBe('101');
        press('j');
        expect(focused()).toBe('102');
        press('k');
        expect(focused()).toBe('101');
        press('a');
        await settle();
        expect(calls).toContain('POST /api/v1/workspaces/acme/problems/101/acknowledge');
        wrapper.unmount();
    });

    it('sends the filters of the address and offers to clear them', async () => {
        play('broken');
        const { wrapper, router } = await mountAt(ProblemsPage, { path: '/acme/here?severity=critical&search=zzz' });
        await settle();

        expect(calls.some((call) => call.includes('severity=critical&search=zzz'))).toBe(true);
        expect(wrapper.text()).toContain('No problem matches these filters');
        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Clear filters')
            ?.trigger('click');
        await settle();
        expect(router.currentRoute.value.query).toEqual({});
        wrapper.unmount();
    });
});

describe('the strip', () => {
    it('is readable hour by hour with the arrow keys', async () => {
        const { wrapper } = await mountAt(StripSheet, { props: { environments: brokenEnvironments } });
        const slider = wrapper.get('[role="slider"]');
        await slider.trigger('focus');
        expect(slider.attributes('aria-valuenow')).toBe('23');
        expect(slider.attributes('aria-valuetext')).toContain('74 failed in Shop production');
        await slider.trigger('keydown', { key: 'Home' });
        expect(slider.attributes('aria-valuenow')).toBe('0');
        expect(slider.attributes('aria-valuetext')).toContain('nothing failed');
        wrapper.unmount();
    });
});

describe('a server that stops answering', () => {
    it('no longer claims that everything is working', async () => {
        play('calm');
        const { wrapper } = await mountAt(OverviewPage);
        await settle();
        markAnswered();
        markUnreachable();
        await settle();

        expect(wrapper.get('h1').text()).toMatch(/^All was well at \d\d:\d\d$/);
        markAnswered();
        wrapper.unmount();
    });
});
