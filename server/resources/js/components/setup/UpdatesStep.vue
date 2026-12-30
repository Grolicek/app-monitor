<script setup lang="ts">
import { ref, watchEffect } from 'vue';
import { systemApi } from '@/api/endpoints';
import UpdaterGuide from '@/components/system/UpdaterGuide.vue';
import QueryState from '@/components/ui/QueryState.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import { POLL } from '@/composables/usePolling';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';
import SectionStep from './SectionStep.vue';
import StepActions from './StepActions.vue';

const ARRIVAL_MS = 3000;
const { t } = useText();
const every = ref<number>(ARRIVAL_MS);
const updates = useServerQuery({ key: ['updates'], load: (signal) => systemApi.updates(signal), every });

watchEffect(() => {
    every.value = updates.data.value?.updater.isConnected === true ? POLL.normal : ARRIVAL_MS;
});
</script>

<template>
    <QueryState :query="updates" skeleton="form">
        <template #default="{ data }">
            <div v-if="data.updater.isConnected" class="space-y-6">
                <div class="card" role="status">
                    <ResultNote
                        status="ok"
                        :text="t('setup.updaterReady', { version: data.updater.version ?? data.version })"
                    />
                </div>
                <SectionStep step="updates" section="updates" />
            </div>
            <div v-else class="card">
                <div class="px-5 py-5 md:px-6"><UpdaterGuide :updater="data.updater" /></div>
                <div class="form-actions border-t border-line px-5 py-3.5 md:px-6"><StepActions step="updates" /></div>
            </div>
        </template>
    </QueryState>
</template>
