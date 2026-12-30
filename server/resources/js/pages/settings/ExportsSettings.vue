<script setup lang="ts">
import { ref } from 'vue';
import type { Export } from '@/api/types';
import ModuleRecordForm, { type ModuleRecord } from '@/components/settings/ModuleRecordForm.vue';
import ZabbixGuide from '@/components/settings/ZabbixGuide.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Moment from '@/components/ui/Moment.vue';
import PageHead from '@/components/ui/PageHead.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { usePolling } from '@/composables/usePolling';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { humanize } from '@/lib/words';

const { t, known } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const exports = usePolling({ key: ['exports'], load: (client, signal) => client.exports(signal) });
const modules = usePolling({ key: ['modules'], load: (client, signal) => client.modules(signal), every: false });
const edited = ref<Export | null>(null);
const guided = ref<{ name: string; token: string | null; isPushed: boolean } | null>(null);
const isEditing = ref(false);
const isDeleting = ref(false);
const isRenewing = ref(false);
const isGuideOpen = ref(false);

function open(entry: Export | null): void {
    edited.value = entry;
    isEditing.value = true;
}

function showGuide(entry: Export, token: string | null): void {
    guided.value = { name: entry.name, token, isPushed: typeof entry.config.pushHost === 'string' };
    isGuideOpen.value = true;
}

function askToDelete(): void {
    isEditing.value = false;
    isDeleting.value = true;
}

function askToRenew(): void {
    isEditing.value = false;
    isRenewing.value = true;
}

async function save(record: ModuleRecord): Promise<void> {
    const { type, name, config, isEnabled } = record;
    const body = { type, name, config, isEnabled };

    if (edited.value === null) {
        const created = await api.value.createExport(body);
        isEditing.value = false;
        showGuide(created, created.token);
    } else {
        await api.value.updateExport(edited.value.id, body);
        succeed(t('export.saved'));
        isEditing.value = false;
    }

    await refresh('exports');
}

async function renew(): Promise<void> {
    if (edited.value !== null) {
        const { token } = await api.value.renewExportToken(edited.value.id);
        await refresh('exports');
        showGuide(edited.value, token);
    }
}

async function remove(): Promise<void> {
    if (edited.value !== null) {
        await api.value.deleteExport(edited.value.id);
        await refresh('exports');
        succeed(t('export.deleted'));
    }
}

setPageTitle(() => t('settings.exports'));
</script>

<template>
    <div>
        <PageHead :title="t('settings.exports')">
            <template #below
                ><p class="mt-1 max-w-prose text-ink-2">{{ t('export.text') }}</p></template
            >
            <template #actions
                ><button type="button" class="btn btn-primary" @click="open(null)">
                    {{ t('export.create') }}
                </button></template
            >
        </PageHead>
        <QueryState :query="exports" class="mt-7">
            <template #default="{ data }">
                <EmptyState v-if="data.length === 0" :title="t('export.none')" :text="t('export.noneText')" />
                <ul v-else class="border-t border-line-strong">
                    <li
                        v-for="entry in data"
                        :key="entry.id"
                        class="grid gap-x-8 gap-y-3 border-b border-line py-4 md:grid-cols-[minmax(0,1fr)_auto]"
                    >
                        <div>
                            <h2 class="font-semibold">{{ entry.name }}</h2>
                            <p class="text-sm text-ink-2">
                                {{ known(`module.name.${entry.type}`, humanize(entry.type)) }},
                                {{ t('export.tokenEnds', { hint: entry.tokenHint })
                                }}<template v-if="!entry.isEnabled">, {{ t('common.off') }}</template>
                            </p>
                            <p class="text-sm text-ink-2">
                                <template v-if="entry.lastReadAt"
                                    >{{ t('export.lastRead') }} <Moment :at="entry.lastReadAt" /></template
                                ><template v-else>{{ t('export.neverRead') }}</template
                                ><template v-if="entry.summarizedAt"
                                    >, {{ t('export.summarized') }} <Moment :at="entry.summarizedAt"
                                /></template>
                            </p>
                        </div>
                        <div class="flex items-start gap-3">
                            <button type="button" class="btn" @click="showGuide(entry, null)">
                                {{ t('export.guide') }}<span class="sr-only"> {{ entry.name }}</span>
                            </button>
                            <button
                                type="button"
                                class="btn"
                                :aria-label="t('common.editThing', { thing: entry.name })"
                                @click="open(entry)"
                            >
                                {{ t('common.edit') }}
                            </button>
                        </div>
                    </li>
                </ul>
            </template>
        </QueryState>
        <AppDialog v-model:open="isEditing" :title="edited?.name ?? t('export.create')">
            <ModuleRecordForm
                v-if="modules.data.value"
                :key="edited?.id ?? 'new'"
                :modules="modules.data.value.exporters"
                :saved="edited"
                :action="t(edited ? 'common.save' : 'export.create')"
                :type-label="t('export.type')"
                enabled-label="export.enabled"
                :asks="['name']"
                :save="save"
            >
                <template v-if="edited" #secondary>
                    <button type="button" class="btn" @click="askToRenew">{{ t('environment.renewToken') }}</button>
                    <button type="button" class="btn btn-quiet text-critical" @click="askToDelete">
                        {{ t('export.delete') }}
                    </button>
                </template>
            </ModuleRecordForm>
        </AppDialog>
        <AppDialog v-model:open="isGuideOpen" :title="t('zabbix.title')" width="wide"
            ><ZabbixGuide v-if="guided" :token="guided.token" :is-pushed="guided.isPushed" @done="isGuideOpen = false"
        /></AppDialog>
        <template v-if="edited">
            <ConfirmDialog
                v-model:open="isRenewing"
                :title="t('environment.renewQuestion')"
                :text="t('export.renewText')"
                :action="t('environment.renewToken')"
                :run="renew"
            />
            <ConfirmDialog
                v-model:open="isDeleting"
                :title="t('export.deleteQuestion', { name: edited.name })"
                :text="t('export.deleteText')"
                :action="t('export.delete')"
                :run="remove"
            />
        </template>
    </div>
</template>
