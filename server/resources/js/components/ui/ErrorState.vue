<script setup lang="ts">
import { computed } from 'vue';
import { ApiError } from '@/api/client';
import { useText } from '@/i18n';

const props = defineProps<{ error: unknown }>();
const emit = defineEmits<{ retry: [] }>();
const { t } = useText();
const kind = computed(() => {
    if (props.error instanceof ApiError && props.error.status === 404) {
        return 'missing';
    }

    if (props.error instanceof ApiError && props.error.status === 403) {
        return 'forbidden';
    }

    return props.error instanceof ApiError && props.error.status === 0 ? 'unreachable' : 'failed';
});
const canRetry = computed(() => kind.value === 'unreachable' || kind.value === 'failed');
</script>

<template>
    <div class="max-w-prose py-10" role="alert">
        <p class="text-lg font-semibold">{{ t(`error.${kind}.title`) }}</p>
        <p class="mt-1 text-ink-2">{{ t(`error.${kind}.text`) }}</p>
        <button v-if="canRetry" type="button" class="btn mt-5" @click="emit('retry')">{{ t('common.retry') }}</button>
    </div>
</template>
