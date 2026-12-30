<script setup lang="ts">
import { Mail, MailX, Server } from '@lucide/vue';
import { computed, type Component } from 'vue';
import ChoiceCards from '@/components/ui/ChoiceCards.vue';
import CheckField from '@/components/ui/CheckField.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextareaField from '@/components/ui/TextareaField.vue';
import TextField from '@/components/ui/TextField.vue';
import { systemApi } from '@/api/endpoints';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';
import { LANGUAGE_OPTIONS } from '@/i18n/languages';
import type { GroupRole, SystemField, SystemSectionKey } from '@/lib/systemSections';
import { timeZones } from '@/lib/zones';
import DaysField from './DaysField.vue';
import GroupRolesField from './GroupRolesField.vue';

const ICONS: Record<string, Component> = { none: MailX, smtp: Server, graph: Mail };
const props = defineProps<{
    id: string;
    section: SystemSectionKey;
    field: SystemField;
    hasSecret: boolean;
    origin?: string;
    error?: string;
}>();
const value = defineModel<string | boolean | GroupRole[] | number[]>({ required: true });
const { t, te } = useText();
const label = computed(() => t(`system.field.${props.section}.${props.field.name}`));
const hint = computed(() => {
    if (props.hasSecret) {
        return t('system.secretKept');
    }

    const key = `system.hint.${props.section}.${props.field.name}`;

    return te(key) ? t(key) : undefined;
});
const shared = computed(() => ({ id: props.id, label: label.value, hint: hint.value, error: props.error }));
const traced = computed(() => ({ ...shared.value, origin: props.origin }));
const workspaces =
    props.field.type === 'workspace'
        ? useServerQuery({ key: ['workspaces'], load: (signal) => systemApi.workspaces(signal) })
        : null;
const options = computed(() => {
    switch (props.field.type) {
        case 'language':
            return LANGUAGE_OPTIONS;
        case 'zone':
            return timeZones(String(value.value));
        case 'workspace':
            return (workspaces?.data.value ?? []).map((entry) => ({ value: String(entry.id), label: entry.name }));
        default:
            return (props.field.options ?? []).map((option) => ({
                value: option,
                label: t(`system.option.${props.field.name}.${option === '' ? 'empty' : option}`),
            }));
    }
});
const cards = computed(() =>
    options.value.map((option) => ({
        ...option,
        hint: t(`system.optionHint.${props.field.name}.${option.value}`),
        icon: ICONS[option.value] ?? Mail,
    })),
);
</script>

<template>
    <CheckField v-if="field.type === 'boolean'" v-bind="shared" v-model="value as boolean" />
    <DaysField v-else-if="field.type === 'days'" v-bind="shared" v-model="value as number[]" />
    <GroupRolesField v-else-if="field.type === 'roles'" v-bind="shared" v-model="value as GroupRole[]" />
    <ChoiceCards
        v-else-if="field.type === 'cards'"
        :id="id"
        v-model="value as string"
        :legend="label"
        :origin="origin"
        :choices="cards"
        :error="error"
    />
    <SelectField
        v-else-if="['select', 'zone', 'language', 'workspace'].includes(field.type)"
        v-bind="traced"
        v-model="value as string"
        :options="options"
        :width="field.width"
    />
    <PasswordField
        v-else-if="field.type === 'secret'"
        v-bind="shared"
        v-model="value as string"
        :optional="field.isOptional && !hasSecret"
        autocomplete="off"
    />
    <TextareaField
        v-else-if="field.type === 'list' || field.type === 'lines'"
        v-bind="traced"
        v-model="value as string"
        :optional="field.isOptional"
        :rows="field.type === 'list' ? 2 : 4"
        :class="field.type === 'lines' ? '[&_textarea]:font-mono [&_textarea]:text-sm' : undefined"
    />
    <TextField
        v-else
        v-bind="traced"
        v-model="value as string"
        :type="field.type === 'number' ? 'text' : field.type"
        :inputmode="field.type === 'number' ? 'numeric' : undefined"
        :width="field.width"
        :unit="field.unit ? t(`system.unit.${field.unit}`) : undefined"
        :optional="field.isOptional"
        autocomplete="off"
        autocapitalize="none"
        spellcheck="false"
    />
</template>
