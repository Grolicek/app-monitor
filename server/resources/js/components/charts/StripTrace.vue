<script setup lang="ts">
import { computed } from 'vue';
import type { ReleaseMark, Severity } from '@/api/types';
import { closeToBaseline, positionOf, round, curvePath, type NightBand } from '@/lib/strip';

const props = defineProps<{
    activity: number[];
    failures: number[];
    start: Date;
    bands: NightBand[];
    cursor: number | null;
    releases: ReleaseMark[];
    openings: { id: number; severity: Severity; openedAt: string }[];
    summary: string;
}>();

const WIDTH = 240;
const HEIGHT = 64;
const BASELINE = 44;
const TRAFFIC_HEIGHT = 32;
const FAILURE_HEIGHT = 14;
const SMALLEST_FAILURE = 2;
const ALARMING_SHARE = 0.1;
const NOTABLE_SHARE = 0.01;

const outline = computed(() =>
    curvePath(props.activity, Math.max(...props.activity, 0), WIDTH, BASELINE, TRAFFIC_HEIGHT),
);
const wash = computed(() => closeToBaseline(outline.value, BASELINE));

function failedShare(failed: number, handled: number): number {
    return failed / Math.max(handled, failed, 1);
}

function failureHeight(share: number): number {
    return Math.min(1, Math.sqrt(share / ALARMING_SHARE)) * FAILURE_HEIGHT;
}

const failureColumns = computed(() => {
    const slot = WIDTH / Math.max(props.failures.length, 1);

    return props.failures.flatMap((count, index) => {
        const share = failedShare(count, props.activity[index] ?? 0);

        if (count === 0) {
            return [];
        }

        const height = round(Math.max(SMALLEST_FAILURE, failureHeight(share)));

        return [
            {
                index,
                isNotable: share >= NOTABLE_SHARE,
                x: round(index * slot + 0.4),
                width: round(slot - 0.8),
                height,
            },
        ];
    });
});
const releaseMarks = computed(() =>
    props.releases.flatMap((release) => {
        const position = positionOf(props.start, release.deployedAt);

        return position === null ? [] : [{ ...release, position }];
    }),
);
const openingMarks = computed(() =>
    props.openings.flatMap((opening) => {
        const position = positionOf(props.start, opening.openedAt);

        return position === null ? [] : [{ ...opening, position }];
    }),
);
const percent = (share: number): string => `${round(share * 100)}%`;
</script>

<template>
    <div class="relative min-h-16 w-full">
        <span
            v-for="band in bands"
            :key="band.from"
            class="absolute inset-y-0 bg-night"
            :style="{ left: percent(band.from), width: percent(band.to - band.from) }"
        />
        <span
            v-if="cursor !== null"
            class="absolute inset-y-0 bg-sunken"
            :style="{ left: percent(cursor / activity.length), width: percent(1 / activity.length) }"
        />
        <span
            v-for="release in releaseMarks"
            :key="`${release.version}-${release.deployedAt}`"
            class="absolute inset-y-0 w-px bg-ink-3"
            :style="{ left: percent(release.position) }"
            :title="release.version"
        >
            <svg class="absolute top-0 left-0 text-ink-2" width="8" height="8" viewBox="0 0 8 8" aria-hidden="true">
                <path d="M0 0l7 3.5L0 7z" fill="currentColor" />
            </svg>
        </span>
        <svg
            class="pen absolute inset-x-0 top-1/2 -mt-8 h-16 w-full"
            :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
            preserveAspectRatio="none"
            role="img"
            :aria-label="summary"
        >
            <path :d="wash" class="fill-trace-wash" />
            <path
                :d="outline"
                class="stroke-trace"
                fill="none"
                stroke-width="1.75"
                vector-effect="non-scaling-stroke"
            />
            <path
                :d="`M0 ${BASELINE}H${WIDTH}`"
                class="stroke-line-strong"
                stroke-width="1"
                vector-effect="non-scaling-stroke"
            />
            <rect
                v-for="column in failureColumns"
                :key="column.index"
                :class="column.isNotable ? 'fill-critical' : 'fill-ink-3'"
                :x="column.x"
                :y="BASELINE + 0.75"
                :width="column.width"
                :height="column.height"
            />
        </svg>
        <svg
            v-for="opening in openingMarks"
            :key="opening.id"
            class="absolute top-1 -ml-[7px]"
            :style="{ left: percent(opening.position) }"
            width="14"
            height="14"
            viewBox="0 0 14 14"
            aria-hidden="true"
        >
            <path
                :d="opening.severity === 'critical' ? 'M7 0l7 7-7 7-7-7z' : 'M7 1l7 12H0z'"
                :class="opening.severity === 'critical' ? 'fill-critical' : 'fill-warning-mark'"
                class="stroke-sheet"
                stroke-width="1.5"
                paint-order="stroke"
            />
        </svg>
    </div>
</template>
