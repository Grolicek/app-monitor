<script setup lang="ts">
import type { Updates } from '@/api/types';
import CopyValue from '@/components/ui/CopyValue.vue';
import ResultNote from '@/components/ui/ResultNote.vue';
import WaitingLine from '@/components/ui/WaitingLine.vue';
import { useText } from '@/i18n';

/** Shown while the program on the host does not answer. The page around it asks again and again. */
defineProps<{ updater: Updates['updater'] }>();
const { t } = useText();
</script>

<template>
    <ResultNote
        :status="updater.seenAt ? 'warning' : 'unknown'"
        :text="t(updater.seenAt ? 'updates.lost' : 'updates.missing')"
    >
        <p class="max-w-prose text-ink-2">{{ t(updater.seenAt ? 'updates.lostText' : 'updates.missingText') }}</p>
        <CopyValue
            v-if="updater.command"
            class="on-sunken mt-4 max-w-2xl"
            :label="t('updates.command')"
            :value="updater.command"
        />
        <WaitingLine class="mt-3" :text="t('updates.waiting')" />
    </ResultNote>
</template>
