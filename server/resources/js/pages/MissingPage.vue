<script setup lang="ts">
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';

const { t } = useText();
setPageTitle(() => t('error.missing.title'));
</script>

<template>
    <div class="page py-16">
        <h1 class="text-3xl font-semibold">{{ t('error.missing.title') }}</h1>
        <p class="mt-2 max-w-prose text-ink-2">{{ t('error.missing.text') }}</p>
        <RouterLink :to="{ name: 'home' }" class="btn btn-primary mt-6">{{ t('error.home') }}</RouterLink>
    </div>
</template>
