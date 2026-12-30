<script lang="ts">
import type { Status } from '@/api/types';

const DISC = 'M10 1.4a8.6 8.6 0 1 0 0 17.2 8.6 8.6 0 0 0 0-17.2z';

/** One shape and one sign for each state, so that no state is told by its colour alone. */
const GLYPHS: Record<Status, { tone: string; shape: string; edge: number; sign: string }> = {
    ok: { tone: 'text-ok', shape: DISC, edge: 0, sign: 'm6.3 10.4 2.5 2.5 4.9-5.4' },
    warning: { tone: 'text-warning-mark', shape: 'M10 3.4 17.2 16H2.8z', edge: 3, sign: 'M10 7.4v3.6M10 14.1h.01' },
    critical: {
        tone: 'text-critical',
        shape: 'M7 2.6h6L17.4 7v6L13 17.4H7L2.6 13V7z',
        edge: 2,
        sign: 'M10 6v4.4M10 13.7h.01',
    },
    silent: { tone: 'text-silent', shape: DISC, edge: 0, sign: 'M6.4 10h7.2' },
    unknown: { tone: 'text-ink-3', shape: DISC, edge: 0, sign: 'M6.2 10h.01M10 10h.01M13.8 10h.01' },
};
</script>

<script setup lang="ts">
withDefaults(defineProps<{ status: Status; size?: number }>(), { size: 18 });
</script>

<template>
    <svg
        class="flex-none"
        :class="GLYPHS[status].tone"
        :width="size"
        :height="size"
        viewBox="0 0 20 20"
        fill="none"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
    >
        <path
            :d="GLYPHS[status].shape"
            fill="currentColor"
            :stroke="GLYPHS[status].edge > 0 ? 'currentColor' : 'none'"
            :stroke-width="GLYPHS[status].edge"
        />
        <path
            :d="GLYPHS[status].sign"
            :stroke="status === 'warning' ? 'var(--warning-glyph)' : 'var(--sheet)'"
            stroke-width="2.1"
        />
    </svg>
</template>
