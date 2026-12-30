<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import type { EnvironmentDetail } from '@/api/types';
import QuietDialog from '@/components/QuietDialog.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { useNow } from '@/composables/useNow';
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

const title = computed(() =>
    environment.value === null ? null : `${environment.value.projectName} ${environment.value.environmentName}`,
);
const crumbs = computed(() => {
    const all = [{ label: t('nav.projects'), to: { name: 'projects', params: { workspace: slug.value } } }];

    if (environment.value !== null) {
        const { projectName, projectSlug } = environment.value;
        const params = { workspace: slug.value, project: projectSlug };
        all.push({ label: projectName, to: { name: 'project', params } });
    }

    return all;
});
</script>

<template>
    <PageFrame :title="title" :query="query" :crumbs="crumbs" :tabs="links" :tabs-label="t('environment.panes')">
        <template v-if="isOwner" #actions>
            <button type="button" class="btn" @click="isQuietOpen = true">
                {{ environment && isQuiet(environment) ? t('quiet.change') : t('quiet.start') }}
            </button>
            <RouterLink
                :to="{ name: 'settings-environment', params: { workspace: slug, environment: id } }"
                class="btn"
                >{{ t('environment.settings') }}</RouterLink
            >
        </template>
        <template #below>
            <p v-if="environment" class="flex flex-wrap items-center gap-x-5 gap-y-1 text-ink-2">
                <StatusMark :status="environment.status" class="font-semibold text-ink" />
                <RouterLink
                    v-if="openProblems(environment) > 0"
                    :to="{ name: 'problems', params: { workspace: slug }, query: { environment: id } }"
                    class="link text-ink"
                    >{{ counted('count.problems', openProblems(environment)) }}</RouterLink
                >
                <span>{{ t('environment.lastEvent') }} <Moment :at="environment.lastEventAt" /></span>
                <span v-if="environment.release">{{ t('environment.release', { version: environment.release }) }}</span>
                <span v-if="isQuiet(environment) && environment.quietUntil" class="font-semibold text-ink">{{
                    t('quiet.until', { time: format.moment(environment.quietUntil) })
                }}</span>
            </p>
            <p v-else aria-hidden="true">&nbsp;</p>
        </template>
        <RouterView />
        <QuietDialog
            v-if="environment"
            v-model:open="isQuietOpen"
            :environment-id="id"
            :is-quiet="isQuiet(environment)"
        />
    </PageFrame>
</template>
