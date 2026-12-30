<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import FreshToken from '@/components/settings/FreshToken.vue';
import ModuleRecordForm, { type ModuleRecord } from '@/components/settings/ModuleRecordForm.vue';
import RecordPage from '@/components/settings/RecordPage.vue';
import TokenRow from '@/components/settings/TokenRow.vue';
import ZabbixGuide from '@/components/settings/ZabbixGuide.vue';
import DeleteSection from '@/components/ui/DeleteSection.vue';
import FormSection from '@/components/ui/FormSection.vue';
import { useJoinedQuery } from '@/composables/useJoinedQuery';
import { useExports, useModules, useOpenRecord } from '@/composables/useModuleRecords';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { exportState, isPushed } from '@/lib/moduleStates';

const { t } = useText();
const router = useRouter();
const { slug, api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const exports = useExports();
const { isNew, record, missing } = useOpenRecord('export', exports);
const query = useJoinedQuery({ exports, modules: useModules() }, () => missing.value);
const list = computed(() => ({ name: 'settings-exports', params: { workspace: slug.value } }));
const fresh = ref<{ id: number; token: string } | null>(null);

async function save({ type, name, config, isEnabled }: ModuleRecord): Promise<void> {
    const body = { type, name, config, isEnabled };

    if (record.value !== null) {
        await api.value.updateExport(record.value.id, body);
        await refresh('exports');
        succeed(t('export.saved'));

        return;
    }

    const created = await api.value.createExport(body);
    fresh.value = { id: created.id, token: created.token };
    await refresh('exports');
    await router.push({ name: 'settings-export', params: { workspace: slug.value, export: created.id } });
}

async function renew(id: number): Promise<void> {
    const { token } = await api.value.renewExportToken(id);
    fresh.value = { id, token };
    await refresh('exports');
}

async function remove(id: number): Promise<void> {
    await api.value.deleteExport(id);
    await router.push(list.value);
    await refresh('exports');
    succeed(t('export.deleted'));
}
</script>

<template>
    <RecordPage
        :new-title="t('export.create')"
        :crumbs="[{ label: t('section.settings-exports'), to: list }]"
        :is-new="isNew"
        :record="record"
        :state="record && exportState(record)"
        :query="query"
    >
        <template #default="{ data }">
            <FreshToken
                v-if="record && fresh?.id === record.id"
                :key="fresh.token"
                :title="t('export.freshToken')"
                :label="t('zabbix.token')"
                :token="fresh.token"
            />
            <ModuleRecordForm
                :key="record?.id ?? 'new'"
                :modules="data.modules.exporters"
                :saved="record"
                :action="t(record ? 'common.save' : 'export.create')"
                :type-label="t('export.type')"
                enabled-label="export.enabled"
                :asks="['name']"
                :save="save"
            />
            <template v-if="record">
                <section class="card">
                    <FormSection :title="t('zabbix.title')">
                        <ZabbixGuide :is-pushed="isPushed(record)" />
                    </FormSection>
                    <FormSection :title="t('export.access')">
                        <TokenRow
                            :text="t('export.tokenText', { hint: record.tokenHint })"
                            :warning="t('export.renewText')"
                            :renew="() => renew(record!.id)"
                        />
                    </FormSection>
                </section>
                <DeleteSection
                    :title="t('module.part.removal')"
                    :text="t('export.deleteText')"
                    :action="t('export.delete')"
                    :question="t('export.deleteQuestion', { name: record.name })"
                    :run="() => remove(record!.id)"
                />
            </template>
        </template>
    </RecordPage>
</template>
