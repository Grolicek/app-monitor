<script setup lang="ts">
import { ApiError } from '@/api/client';
import ErrorState from '@/components/ui/ErrorState.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';

const { t } = useText();
const refused = new ApiError(403, '');
setPageTitle(() => t('error.forbidden.title'));
</script>

<template>
    <div class="page"><ErrorState :error="refused" is-page /></div>
</template>
