<script setup lang="ts">
import type { Component } from 'vue';
import {
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuPortal,
    DropdownMenuRoot,
    DropdownMenuTrigger,
} from 'reka-ui';

export interface MenuEntry {
    key: string;
    label: string;
    note?: string;
    /** The language of the label, when it differs from the page. */
    language?: string;
    icon?: Component;
    isCurrent?: boolean;
    isDanger?: boolean;
    select: () => void;
}

withDefaults(
    defineProps<{
        entries: MenuEntry[];
        label?: string;
        triggerClass?: string;
        align?: 'start' | 'center' | 'end';
        isBusy?: boolean;
    }>(),
    {
        align: 'start',
        triggerClass: 'btn',
    },
);
</script>

<template>
    <DropdownMenuRoot :modal="false">
        <DropdownMenuTrigger :class="triggerClass" :aria-label="label" :aria-busy="isBusy ? true : undefined"
            ><slot
        /></DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent
                :align="align"
                :side-offset="6"
                :collision-padding="12"
                class="menu z-50 max-h-[min(26rem,80dvh)] max-w-[calc(100vw-1.5rem)] min-w-56 overflow-y-auto rounded-lg bg-sheet p-1.5 text-ink shadow-float"
            >
                <DropdownMenuItem
                    v-for="entry in entries"
                    :key="entry.key"
                    class="flex min-h-9 cursor-pointer items-center gap-3 rounded-sm px-2.5 py-1.5 outline-none data-highlighted:bg-sunken"
                    :class="entry.isDanger ? 'text-critical' : undefined"
                    :aria-current="entry.isCurrent ? 'true' : undefined"
                    @select="entry.select"
                >
                    <component
                        :is="entry.icon"
                        v-if="entry.icon"
                        :size="17"
                        :stroke-width="1.9"
                        aria-hidden="true"
                        class="flex-none"
                        :class="entry.isDanger ? undefined : 'text-ink-2'"
                    />
                    <span class="min-w-0">
                        <span
                            class="block"
                            :lang="entry.language"
                            :class="entry.isCurrent ? 'font-semibold' : undefined"
                            >{{ entry.label }}</span
                        >
                        <span v-if="entry.note" class="block text-xs text-ink-2">{{ entry.note }}</span>
                    </span>
                    <svg
                        v-if="entry.isCurrent"
                        class="ml-auto flex-none"
                        width="16"
                        height="16"
                        viewBox="0 0 16 16"
                        aria-hidden="true"
                    >
                        <path d="M3 8.5l3.2 3.2L13 4.5" fill="none" stroke="currentColor" stroke-width="2" />
                    </svg>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
