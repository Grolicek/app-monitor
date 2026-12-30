<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router';
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';
import { localPath } from '@/lib/navigation';

const { t } = useText();
const route = useRoute();
const router = useRouter();

function retry(): void {
    void router.replace(localPath(route.query.next));
}

setPageTitle(() => t('error.unreachable.title'));
</script>

<template>
    <div role="alert">
        <h1 class="text-3xl font-semibold">{{ t('error.unreachable.title') }}</h1>
        <p class="mt-3 mb-6 text-ink-2">{{ t('error.unreachable.text') }}</p>
        <button type="button" class="btn btn-primary" @click="retry">{{ t('common.retry') }}</button>
    </div>
</template>
