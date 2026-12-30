<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import type { EnvironmentDetail } from '@/api/types';
import QuietDialog from '@/components/QuietDialog.vue';
import Moment from '@/components/ui/Moment.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SectionNav from '@/components/ui/SectionNav.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { useNow } from '@/composables/useNow';
import { setPageTitle } from '@/composables/usePageTitle';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t, counted, format } = useText();
const route = useRoute();
const now = useNow();
const { slug, isOwner } = useWorkspace();
const { id, query, environment } = useEnvironment();
const isQuietOpen = ref(false);
const links = computed(() =>
    ['', 'jobs', 'queues', 'schedule', 'services', 'events'].map((pane) => {
        const name = pane === '' ? 'environment' : `environment-${pane}`;

        return {
            key: name,
            label: t(`environment.pane.${pane === '' ? 'requests' : pane}`),
            to: {
                name,
                params: { workspace: slug.value, environment: id.value },
                query: route.query.range === undefined ? {} : { range: route.query.range },
            },
            isCurrent: route.name === name,
        };
    }),
);

function openProblems(data: EnvironmentDetail): number {
    return data.openProblems.critical + data.openProblems.warning;
}

function isQuiet(data: EnvironmentDetail): boolean {
    return data.quietUntil !== null && new Date(data.quietUntil) > now.value;
}

setPageTitle(() =>
    environment.value === null
        ? t('nav.projects')
        : `${environment.value.projectName} ${environment.value.environmentName}`,
);
</script>

<template>
    <QueryState :query="query" is-page>
        <template #default="{ data }">
            <div class="page pt-9 pb-16 md:pt-12">
                <PageHead
                    :title="`${data.projectName} ${data.environmentName}`"
                    :crumbs="[
                        { label: t('nav.projects'), to: { name: 'projects', params: { workspace: slug } } },
                        {
                            label: data.projectName,
                            to: { name: 'project', params: { workspace: slug, project: data.projectSlug } },
                        },
                    ]"
                >
                    <template v-if="isOwner" #actions>
                        <button type="button" class="btn" @click="isQuietOpen = true">
                            {{ isQuiet(data) ? t('quiet.change') : t('quiet.start') }}
                        </button>
                        <RouterLink
                            :to="{ name: 'settings-environment', params: { workspace: slug, environment: id } }"
                            class="btn"
                            >{{ t('environment.settings') }}</RouterLink
                        >
                    </template>
                    <template #below>
                        <p class="mt-2 flex flex-wrap items-center gap-x-5 gap-y-1 text-ink-2">
                            <StatusMark :status="data.status" class="font-semibold text-ink" />
                            <RouterLink
                                v-if="openProblems(data) > 0"
                                :to="{ name: 'problems', params: { workspace: slug }, query: { environment: id } }"
                                class="link text-ink"
                                >{{ counted('count.problems', openProblems(data)) }}</RouterLink
                            >
                            <span>{{ t('environment.lastEvent') }} <Moment :at="data.lastEventAt" /></span>
                            <span v-if="data.release">{{ t('environment.release', { version: data.release }) }}</span>
                            <span v-if="isQuiet(data) && data.quietUntil" class="font-semibold text-ink">{{
                                t('quiet.until', { time: format.moment(data.quietUntil) })
                            }}</span>
                        </p>
                    </template>
                </PageHead>
                <SectionNav class="mt-7" :links="links" :label="t('environment.panes')" />
                <div class="pt-8"><RouterView /></div>
                <QuietDialog v-model:open="isQuietOpen" :environment-id="id" :is-quiet="isQuiet(data)" />
            </div>
        </template>
    </QueryState>
</template>
