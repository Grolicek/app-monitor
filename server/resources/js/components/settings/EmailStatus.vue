<script setup lang="ts">
import { computed, ref } from 'vue';
import { ApiError } from '@/api/client';
import { account } from '@/api/endpoints';
import { useNotice } from '@/composables/useNotice';
import { loadSession, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';

const { t } = useText();
const { user, mailEnabled } = useSession();
const { succeed, fail } = useNotice();
const isRunning = ref(false);
const pending = computed(() => user.value?.pendingEmail ?? null);
const needsConfirmation = computed(() => mailEnabled.value && user.value?.isEmailConfirmed === false);

async function run(action: () => Promise<unknown>, done: string): Promise<void> {
    if (isRunning.value) {
        return;
    }

    isRunning.value = true;

    try {
        await action();
        await loadSession();
        succeed(done);
    } catch (error) {
        fail(error instanceof ApiError && error.message !== '' ? error.message : t('form.failed'));
    } finally {
        isRunning.value = false;
    }
}

function send(): void {
    const email = pending.value ?? user.value?.email ?? '';
    void run(account.mailConfirmation, t('account.linkSent', { email }));
}

function cancel(): void {
    void run(account.cancelEmailChange, t('account.changeCancelled'));
}
</script>

<template>
    <div v-if="user && (pending || needsConfirmation)" class="mb-7 max-w-prose rounded-md bg-sunken px-4 py-3.5">
        <p class="font-semibold break-words">
            {{ pending ? t('account.pendingTitle', { email: pending }) : t('account.unconfirmedTitle') }}
        </p>
        <p class="mt-1 break-words text-ink-2">
            {{
                pending
                    ? t('account.pendingText', { email: user.email })
                    : t('account.unconfirmedText', { email: user.email })
            }}
        </p>
        <div class="mt-3 flex flex-wrap gap-3">
            <button type="button" class="btn" :aria-busy="isRunning" @click="send">
                {{ t(pending ? 'account.sendAgain' : 'account.sendLink') }}
            </button>
            <button v-if="pending" type="button" class="btn btn-quiet" @click="cancel">
                {{ t('account.cancelChange') }}
            </button>
        </div>
    </div>
</template>
