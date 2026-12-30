<script setup lang="ts">
import { ChevronRight } from '@lucide/vue';
import type { RouteLocationRaw } from 'vue-router';
import { useText } from '@/i18n';

export interface Crumb {
    label: string;
    to: RouteLocationRaw;
}

defineProps<{ title: string | null; text?: string; crumbs?: Crumb[] }>();
const { t } = useText();
</script>

<template>
    <div>
        <nav v-if="crumbs && crumbs.length > 0" class="mb-1 text-sm text-ink-2" :aria-label="t('nav.path')">
            <ol class="flex flex-wrap items-center gap-x-1">
                <li v-for="(crumb, index) in crumbs" :key="crumb.label" class="flex items-center gap-x-1">
                    <ChevronRight v-if="index > 0" :size="13" aria-hidden="true" class="text-ink-3" />
                    <RouterLink :to="crumb.to" class="no-underline hover:text-ink hover:underline">{{
                        crumb.label
                    }}</RouterLink>
                </li>
            </ol>
        </nav>
        <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-4">
            <div class="flex min-w-0 flex-1 basis-80 items-start gap-4">
                <slot name="mark" />
                <div class="min-w-0 flex-1">
                    <div class="page-title-row">
                        <h1 class="min-w-0 text-3xl font-semibold tracking-[-0.025em]">
                            <template v-if="title !== null">{{ title }}</template>
                            <span v-else class="skeleton block">
                                <span class="sr-only">{{ t('common.loading') }}</span>
                                <i class="bone h-6 w-56" aria-hidden="true" />
                            </span>
                        </h1>
                        <slot name="badges" />
                    </div>
                    <p v-if="text" class="max-w-prose text-ink-2">{{ text }}</p>
                    <slot name="below" />
                </div>
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap gap-2"><slot name="actions" /></div>
        </div>
    </div>
</template>
