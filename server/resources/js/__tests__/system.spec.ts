import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { useTransport } from '@/api/client';
import SystemSectionForm from '@/components/system/SystemSectionForm.vue';
import en from '@/i18n/en';
import { fieldsOf, isShown, missingFields, SYSTEM_SECTIONS, systemDraftOf, systemValuesOf } from '@/lib/systemSections';
import { answer } from '@/mocks/server';
import { systemSection } from '@/mocks/system';
import { mountAt } from './setup';

const calls: { call: string; body: string }[] = [];

beforeEach(() => {
    calls.length = 0;
    useTransport((url, init) => {
        calls.push({ call: `${init.method ?? 'GET'} ${url}`, body: String(init.body ?? '') });

        return Promise.resolve(answer('broken', new URL(url, 'http://localhost'), init));
    });
});

describe('the settings of the server', () => {
    it('have a label for every field and option', () => {
        const labels = en.system.field as unknown as Record<string, Record<string, string>>;
        const options = en.system.option as unknown as Record<string, Record<string, string>>;

        for (const section of SYSTEM_SECTIONS) {
            for (const field of fieldsOf(section)) {
                expect(labels[section]?.[field.name], `${section}.${field.name}`).toBeTruthy();

                for (const option of field.options ?? []) {
                    expect(options[field.name]?.[option || 'empty'], `${field.name}.${option}`).toBeTruthy();
                }
            }
        }
    });

    it('come back from the form as they were stored', () => {
        for (const section of SYSTEM_SECTIONS) {
            const { values } = systemSection(section);

            expect(systemValuesOf(section, systemDraftOf(section, values))).toEqual(values);
        }
    });

    it('ask only for what the chosen way needs', () => {
        const draft = systemDraftOf('mail', systemSection('mail').values);

        expect(isShown('mail', 'host', draft)).toBe(false);
        expect(missingFields('mail', draft, {})).toEqual(['clientSecret']);
        expect(missingFields('mail', draft, { clientSecret: true })).toEqual([]);
        expect(missingFields('mail', { ...draft, driver: 'smtp' }, {})).toEqual(['host']);
        expect(missingFields('mail', { ...draft, driver: 'none' }, {})).toEqual([]);
    });

    it('are tried with the values on the page before they are saved', async () => {
        const { wrapper } = await mountAt(SystemSectionForm, {
            props: { section: 'directory', saved: systemSection('directory') },
        });
        const host = wrapper.get<HTMLTextAreaElement>('textarea');
        await host.setValue('new.example.com');
        await wrapper
            .findAll('button')
            .find((button) => button.text().startsWith('Test connection'))
            ?.trigger('click');
        await flushPromises();
        await new Promise((resolve) => setTimeout(resolve, 10));

        const sent = calls.find(({ call }) => call.endsWith('/settings/directory/test'));
        expect(JSON.parse(sent?.body ?? '{}')).toMatchObject({
            values: { hosts: ['new.example.com'], bindPassword: null },
        });
        expect(calls.some(({ call }) => call.startsWith('PUT'))).toBe(false);
        expect(wrapper.text()).toContain('The connection works.');
        wrapper.unmount();
    });
});
