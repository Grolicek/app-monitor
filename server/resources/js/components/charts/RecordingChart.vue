<script setup lang="ts">
import { computed, ref } from 'vue';
import type { MetricPoint, MetricRange, MetricSeries } from '@/api/types';
import { useSlotCursor } from '@/composables/useSlotCursor';
import { useWidth } from '@/composables/useWidth';
import { useText } from '@/i18n';
import { groupMarks } from '@/lib/marks';
import { linePath, timeTicks } from '@/lib/series';
import { closeToBaseline, niceMaximum, round, curvePath } from '@/lib/strip';

const props = defineProps<{ series: MetricSeries; range: MetricRange; handledLabel: string }>();

const GUTTER = 56;
const TRAFFIC_HEIGHT = 132;
const FAILURE_HEIGHT = 40;
const LATENCY_HEIGHT = 92;
const PANEL_GAP = 40;
const TOP = 18;
const BASELINE = TOP + TRAFFIC_HEIGHT;
const LATENCY_TOP = BASELINE + FAILURE_HEIGHT + PANEL_GAP;
const LATENCY_BOTTOM = LATENCY_TOP + LATENCY_HEIGHT;
const HEIGHT = LATENCY_BOTTOM + 26;
const TABLE_ROWS = 200;
const LABEL_ROOM = 64;
const FLAG_ROOM = 10;

const { t, format, counted } = useText();
const root = ref<HTMLElement>();
const available = useWidth(root, 800);
const width = computed(() => Math.max(240, available.value));
const isTable = ref(false);
const points = computed(() => props.series.points);
const plotWidth = computed(() => width.value - GUTTER);
const { index: cursor, move, clear, step, start: startReading } = useSlotCursor(() => points.value.length);
const slotWidth = computed(() => plotWidth.value / Math.max(points.value.length, 1));

const countMaximum = computed(() => niceMaximum(Math.max(...points.value.map((point) => point.count), 0)));
const failureMaximum = computed(() => niceMaximum(Math.max(...points.value.map((point) => point.failures), 0)));
const latencyMaximum = computed(() =>
    niceMaximum(Math.max(...points.value.flatMap((point) => [point.p95 ?? 0, point.averageMs ?? 0]), 0)),
);
const outline = computed(() =>
    curvePath(
        points.value.map((point) => point.count),
        countMaximum.value,
        plotWidth.value,
        BASELINE,
        TRAFFIC_HEIGHT,
    ),
);
const failures = computed(() =>
    points.value.flatMap((point, index) => {
        if (point.failures === 0) {
            return [];
        }

        const gap = slotWidth.value > 6 ? 2 : 0;

        return [
            {
                index,
                x: round(index * slotWidth.value + gap / 2),
                width: round(Math.max(1.5, slotWidth.value - gap)),
                height: round(Math.max(2, (point.failures / failureMaximum.value) * FAILURE_HEIGHT)),
            },
        ];
    }),
);

function latencyLine(read: (point: MetricPoint) => number | null): string {
    return linePath(points.value.map(read), latencyMaximum.value, plotWidth.value, LATENCY_BOTTOM, LATENCY_HEIGHT);
}

const p95Line = computed(() => latencyLine((point) => point.p95));
const averageLine = computed(() => latencyLine((point) => point.averageMs));
const hasLatency = computed(() => points.value.some((point) => point.p95 !== null || point.averageMs !== null));
const chartHeight = computed(() => (hasLatency.value ? HEIGHT : BASELINE + FAILURE_HEIGHT + 26));

const times = computed(() => {
    const first = points.value[0];
    const last = points.value.at(-1);

    if (first === undefined || last === undefined) {
        return null;
    }

    const from = new Date(first.startsAt).getTime();

    return { from, to: new Date(last.startsAt).getTime() + props.series.resolutionSeconds * 1000 };
});
const ticks = computed(() => {
    if (times.value === null) {
        return [];
    }

    const wanted = Math.max(2, Math.floor(plotWidth.value / 110));

    return timeTicks(times.value.from, times.value.to, wanted)
        .map((moment) => ({
            x: xOf(moment.getTime()),
            label: labelOf(moment),
        }))
        .filter((tick) => tick.x < plotWidth.value - LABEL_ROOM);
});
const releases = computed(() => {
    const span = times.value;

    if (span === null) {
        return [];
    }

    const marks = (props.series.releases ?? []).flatMap((release) => {
        const position = (new Date(release.deployedAt).getTime() - span.from) / (span.to - span.from);

        return position < 0 || position > 1 ? [] : [{ ...release, position }];
    });
    let lastLabelEnd = -Infinity;

    return groupMarks(marks, plotWidth.value, () => FLAG_ROOM).map((group) => {
        const x = round((group.marks[0]?.position ?? 0) * plotWidth.value);
        const isLabelled = x > lastLabelEnd && x < plotWidth.value - 60;

        if (isLabelled) {
            lastLabelEnd = x + 90;
        }

        return {
            x,
            isLabelled,
            name: group.marks.map((release) => release.version).join(', '),
            label: group.marks.length === 1 ? group.marks[0]?.version : counted('strip.releases', group.marks.length),
        };
    });
});

function xOf(time: number): number {
    if (times.value === null) {
        return 0;
    }

    return round(((time - times.value.from) / (times.value.to - times.value.from)) * plotWidth.value);
}

function labelOf(moment: Date): string {
    if (props.range === '7d' || props.range === '30d') {
        return format.value.day(moment);
    }

    return moment.getHours() === 0 && moment.getMinutes() === 0
        ? format.value.weekday(moment)
        : format.value.clock(moment);
}

function periodOf(point: MetricPoint): string {
    const end = new Date(new Date(point.startsAt).getTime() + props.series.resolutionSeconds * 1000);

    return `${format.value.moment(point.startsAt)} ${t('chart.until')} ${format.value.clock(end)}`;
}

const reading = computed(() => (cursor.value === null ? null : (points.value[cursor.value] ?? null)));
const shown = computed(() => reading.value ?? props.series.totals);
const shownPeriod = computed(() => (reading.value === null ? t(`range.${props.range}`) : periodOf(reading.value)));
const sliderText = computed(() =>
    reading.value === null
        ? t('strip.sliderIdle')
        : t('chart.reading', {
              period: periodOf(reading.value),
              count: format.value.number(reading.value.count),
              failures: format.value.number(reading.value.failures),
              p95: reading.value.p95 === null ? t('common.noData') : format.value.duration(reading.value.p95),
          }),
);
const tablePoints = computed(() =>
    points.value
        .filter((point) => point.count > 0)
        .slice(-TABLE_ROWS)
        .reverse(),
);

function latency(value: number | null): string {
    return value === null ? t('common.noData') : format.value.duration(value);
}
</script>

<template>
    <figure>
        <div class="flex flex-wrap items-end justify-between gap-x-8 gap-y-3">
            <dl class="grid grid-cols-2 gap-x-8 gap-y-3 sm:flex sm:flex-wrap">
                <div>
                    <dt class="flex items-center gap-2 text-xs text-ink-2">
                        <svg width="12" height="10" aria-hidden="true">
                            <path d="M0 1h12v9H0z" class="fill-trace-wash" />
                            <path d="M0 1h12" class="stroke-trace" stroke-width="2" />
                        </svg>
                        {{ handledLabel }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ format.number(shown.count) }}</dd>
                </div>
                <div>
                    <dt class="flex items-center gap-2 text-xs text-ink-2">
                        <svg width="8" height="10" aria-hidden="true">
                            <path d="M0 0h8v10H0z" class="fill-critical" />
                        </svg>
                        {{ t('chart.failed') }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ format.number(shown.failures) }}</dd>
                </div>
                <div v-if="hasLatency">
                    <dt class="flex items-center gap-2 text-xs text-ink-2">
                        <svg width="14" height="4" aria-hidden="true">
                            <path d="M0 2h14" class="stroke-ink" stroke-width="2" />
                        </svg>
                        {{ t('chart.p95') }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ latency(shown.p95) }}</dd>
                </div>
                <div v-if="hasLatency">
                    <dt class="flex items-center gap-2 text-xs text-ink-2">
                        <svg width="14" height="4" aria-hidden="true">
                            <path d="M0 2h14" class="stroke-trace" stroke-width="2" stroke-dasharray="3 2" />
                        </svg>
                        {{ t('chart.average') }}
                    </dt>
                    <dd class="text-xl font-semibold">{{ latency(shown.averageMs) }}</dd>
                </div>
            </dl>
            <p class="flex items-center gap-4 text-sm text-ink-2">
                <span class="tnum">{{ shownPeriod }}</span>
                <button type="button" class="link min-h-6" @click="isTable = !isTable">
                    {{ isTable ? t('chart.showChart') : t('chart.showTable') }}
                </button>
            </p>
        </div>

        <div v-show="!isTable" ref="root" class="mt-4">
            <div class="relative" :style="{ height: `${chartHeight}px` }">
                <svg :width="width" :height="chartHeight" class="absolute inset-0 text-xs" aria-hidden="true">
                    <defs>
                        <linearGradient id="recording-fade" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="var(--trace)" stop-opacity="0.28" />
                            <stop offset="1" stop-color="var(--trace)" stop-opacity="0.02" />
                        </linearGradient>
                    </defs>
                    <g :transform="`translate(${GUTTER} 0)`">
                        <rect
                            v-if="cursor !== null"
                            :x="cursor * slotWidth"
                            :y="TOP"
                            :width="Math.max(slotWidth, 1.5)"
                            :height="chartHeight - TOP - 26"
                            class="fill-sunken"
                        />
                        <template v-for="share in [1, 0.5]" :key="share">
                            <path :d="`M0 ${BASELINE - share * TRAFFIC_HEIGHT}H${plotWidth}`" class="stroke-line" />
                            <text
                                x="-10"
                                :y="BASELINE - share * TRAFFIC_HEIGHT + 4"
                                text-anchor="end"
                                class="fill-ink-2 tnum"
                            >
                                {{ format.compact(countMaximum * share) }}
                            </text>
                        </template>
                        <text x="-10" :y="BASELINE + 4" text-anchor="end" class="fill-ink-2 tnum">0</text>
                        <path :d="closeToBaseline(outline, BASELINE)" fill="url(#recording-fade)" />
                        <path :d="outline" class="stroke-trace" fill="none" stroke-width="2" stroke-linejoin="round" />
                        <path :d="`M0 ${BASELINE}H${plotWidth}`" class="stroke-line-strong" />
                        <rect
                            v-for="column in failures"
                            :key="column.index"
                            :x="column.x"
                            :y="BASELINE + 1"
                            :width="column.width"
                            :height="column.height"
                            class="fill-critical"
                        />
                        <text
                            v-if="failures.length > 0"
                            x="-10"
                            :y="BASELINE + FAILURE_HEIGHT + 4"
                            text-anchor="end"
                            class="fill-ink-2 tnum"
                        >
                            {{ format.compact(failureMaximum) }}
                        </text>

                        <template v-if="hasLatency">
                            <template v-for="share in [1, 0.5]" :key="`latency-${share}`">
                                <path
                                    :d="`M0 ${LATENCY_BOTTOM - share * LATENCY_HEIGHT}H${plotWidth}`"
                                    class="stroke-line"
                                />
                                <text
                                    x="-10"
                                    :y="LATENCY_BOTTOM - share * LATENCY_HEIGHT + 4"
                                    text-anchor="end"
                                    class="fill-ink-2 tnum"
                                >
                                    {{ format.duration(latencyMaximum * share) }}
                                </text>
                            </template>
                            <path :d="`M0 ${LATENCY_BOTTOM}H${plotWidth}`" class="stroke-line-strong" />
                            <path
                                :d="averageLine"
                                class="stroke-trace"
                                fill="none"
                                stroke-width="2"
                                stroke-dasharray="5 3"
                                stroke-linejoin="round"
                            />
                            <path
                                :d="p95Line"
                                class="stroke-ink"
                                fill="none"
                                stroke-width="2"
                                stroke-linejoin="round"
                                stroke-linecap="round"
                            />
                        </template>

                        <g v-for="release in releases" :key="release.name">
                            <title>{{ release.name }}</title>
                            <path :d="`M${release.x} 4V${chartHeight - 26}`" class="stroke-ink-3" />
                            <path :d="`M${release.x} 4l8 4-8 4z`" class="fill-ink-2" />
                            <text v-if="release.isLabelled" :x="release.x + 12" y="12" class="fill-ink-2">
                                {{ release.label }}
                            </text>
                        </g>
                        <text
                            v-for="tick in ticks"
                            :key="tick.x"
                            :x="tick.x"
                            :y="chartHeight - 8"
                            class="fill-ink-2 tnum"
                        >
                            {{ tick.label }}
                        </text>
                    </g>
                </svg>
                <div
                    class="absolute inset-y-0 right-0 cursor-crosshair touch-pan-y"
                    :style="{ left: `${GUTTER}px` }"
                    role="slider"
                    tabindex="0"
                    :aria-label="t('chart.slider', { name: handledLabel })"
                    aria-valuemin="0"
                    :aria-valuemax="Math.max(points.length - 1, 0)"
                    :aria-valuenow="cursor ?? Math.max(points.length - 1, 0)"
                    :aria-valuetext="sliderText"
                    @pointermove="move"
                    @pointerleave="clear"
                    @focus="startReading"
                    @blur="clear"
                    @keydown="step"
                />
            </div>
        </div>

        <div
            v-if="isTable"
            class="mt-4 max-h-96 overflow-y-auto"
            tabindex="0"
            role="region"
            :aria-label="t('chart.tableLabel')"
        >
            <table class="data-table data-table-bare">
                <thead>
                    <tr>
                        <th scope="col">{{ t('chart.period') }}</th>
                        <th scope="col" class="num">{{ handledLabel }}</th>
                        <th scope="col" class="num">{{ t('chart.failed') }}</th>
                        <th v-if="hasLatency" scope="col" class="num">{{ t('chart.p95') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="point in tablePoints" :key="point.startsAt">
                        <td class="tnum">{{ format.moment(point.startsAt) }}</td>
                        <td class="num">{{ format.number(point.count) }}</td>
                        <td class="num">{{ format.number(point.failures) }}</td>
                        <td v-if="hasLatency" class="num">{{ latency(point.p95) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <figcaption class="sr-only">
            {{ counted('chart.caption', series.totals.count, { failures: format.number(series.totals.failures) }) }}
        </figcaption>
    </figure>
</template>
