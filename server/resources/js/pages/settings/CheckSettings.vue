<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ModuleRecordForm, { type ModuleRecord } from '@/components/settings/ModuleRecordForm.vue';
import RecordPage from '@/components/settings/RecordPage.vue';
import DeleteSection from '@/components/ui/DeleteSection.vue';
import Moment from '@/components/ui/Moment.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import { useEnvironment } from '@/composables/useEnvironment';
import { useJoinedQuery } from '@/composables/useJoinedQuery';
import { useChecks, useModules, useOpenRecord } from '@/composables/useModuleRecords';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { checkState } from '@/lib/moduleStates';

const { t } = useText();
const router = useRouter();
const { slug, api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const { id, query: environmentQuery, environment } = useEnvironment();
const checks = useChecks(id);
const { isNew, record, missing } = useOpenRecord('check', checks);
const query = useJoinedQuery({ checks, modules: useModules(), environment: environmentQuery }, () => missing.value);
const list = computed(() => ({
    name: 'settings-environment',
    params: { workspace: slug.value, environment: id.value, section: 'checks' },
}));
const crumbs = computed(() => {
    const workspace = slug.value;
    const start = [{ label: t('section.settings-projects'), to: { name: 'settings-projects', params: { workspace } } }];

    if (environment.value === null) {
        return start;
    }

    const { projectName, projectSlug, environmentName } = environment.value;

    return [
        ...start,
        { label: projectName, to: { name: 'settings-project', params: { workspace, project: projectSlug } } },
        { label: environmentName, to: list.value },
    ];
});

async function save(entry: ModuleRecord): Promise<void> {
    const { type, name, config, isEnabled, intervalSeconds, serviceId } = entry;
    const body = { type, name, config, isEnabled, intervalSeconds, serviceId };

    if (record.value !== null) {
        await api.value.updateCheck(record.value.id, body);
        await refresh('checks');
        succeed(t('check.saved'));

        return;
    }

    const created = await api.value.createCheck(id.value, body);
    await refresh('checks');
    succeed(t('check.created'));
    await router.push({
        name: 'settings-check',
        params: { workspace: slug.value, environment: id.value, check: created.id },
    });
}

async function remove(check: number): Promise<void> {
    await api.value.deleteCheck(check);
    await router.push(list.value);
    await refresh('checks');
    succeed(t('check.deleted'));
}
</script>

<template>
    <RecordPage
        :new-title="t('check.create')"
        :crumbs="crumbs"
        :is-new="isNew"
        :record="record"
        :state="record && checkState(record)"
        :query="query"
    >
        <template #default="{ data }">
            <ResultNote
                v-if="record?.isEnabled && record.lastStatus && record.lastSummary"
                :status="record.lastStatus"
                :text="record.lastSummary"
            >
                <p class="text-sm text-ink-2">{{ t('check.lastRun') }} <Moment :at="record.lastRunAt" /></p>
            </ResultNote>
            <ModuleRecordForm
                :key="record?.id ?? 'new'"
                :modules="data.modules.checks"
                :saved="record"
                :action="t(record ? 'common.save' : 'check.create')"
                :type-label="t('check.type')"
                enabled-label="check.enabled"
                :asks="['name', 'timing']"
                :services="data.environment.serviceList"
                :save="save"
            />
            <DeleteSection
                v-if="record"
                :title="t('module.part.removal')"
                :text="t('check.deleteText')"
                :action="t('check.delete')"
                :question="t('check.deleteQuestion', { name: record.name })"
                :run="() => remove(record!.id)"
            />
        </template>
    </RecordPage>
</template>
