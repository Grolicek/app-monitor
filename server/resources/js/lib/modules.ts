import type { ConfigValue, ModuleConfig, ModuleField, ModuleForm } from '@/api/types';

export type FieldDraft = string | boolean | number[] | null;
export type ConfigDraft = Record<string, FieldDraft>;

function initialValue(field: ModuleField, saved: ConfigValue | undefined): FieldDraft {
    const value = saved === undefined ? (field.default ?? null) : saved;

    switch (field.type) {
        case 'boolean':
            return value === true;
        case 'project_list':
        case 'environment_list':
            return Array.isArray(value) ? value.map(Number) : null;
        case 'email_list':
            return Array.isArray(value) ? value.join('\n') : '';
        case 'secret':
            return '';
        case 'select':
            return typeof value === 'string' ? value : (field.options?.[0] ?? '');
        default:
            return value === null ? '' : String(value);
    }
}

export function draftOf(form: ModuleForm, saved: ModuleConfig | null): ConfigDraft {
    return Object.fromEntries(form.fields.map((field) => [field.name, initialValue(field, saved?.[field.name])]));
}

function savedValue(field: ModuleField, draft: FieldDraft | undefined): ConfigValue {
    if (draft === undefined || draft === null || typeof draft === 'boolean' || Array.isArray(draft)) {
        return draft ?? null;
    }

    const text = draft.trim();

    if (field.type === 'email_list') {
        return text.split(/[\s,;]+/).filter((address) => address !== '');
    }

    if (text === '') {
        return null;
    }

    return field.type === 'number' ? Number(text.replace(',', '.')) : text;
}

export function configOf(form: ModuleForm, draft: ConfigDraft): ModuleConfig {
    return Object.fromEntries(form.fields.map((field) => [field.name, savedValue(field, draft[field.name])]));
}

function comparable(field: ModuleField, value: ConfigValue): string {
    return String(value ?? field.default ?? '').replace(/\/+$/, '');
}

/** A stored secret belongs to the address it was entered for, so the server asks for it again after a change. */
export function hasNewAddress(form: ModuleForm, draft: ConfigDraft, saved: ModuleConfig): boolean {
    return form.fields.some(
        (field) =>
            field.isAddress === true &&
            comparable(field, savedValue(field, draft[field.name])) !== comparable(field, saved[field.name] ?? null),
    );
}

export function hasWrongAddress(field: ModuleField, draft: ConfigDraft): boolean {
    const value = field.type === 'email_list' ? savedValue(field, draft[field.name]) : null;

    return Array.isArray(value) && value.some((address) => !/^[^\s@]+@[^\s@]+$/.test(String(address)));
}

export function isMissing(field: ModuleField, draft: ConfigDraft, needsSecrets: boolean): boolean {
    if (!field.required || field.type === 'boolean' || (field.type === 'secret' && !needsSecrets)) {
        return false;
    }

    const value = savedValue(field, draft[field.name]);

    return value === null || (Array.isArray(value) && value.length === 0);
}
