<script setup lang="ts">
import type { AccountSource } from '@/api/types';
import { useText } from '@/i18n';
import { SOURCE_ICONS } from '@/lib/people';

defineProps<{ source: AccountSource }>();
const { t } = useText();
</script>

<template>
    <span class="inline-flex items-center gap-1.5 whitespace-nowrap">
        <component :is="SOURCE_ICONS[source]" :size="15" aria-hidden="true" class="flex-none text-ink-3" />{{
            t(`source.${source}`)
        }}
    </span>
</template>
