<script setup lang="ts">
import { Bug, Globe, Layers, Server, ShieldCheck, SlidersHorizontal } from '@lucide/vue';
import { TabsContent, TabsList, TabsRoot, TabsTrigger } from 'reka-ui';
import { computed, ref, watch, type Component } from 'vue';
import type { EnvironmentDetail } from '@/api/types';
import FormShell from '@/components/ui/FormShell.vue';
import { fieldId, useForm, type Rules } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import {
    changedLimits,
    groupLimits,
    isOutOfOrder,
    namesOf,
    parseLimit,
    type LimitField,
    type LimitGroup,
    type LimitRule,
} from '@/lib/limits';
import { humanize } from '@/lib/words';
import LimitRow from './LimitRow.vue';

const props = defineProps<{ environment: EnvironmentDetail }>();
const { t, known, counted } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const ICONS: Record<string, Component> = {
    services: Server,
    jobs: Layers,
    requests: Globe,
    exceptions: Bug,
    certificates: ShieldCheck,
};
const defaults = props.environment.defaultLimits;
const names = Object.keys(defaults);
const groups = groupLimits(defaults);
const topic = ref(groups[0]?.key ?? '');

function problemOf(rule: LimitRule, field: LimitField, values: Record<string, string>): string | null {
    const name = `${known(`limits.rule.${rule.key}.title`, humanize(rule.key))}, ${t(`limits.slot.${field.slot}`).toLowerCase()}`;

    if (parseLimit(values[field.name] ?? '') === null) {
        return t('limits.wrong', { name });
    }

    return field.slot === 'critical' && isOutOfOrder(rule, values)
        ? t(`limits.order.${rule.criticalIs}`, { name })
        : null;
}

const rules: Rules<Record<string, string>> = Object.fromEntries(
    groups.flatMap((group) =>
        group.rules.flatMap((rule) =>
            rule.fields.map((field) => [
                `limits.${field.name}`,
                (values: Record<string, string>) => problemOf(rule, field, values),
            ]),
        ),
    ),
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
const changed = computed(() => new Set(Object.keys(changedLimits(form.values, defaults))));
const wrong = computed(() => new Set(Object.keys(form.errors).map((name) => name.replace('limits.', ''))));

function countIn(group: LimitGroup, found: Set<string>): number {
    return namesOf(group).filter((name) => found.has(name)).length;
}

function reveal(problem: string): void {
    const name = problem.replace('limits.', '');
    topic.value = groups.find((group) => namesOf(group).includes(name))?.key ?? topic.value;
}

function restore(restored: string[]): void {
    for (const name of restored) {
        form.values[name] = String(defaults[name]);
    }
}

watch(
    () => form.problems,
    (problems) => {
        const shown = groups.find((group) => group.key === topic.value);

        if (problems[0] !== undefined && (shown === undefined || countIn(shown, wrong.value) === 0)) {
            reveal(problems[0].name);
        }
    },
);
</script>

<template>
    <FormShell :form="form" :action="t('limits.action')" :reveal="reveal">
        <TabsRoot
            v-model="topic"
            orientation="vertical"
            class="grid gap-x-8 gap-y-5 lg:grid-cols-[13rem_minmax(0,1fr)]"
        >
            <TabsList :aria-label="t('limits.topics')" class="flex flex-wrap gap-1 self-start lg:flex-col">
                <TabsTrigger v-for="group in groups" :key="group.key" :value="group.key" class="topic">
                    <component
                        :is="ICONS[group.key] ?? SlidersHorizontal"
                        :size="17"
                        :stroke-width="1.9"
                        aria-hidden="true"
                        class="flex-none"
                    />
                    <span class="flex-1 text-left">{{ t(`limits.group.${group.key}`) }}</span>
                    <span v-if="countIn(group, wrong) > 0" class="badge" data-tone="critical">
                        <span aria-hidden="true">{{ countIn(group, wrong) }}</span>
                        <span class="sr-only">{{ counted('form.errorCount', countIn(group, wrong)) }}</span>
                    </span>
                    <span v-else-if="countIn(group, changed) > 0" class="badge" data-tone="accent">
                        <span aria-hidden="true">{{ countIn(group, changed) }}</span>
                        <span class="sr-only">{{ counted('limits.changed', countIn(group, changed)) }}</span>
                    </span>
                </TabsTrigger>
            </TabsList>
            <TabsContent
                v-for="group in groups"
                v-show="topic === group.key"
                :key="group.key"
                :value="group.key"
                force-mount
                :tabindex="-1"
                class="min-w-0 rounded-lg border border-line outline-none"
            >
                <LimitRow
                    v-for="rule in group.rules"
                    :key="rule.key"
                    v-model="form.values"
                    :rule="rule"
                    :defaults="defaults"
                    :is-changed="rule.fields.some((field) => changed.has(field.name))"
                    :id-of="(name) => fieldId(form.id, `limits.${name}`)"
                    :errors="form.errors"
                    @restore="restore(rule.fields.map((field) => field.name))"
                />
            </TabsContent>
        </TabsRoot>
        <template #secondary
            ><button v-if="changed.size > 0" type="button" class="btn btn-quiet" @click="restore(names)">
                {{ t('limits.restore') }}
            </button></template
        >
    </FormShell>
</template>
