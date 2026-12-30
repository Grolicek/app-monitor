<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import { useConnection } from '@/composables/useConnection';
import { useText } from '@/i18n';

const { t, format } = useText();
const { isStale, answeredAt, isOnline } = useConnection();
const queryClient = useQueryClient();

function retry(): void {
    void queryClient.refetchQueries({ type: 'active' });
}
</script>

<template>
    <div role="status">
        <div v-if="isStale && answeredAt" class="bg-ink text-paper">
            <div class="page flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5">
                <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" class="flex-none">
                    <circle cx="8" cy="8" r="6.25" fill="none" stroke="currentColor" stroke-width="1.5" />
                    <path d="M3.6 12.4 12.4 3.6" stroke="currentColor" stroke-width="1.5" />
                </svg>
                <p class="min-w-0 flex-1 basis-60">
                    <strong class="font-semibold">{{ isOnline ? t('stale.title') : t('stale.offline') }}</strong>
                    {{ t('stale.text', { time: format.clockWithSeconds(answeredAt) }) }}
                </p>
                <button
                    type="button"
                    class="min-h-8 font-semibold underline underline-offset-4 focus-visible:outline-paper"
                    @click="retry"
                >
                    {{ t('common.retry') }}
                </button>
            </div>
        </div>
    </div>
</template>
