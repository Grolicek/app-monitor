<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { account } from '@/api/endpoints';
import type { SetupGate } from '@/api/types';
import CodeForm from '@/components/setup/CodeForm.vue';
import FirstPersonForm from '@/components/setup/FirstPersonForm.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import SkeletonBlock from '@/components/ui/SkeletonBlock.vue';
import { loadSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { failureText } from '@/lib/failure';
import { takeCodeFromAddress } from '@/lib/setupCode';

const { t } = useText();
const router = useRouter();
const gate = ref<SetupGate | null>(null);
const failure = ref<unknown>(null);
const refusal = ref<string | null>(null);
const needsCode = computed(() => gate.value?.needsCode === true);

async function load(): Promise<void> {
    failure.value = null;

    try {
        gate.value = await account.setupGate();
    } catch (error) {
        failure.value = error;
    }
}

async function start(): Promise<void> {
    const code = takeCodeFromAddress();
    await load();

    if (code !== null && needsCode.value) {
        try {
            await account.sendSetupCode(code);
        } catch (error) {
            refusal.value = failureText(error, t('form.failed'));
        }

        await load();
    }

    if (gate.value?.isRequired === false) {
        await loadSession();
        await router.replace({ name: 'login' });
    }
}

onMounted(() => void start());
</script>

<template>
    <PageFrame
        :title="t(needsCode ? 'setup.codeTitle' : 'setup.step.administrator')"
        :text="t(needsCode ? 'setup.codeText' : 'setup.text.administrator')"
    >
        <ErrorState v-if="failure" :error="failure" :retry="load" />
        <SkeletonBlock v-else-if="gate === null" shape="form" />
        <CodeForm v-else-if="needsCode" :gate="gate" :refusal="refusal" @accepted="load" />
        <FirstPersonForm v-else />
    </PageFrame>
</template>
