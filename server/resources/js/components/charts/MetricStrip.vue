<script setup lang="ts">
import { computed } from 'vue';
import type { EnvironmentSummary, Overview, Status } from '@/api/types';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import { useText } from '@/i18n';
import { closeToBaseline, curvePath, round } from '@/lib/strip';

const props = defineProps<{ environments: EnvironmentSummary[]; counts: Overview['counts'] }>();
const WIDTH = 240;
const HEIGHT = 44;
const MOST_LATENCIES = 16;
const MOST_MARKS = 20;
const SMALLEST_SHOWN_PERCENT = 0.1;
const FILLS: Record<Status, string> = {
    ok: 'bg-ok',
    warning: 'bg-warning-mark',
    critical: 'bg-critical',
    silent: 'bg-silent',
    unknown: 'bg-line-strong',
};
const { t, format, counted } = useText();

function total(values: number[]): number {
    return values.reduce((sum, value) => sum + value, 0);
}

function byHour(read: (environment: EnvironmentSummary) => number[]): number[] {
    const slots = props.environments[0]?.activity.length ?? 0;

    return Array.from({ length: slots }, (_, slot) =>
        total(props.environments.map((environment) => read(environment)[slot] ?? 0)),
    );
}

const handled = computed(() => byHour((environment) => environment.activity));
const failed = computed(() => byHour((environment) => environment.failures));
const handledTotal = computed(() => total(handled.value));
const failedTotal = computed(() => total(failed.value));
const failedPercent = computed(() => (100 * failedTotal.value) / Math.max(handledTotal.value, failedTotal.value, 1));
const perMinute = computed(() => total(props.environments.map((environment) => environment.requestsPerMinute ?? 0)));
const curve = computed(() => curvePath(handled.value, Math.max(...handled.value, 0), WIDTH, HEIGHT - 1, HEIGHT - 6));
const failureColumns = computed(() => {
    const slot = WIDTH / Math.max(failed.value.length, 1);
    const most = Math.max(...failed.value, 1);

    return failed.value.map((count, index) => {
        const height = count === 0 ? 2 : Math.max(5, (count / most) * (HEIGHT - 4));

        return {
            index,
            hasFailed: count > 0,
            x: round(index * slot + 1.5),
            y: round(HEIGHT - height),
            width: round(slot - 3),
            height: round(height),
        };
    });
});
const latencies = computed(() =>
    props.environments
        .flatMap((environment) =>
            environment.p95 === null
                ? []
                : [
                      {
                          id: environment.environmentId,
                          name: `${environment.projectName} ${environment.environmentName}`,
                          p95: environment.p95,
                      },
                  ],
        )
        .sort((left, right) => right.p95 - left.p95)
        .slice(0, MOST_LATENCIES),
);
const slowest = computed(() => latencies.value[0] ?? null);
const services = computed(() => props.environments.flatMap((environment) => environment.services));
const reporting = computed(() => props.counts.services - props.counts.silentServices);
</script>

<template>
    <dl class="metric-strip">
        <div class="metric">
            <dt>{{ t('overview.handledTitle') }}</dt>
            <dd class="metric-value">{{ format.compact(handledTotal) }}</dd>
            <dd class="metric-note">{{ t('overview.rate', { n: format.decimal(perMinute) }) }}</dd>
            <dd class="metric-picture" aria-hidden="true">
                <svg class="h-11 w-full" :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id="metric-fade" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="var(--trace)" stop-opacity="0.3" />
                            <stop offset="1" stop-color="var(--trace)" stop-opacity="0.02" />
                        </linearGradient>
                    </defs>
                    <path :d="closeToBaseline(curve, HEIGHT)" fill="url(#metric-fade)" />
                    <path
                        :d="curve"
                        class="stroke-trace"
                        fill="none"
                        stroke-width="1.75"
                        vector-effect="non-scaling-stroke"
                    />
                </svg>
            </dd>
        </div>
        <div class="metric">
            <dt>{{ t('overview.failedTitle') }}</dt>
            <dd class="metric-value" :class="failedTotal > 0 ? 'text-critical' : undefined">
                {{ format.compact(failedTotal) }}
            </dd>
            <dd class="metric-note">
                {{
                    failedTotal === 0
                        ? t('overview.noFailures')
                        : failedPercent < SMALLEST_SHOWN_PERCENT
                          ? t('overview.fewFailures')
                          : t('overview.failedShare', { share: format.percent(failedPercent) })
                }}
            </dd>
            <dd class="metric-picture" aria-hidden="true">
                <svg class="h-11 w-full" :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" preserveAspectRatio="none">
                    <rect
                        v-for="column in failureColumns"
                        :key="column.index"
                        :x="column.x"
                        :y="column.y"
                        :width="column.width"
                        :height="column.height"
                        :class="column.hasFailed ? 'fill-critical' : 'fill-line-strong'"
                    />
                </svg>
            </dd>
        </div>
        <div class="metric">
            <dt>{{ t('overview.slowestTitle') }}</dt>
            <dd class="metric-value">{{ slowest ? format.duration(slowest.p95) : t('common.noData') }}</dd>
            <dd class="metric-note truncate">{{ slowest?.name ?? t('overview.noLatency') }}</dd>
            <dd class="metric-picture flex items-end gap-1" aria-hidden="true">
                <span
                    v-for="(latency, index) in latencies"
                    :key="latency.id"
                    class="max-w-10 flex-1 rounded-t-[3px]"
                    :class="index === 0 ? 'bg-trace' : 'bg-trace-wash'"
                    :style="{ height: `${Math.max(6, (100 * latency.p95) / (slowest?.p95 || 1))}%` }"
                />
            </dd>
        </div>
        <div class="metric">
            <dt>{{ t('overview.reportingTitle') }}</dt>
            <dd class="metric-value">
                {{ format.number(reporting) }}
                <span class="text-lg font-normal text-ink-3">{{
                    t('overview.ofServices', { n: format.number(counts.services) })
                }}</span>
            </dd>
            <dd class="metric-note">
                {{
                    counts.services === 0
                        ? t('overview.noServices')
                        : counts.silentServices === 0
                          ? t('overview.everyService')
                          : counted('overview.silentServices', counts.silentServices)
                }}
            </dd>
            <dd
                v-if="services.length <= MOST_MARKS"
                class="metric-picture flex flex-wrap content-end gap-1.5"
                aria-hidden="true"
            >
                <StatusGlyph v-for="service in services" :key="service.id" :status="service.status" />
            </dd>
            <dd v-else class="metric-picture flex flex-wrap content-end gap-1" aria-hidden="true">
                <span
                    v-for="service in services"
                    :key="service.id"
                    class="h-4 min-w-1.5 flex-1 basis-3 rounded-[3px]"
                    :class="FILLS[service.status]"
                />
            </dd>
        </div>
    </dl>
</template>

<style scoped>
.metric-strip {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 1px;
    overflow: hidden;
    border-top: 1px solid var(--line);
    background: var(--line);
}

.metric {
    display: flex;
    min-width: 0;
    flex-direction: column;
    background: var(--sheet);
    padding: 1rem;
}

.metric dt {
    color: var(--ink-2);
    font-weight: 500;
}

.metric-value {
    margin-top: 0.125rem;
    font-size: 1.625rem;
    font-weight: 600;
    letter-spacing: -0.03em;
    line-height: 2.125rem;
    font-variant-numeric: tabular-nums;
}

.metric-note {
    color: var(--ink-2);
    font-size: 0.8125rem;
    line-height: 1.25rem;
}

.metric-picture {
    height: 2.75rem;
    margin-top: 0.875rem;
}

@media (min-width: 68rem) {
    .metric-strip {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }

    .metric {
        padding: 1.125rem 1.5rem 1.25rem;
    }
}
</style>
