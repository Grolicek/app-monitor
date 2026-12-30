<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router';
import ActionButton from '@/components/ui/ActionButton.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { useText } from '@/i18n';
import { localPath } from '@/lib/navigation';

const { t } = useText();
const route = useRoute();
const router = useRouter();

async function retry(): Promise<boolean> {
    await router.replace(localPath(route.query.next));

    return route.name !== 'unreachable';
}

setPageTitle(() => t('error.unreachable.title'));
</script>

<template>
    <div role="alert">
        <h1 class="text-3xl font-semibold">{{ t('error.unreachable.title') }}</h1>
        <p class="mt-3 mb-6 text-ink-2">{{ t('error.unreachable.text') }}</p>
        <ActionButton class="btn btn-primary" :run="retry" :failed-text="t('error.still')">{{
            t('common.retry')
        }}</ActionButton>
    </div>
</template>
