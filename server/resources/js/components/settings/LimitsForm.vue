<script setup lang="ts">
import { computed } from 'vue';
import type { EnvironmentDetail } from '@/api/types';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm, type Rules } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { changedLimits, groupLimits, parseLimit, unitOf } from '@/lib/limits';
import { humanize } from '@/lib/words';

const props = defineProps<{ environment: EnvironmentDetail }>();
const { t, known, format } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const defaults = props.environment.defaultLimits;
const groups = computed(() => groupLimits(defaults));
const labelOf = (name: string): string => known(`limits.${name}`, humanize(name));
const names = Object.keys(defaults);
const rules: Rules<Record<string, string>> = Object.fromEntries(
    names.map((name) => [
        `limits.${name}`,
        (values: Record<string, string>) =>
            parseLimit(values[name] ?? '') === null ? t('limits.wrong', { name: labelOf(name) }) : null,
    ]),
);
const form = useForm<Record<string, string>>({
    values: Object.fromEntries(names.map((name) => [name, String(props.environment.limits[name] ?? defaults[name])])),
    rules,
    save: async (values) => {
        await api.value.updateEnvironment(props.environment.environmentId, { limits: changedLimits(values, defaults) });
        await refresh('environment');
        succeed(t('limits.saved'));
    },
});

function hintOf(name: string): string | undefined {
    const standard = defaults[name];

    return standard === undefined || parseLimit(form.values[name] ?? '') === standard
        ? undefined
        : t('limits.default', { n: format.value.number(standard) });
}

function unitLabel(name: string): string | undefined {
    const unit = unitOf(name);

    return unit === null ? undefined : t(`unit.${unit}`);
}

function restore(): void {
    for (const name of names) {
        form.values[name] = String(defaults[name]);
    }
}
</script>

<template>
    <FormShell :form="form" :action="t('limits.action')">
        <div
            v-for="group in groups"
            :key="group.key"
            role="group"
            :aria-labelledby="`limits-${group.key}`"
            class="label-column space-y-3"
        >
            <h3 :id="`limits-${group.key}`" class="text-lg font-semibold">{{ t(`limits.group.${group.key}`) }}</h3>
            <TextField
                v-for="name in group.names"
                :id="fieldId(form.id, `limits.${name}`)"
                :key="name"
                v-model="form.values[name]!"
                :label="labelOf(name)"
                :hint="hintOf(name)"
                :unit="unitLabel(name)"
                width="code"
                inputmode="decimal"
                autocomplete="off"
                :error="form.errors[`limits.${name}`]"
            />
        </div>
        <template #secondary
            ><button type="button" class="btn btn-quiet" @click="restore">{{ t('limits.restore') }}</button></template
        >
    </FormShell>
</template>
