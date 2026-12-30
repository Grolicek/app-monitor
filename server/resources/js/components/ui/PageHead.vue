<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import { useText } from '@/i18n';

export interface Crumb {
    label: string;
    to: RouteLocationRaw;
}

const { t } = useText();
defineProps<{ title: string; crumbs?: Crumb[] }>();
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4">
        <div class="min-w-0">
            <nav v-if="crumbs && crumbs.length > 0" class="mb-1 text-ink-2" :aria-label="t('nav.path')">
                <ol class="flex flex-wrap gap-x-2">
                    <li v-for="(crumb, index) in crumbs" :key="crumb.label" class="flex gap-x-2">
                        <span v-if="index > 0" aria-hidden="true">/</span>
                        <RouterLink :to="crumb.to" class="no-underline hover:text-ink hover:underline">{{
                            crumb.label
                        }}</RouterLink>
                    </li>
                </ol>
            </nav>
            <h1 class="text-3xl font-semibold tracking-[-0.025em]"><slot name="mark" />{{ title }}</h1>
            <slot name="below" />
        </div>
        <div v-if="$slots.actions" class="flex flex-wrap gap-2"><slot name="actions" /></div>
    </div>
</template>
