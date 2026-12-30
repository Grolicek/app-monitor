<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { ModuleConfig, ModuleField, ModuleForm, Severity } from '@/api/types';
import CheckField from '@/components/ui/CheckField.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import FormSection from '@/components/ui/FormSection.vue';
import FormShell from '@/components/ui/FormShell.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm, type Rules } from '@/composables/useForm';
import { useText } from '@/i18n';
import {
    configOf,
    draftOf,
    hasNewAddress,
    hasWrongAddress,
    isMissing,
    partOf,
    withoutSecrets,
    type ConfigDraft,
    type FieldPart,
} from '@/lib/modules';
import { missing } from '@/lib/rules';
import { humanize } from '@/lib/words';
import KindChoice from './KindChoice.vue';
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
        /** Whether a saved record may turn into another kind. */
        changesKind?: boolean;
        connectionText?: string;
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

function fieldsOf(part: FieldPart): ModuleField[] {
    return module.value.fields.filter((field) => partOf(field) === part);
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
    save: async (values) => {
        await props.save({
            type: type.value,
            name: values.name.trim(),
            config: configOf(module.value, values.config),
            isEnabled: values.isEnabled,
            minimumSeverity: values.minimumSeverity as Severity,
            projectIds: values.projectIds,
            isEscalation: values.isEscalation,
            intervalSeconds: Number(values.interval),
            serviceId: values.serviceId === '' ? null : Number(values.serviceId),
        });
        form.reset({ ...values, config: withoutSecrets(module.value, values.config) });
    },
});
const choosesKind = computed(() => props.modules.length > 1 && (props.saved === null || props.changesKind));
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
    <FormShell :form="form" :action="action" is-page>
        <FormSection v-if="choosesKind" :title="typeLabel">
            <KindChoice
                :id="fieldId(form.id, 'type')"
                v-model="type"
                :legend="typeLabel"
                :modules="modules"
                :error="form.errors.type"
            />
        </FormSection>
        <FormSection :title="t('module.part.connection')" :text="connectionText">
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
                :kind="module.key"
                :fields="fieldsOf('connection')"
                :errors="form.errors"
                :secrets="storedSecrets(form.values.config)"
            />
            <SelectField
                v-if="asks.includes('timing') && services.length > 0"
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
        </FormSection>
        <FormSection
            v-for="part in (['content', 'fixes'] as const).filter((entry) => fieldsOf(entry).length > 0)"
            :key="part"
            :title="t(`module.part.${part}`)"
            :text="part === 'fixes' ? t('module.partText.fixes') : undefined"
        >
            <ModuleFields
                v-model="form.values.config"
                :form-id="form.id"
                :kind="module.key"
                :fields="fieldsOf(part)"
                :errors="form.errors"
                :secrets="storedSecrets(form.values.config)"
            />
        </FormSection>
        <FormSection v-if="asks.includes('recipients')" :title="t('module.part.content')">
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
        </FormSection>
        <FormSection :title="t(asks.includes('timing') ? 'module.part.schedule' : 'module.part.state')">
            <SelectField
                v-if="asks.includes('timing')"
                :id="fieldId(form.id, 'intervalSeconds')"
                v-model="form.values.interval"
                :label="t('check.interval')"
                width="short"
                :options="intervalOptions"
                :error="form.errors.intervalSeconds"
            />
            <CheckField :id="fieldId(form.id, 'isEnabled')" v-model="form.values.isEnabled" :label="t(enabledLabel)" />
        </FormSection>
    </FormShell>
</template>
