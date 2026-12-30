<script setup lang="ts">
import { computed } from 'vue';
import type { Service } from '@/api/types';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { useText } from '@/i18n';
import { humanize } from '@/lib/words';
import { sortBySeverity } from '@/lib/services';

const { t, known } = useText();
const { query, environment } = useEnvironment();
const services = computed(() => sortBySeverity(environment.value?.serviceList ?? []));

function named(ids: number[]): Service[] {
    return services.value.filter((service) => ids.includes(service.id));
}

function dependants(id: number): Service[] {
    return services.value.filter((service) => service.dependsOn.includes(id));
}
</script>

<template>
    <QueryState :query="query">
        <EmptyState v-if="services.length === 0" :title="t('service.none')" :text="t('service.noneText')" />
        <ul v-else class="card-list">
            <li
                v-for="service in services"
                :id="`service-${service.id}`"
                :key="service.id"
                class="grid gap-x-10 gap-y-4 border-b border-line py-5 lg:grid-cols-[17rem_minmax(0,1fr)]"
            >
                <div>
                    <h2 class="text-lg font-semibold">{{ service.name }}</h2>
                    <p class="mt-1 flex flex-wrap gap-x-1.5">
                        <StatusMark :status="service.status" class="font-semibold" />
                        <span v-if="service.statusSince" class="text-ink-2"
                            >{{ t('service.since') }} <Moment :at="service.statusSince"
                        /></span>
                    </p>
                    <p class="text-sm text-ink-2">
                        {{ known(`serviceKind.${service.kind}`, humanize(service.kind)) }}, {{ t('service.lastSeen') }}
                        <Moment :at="service.lastSeenAt" />
                    </p>
                    <p v-if="service.release" class="text-sm text-ink-2">
                        {{ t('environment.release', { version: service.release }) }}
                    </p>
                </div>
                <div class="min-w-0 space-y-4">
                    <dl
                        v-if="service.dependsOn.length > 0 || dependants(service.id).length > 0"
                        class="flex flex-wrap gap-x-12 gap-y-3"
                    >
                        <div
                            v-for="side in [
                                { key: 'needs', list: named(service.dependsOn) },
                                { key: 'neededBy', list: dependants(service.id) },
                            ].filter((entry) => entry.list.length > 0)"
                            :key="side.key"
                        >
                            <dt class="text-sm text-ink-2">{{ t(`service.${side.key}`) }}</dt>
                            <dd class="flex flex-wrap gap-x-5">
                                <a
                                    v-for="other in side.list"
                                    :key="other.id"
                                    :href="`#service-${other.id}`"
                                    class="flex items-center gap-1.5 no-underline hover:underline"
                                >
                                    <StatusMark :status="other.status" hide-label :size="14" />{{ other.name }}
                                </a>
                            </dd>
                        </div>
                    </dl>
                    <table v-if="service.health.length > 0" class="data-table data-table-bare max-w-2xl">
                        <caption class="sr-only">
                            {{
                                t('service.checksOf', { name: service.name })
                            }}
                        </caption>
                        <thead class="sr-only">
                            <tr>
                                <th scope="col">{{ t('service.check') }}</th>
                                <th scope="col">{{ t('service.value') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="check in service.health" :key="check.name" class="last:*:border-0">
                                <td>
                                    <StatusMark :status="check.status" hide-label class="mr-2.5 align-middle" />{{
                                        check.name
                                    }}<span v-if="check.output" class="block pl-6.5 text-sm break-words text-ink-2">{{
                                        check.output
                                    }}</span>
                                </td>
                                <td class="num">{{ check.value ?? t(`status.${check.status}`) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="text-sm text-ink-2">{{ t('service.noChecks') }}</p>
                </div>
            </li>
        </ul>
    </QueryState>
</template>
