<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '@/api/client';
import { account } from '@/api/endpoints';
import { useNotice } from '@/composables/useNotice';
import { setPageTitle } from '@/composables/usePageTitle';
import { loadSession, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { proofOf } from '@/lib/links';

const { t } = useText();
const route = useRoute();
const router = useRouter();
const { user } = useSession();
const { succeed } = useNotice();
const problem = ref<string | null>(null);
const isRunning = ref(false);
const isOver = ref(false);
const address = computed(() => user.value?.pendingEmail ?? user.value?.email ?? '');

function explain(error: unknown): void {
    const status = error instanceof ApiError ? error.status : 0;
    isOver.value = [403, 410, 422].includes(status);
    problem.value =
        status === 422 && error instanceof ApiError ? error.message : isOver.value ? null : t('form.unreachable');
}

async function confirm(): Promise<void> {
    if (isRunning.value) {
        return;
    }

    isRunning.value = true;
    problem.value = null;

    try {
        await account.confirmEmail(proofOf(route.query));
        await loadSession();
        succeed(t('confirmEmail.done', { email: user.value?.email ?? '' }));
        await router.push({ name: 'account' });
    } catch (error) {
        explain(error);
    } finally {
        isRunning.value = false;
    }
}

setPageTitle(() => t('confirmEmail.title'));
</script>

<template>
    <div>
        <div v-if="isOver" role="alert">
            <h1 class="text-3xl font-semibold">{{ t('confirmEmail.brokenTitle') }}</h1>
            <p class="mt-3 text-ink-2">{{ problem ?? t('confirmEmail.brokenText') }}</p>
            <RouterLink :to="{ name: 'account' }" class="btn mt-6">{{ t('nav.account') }}</RouterLink>
        </div>
        <template v-else>
            <h1 class="text-3xl font-semibold">{{ t('confirmEmail.title') }}</h1>
            <p class="mt-3 mb-7 break-words text-ink-2">{{ t('confirmEmail.text', { email: address }) }}</p>
            <p v-if="problem" class="mb-5 font-medium text-critical" role="alert">{{ problem }}</p>
            <button type="button" class="btn btn-primary" :aria-busy="isRunning" @click="confirm">
                {{ t('confirmEmail.action') }}
            </button>
        </template>
    </div>
</template>
