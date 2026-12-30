<script setup lang="ts">
import { computed } from 'vue';
import SetupCheckRow from '@/components/setup/SetupCheckRow.vue';
import ActionButton from '@/components/ui/ActionButton.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import QueryState from '@/components/ui/QueryState.vue';
import { useSetup } from '@/composables/useSetup';
import { useText } from '@/i18n';

const { t } = useText();
const { report, steps, finish } = useSetup();
const isReady = computed(() => steps.value.every(({ state, isRequired }) => !isRequired || state === 'done'));
const missing = computed(() => steps.value.find(({ state, isRequired }) => isRequired && state !== 'done'));
</script>

<template>
    <PageFrame :title="t('setup.overview')" :text="t('setup.overviewText')">
        <QueryState :query="report" skeleton="rows" :count="6">
            <ul class="card-list">
                <SetupCheckRow
                    v-for="step in steps"
                    :key="step.key"
                    :step="step.key"
                    :state="step.state"
                    :icon="step.icon"
                />
            </ul>
            <div class="mt-6 flex flex-wrap items-center gap-4">
                <ActionButton v-if="isReady" class="btn btn-primary" :run="finish">{{
                    t('setup.finish')
                }}</ActionButton>
                <RouterLink
                    v-else-if="missing"
                    :to="{ name: 'setup-step', params: { step: missing.key } }"
                    class="btn btn-primary"
                    >{{ t('setup.openStep', { step: t(`setup.step.${missing.key}`) }) }}</RouterLink
                >
                <p class="max-w-prose text-ink-2">{{ t(isReady ? 'setup.finishText' : 'setup.missingText') }}</p>
            </div>
        </QueryState>
    </PageFrame>
</template>
