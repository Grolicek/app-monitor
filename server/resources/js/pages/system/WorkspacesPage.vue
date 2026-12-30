<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import { systemApi } from '@/api/endpoints';
import type { Locale, SystemWorkspace } from '@/api/types';
import ActionButton from '@/components/ui/ActionButton.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import DataTable, { type Column } from '@/components/ui/DataTable.vue';
import FormShell from '@/components/ui/FormShell.vue';
import Moment from '@/components/ui/Moment.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useServerQuery } from '@/composables/useServerQuery';
import { loadSession, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';
import { timeZones } from '@/lib/zones';

const { t, format } = useText();
const router = useRouter();
const queryClient = useQueryClient();
const { user } = useSession();
const { succeed } = useNotice();
const isCreating = ref(false);
const workspaces = useServerQuery({ key: ['workspaces'], load: (signal) => systemApi.workspaces(signal) });
const columns = computed<Column<SystemWorkspace>[]>(() => [
    { key: 'name', label: t('system.workspace'), sortBy: (row) => row.name },
    { key: 'users', label: t('nav.users'), sortBy: (row) => row.users, isNumber: true },
    { key: 'projects', label: t('nav.projects'), sortBy: (row) => row.projects, isNumber: true },
    { key: 'role', label: t('system.yourRole') },
    { key: 'created', label: t('member.createdAt'), sortBy: (row) => row.createdAt },
    { key: 'open', label: t('system.open'), isHiddenLabel: true },
]);
const ownZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const form = useForm({
    values: { name: '', locale: (user.value?.locale ?? 'en') as string, timezone: ownZone },
    rules: { name: (values) => missing(values.name, t('setup.missingWorkspace')) },
    save: async (values) => {
        const created = await systemApi.createWorkspace({
            name: values.name.trim(),
            locale: values.locale as Locale,
            timezone: values.timezone,
        });
        await updated();
        isCreating.value = false;
        succeed(t('system.workspaceCreated', { name: created.name }));
        form.reset({ name: '', locale: values.locale, timezone: values.timezone });
    },
});

async function updated(): Promise<void> {
    await Promise.all([queryClient.invalidateQueries({ queryKey: ['@server'] }), loadSession()]);
}

async function join(workspace: SystemWorkspace): Promise<void> {
    await systemApi.joinWorkspace(workspace.id);
    await updated();
    await router.push({ name: 'overview', params: { workspace: workspace.slug } });
}
</script>

<template>
    <PageFrame :title="t('section.system-workspaces')" :text="t('system.text.workspaces')">
        <template #actions
            ><button type="button" class="btn btn-primary" @click="isCreating = true">
                {{ t('system.workspaceAdd') }}
            </button></template
        >
        <QueryState :query="workspaces" skeleton="table" :count="3" :columns="5">
            <template #default="{ data }">
                <DataTable :label="t('section.system-workspaces')" :columns="columns" :rows="data">
                    <template #name="{ row }">
                        <span class="font-semibold">{{ row.name }}</span>
                        <span class="block text-sm text-ink-2">{{ row.slug }}</span>
                    </template>
                    <template #users="{ row }">{{ format.number(row.users) }}</template>
                    <template #projects="{ row }">{{ format.number(row.projects) }}</template>
                    <template #role="{ row }">
                        <template v-if="row.role">{{ t(`role.${row.role}`) }}</template>
                        <span v-else class="text-ink-2">{{ t('system.notMember') }}</span>
                    </template>
                    <template #created="{ row }"><Moment :at="row.createdAt" class="text-ink-2" /></template>
                    <template #open="{ row }">
                        <div class="flex md:justify-end">
                            <RouterLink
                                v-if="row.role"
                                :to="{ name: 'overview', params: { workspace: row.slug } }"
                                class="btn"
                                >{{ t('system.open') }}</RouterLink
                            >
                            <ActionButton v-else class="btn" :run="() => join(row)">{{
                                t('system.join')
                            }}</ActionButton>
                        </div>
                    </template>
                </DataTable>
            </template>
        </QueryState>
        <AppDialog
            v-model:open="isCreating"
            :title="t('system.workspaceAdd')"
            :description="t('system.workspaceAddText')"
        >
            <FormShell :form="form" :action="t('system.workspaceCreate')">
                <TextField
                    :id="fieldId(form.id, 'name')"
                    v-model="form.values.name"
                    :label="t('setup.workspace')"
                    autocomplete="off"
                    :error="form.errors.name"
                />
                <SelectField
                    :id="fieldId(form.id, 'locale')"
                    v-model="form.values.locale"
                    :label="t('workspace.locale')"
                    width="short"
                    :options="[
                        { value: 'en', label: 'English' },
                        { value: 'sk', label: 'Slovenčina' },
                    ]"
                    :error="form.errors.locale"
                />
                <SelectField
                    :id="fieldId(form.id, 'timezone')"
                    v-model="form.values.timezone"
                    :label="t('workspace.timezone')"
                    :options="timeZones(form.values.timezone)"
                    :error="form.errors.timezone"
                />
            </FormShell>
        </AppDialog>
    </PageFrame>
</template>
