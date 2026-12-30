<script setup lang="ts">
import { computed } from 'vue';
import { useLive } from '@/composables/useLive';
import { useText } from '@/i18n';

defineProps<{ isCompact?: boolean }>();
const { t } = useText();
const { state, lastSignalAt } = useLive();
const signal = computed(() => lastSignalAt.value?.getTime() ?? 0);
</script>

<template>
    <p class="flex items-center gap-2.5 text-sm text-ink-2" :title="t(`live.${state}Text`)">
        <span class="relative grid size-4 flex-none place-items-center" aria-hidden="true">
            <span v-if="state === 'live' && signal > 0" :key="signal" class="live-ring" />
            <span
                class="size-2 rounded-full"
                :class="state === 'live' ? 'bg-ok' : 'border-[1.5px] border-ink-3 bg-transparent'"
            />
        </span>
        <span :class="isCompact ? 'sr-only' : undefined">{{ t(`live.${state}`) }}</span>
        <span class="sr-only">{{ t(`live.${state}Text`) }}</span>
    </p>
</template>

<style scoped>
.live-ring {
    position: absolute;
    inset: 0;
    border-radius: 50%;
    background: var(--ok);
    opacity: 0;
    animation: live-ring 900ms ease-out;
}

@keyframes live-ring {
    from {
        opacity: 0.55;
        transform: scale(0.4);
    }

    to {
        opacity: 0;
        transform: scale(1.5);
    }
}
</style>
