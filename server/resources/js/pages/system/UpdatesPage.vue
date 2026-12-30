<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { CircleArrowUp } from '@lucide/vue';
import { computed, onScopeDispose, ref, watch, watchEffect } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { Status, UpdateRun } from '@/api/types';
import ReleaseNotes from '@/components/system/ReleaseNotes.vue';
import SystemSectionForm from '@/components/system/SystemSectionForm.vue';
import UpdateProgress from '@/components/system/UpdateProgress.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import FormSection from '@/components/ui/FormSection.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import StatusMark from '@/components/ui/StatusMark.vue';
import { isUpdating } from '@/composables/usePageFailure';
import { POLL } from '@/composables/usePolling';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';
import { bytesText } from '@/lib/bytes';

const BUSY_MS = 2000;
const CHECK_WAIT_MS = 120_000;
const RELOAD_AFTER_MS = 2500;
const { t, format } = useText();
const queryClient = useQueryClient();
const isConfirming = ref(false);
const every = ref<number>(POLL.normal);
const updates = useServerQuery({ key: ['updates'], load: (signal) => systemApi.updates(signal), every });
const settings = useServerQuery({
    key: ['settings', 'updates'],
    load: (signal) => systemApi.section('updates', signal),
});
const data = computed(() => updates.data.value);
const openRun = computed(() => {
    const run = data.value?.run ?? null;

    return run !== null && ['waiting', 'running'].includes(run.status) ? run : null;
});
const loadedVersion = ref<string | null>(null);
const headline = computed(() => {
    if (openRun.value !== null) {
        return t('updates.updating', { version: openRun.value.to });
    }

    if (data.value?.available) {
        return t('updates.available', { version: data.value.available.version });
    }

    return t(
        data.value?.updater.isConnected === true && data.value.checkedAt !== null
            ? 'updates.current'
            : 'updates.unknown',
    );
});
const mark = computed<Status | null>(() => {
    if (data.value?.updater.isConnected !== true) {
        return 'unknown';
    }

    return data.value.available || openRun.value ? null : 'ok';
});
const columns = computed<Column<UpdateRun>[]>(() => [
    { key: 'version', label: t('updates.version') },
    { key: 'result', label: t('updates.result') },
    { key: 'trigger', label: t('updates.startedBy') },
    { key: 'backup', label: t('updates.backup') },
    { key: 'time', label: t('updates.time') },
]);
const RESULTS: Record<UpdateRun['status'], Status> = {
    waiting: 'unknown',
    running: 'unknown',
    succeeded: 'ok',
    returned: 'warning',
    failed: 'critical',
};

function accept(answer: Awaited<ReturnType<typeof systemApi.updates>>): void {
    queryClient.setQueryData(['@server', 'updates'], answer);
}

async function check(): Promise<boolean> {
    accept(await systemApi.checkUpdates());
    const until = Date.now() + CHECK_WAIT_MS;

    while (data.value?.isChecking === true && Date.now() < until) {
        await new Promise((resolve) => setTimeout(resolve, BUSY_MS));
        await updates.refetch();
    }

    return data.value?.isChecking !== true && data.value?.checkError === null;
}

async function install(): Promise<void> {
    if (data.value?.available) {
        accept(await systemApi.installUpdate(data.value.available.version));
    }
}

async function cancel(): Promise<void> {
    accept(await systemApi.cancelUpdate());
}

watchEffect(() => {
    every.value = openRun.value === null ? POLL.normal : BUSY_MS;
    isUpdating.value = openRun.value !== null;
});
watch(
    () => data.value?.version,
    (version) => {
        if (version === undefined) {
            return;
        }

        loadedVersion.value ??= version;
    },
);
watch(openRun, (run, before) => {
    if (run === null && before !== null && data.value?.version !== loadedVersion.value) {
        setTimeout(() => window.location.reload(), RELOAD_AFTER_MS);
    }
});
onScopeDispose(() => {
    isUpdating.value = false;
});
</script>

<template>
    <PageFrame :title="t('section.system-updates')" :text="t('updates.text')">
        <QueryState :query="updates" skeleton="form" :count="3">
            <template #default="{ data: state }">
                <div class="space-y-6">
                    <div class="card">
                        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-4 px-5 py-5 md:px-6">
                            <div class="min-w-0">
                                <p class="flex items-center gap-2.5 text-xl font-semibold">
                                    <CircleArrowUp
                                        v-if="mark === null"
                                        :size="22"
                                        aria-hidden="true"
                                        class="flex-none text-accent-ink"
                                    />
                                    <StatusGlyph v-else :status="mark" :size="22" />{{ headline }}
                                </p>
                                <p class="mt-1 text-ink-2">
                                    {{ t('updates.running', { version: state.version }) }}
                                    <template v-if="state.checkedAt && !openRun"
                                        >{{ t('updates.checked') }} <Moment :at="state.checkedAt" />.</template
                                    >
                                    <template v-if="state.nextWindowAt && state.available && !openRun">
                                        {{
                                            t('updates.planned', { time: format.moment(state.nextWindowAt) })
                                        }}</template
                                    >
                                </p>
                            </div>
                            <div v-if="state.updater.isConnected" class="flex flex-wrap gap-2">
                                <template v-if="openRun">
                                    <ActionButton v-if="openRun.status === 'waiting'" class="btn" :run="cancel">{{
                                        t('common.cancel')
                                    }}</ActionButton>
                                </template>
                                <template v-else>
                                    <button
                                        v-if="state.available"
                                        type="button"
                                        class="btn btn-primary"
                                        @click="isConfirming = true"
                                    >
                                        {{ t('updates.install') }}
                                    </button>
                                    <ActionButton class="btn" :run="check" :failed-text="t('updates.checkFailed')">{{
                                        t('updates.check')
                                    }}</ActionButton>
                                </template>
                            </div>
                        </div>
                        <FormSection
                            v-if="openRun"
                            :title="t('updates.progress')"
                            :text="t('updates.collecting')"
                            class="border-t border-line"
                        >
                            <UpdateProgress :run="openRun" aria-live="polite" />
                        </FormSection>
                        <FormSection
                            v-else-if="state.available && state.available.notes !== ''"
                            :title="t('updates.notes')"
                            :text="
                                state.available.publishedAt ? format.weekday(state.available.publishedAt) : undefined
                            "
                            class="border-t border-line"
                        >
                            <ReleaseNotes :notes="state.available.notes" />
                        </FormSection>
                        <div v-if="!state.updater.isConnected" class="px-5 pb-5 md:px-6">
                            <ResultNote
                                status="unknown"
                                :text="t(state.updater.seenAt ? 'updates.lost' : 'updates.missing')"
                            >
                                <p class="max-w-prose text-ink-2">
                                    {{ t(state.updater.seenAt ? 'updates.lostText' : 'updates.missingText') }}
                                </p>
                            </ResultNote>
                        </div>
                        <div v-else-if="state.checkError && !openRun" class="px-5 pb-5 md:px-6">
                            <ResultNote status="warning" :text="t('updates.checkFailed')"
                                ><p class="text-ink-2">{{ state.checkError }}</p></ResultNote
                            >
                        </div>
                    </div>
                    <QueryState is-part :query="settings" skeleton="form" :count="2">
                        <template #default="{ data: saved }"
                            ><SystemSectionForm section="updates" :saved="saved"
                        /></template>
                    </QueryState>
                    <section v-if="state.runs.length > 0" aria-labelledby="update-runs">
                        <h2 id="update-runs" class="mb-3 text-xl font-semibold">{{ t('updates.history') }}</h2>
                        <DataTable :label="t('updates.history')" :columns="columns" :rows="state.runs">
                            <template #version="{ row }"
                                ><span class="font-semibold">{{ row.to }}</span>
                                <span class="block text-sm text-ink-2">{{
                                    t('updates.from', { version: row.from })
                                }}</span></template
                            >
                            <template #result="{ row }">
                                <StatusMark
                                    :status="RESULTS[row.status]"
                                    :label="t(`updates.status.${row.status}`)"
                                    :size="16"
                                />
                                <span v-if="row.message" class="block max-w-md text-sm text-ink-2">{{
                                    row.message
                                }}</span>
                            </template>
                            <template #trigger="{ row }">{{ row.requestedBy?.name ?? t('updates.byItself') }}</template>
                            <template #backup="{ row }">
                                <span v-if="row.backup"
                                    >{{ bytesText(row.backup.bytes) }}
                                    <span class="block font-mono text-xs break-all text-ink-2">{{
                                        row.backup.name
                                    }}</span></span
                                >
                                <span v-else class="text-ink-2">{{ t('common.none') }}</span>
                            </template>
                            <template #time="{ row }"
                                ><Moment :at="row.finishedAt ?? row.startedAt" class="text-ink-2"
                            /></template>
                        </DataTable>
                    </section>
                </div>
                <ConfirmDialog
                    v-model:open="isConfirming"
                    is-safe
                    :title="t('updates.question', { version: state.available?.version ?? '' })"
                    :text="t('updates.questionText')"
                    :action="t('updates.install')"
                    :run="install"
                />
            </template>
        </QueryState>
    </PageFrame>
</template>
