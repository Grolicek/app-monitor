import { flushPromises } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ActionButton from '@/components/ui/ActionButton.vue';
import { useNotice } from '@/composables/useNotice';
import { mountAt } from './setup';

async function press(run: () => Promise<unknown>, props: object = {}) {
    const { wrapper } = await mountAt(ActionButton, { props: { run, ...props } });
    await wrapper.get('button').trigger('click');

    return wrapper;
}

const afterwards = async (): Promise<void> => {
    await new Promise((resolve) => setTimeout(resolve, 5));
    await flushPromises();
};

describe('a button that does something', () => {
    it('is busy while it works and runs only once', async () => {
        let runs = 0;
        let finish: () => void = () => undefined;
        const wrapper = await press(() => {
            runs += 1;

            return new Promise<void>((resolve) => {
                finish = resolve;
            });
        });
        await wrapper.get('button').trigger('click');

        expect(runs).toBe(1);
        expect(wrapper.get('button').attributes('aria-busy')).toBe('true');
        finish();
        await afterwards();
        expect(wrapper.get('button').attributes('data-state')).toBe('done');
        expect(wrapper.get('[role="status"]').text()).toBe('Done');
        wrapper.unmount();
    });

    it('says what went wrong', async () => {
        const wrapper = await press(() => Promise.resolve(false), { failedText: 'Still not answering' });
        await afterwards();
        expect(wrapper.get('button').attributes('data-state')).toBe('failed');
        expect(wrapper.text()).toContain('Still not answering');
        wrapper.unmount();

        const { notices } = useNotice();
        const other = await press(() => Promise.reject(new Error('no')));
        await afterwards();
        expect(notices.value.at(-1)?.tone).toBe('problem');
        other.unmount();
    });
});
