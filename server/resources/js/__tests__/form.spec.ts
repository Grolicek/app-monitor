import { flushPromises } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { describe, expect, it, vi } from 'vitest';
import { ApiError } from '@/api/client';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { mountAt } from './setup';

function formWith(save: (values: { name: string }) => Promise<void>) {
    return defineComponent({
        setup() {
            const form = useForm({
                values: { name: '' },
                rules: { name: (values) => (values.name === '' ? 'Enter a name' : null) },
                save,
            });

            return () =>
                h(FormShell, { form, action: 'Save' }, () =>
                    h(TextField, {
                        id: fieldId(form.id, 'name'),
                        label: 'Name',
                        modelValue: form.values.name,
                        error: form.errors.name,
                        'onUpdate:modelValue': (value: string) => (form.values.name = value),
                    }),
                );
        },
    });
}

describe('a form', () => {
    it('stays quiet until it is sent, then shows and focuses the summary', async () => {
        const save = vi.fn(() => Promise.resolve());
        const { wrapper } = await mountAt(formWith(save));
        const input = wrapper.get('input');
        await input.trigger('blur');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);

        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(save).not.toHaveBeenCalled();
        expect(document.activeElement).toBe(wrapper.get('[role="alert"]').element);
        expect(input.attributes('aria-invalid')).toBe('true');
        expect(wrapper.get(`#${input.attributes('aria-describedby') ?? ''}`).text()).toBe('Enter a name');

        await input.setValue('Shop');
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('shows an answer of the server beside the field and ignores a second press', async () => {
        const save = vi.fn(() => Promise.reject(new ApiError(422, 'No', { name: ['Name is taken'] })));
        const { wrapper } = await mountAt(formWith(save));
        await wrapper.get('input').setValue('Shop');
        void wrapper.get('form').trigger('submit');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(save).toHaveBeenCalledOnce();
        expect(wrapper.text()).toContain('Name is taken');
        expect(wrapper.get('input').element.value).toBe('Shop');
        wrapper.unmount();
    });
});
