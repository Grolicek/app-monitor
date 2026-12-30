<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import ChecksPanel from '@/components/settings/ChecksPanel.vue';
import ConnectGuide from '@/components/settings/ConnectGuide.vue';
import EnvironmentForm from '@/components/settings/EnvironmentForm.vue';
import LimitsForm from '@/components/settings/LimitsForm.vue';
import ServicesPanel from '@/components/settings/ServicesPanel.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';

const { t } = useText();
const router = useRouter();
const { slug, api } = useWorkspace();
const { id, query, environment } = useEnvironment();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const isRenewing = ref(false);
const isDeleting = ref(false);
const isGuideOpen = ref(false);
const token = ref('');

async function renewToken(): Promise<void> {
    const answer = await api.value.renewEnvironmentToken(id.value);
    token.value = answer.token;
    isGuideOpen.value = true;
    await refresh('environment');
}

async function remove(): Promise<void> {
    await api.value.deleteEnvironment(id.value);
    await router.push({ name: 'settings-projects', params: { workspace: slug.value } });
    await refresh('projects', 'project', 'overview', 'problems');
    succeed(t('environment.deleted'));
}

setPageTitle(() =>
    environment.value === null
        ? t('settings.projects')
        : `${environment.value.projectName} ${environment.value.environmentName}`,
);
</script>

<template>
    <QueryState :query="query">
        <template #default="{ data }">
            <PageHead
                :title="`${data.projectName} ${data.environmentName}`"
                :crumbs="[
                    { label: t('settings.projects'), to: { name: 'settings-projects', params: { workspace: slug } } },
                    {
                        label: data.projectName,
                        to: { name: 'settings-project', params: { workspace: slug, project: data.projectSlug } },
                    },
                ]"
            />
            <div class="mt-7 border-t border-line-strong">
                <section class="settings-section" aria-labelledby="connection">
                    <h2 id="connection" class="text-xl font-semibold">{{ t('environment.connection') }}</h2>
                    <div>
                        <p class="max-w-prose">{{ t('environment.tokenText', { hint: data.tokenHint }) }}</p>
                        <button type="button" class="btn mt-4" @click="isRenewing = true">
                            {{ t('environment.renewToken') }}
                        </button>
                    </div>
                </section>
                <section class="settings-section" aria-labelledby="general">
                    <h2 id="general" class="text-xl font-semibold">{{ t('project.general') }}</h2>
                    <EnvironmentForm :key="data.environmentId" :project="data.projectSlug" :environment="data" />
                </section>
                <section class="settings-section" aria-labelledby="services">
                    <div>
                        <h2 id="services" class="text-xl font-semibold">{{ t('environment.pane.services') }}</h2>
                        <p class="mt-1 text-sm text-ink-2">{{ t('service.settingsText') }}</p>
                    </div>
                    <ServicesPanel :services="data.serviceList" />
                </section>
                <section class="settings-section" aria-labelledby="checks">
                    <div>
                        <h2 id="checks" class="text-xl font-semibold">{{ t('check.title') }}</h2>
                        <p class="mt-1 text-sm text-ink-2">{{ t('check.text') }}</p>
                    </div>
                    <ChecksPanel :environment-id="id" :services="data.serviceList" />
                </section>
                <section class="settings-section" aria-labelledby="limits">
                    <div>
                        <h2 id="limits" class="text-xl font-semibold">{{ t('limits.title') }}</h2>
                        <p class="mt-1 text-sm text-ink-2">{{ t('limits.text') }}</p>
                    </div>
                    <LimitsForm :key="data.environmentId" :environment="data" />
                </section>
                <section class="settings-section" aria-labelledby="delete">
                    <h2 id="delete" class="text-xl font-semibold">{{ t('environment.delete') }}</h2>
                    <div>
                        <p class="mb-4 max-w-prose">{{ t('environment.deleteText') }}</p>
                        <button type="button" class="btn btn-danger" @click="isDeleting = true">
                            {{ t('environment.delete') }}
                        </button>
                    </div>
                </section>
            </div>
            <ConfirmDialog
                v-model:open="isRenewing"
                :title="t('environment.renewQuestion')"
                :text="t('environment.renewText')"
                :action="t('environment.renewToken')"
                :run="renewToken"
            />
            <ConfirmDialog
                v-model:open="isDeleting"
                :title="t('environment.deleteQuestion', { name: `${data.projectName} ${data.environmentName}` })"
                :text="t('environment.deleteText')"
                :action="t('environment.delete')"
                :run="remove"
            />
            <AppDialog
                v-model:open="isGuideOpen"
                :title="t('connect.title', { name: data.environmentName })"
                width="wide"
                ><ConnectGuide :token="token" @done="isGuideOpen = false"
            /></AppDialog>
        </template>
    </QueryState>
</template>
