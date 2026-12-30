<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { ModuleConfig, ModuleForm, Severity } from '@/api/types';
import CheckField from '@/components/ui/CheckField.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import FormShell from '@/components/ui/FormShell.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm, type Rules } from '@/composables/useForm';
import { useText } from '@/i18n';
import { configOf, draftOf, hasNewAddress, hasWrongAddress, isMissing, type ConfigDraft } from '@/lib/modules';
import { missing } from '@/lib/rules';
import { humanize } from '@/lib/words';
import ModuleFields, { type SecretState } from './ModuleFields.vue';
import ScopeField from './ScopeField.vue';

export interface ModuleRecord {
    type: string;
    name: string;
    config: ModuleConfig;
    isEnabled: boolean;
    minimumSeverity: Severity;
    projectIds: number[] | null;
    isEscalation: boolean;
    intervalSeconds: number;
    serviceId: number | null;
}

type SavedRecord = Partial<Omit<ModuleRecord, 'type' | 'config'>> & Pick<ModuleRecord, 'type' | 'config'>;

const props = withDefaults(
    defineProps<{
        modules: ModuleForm[];
        saved: SavedRecord | null;
        action: string;
        typeLabel: string;
        enabledLabel: string;
        save: (record: ModuleRecord) => Promise<void>;
        asks?: ('name' | 'recipients' | 'timing')[];
        services?: { id: number; name: string }[];
    }>(),
    { asks: () => [], services: () => [] },
);
const { t, known } = useText();
const type = ref(props.saved?.type ?? props.modules[0]?.key ?? '');
const module = computed<ModuleForm>(
    () => props.modules.find((entry) => entry.key === type.value) ?? { key: type.value, fields: [] },
);

interface Values {
    name: string;
    config: ConfigDraft;
    isEnabled: boolean;
    minimumSeverity: string;
    projectIds: number[] | null;
    isEscalation: boolean;
    interval: string;
    serviceId: string;
}

function storedSecrets(config: ConfigDraft): SecretState {
    if (props.saved === null || props.saved.type !== type.value) {
        return 'none';
    }

    return hasNewAddress(module.value, config, props.saved.config) ? 'expired' : 'kept';
}

const INTERVALS = ['30', '60', '300', '900', '3600', '86400'];

function rules(): Rules<Values> {
    const found: Rules<Values> = {};

    if (props.asks.includes('name')) {
        found.name = (values) => missing(values.name, t('module.missingName'));
    }

    for (const field of props.modules.flatMap((entry) => entry.fields)) {
        found[`config.${field.name}`] = (values) => {
            const current = module.value.fields.find((entry) => entry.name === field.name);

            if (current === undefined) {
                return null;
            }

            if (isMissing(current, values.config, storedSecrets(values.config) !== 'kept')) {
                return t('module.missingField', { name: known(`module.field.${field.name}`, humanize(field.name)) });
            }

            return hasWrongAddress(current, values.config) ? t('module.wrongAddress') : null;
        };
    }

    return found;
}

const form = useForm<Values>({
    values: {
        name: props.saved?.name ?? '',
        config: draftOf(module.value, props.saved?.config ?? null),
        isEnabled: props.saved?.isEnabled ?? true,
        minimumSeverity: props.saved?.minimumSeverity ?? 'warning',
        projectIds: props.saved?.projectIds ?? null,
        isEscalation: props.saved?.isEscalation ?? false,
        interval: String(props.saved?.intervalSeconds ?? 60),
        serviceId: String(props.saved?.serviceId ?? ''),
    },
    rules: rules(),
    save: (values) =>
        props.save({
            type: type.value,
            name: values.name.trim(),
            config: configOf(module.value, values.config),
            isEnabled: values.isEnabled,
            minimumSeverity: values.minimumSeverity as Severity,
            projectIds: values.projectIds,
            isEscalation: values.isEscalation,
            intervalSeconds: Number(values.interval),
            serviceId: values.serviceId === '' ? null : Number(values.serviceId),
        }),
});
const typeOptions = computed(() =>
    props.modules.map((entry) => ({ value: entry.key, label: known(`module.name.${entry.key}`, humanize(entry.key)) })),
);
const intervalOptions = computed(() => {
    const values = INTERVALS.includes(form.values.interval) ? INTERVALS : [form.values.interval, ...INTERVALS];

    return values.map((value) => ({ value, label: known(`module.every.${value}`, `${value} s`) }));
});

watch(type, () => {
    form.values.config = draftOf(module.value, props.saved?.type === type.value ? props.saved.config : null);
    form.errors = {};
});
</script>

<template>
    <FormShell :form="form" :action="action">
        <SelectField
            v-if="modules.length > 1"
            :id="fieldId(form.id, 'type')"
            v-model="type"
            :label="typeLabel"
            :options="typeOptions"
            :error="form.errors.type"
        />
        <TextField
            v-if="asks.includes('name')"
            :id="fieldId(form.id, 'name')"
            v-model="form.values.name"
            :label="t('module.label')"
            autocomplete="off"
            :error="form.errors.name"
        />
        <ModuleFields
            v-model="form.values.config"
            :form-id="form.id"
            :module="module"
            :errors="form.errors"
            :secrets="storedSecrets(form.values.config)"
        />
        <template v-if="asks.includes('recipients')">
            <ChoiceField
                :id="fieldId(form.id, 'minimumSeverity')"
                v-model="form.values.minimumSeverity"
                :legend="t('channel.severity')"
                :choices="[
                    { value: 'warning', label: t('channel.severityAll') },
                    { value: 'critical', label: t('channel.severityCritical') },
                ]"
                :error="form.errors.minimumSeverity"
            />
            <ScopeField
                :id="fieldId(form.id, 'projectIds')"
                v-model="form.values.projectIds"
                :legend="t('channel.projects')"
                lists="projects"
                :error="form.errors.projectIds"
            />
            <CheckField
                :id="fieldId(form.id, 'isEscalation')"
                v-model="form.values.isEscalation"
                :label="t('channel.escalation')"
                :hint="t('channel.escalationHint')"
            />
        </template>
        <template v-if="asks.includes('timing')">
            <SelectField
                :id="fieldId(form.id, 'intervalSeconds')"
                v-model="form.values.interval"
                :label="t('check.interval')"
                width="short"
                :options="intervalOptions"
                :error="form.errors.intervalSeconds"
            />
            <SelectField
                v-if="services.length > 0"
                :id="fieldId(form.id, 'serviceId')"
                v-model="form.values.serviceId"
                :label="t('check.service')"
                optional
                :options="[
                    { value: '', label: t('check.noService') },
                    ...services.map((service) => ({ value: String(service.id), label: service.name })),
                ]"
                :error="form.errors.serviceId"
            />
        </template>
        <CheckField :id="fieldId(form.id, 'isEnabled')" v-model="form.values.isEnabled" :label="t(enabledLabel)" />
        <template #secondary><slot name="secondary" /></template>
    </FormShell>
</template>
