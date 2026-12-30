<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import type { EnvironmentSummary, Place, ProblemSummary, ReleaseMark } from '@/api/types';
import Moment from '@/components/ui/Moment.vue';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useNow } from '@/composables/useNow';
import { useSlotCursor } from '@/composables/useSlotCursor';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { HOURS_ON_STRIP, hourTicks, nightBands, round, slotStart, stripStart } from '@/lib/strip';
import ReleaseFlag from './ReleaseFlag.vue';
import StripTrace from './StripTrace.vue';

export interface StripGroup {
    key: string;
    title: string;
    note: string;
    to: RouteLocationRaw;
    environments: EnvironmentSummary[];
}

const props = withDefaults(
    defineProps<{
        environments?: EnvironmentSummary[];
        groups?: StripGroup[];
        problems?: ProblemSummary[];
        releases?: (ReleaseMark & { place: Place })[];
        showsProject?: boolean;
    }>(),
    { environments: () => [], groups: () => [], problems: () => [], releases: () => [], showsProject: true },
);

const now = useNow();
const { t, format, counted } = useText();
const { slug } = useWorkspace();
const { index: cursor, move, clear, step, start: startReading } = useSlotCursor(() => HOURS_ON_STRIP);
const sections = computed<(Partial<StripGroup> & Pick<StripGroup, 'key' | 'environments'>)[]>(() =>
    props.groups.length > 0 ? props.groups : [{ key: 'all', environments: props.environments }],
);
const rows = computed(() => sections.value.flatMap((section) => section.environments));
const startsAt = computed(() => rows.value[0]?.activityStartsAt ?? stripStart(now.value).toISOString());
const start = computed(() => new Date(startsAt.value));
const bands = computed(() => nightBands(start.value));
const ticks = computed(() => hourTicks(start.value, 3));
const cursorLabel = computed(() => {
    if (cursor.value === null) {
        return null;
    }

    const from = slotStart(start.value, cursor.value);

    return t('strip.hour', {
        from: format.value.clock(from),
        to: format.value.clock(slotStart(start.value, cursor.value + 1)),
    });
});
const sliderText = computed(() => {
    const index = cursor.value;

    if (index === null || cursorLabel.value === null) {
        return t('strip.sliderIdle');
    }

    const failed = rows.value
        .filter((environment) => (environment.failures[index] ?? 0) > 0)
        .map((environment) =>
            t('strip.failedIn', {
                n: format.value.number(environment.failures[index] ?? 0),
                name: `${environment.projectName} ${environment.environmentName}`,
            }),
        );

    return [cursorLabel.value, ...(failed.length === 0 ? [t('strip.nothingFailed')] : failed)].join(', ');
});

function sum(values: number[]): number {
    return values.reduce((total, value) => total + value, 0);
}

function summaryOf(environment: EnvironmentSummary): string {
    return t('strip.summary', {
        handled: format.value.number(sum(environment.activity)),
        failed: format.value.number(sum(environment.failures)),
    });
}

function problemsOf(environment: EnvironmentSummary) {
    return props.problems.filter((problem) => problem.place.environmentId === environment.environmentId);
}

function releasesOf(environment: EnvironmentSummary) {
    return props.releases.filter((release) => release.place.environmentId === environment.environmentId);
}

function silentServiceOf(environment: EnvironmentSummary): string | null {
    const silent = environment.services.find((service) => service.status === 'silent');

    return environment.status === 'silent' && silent !== undefined ? silent.name : null;
}

function linkTo(environment: EnvironmentSummary) {
    return { name: 'environment', params: { workspace: slug.value, environment: environment.environmentId } };
}
</script>

<template>
    <figure class="strip-sheet">
        <div class="strip-row strip-head text-xs text-ink-2">
            <div class="strip-name" />
            <div
                class="relative h-9 cursor-crosshair"
                role="slider"
                tabindex="0"
                :aria-label="t('strip.slider')"
                aria-valuemin="0"
                :aria-valuemax="HOURS_ON_STRIP - 1"
                :aria-valuenow="cursor ?? HOURS_ON_STRIP - 1"
                :aria-valuetext="sliderText"
                @pointermove="move"
                @pointerleave="clear"
                @focus="startReading"
                @blur="clear"
                @keydown="step"
            >
                <span
                    v-for="(tick, index) in ticks"
                    :key="tick.position"
                    class="absolute bottom-1.5 whitespace-nowrap tnum"
                    :class="[
                        tick.isMidnight ? 'font-semibold text-ink' : undefined,
                        index % 2 === 1 ? 'strip-tick-extra' : undefined,
                    ]"
                    :style="{ left: `${round(tick.position * 100)}%` }"
                    >{{ tick.isMidnight ? format.weekday(tick.startsAt) : format.clock(tick.startsAt) }}</span
                >
            </div>
            <div class="strip-values strip-values-head items-end pb-1.5">
                <span v-if="cursorLabel" class="col-span-3 text-right font-semibold text-ink tnum">{{
                    cursorLabel
                }}</span>
                <template v-else>
                    <span class="text-right">{{ t('strip.perMinute') }}</span>
                    <span class="text-right">{{ t('strip.errors') }}</span>
                    <span class="text-right">{{ t('strip.p95') }}</span>
                </template>
            </div>
        </div>
        <template v-for="section in sections" :key="section.key">
            <div v-if="section.to" class="flex flex-wrap items-baseline gap-x-3 border-b border-line pt-6 pb-2">
                <h2 class="text-lg font-semibold">
                    <RouterLink :to="section.to" class="no-underline hover:underline">{{ section.title }}</RouterLink>
                </h2>
                <p class="text-sm text-ink-2">{{ section.note }}</p>
            </div>
            <div v-for="environment in section.environments" :key="environment.environmentId" class="strip-row">
                <div class="strip-name flex min-w-0 items-start gap-2.5 self-center py-2">
                    <StatusMark :status="environment.status" hide-label class="mt-1" />
                    <div class="min-w-0">
                        <RouterLink :to="linkTo(environment)" class="font-semibold no-underline hover:underline">{{
                            showsProject ? environment.projectName : environment.environmentName
                        }}</RouterLink>
                        <p class="text-xs text-ink-2">
                            <template v-if="showsProject">{{ environment.environmentName }}</template>
                            <template v-if="silentServiceOf(environment)">
                                {{ showsProject ? ', ' : ''
                                }}{{ t('strip.silentService', { name: silentServiceOf(environment) }) }}
                            </template>
                            <template v-else-if="environment.status === 'silent' && environment.lastEventAt">
                                {{ showsProject ? ', ' : '' }}{{ t('strip.silent') }}
                                <Moment :at="environment.lastEventAt" />
                            </template>
                            <template v-else-if="!showsProject">{{
                                environment.release ?? t('common.noRelease')
                            }}</template>
                        </p>
                    </div>
                </div>
                <div class="flex cursor-crosshair touch-pan-y items-stretch" @pointermove="move" @pointerleave="clear">
                    <StripTrace
                        :activity="environment.activity"
                        :failures="environment.failures"
                        :start="start"
                        :bands="bands"
                        :cursor="cursor"
                        :releases="releasesOf(environment)"
                        :problems="problemsOf(environment)"
                        :has-marks="problems.length + releases.length > 0"
                        :summary="summaryOf(environment)"
                    />
                </div>
                <div class="strip-values self-center py-2">
                    <template v-if="cursor !== null">
                        <span class="col-span-2 text-right">{{
                            t('strip.handled', { n: format.compact(environment.activity[cursor] ?? 0) })
                        }}</span>
                        <span
                            class="text-right"
                            :class="
                                (environment.failures[cursor] ?? 0) > 0 ? 'font-semibold text-critical' : 'text-ink-3'
                            "
                            >{{ t('strip.failed', { n: format.compact(environment.failures[cursor] ?? 0) }) }}</span
                        >
                    </template>
                    <template v-else>
                        <span class="text-right">
                            <span class="strip-caption">{{ t('strip.perMinute') }}</span>
                            {{
                                environment.requestsPerMinute === null
                                    ? t('common.noData')
                                    : format.decimal(environment.requestsPerMinute)
                            }}
                        </span>
                        <span
                            class="text-right"
                            :class="(environment.errorPercent ?? 0) >= 1 ? 'font-semibold text-critical' : undefined"
                        >
                            <span class="strip-caption">{{ t('strip.errors') }}</span>
                            {{
                                environment.errorPercent === null
                                    ? t('common.noData')
                                    : format.percent(environment.errorPercent)
                            }}
                        </span>
                        <span class="text-right">
                            <span class="strip-caption">{{ t('strip.p95') }}</span>
                            {{ environment.p95 === null ? t('common.noData') : format.duration(environment.p95) }}
                        </span>
                    </template>
                </div>
            </div>
        </template>
        <figcaption class="flex flex-wrap gap-x-6 gap-y-1 py-3 text-xs text-ink-2">
            <span class="inline-flex items-center gap-2">
                <svg width="18" height="10" aria-hidden="true">
                    <path d="M0 10V7c5 0 5-6 9-6s4 5 9 5v4z" class="fill-trace-wash" />
                    <path d="M0 7c5 0 5-6 9-6s4 5 9 5" fill="none" class="stroke-trace" stroke-width="1.5" />
                </svg>
                {{ t('strip.legendActivity') }}
            </span>
            <span class="inline-flex items-center gap-2">
                <svg width="8" height="10" aria-hidden="true"><path d="M0 0h8v10H0z" class="fill-critical" /></svg>
                {{ t('strip.legendFailures') }}
            </span>
            <span v-if="releases.length > 0" class="inline-flex items-center gap-2">
                <ReleaseFlag />
                {{ t('strip.legendRelease') }}
            </span>
            <span v-if="problems.length > 0" class="inline-flex items-center gap-2">
                <StatusGlyph status="critical" :size="13" />
                {{ t('strip.legendProblem') }}
            </span>
            <span class="inline-flex items-center gap-2"
                ><span class="size-2.5 rounded-[2px] bg-line" aria-hidden="true" />{{ t('strip.legendNight') }}</span
            >
            <span class="sr-only">{{ counted('count.environments', rows.length) }}</span>
        </figcaption>
    </figure>
</template>

<style scoped>
.strip-tick-extra {
    display: none;
}

.strip-sheet {
    container-type: inline-size;
    border-radius: var(--radius-lg);
    background: var(--sheet);
    box-shadow: var(--shadow-card);
    padding-inline: 1rem;
}

.strip-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    border-bottom: 1px solid var(--line);
}

.strip-values {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    column-gap: 0.75rem;
}

.strip-values-head {
    display: none;
}

.strip-row:not(.strip-head) .strip-values > * {
    text-align: left;
}

.strip-caption {
    display: block;
    color: var(--ink-2);
    font-size: 0.8125rem;
    line-height: 1.125rem;
}

@media (min-width: 52rem) {
    .strip-sheet {
        padding-inline: 1.5rem;
    }
}

@container (min-width: 40rem) {
    .strip-row {
        grid-template-columns: 11rem minmax(0, 1fr) 13.5rem;
        column-gap: 1rem;
    }

    .strip-values {
        display: grid;
        grid-template-columns: 4fr 3fr 4fr;
    }

    .strip-row:not(.strip-head) .strip-values > * {
        text-align: right;
    }

    .strip-caption {
        display: none;
    }
}

@container (min-width: 60rem) {
    .strip-row {
        grid-template-columns: 14rem minmax(0, 1fr) 13.5rem;
    }

    .strip-tick-extra {
        display: block;
    }
}
</style>
