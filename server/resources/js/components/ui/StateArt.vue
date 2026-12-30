<script setup lang="ts">
export type StateKind = 'missing' | 'forbidden' | 'unreachable' | 'failed' | 'empty' | 'quiet';

defineProps<{ kind: StateKind }>();
</script>

<template>
    <svg class="state-art" viewBox="0 0 280 96" width="280" height="96" fill="none" aria-hidden="true">
        <g class="state-grid">
            <path d="M0 12.5H280M0 48.5H280M0 84.5H280" />
            <path d="M40.5 4V92M90.5 4V92M140.5 4V92M190.5 4V92M240.5 4V92" />
        </g>
        <template v-if="kind === 'missing'">
            <path class="state-line" d="M6 60C22 60 26 30 42 30S62 66 76 66 94 48 108 48" />
            <path class="state-gap" d="M114 48H166" />
            <path class="state-line" d="M172 48C186 48 190 22 204 22S224 58 238 58 256 40 274 40" />
            <circle class="state-dot" cx="108" cy="48" r="4" />
            <circle class="state-dot" cx="172" cy="48" r="4" />
        </template>
        <template v-else-if="kind === 'forbidden'">
            <path class="state-line" d="M6 60C22 60 26 30 42 30S62 66 76 66 90 48 104 48" />
            <path class="state-gap" d="M176 48H274" />
            <rect class="state-sheet" x="116.5" y="42.5" width="47" height="36" rx="8" />
            <path class="state-stroke" d="M127 42V32a13 13 0 0 1 26 0v10" />
            <circle class="state-dot" cx="140" cy="58" r="4" />
            <path class="state-stroke" d="M140 60v8" />
        </template>
        <template v-else-if="kind === 'unreachable' || kind === 'failed'">
            <path class="state-line" d="M6 60C18 60 22 34 34 34S52 64 64 64 78 48 92 48" />
            <path class="state-line state-alarm" d="M92 48h12l8-30 14 62 10-42 6 10h10" />
            <path class="state-gap state-alarm" d="M158 48H274" />
            <circle class="state-dot state-alarm" cx="152" cy="48" r="4" />
        </template>
        <template v-else-if="kind === 'quiet'">
            <path class="state-line" d="M6 48H120" />
            <path class="state-line" d="M160 48H274" />
            <circle class="state-ring" cx="140" cy="48" r="17" />
            <path class="state-stroke state-good" d="m132 48.500 5.500 5.500 10.500-11" />
        </template>
        <template v-else>
            <path class="state-gap" d="M6 66C22 66 30 40 48 40S76 60 92 60 112 48 126 48" />
            <circle class="state-ring" cx="140" cy="48" r="13" />
            <path class="state-stroke" d="M140 42v12M134 48h12" />
            <path class="state-gap" d="M154 48C168 48 176 28 192 28S220 56 236 56 258 44 274 44" />
        </template>
    </svg>
</template>
