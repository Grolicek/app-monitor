<script setup lang="ts">
import { ref } from 'vue';
import { ApiError } from '@/api/client';
import type { Channel } from '@/api/types';
import ModuleRecordForm, { type ModuleRecord } from '@/components/settings/ModuleRecordForm.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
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
import { humanize } from '@/lib/words';

const { t, known } = useText();
const { slug, api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const channels = usePolling({ key: ['channels'], load: (client, signal) => client.channels(signal) });
const modules = usePolling({ key: ['modules'], load: (client, signal) => client.modules(signal), every: false });
const edited = ref<Channel | null>(null);
const isEditing = ref(false);
const isDeleting = ref(false);
const testing = ref<number | null>(null);
const testResult = ref<{ id: number; text: string; isGood: boolean } | null>(null);

function open(channel: Channel | null): void {
    edited.value = channel;
    isEditing.value = true;
}

function askToDelete(): void {
    isEditing.value = false;
    isDeleting.value = true;
}

async function save(record: ModuleRecord): Promise<void> {
    const { type, name, config, minimumSeverity, projectIds, isEscalation, isEnabled } = record;
    const body = { type, name, config, minimumSeverity, projectIds, isEscalation, isEnabled };

    if (edited.value === null) {
        await api.value.createChannel(body);
    } else {
        await api.value.updateChannel(edited.value.id, body);
    }

    await refresh('channels', 'health');
    succeed(t(edited.value === null ? 'channel.created' : 'channel.saved'));
    isEditing.value = false;
}

async function remove(): Promise<void> {
    if (edited.value !== null) {
        await api.value.deleteChannel(edited.value.id);
        await refresh('channels', 'health');
        succeed(t('channel.deleted'));
    }
}

async function test(channel: Channel): Promise<void> {
    if (testing.value !== null) {
        return;
    }

    testing.value = channel.id;
    testResult.value = null;

    try {
        await api.value.testChannel(channel.id);
        testResult.value = { id: channel.id, text: t('channel.testSent'), isGood: true };
    } catch (error) {
        const reason =
            error instanceof ApiError && !error.isUnreachable
                ? (Object.values(error.fields)[0]?.[0] ?? error.message)
                : '';
        testResult.value = {
            id: channel.id,
            text: reason === '' ? t('channel.testFailed') : t('channel.testRefused', { reason }),
            isGood: false,
        };
    } finally {
        testing.value = null;
        await refresh('channels', 'health');
    }
}

function describe(channel: Channel): string {
    const parts = [
        known(`module.name.${channel.type}`, humanize(channel.type)),
        t(channel.minimumSeverity === 'critical' ? 'channel.severityCritical' : 'channel.severityAll'),
        channel.projectIds === null
            ? t('scope.all.projects')
            : t('channel.someProjects', { n: channel.projectIds.length }, channel.projectIds.length),
    ];

    return parts.join(', ');
}

setPageTitle(() => t('settings.channels'));
</script>

<template>
    <div>
        <PageHead :title="t('settings.channels')">
            <template #below
                ><p class="mt-1 max-w-prose text-ink-2">
                    {{ t('channel.text') }}
                    {{ t('personal.manage') }}
                    <RouterLink :to="{ name: 'users', params: { workspace: slug } }" class="link">{{
                        t('personal.open')
                    }}</RouterLink>
                </p></template
            >
            <template #actions
                ><button type="button" class="btn btn-primary" @click="open(null)">
                    {{ t('channel.create') }}
                </button></template
            >
        </PageHead>
        <QueryState :query="channels" class="mt-7">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('channel.none')" :text="t('channel.noneText')" />
                <ul v-else class="card-list">
                    <li
                        v-for="channel in data"
                        :key="channel.id"
                        class="grid gap-x-8 gap-y-3 border-b border-line py-4 md:grid-cols-[minmax(0,1fr)_auto]"
                    >
                        <div class="min-w-0">
                            <h2 class="flex items-center gap-2.5 font-semibold">
                                <StatusMark
                                    :status="!channel.isEnabled ? 'unknown' : channel.lastError ? 'critical' : 'ok'"
                                    :label="
                                        t(
                                            !channel.isEnabled
                                                ? 'common.off'
                                                : channel.lastError
                                                  ? 'channel.failing'
                                                  : 'channel.working',
                                        )
                                    "
                                    hide-label
                                />{{ channel.name }}
                            </h2>
                            <p class="pl-6.5 text-sm text-ink-2">
                                {{ describe(channel)
                                }}<template v-if="channel.isEscalation">, {{ t('channel.escalationShort') }}</template
                                ><template v-if="!channel.isEnabled">, {{ t('common.off') }}</template>
                            </p>
                            <p v-if="channel.lastError" class="pl-6.5 text-sm break-words text-critical">
                                {{ t('channel.lastError', { reason: channel.lastError }) }}
                            </p>
                            <p v-else-if="channel.lastDeliveredAt" class="pl-6.5 text-sm text-ink-2">
                                {{ t('channel.lastDelivered') }} <Moment :at="channel.lastDeliveredAt" />
                            </p>
                        </div>
                        <div class="flex items-start gap-3 pl-6.5 md:pl-0">
                            <button
                                type="button"
                                class="btn"
                                :aria-busy="testing === channel.id"
                                @click="test(channel)"
                            >
                                {{ t('channel.test') }}<span class="sr-only">, {{ channel.name }}</span>
                            </button>
                            <button
                                type="button"
                                class="btn"
                                :aria-label="t('common.editThing', { thing: channel.name })"
                                @click="open(channel)"
                            >
                                {{ t('common.edit') }}
                            </button>
                        </div>
                        <p class="pl-6.5 empty:hidden md:col-span-2" role="status">
                            <span
                                v-if="testResult?.id === channel.id"
                                class="font-semibold"
                                :class="testResult.isGood ? 'text-ok' : 'text-critical'"
                                >{{ testResult.text }}</span
                            >
                        </p>
                    </li>
                </ul>
            </template>
        </QueryState>
        <AppDialog v-model:open="isEditing" :title="edited?.name ?? t('channel.create')">
            <ModuleRecordForm
                v-if="modules.data.value"
                :key="edited?.id ?? 'new'"
                :modules="modules.data.value.channels"
                :saved="edited"
                :action="t(edited ? 'common.save' : 'channel.create')"
                :type-label="t('channel.type')"
                enabled-label="channel.enabled"
                :asks="['name', 'recipients']"
                :save="save"
            >
                <template v-if="edited" #secondary
                    ><button type="button" class="btn btn-quiet text-critical" @click="askToDelete">
                        {{ t('channel.delete') }}
                    </button></template
                >
            </ModuleRecordForm>
        </AppDialog>
        <ConfirmDialog
            v-if="edited"
            v-model:open="isDeleting"
            :title="t('channel.deleteQuestion', { name: edited.name })"
            :text="t('channel.deleteText')"
            :action="t('channel.delete')"
            :run="remove"
        />
    </div>
</template>
