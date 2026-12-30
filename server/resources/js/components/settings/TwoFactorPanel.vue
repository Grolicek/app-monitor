<script setup lang="ts">
import { ref } from 'vue';
import { ApiError } from '@/api/client';
import { account } from '@/api/endpoints';
import AppDialog from '@/components/ui/AppDialog.vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import FormShell from '@/components/ui/FormShell.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { loadSession, useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';

const PASSWORD_NEEDED = 423;
const { t } = useText();
const { user } = useSession();
const { succeed, fail } = useNotice();
const qrCode = ref<string | null>(null);
const recoveryCodes = ref<string[]>([]);
const isPasswordOpen = ref(false);
let continueWith: (() => Promise<void>) | null = null;

const passwordForm = useForm({
    values: { password: '' },
    rules: { password: (values) => missing(values.password, t('field.missingPassword')) },
    save: async (values) => {
        await account.confirmPassword(values.password);
        passwordForm.reset({ password: '' });
        isPasswordOpen.value = false;
        const next = continueWith;
        continueWith = null;

        if (next !== null) {
            await withPassword(next);
        }
    },
});
const codeForm = useForm({
    values: { code: '' },
    rules: { code: (values) => missing(values.code, t('login.missingCode')) },
    save: async (values) => {
        await account.confirmTwoFactor(values.code.replace(/\s/g, ''));
        recoveryCodes.value = await account.recoveryCodes();
        qrCode.value = null;
        codeForm.reset({ code: '' });
        await loadSession();
        succeed(t('twoFactor.enabled'));
    },
});

async function withPassword(action: () => Promise<void>): Promise<void> {
    try {
        await action();
    } catch (error) {
        if (error instanceof ApiError && error.status === PASSWORD_NEEDED) {
            continueWith = action;
            isPasswordOpen.value = true;
        } else {
            fail(t('form.failed'));
        }
    }
}

async function enable(): Promise<void> {
    await account.enableTwoFactor();
    const answer = await account.twoFactorQrCode();
    qrCode.value = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(answer.svg)}`;
}

async function disable(): Promise<void> {
    await account.disableTwoFactor();
    recoveryCodes.value = [];
    await loadSession();
    succeed(t('twoFactor.disabled'));
}

async function showCodes(): Promise<void> {
    recoveryCodes.value = await account.recoveryCodes();
}

async function renewCodes(): Promise<void> {
    await account.renewRecoveryCodes();
    recoveryCodes.value = await account.recoveryCodes();
    succeed(t('twoFactor.renewed'));
}
</script>

<template>
    <div class="space-y-5">
        <template v-if="user?.twoFactorEnabled">
            <p class="max-w-prose">
                <strong class="font-semibold">{{ t('twoFactor.on') }}</strong> {{ t('twoFactor.onText') }}
            </p>
            <CopyValue
                v-if="recoveryCodes.length > 0"
                class="max-w-md"
                :label="t('twoFactor.codes')"
                :value="recoveryCodes.join('\n')"
            />
            <div class="flex flex-wrap gap-3">
                <button v-if="recoveryCodes.length === 0" type="button" class="btn" @click="withPassword(showCodes)">
                    {{ t('twoFactor.showCodes') }}
                </button>
                <button v-else type="button" class="btn" @click="withPassword(renewCodes)">
                    {{ t('twoFactor.renewCodes') }}
                </button>
                <button type="button" class="btn btn-danger" @click="withPassword(disable)">
                    {{ t('twoFactor.disable') }}
                </button>
            </div>
        </template>
        <template v-else-if="qrCode">
            <p class="max-w-prose">{{ t('twoFactor.scan') }}</p>
            <img :src="qrCode" :alt="t('twoFactor.qrCode')" class="size-52 rounded-md bg-[#fff] p-3" />
            <FormShell :form="codeForm" :action="t('twoFactor.confirm')">
                <TextField
                    :id="fieldId(codeForm.id, 'code')"
                    v-model="codeForm.values.code"
                    :label="t('field.code')"
                    width="short"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    :error="codeForm.errors.code"
                />
            </FormShell>
        </template>
        <template v-else>
            <p class="max-w-prose">{{ t('twoFactor.offText') }}</p>
            <button type="button" class="btn" @click="withPassword(enable)">{{ t('twoFactor.enable') }}</button>
        </template>
        <AppDialog
            v-model:open="isPasswordOpen"
            :title="t('twoFactor.passwordTitle')"
            :description="t('twoFactor.passwordText')"
        >
            <FormShell :form="passwordForm" :action="t('login.confirm')">
                <PasswordField
                    :id="fieldId(passwordForm.id, 'password')"
                    v-model="passwordForm.values.password"
                    :label="t('field.password')"
                    autocomplete="current-password"
                    :error="passwordForm.errors.password"
                />
            </FormShell>
        </AppDialog>
    </div>
</template>
