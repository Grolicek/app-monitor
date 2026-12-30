<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';

export interface SectionLink {
    key: string;
    label: string;
    to: RouteLocationRaw;
    isCurrent: boolean;
    count?: string;
}

defineProps<{ links: SectionLink[]; label: string }>();
</script>

<template>
    <nav :aria-label="label" class="border-b border-line">
        <ul class="-mb-px flex flex-wrap gap-x-6">
            <li v-for="link in links" :key="link.key">
                <RouterLink
                    :to="link.to"
                    class="flex min-h-10 items-center gap-1.5 border-b-2 no-underline"
                    :class="
                        link.isCurrent
                            ? 'border-accent font-medium'
                            : 'border-transparent text-ink-2 hover:border-line-strong hover:text-ink'
                    "
                    :aria-current="link.isCurrent ? 'page' : undefined"
                >
                    {{ link.label }}
                    <span v-if="link.count" class="font-normal text-ink-2 tnum">{{ link.count }}</span>
                </RouterLink>
            </li>
        </ul>
    </nav>
</template>
