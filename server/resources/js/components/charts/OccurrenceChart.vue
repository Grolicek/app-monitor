<script setup lang="ts">
import { computed } from 'vue';
import type { Severity } from '@/api/types';
import { useSlotCursor } from '@/composables/useSlotCursor';
import { useText } from '@/i18n';
import { round } from '@/lib/strip';

const props = defineProps<{ histogram: { startsAt: string; count: number }[]; severity: Severity }>();
const WIDTH = 480;
const HEIGHT = 72;
const { t, format, counted } = useText();
const { index: cursor, move, clear, step, start } = useSlotCursor(() => props.histogram.length);
const largest = computed(() => Math.max(...props.histogram.map((slot) => slot.count), 1));
const total = computed(() => props.histogram.reduce((sum, slot) => sum + slot.count, 0));
const columns = computed(() => {
    const slot = WIDTH / Math.max(props.histogram.length, 1);

    return props.histogram.map((entry, index) => {
        const height = entry.count === 0 ? 0 : Math.max(3, (entry.count / largest.value) * (HEIGHT - 4));

        return { index, x: round(index * slot + 1), width: round(slot - 2), height: round(height) };
    });
});
const reading = computed(() => {
    const slot = cursor.value === null ? undefined : props.histogram[cursor.value];

    return slot === undefined
        ? counted('problem.histogramTotal', total.value)
        : `${format.value.moment(slot.startsAt)}, ${counted('count.occurrences', slot.count)}`;
});
const middle = computed(() => props.histogram[Math.floor(props.histogram.length / 2)]);
</script>

<template>
    <figure>
        <p class="text-sm text-ink-2 tnum">{{ reading }}</p>
        <div
            class="mt-2 cursor-crosshair touch-pan-y"
            role="slider"
            tabindex="0"
            :aria-label="t('problem.histogram')"
            aria-valuemin="0"
            :aria-valuemax="Math.max(histogram.length - 1, 0)"
            :aria-valuenow="cursor ?? Math.max(histogram.length - 1, 0)"
            :aria-valuetext="reading"
            @pointermove="move"
            @pointerleave="clear"
            @focus="start"
            @blur="clear"
            @keydown="step"
        >
            <svg
                class="block h-18 w-full"
                :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
                preserveAspectRatio="none"
                aria-hidden="true"
            >
                <rect
                    v-if="cursor !== null"
                    :x="(cursor * WIDTH) / histogram.length"
                    y="0"
                    :width="WIDTH / histogram.length"
                    :height="HEIGHT"
                    class="fill-sunken"
                />
                <rect
                    v-for="column in columns"
                    :key="column.index"
                    :x="column.x"
                    :y="HEIGHT - column.height"
                    :width="column.width"
                    :height="column.height"
                    :class="severity === 'critical' ? 'fill-critical' : 'fill-warning-mark'"
                />
                <path
                    :d="`M0 ${HEIGHT - 0.5}H${WIDTH}`"
                    class="stroke-line-strong"
                    vector-effect="non-scaling-stroke"
                />
            </svg>
        </div>
        <div class="mt-1 flex justify-between text-xs text-ink-2 tnum" aria-hidden="true">
            <span v-if="histogram[0]">{{ format.moment(histogram[0].startsAt) }}</span>
            <span v-if="middle">{{ format.moment(middle.startsAt) }}</span>
            <span>{{ t('common.now') }}</span>
        </div>
    </figure>
</template>
