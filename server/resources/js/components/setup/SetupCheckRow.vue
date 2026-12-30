<script setup lang="ts">
import { computed, type Component } from 'vue';
import { systemApi } from '@/api/endpoints';
import type { SetupStepState, Status } from '@/api/types';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';

/** One step with a check that really runs. Every row asks on its own, so a slow server holds up no other row. */
const props = defineProps<{ step: string; state: SetupStepState; icon: Component }>();
const { t } = useText();
const check = useServerQuery({
    key: () => ['setup-check', props.step],
    load: (signal) => systemApi.checkSetupStep(props.step, signal),
    enabled: () => props.state === 'done',
});
const isChecking = computed(() => props.state === 'done' && check.isPending.value);
const status = computed<Status>(() => {
    if (props.state !== 'done') {
        return props.state === 'skipped' ? 'silent' : 'unknown';
    }

    return check.isError.value ? 'unknown' : (check.data.value?.status ?? 'unknown');
});
const text = computed(() => {
    if (props.state !== 'done') {
        return t(`setup.state.${props.state}`);
    }

    if (check.isError.value) {
        return failureText(check.error.value, t('system.testFailed'));
    }

    return check.data.value?.message ?? t('setup.checking');
});
</script>

<template>
    <li class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line py-3.5">
        <span v-if="isChecking" class="waiting-mark" aria-hidden="true" />
        <StatusGlyph v-else :status="status" :size="20" />
        <div class="min-w-0 flex-1 basis-52">
            <h2 class="font-medium">{{ t(`setup.step.${step}`) }}</h2>
            <p class="text-sm text-ink-2" aria-live="polite">{{ text }}</p>
        </div>
        <RouterLink :to="{ name: 'setup-step', params: { step } }" class="btn"
            >{{ t(state === 'done' ? 'setup.change' : 'setup.open')
            }}<span class="sr-only">: {{ t(`setup.step.${step}`) }}</span></RouterLink
        >
    </li>
</template>
