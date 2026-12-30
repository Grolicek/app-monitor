<script setup lang="ts">
import { computed } from 'vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import { useSession } from '@/composables/useSession';
import { useText } from '@/i18n';
import { connectSnippets } from '@/lib/connect';
import FreshToken from './FreshToken.vue';

const props = defineProps<{ name: string; token: string; platform?: string }>();
const { t } = useText();
const { session } = useSession();
const snippets = computed(() =>
    connectSnippets({
        platform: props.platform,
        origin: window.location.origin,
        token: props.token,
        repository: session.value?.repository ?? null,
    }),
);

function textOf(key: string): string {
    return key === 'variables' && props.platform !== undefined
        ? t(`connect.variablesFor.${['laravel', 'node'].includes(props.platform) ? props.platform : 'other'}`)
        : t(`connect.text.${key}`);
}
</script>

<template>
    <FreshToken :title="t('connect.title', { name })" :label="t('connect.token')" :token="token">
        <div v-for="snippet in snippets" :key="snippet.key" class="max-w-2xl">
            <CopyValue :label="t(`connect.snippet.${snippet.key}`)" :value="snippet.value" />
            <p class="mt-2 max-w-prose text-sm text-ink-2">{{ textOf(snippet.key) }}</p>
        </div>
        <slot />
    </FreshToken>
</template>
