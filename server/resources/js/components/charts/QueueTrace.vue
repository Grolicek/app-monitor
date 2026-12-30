<script setup lang="ts">
import { computed } from 'vue';
import { useText } from '@/i18n';
import { closeToBaseline, curvePath, thinOut } from '@/lib/strip';

const props = defineProps<{ samples: { measuredAt: string; waiting: number }[]; isTroubled: boolean }>();
const WIDTH = 160;
const MOST_STEPS = 48;
const HEIGHT = 32;
const { t, format } = useText();
const values = computed(() =>
    thinOut(
        props.samples.map((sample) => sample.waiting),
        MOST_STEPS,
    ),
);
const largest = computed(() => Math.max(...values.value, 0));
const outline = computed(() => curvePath(values.value, largest.value, WIDTH, HEIGHT - 1, HEIGHT - 4));
</script>

<template>
    <svg
        class="block h-8 w-full"
        :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
        preserveAspectRatio="none"
        role="img"
        :aria-label="t('queue.traceLabel', { n: format.number(largest) })"
    >
        <path
            :d="closeToBaseline(outline, HEIGHT - 1)"
            :class="isTroubled ? 'fill-critical-wash' : 'fill-trace-wash'"
        />
        <path
            :d="outline"
            fill="none"
            stroke-width="1.75"
            vector-effect="non-scaling-stroke"
            :class="isTroubled ? 'stroke-critical' : 'stroke-trace'"
        />
    </svg>
</template>
