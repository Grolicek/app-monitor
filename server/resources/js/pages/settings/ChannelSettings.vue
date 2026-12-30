<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '@/api/client';
import ModuleRecordForm, { type ModuleRecord } from '@/components/settings/ModuleRecordForm.vue';
import RecordPage from '@/components/settings/RecordPage.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import ActionRow from '@/components/ui/ActionRow.vue';
import DeleteSection from '@/components/ui/DeleteSection.vue';
import FormSection from '@/components/ui/FormSection.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import { useJoinedQuery } from '@/composables/useJoinedQuery';
import { useChannels, useModules, useOpenRecord } from '@/composables/useModuleRecords';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { channelState } from '@/lib/moduleStates';

const { t } = useText();
const router = useRouter();
const { slug, api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const channels = useChannels();
const { isNew, record, missing } = useOpenRecord('channel', channels);
const query = useJoinedQuery({ channels, modules: useModules() }, () => missing.value);
const list = computed(() => ({ name: 'settings-channels', params: { workspace: slug.value } }));
const testResult = ref<{ text: string; isGood: boolean } | null>(null);

async function save({ type, name, config, minimumSeverity, projectIds, isEscalation, isEnabled }: ModuleRecord) {
    const body = { type, name, config, minimumSeverity, projectIds, isEscalation, isEnabled };

    if (record.value !== null) {
        await api.value.updateChannel(record.value.id, body);
        await refresh('channels', 'health');
        succeed(t('channel.saved'));

        return;
    }

    const created = await api.value.createChannel(body);
    await refresh('channels', 'health');
    succeed(t('channel.created'));
    await router.push({ name: 'settings-channel', params: { workspace: slug.value, channel: created.id } });
}

function refusalOf(problem: unknown): string {
    if (!(problem instanceof ApiError) || problem.isUnreachable) {
        return t('channel.testFailed');
    }

    const reason = Object.values(problem.fields)[0]?.[0] ?? problem.message;

    return reason === '' ? t('channel.testFailed') : t('channel.testRefused', { reason });
}

async function test(id: number): Promise<boolean> {
    testResult.value = null;

    try {
        await api.value.testChannel(id);
        testResult.value = { text: t('channel.testSent'), isGood: true };
    } catch (problem) {
        testResult.value = { text: refusalOf(problem), isGood: false };
    }

    await refresh('channels', 'health');

    return testResult.value.isGood;
}

async function remove(id: number): Promise<void> {
    await api.value.deleteChannel(id);
    await router.push(list.value);
    await refresh('channels', 'health');
    succeed(t('channel.deleted'));
}

watch(
    () => record.value?.id,
    () => {
        testResult.value = null;
    },
);
</script>

<template>
    <RecordPage
        :new-title="t('channel.create')"
        :crumbs="[{ label: t('section.settings-channels'), to: list }]"
        :is-new="isNew"
        :record="record"
        :state="record && channelState(record)"
        :query="query"
    >
        <template #default="{ data }">
            <ResultNote
                v-if="record?.lastError"
                status="critical"
                :text="t('channel.lastError', { reason: record.lastError })"
            />
            <ModuleRecordForm
                :key="record?.id ?? 'new'"
                :modules="data.modules.channels"
                :saved="record"
                :action="t(record ? 'common.save' : 'channel.create')"
                :type-label="t('channel.type')"
                enabled-label="channel.enabled"
                :asks="['name', 'recipients']"
                :save="save"
            />
            <template v-if="record">
                <section class="card">
                    <FormSection :title="t('channel.testTitle')">
                        <div>
                            <ActionRow :title="t('channel.test')" :text="t('channel.testText')">
                                <ActionButton class="btn" :run="() => test(record!.id)">{{
                                    t('channel.test')
                                }}</ActionButton>
                            </ActionRow>
                            <div aria-live="polite">
                                <ResultNote
                                    v-if="testResult"
                                    class="mt-4"
                                    :status="testResult.isGood ? 'ok' : 'critical'"
                                    :text="testResult.text"
                                />
                            </div>
                        </div>
                    </FormSection>
                </section>
                <DeleteSection
                    :title="t('module.part.removal')"
                    :text="t('channel.deleteText')"
                    :action="t('channel.delete')"
                    :question="t('channel.deleteQuestion', { name: record.name })"
                    :run="() => remove(record!.id)"
                />
            </template>
        </template>
    </RecordPage>
</template>
