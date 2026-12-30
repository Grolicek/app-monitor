<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { EnvironmentDetail, Project } from '@/api/types';
import type { WithToken } from '@/api/endpoints';
import ConnectGuide from '@/components/settings/ConnectGuide.vue';
import EnvironmentForm from '@/components/settings/EnvironmentForm.vue';
import IssueConnectionForm from '@/components/settings/IssueConnectionForm.vue';
import ProjectForm from '@/components/settings/ProjectForm.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import Moment from '@/components/ui/Moment.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t } = useText();
const route = useRoute();
const router = useRouter();
const { slug, api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const projectSlug = computed(() => String(route.params.project));
const project = usePolling({
    key: () => ['project', projectSlug.value],
    load: (client, signal) => client.project(projectSlug.value, signal),
});
const isAdding = ref(false);
const isDeleting = ref(false);
const created = ref<{ name: string; token: string } | null>(null);
const isGuideOpen = ref(false);

function showToken(environment: WithToken<EnvironmentDetail>): void {
    isAdding.value = false;
    created.value = { name: environment.environmentName, token: environment.token };
    isGuideOpen.value = true;
}

function followRename(saved: Project): void {
    if (saved.slug !== projectSlug.value) {
        void router.replace({ name: 'settings-project', params: { workspace: slug.value, project: saved.slug } });
    }
}

async function remove(): Promise<void> {
    await api.value.deleteProject(projectSlug.value);
    await router.push({ name: 'settings-projects', params: { workspace: slug.value } });
    await refresh('projects', 'overview', 'problems');
    succeed(t('project.deleted'));
}

setPageTitle(() => project.data.value?.name ?? t('settings.projects'));
</script>

<template>
    <QueryState :query="project">
        <template #default="{ data }">
            <PageHead
                :title="data.name"
                :crumbs="[
                    { label: t('settings.projects'), to: { name: 'settings-projects', params: { workspace: slug } } },
                ]"
            />
            <div class="mt-7 border-t border-line-strong">
                <section class="settings-section" aria-labelledby="environments">
                    <div>
                        <h2 id="environments" class="text-xl font-semibold">{{ t('project.environments') }}</h2>
                        <p class="mt-1 text-sm text-ink-2">{{ t('project.environmentsText') }}</p>
                    </div>
                    <div>
                        <ul v-if="data.environments.length > 0" class="mb-5">
                            <li
                                v-for="environment in data.environments"
                                :key="environment.environmentId"
                                class="flex flex-wrap items-baseline justify-between gap-x-6 border-b border-line py-2.5 first:pt-0"
                            >
                                <span class="flex items-baseline gap-2.5">
                                    <StatusMark :status="environment.status" hide-label class="self-center" />
                                    <RouterLink
                                        :to="{
                                            name: 'settings-environment',
                                            params: { workspace: slug, environment: environment.environmentId },
                                        }"
                                        class="link font-semibold"
                                        >{{ environment.environmentName }}</RouterLink
                                    >
                                </span>
                                <span class="text-sm text-ink-2"
                                    ><template v-if="environment.lastEventAt"
                                        >{{ t('environment.lastEvent') }}
                                        <Moment :at="environment.lastEventAt" /></template
                                    ><template v-else>{{ t('environment.waiting') }}</template></span
                                >
                            </li>
                        </ul>
                        <button
                            type="button"
                            class="btn"
                            :class="data.environments.length === 0 ? 'btn-primary' : undefined"
                            @click="isAdding = true"
                        >
                            {{ t('environment.create') }}
                        </button>
                    </div>
                </section>
                <section class="settings-section" aria-labelledby="general">
                    <h2 id="general" class="text-xl font-semibold">{{ t('project.general') }}</h2>
                    <ProjectForm :key="data.id" :project="data" @saved="followRename" />
                </section>
                <section class="settings-section" aria-labelledby="issues">
                    <div>
                        <h2 id="issues" class="text-xl font-semibold">{{ t('issue.title') }}</h2>
                        <p class="mt-1 text-sm text-ink-2">{{ t('issue.text') }}</p>
                    </div>
                    <IssueConnectionForm :project="data.slug" />
                </section>
                <section class="settings-section" aria-labelledby="delete">
                    <h2 id="delete" class="text-xl font-semibold">{{ t('project.delete') }}</h2>
                    <div>
                        <p class="mb-4 max-w-prose">{{ t('project.deleteText') }}</p>
                        <button type="button" class="btn btn-danger" @click="isDeleting = true">
                            {{ t('project.delete') }}
                        </button>
                    </div>
                </section>
            </div>
            <AppDialog v-model:open="isAdding" :title="t('environment.create')"
                ><EnvironmentForm :project="data.slug" @created="showToken"
            /></AppDialog>
            <AppDialog
                v-model:open="isGuideOpen"
                :title="t('connect.title', { name: created?.name ?? '' })"
                width="wide"
                ><ConnectGuide
                    v-if="created"
                    :token="created.token"
                    :platform="data.platform"
                    @done="isGuideOpen = false"
            /></AppDialog>
            <ConfirmDialog
                v-model:open="isDeleting"
                :title="t('project.deleteQuestion', { name: data.name })"
                :text="t('project.deleteText')"
                :action="t('project.delete')"
                :run="remove"
            />
        </template>
    </QueryState>
</template>
