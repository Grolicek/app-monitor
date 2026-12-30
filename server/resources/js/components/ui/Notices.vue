<script setup lang="ts">
import { X } from '@lucide/vue';
import { useNotice } from '@/composables/useNotice';
import { useText } from '@/i18n';
import StatusMark from './StatusMark.vue';

const { t } = useText();
const { notices, dismiss } = useNotice();
</script>

<template>
    <TransitionGroup
        tag="div"
        name="notice"
        class="pointer-events-none fixed inset-x-0 bottom-20 z-50 mx-auto flex w-full max-w-md flex-col gap-2 px-4 md:bottom-6"
        role="status"
    >
        <div
            v-for="notice in notices"
            :key="notice.id"
            class="pointer-events-auto flex items-center gap-3 rounded-lg bg-sheet py-1.5 pr-1.5 pl-4 shadow-float"
        >
            <StatusMark
                :status="notice.tone === 'success' ? 'ok' : 'critical'"
                :label="t(`notice.${notice.tone}`)"
                hide-label
            />
            <span class="min-w-0 flex-1 py-1.5">{{ notice.text }}</span>
            <button
                type="button"
                class="btn btn-quiet btn-icon"
                :aria-label="t('common.close')"
                @click="dismiss(notice.id)"
            >
                <X :size="18" aria-hidden="true" />
            </button>
        </div>
    </TransitionGroup>
</template>
