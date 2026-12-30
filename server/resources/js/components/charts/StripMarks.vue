<script setup lang="ts">
import { computed, ref } from 'vue';
import type { ProblemSummary, ReleaseMark } from '@/api/types';
import { useWidth } from '@/composables/useWidth';
import { groupMarks } from '@/lib/marks';
import { positionOf, round } from '@/lib/strip';
import StripMark, { type StripEvent } from './StripMark.vue';

const props = defineProps<{ start: Date; problems: ProblemSummary[]; releases: ReleaseMark[] }>();

const SINGLE = 20;
const PADDING = 14;
const GLYPH = 14;
const FLAG = 8;
const FLAG_MIDDLE = FLAG / 2;
const DIGIT = 8;
const BETWEEN = 4;
const lane = ref<HTMLElement>();
const width = useWidth(lane, 600);

const events = computed(() => [
    ...props.problems.flatMap((problem): StripEvent[] => placed(problem.openedAt, { problem })),
    ...props.releases.flatMap((release): StripEvent[] => placed(release.deployedAt, { release })),
]);
const groups = computed(() =>
    groupMarks(events.value, width.value, sizeOf).map((group) => {
        const lines = group.marks
            .filter((event) => event.release !== undefined)
            .map((event) => ({ x: Math.round(event.position * width.value), event }));
        const flag = group.marks.length === 1 ? lines[0] : undefined;

        return { marks: group.marks, lines, isFlag: flag !== undefined, x: flag ? flag.x + FLAG_MIDDLE : group.x };
    }),
);

function placed<T extends object>(at: string, event: T): (T & { position: number; at: string })[] {
    const position = positionOf(props.start, at);

    return position === null ? [] : [{ ...event, position, at }];
}

function partOf(sign: number, amount: number): number {
    if (amount === 0) {
        return 0;
    }

    return BETWEEN + sign + (amount === 1 ? 0 : BETWEEN + DIGIT * String(amount).length);
}

function sizeOf(group: StripEvent[]): number {
    const releases = group.filter((event) => event.release !== undefined).length;

    return group.length === 1 ? SINGLE : PADDING + partOf(GLYPH, group.length - releases) + partOf(FLAG, releases);
}
</script>

<template>
    <div ref="lane" class="pointer-events-none absolute inset-0">
        <template
            v-for="group in groups"
            :key="group.marks.map((event) => event.problem?.id ?? event.release?.version).join()"
        >
            <span
                v-for="line in group.lines"
                :key="`${line.event.release?.version}-${line.event.at}`"
                class="absolute bottom-0 w-px bg-ink-2"
                :class="group.isFlag ? 'top-2 z-1' : 'top-4'"
                :style="{ left: `${line.x}px` }"
            />
            <StripMark
                class="pointer-events-auto absolute top-1 -translate-x-1/2"
                :style="{ left: `${round(group.x)}px` }"
                :events="group.marks"
            />
        </template>
    </div>
</template>
