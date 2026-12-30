<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import { useText } from '@/i18n';
import { humanize } from '@/lib/words';
import KindMark from './KindMark.vue';

defineProps<{ name: string; type: string; to: RouteLocationRaw }>();
const { known } = useText();
</script>

<template>
    <div class="flex min-w-0 items-center gap-3">
        <KindMark :type="type" />
        <div class="min-w-0">
            <RouterLink :to="to" class="font-semibold break-words no-underline hover:underline">{{ name }}</RouterLink>
            <p class="text-sm text-ink-2">{{ known(`module.name.${type}`, humanize(type)) }}</p>
        </div>
    </div>
</template>
