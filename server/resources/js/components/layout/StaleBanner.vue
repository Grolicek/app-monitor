<script setup lang="ts">
import { useQueryClient } from '@tanstack/vue-query';
import ActionButton from '@/components/ui/ActionButton.vue';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import { useConnection } from '@/composables/useConnection';
import { useNotice } from '@/composables/useNotice';
import { isPageFailing, isUpdating } from '@/composables/usePageFailure';
import { useText } from '@/i18n';

const { t, format } = useText();
const { isStale, answeredAt, isOnline } = useConnection();
const { succeed } = useNotice();
const queryClient = useQueryClient();

async function retry(): Promise<boolean> {
    await queryClient.refetchQueries({ type: 'active' });

    if (isStale.value) {
        return false;
    }

    succeed(t('stale.back'));

    return true;
}
</script>

<template>
    <div role="status">
        <div v-if="isStale && answeredAt && !isPageFailing && !isUpdating" class="bg-ink text-paper">
            <div class="page flex flex-wrap items-center gap-x-4 gap-y-1 py-2.5">
                <StatusGlyph status="warning" />
                <p class="min-w-0 flex-1 basis-60">
                    <strong class="font-semibold">{{ isOnline ? t('stale.title') : t('stale.offline') }}</strong>
                    {{ t('stale.text', { time: format.clockWithSeconds(answeredAt) }) }}
                </p>
                <ActionButton class="btn btn-inverse" :run="retry" :failed-text="t('stale.still')">{{
                    t('common.retry')
                }}</ActionButton>
            </div>
        </div>
    </div>
</template>
