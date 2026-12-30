import { flushPromises } from '@vue/test-utils';
import { reactive, ref } from 'vue';
import { beforeAll, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import ServicesPanel from '@/components/settings/ServicesPanel.vue';
import { loadSession } from '@/composables/useSession';
import { plainCopy } from '@/lib/plainCopy';
import { services } from '@/mocks/fixtures';
import { answer } from '@/mocks/server';
import { mountAt } from './setup';

beforeAll(async () => {
    useTransport((url, init) => Promise.resolve(answer('broken', new URL(url, 'http://localhost'), init)));
    await loadSession();
});

describe('a copy of starting values', () => {
    it('takes reactive lists and stays apart from them', () => {
        const source = ref({ needs: [1, 2], config: { url: 'a' }, projects: null });
        const copy = plainCopy(reactive({ record: source.value }));
        source.value.needs.push(3);

        expect(copy).toEqual({ record: { needs: [1, 2], config: { url: 'a' }, projects: null } });
    });
});

describe('the services of an app', () => {
    it('opens the form of a service that needs another one', async () => {
        const { wrapper } = await mountAt(ServicesPanel, { props: { services } });
        await wrapper.get('tbody button').trigger('click');
        await flushPromises();

        expect(document.querySelectorAll('[role="dialog"] input').length).toBeGreaterThan(1);
        wrapper.unmount();
    });
});
