<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '@/api/client';
import { useText } from '@/i18n';
import ActionButton from '@/components/ui/ActionButton.vue';
import MessageState from './MessageState.vue';

const props = defineProps<{ error: unknown; isPage?: boolean; retry?: () => Promise<unknown> }>();
const { t } = useText();
const router = useRouter();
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
    <MessageState
        :kind="kind"
        :title="t(`error.${kind}.title`)"
        :text="t(`error.${kind}.text`)"
        :is-page="isPage"
        :heading="isPage ? 'h1' : 'p'"
        role="alert"
    >
        <ActionButton v-if="canRetry && retry" class="btn btn-primary" :run="retry" :failed-text="t('error.still')">{{
            t('common.retry')
        }}</ActionButton>
        <template v-else-if="isPage">
            <RouterLink :to="{ name: 'home' }" class="btn btn-primary">{{ t('error.home') }}</RouterLink>
            <button type="button" class="btn" @click="router.back()">{{ t('error.back') }}</button>
        </template>
    </MessageState>
</template>
