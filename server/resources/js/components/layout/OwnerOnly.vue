<script setup lang="ts">
import { useText } from '@/i18n';

const { t } = useText();
</script>

<template>
    <div class="page py-16">
        <h1 class="text-3xl font-semibold">{{ t('settings.ownerOnly') }}</h1>
        <p class="mt-2 max-w-prose text-ink-2">{{ t('settings.ownerOnlyText') }}</p>
    </div>
</template>
