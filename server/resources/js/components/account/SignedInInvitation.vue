<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { ApiError } from '@/api/client';
import { account } from '@/api/endpoints';
import type { Invitation } from '@/api/types';
import { forgetUser, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';

const props = defineProps<{ invitation: Invitation; accept: (body: object) => Promise<void> }>();
const { t, format } = useText();
const route = useRoute();
const { user } = useSession();
const problem = ref<string | null>(null);
const isRunning = ref(false);
const isInvited = computed(() => user.value?.email === props.invitation.email);
const signIn = computed(() => ({ name: 'login', query: { next: route.fullPath } }));
const text = computed(() => {
    const { email } = props.invitation;

    if (user.value === null) {
        return t('invitation.signInText', { email });
    }

    return isInvited.value
        ? t('invitation.joinText', { email, time: format.value.moment(props.invitation.expiresAt) })
        : t('invitation.otherText', { email, current: user.value.email });
});

async function run(action: () => Promise<unknown>): Promise<void> {
    if (isRunning.value) {
        return;
    }

    isRunning.value = true;
    problem.value = null;

    try {
        await action();
    } catch (error) {
        problem.value = error instanceof ApiError && error.message !== '' ? error.message : t('form.failed');
    } finally {
        isRunning.value = false;
    }
}

const join = (): Promise<void> => run(() => props.accept({}));
const signOut = (): Promise<void> =>
    run(async () => {
        await account.logout();
        forgetUser();
    });
</script>

<template>
    <div>
        <p class="mt-3 mb-7 break-words text-ink-2">{{ text }}</p>
        <p v-if="problem" class="mb-5 font-medium text-critical" role="alert">{{ problem }}</p>
        <RouterLink v-if="user === null" :to="signIn" class="btn btn-primary">{{ t('login.action') }}</RouterLink>
        <button v-else-if="isInvited" type="button" class="btn btn-primary" :aria-busy="isRunning" @click="join">
            {{ t('invitation.action') }}
        </button>
        <button v-else type="button" class="btn" :aria-busy="isRunning" @click="signOut">
            {{ t('invitation.signOut') }}
        </button>
    </div>
</template>
