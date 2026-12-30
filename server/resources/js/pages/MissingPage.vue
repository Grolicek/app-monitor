<script setup lang="ts">
import { ApiError } from '@/api/client';
import ErrorState from '@/components/ui/ErrorState.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';

const { t } = useText();
const missing = new ApiError(404, '');
setPageTitle(() => t('error.missing.title'));
</script>

<template>
    <div class="page"><ErrorState :error="missing" is-page /></div>
</template>
