<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';

export interface FactEntry {
    label: string;
    value: string | null | undefined;
    to?: RouteLocationRaw;
    href?: string;
}

const props = defineProps<{ facts: FactEntry[] }>();
const visible = computed(() => props.facts.filter((fact) => fact.value));
</script>

<template>
    <dl class="grid gap-x-8 border-t border-line-strong sm:grid-cols-2 lg:grid-cols-1">
        <div
            v-for="fact in visible"
            :key="fact.label"
            class="flex items-baseline justify-between gap-4 border-b border-line py-2"
        >
            <dt class="flex-none text-sm text-ink-2">{{ fact.label }}</dt>
            <dd class="min-w-0 text-right break-words tnum">
                <RouterLink v-if="fact.to" :to="fact.to" class="link">{{ fact.value }}</RouterLink>
                <a v-else-if="fact.href" :href="fact.href" class="link" target="_blank" rel="noreferrer">{{
                    fact.value
                }}</a>
                <template v-else>{{ fact.value }}</template>
            </dd>
        </div>
    </dl>
</template>
