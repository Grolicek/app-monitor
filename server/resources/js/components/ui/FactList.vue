<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';

export interface FactEntry {
    label: string;
    value: string | null | undefined;
    to?: RouteLocationRaw;
    href?: string;
}

const props = defineProps<{ facts: FactEntry[]; isBare?: boolean }>();
const visible = computed(() => props.facts.filter((fact) => fact.value));
</script>

<template>
    <dl :class="isBare ? '-my-2' : 'card px-4 py-1.5 md:px-5'">
        <div
            v-for="fact in visible"
            :key="fact.label"
            :class="isBare ? 'fact-wide' : 'flex items-baseline justify-between gap-4'"
            class="border-b border-line py-2.5 last:border-b-0"
        >
            <dt class="flex-none text-sm text-ink-2">{{ fact.label }}</dt>
            <dd class="min-w-0 break-words tnum" :class="isBare ? undefined : 'text-right'">
                <RouterLink v-if="fact.to" :to="fact.to" class="link">{{ fact.value }}</RouterLink>
                <a v-else-if="fact.href" :href="fact.href" class="link" target="_blank" rel="noreferrer">{{
                    fact.value
                }}</a>
                <template v-else>{{ fact.value }}</template>
            </dd>
        </div>
    </dl>
</template>
