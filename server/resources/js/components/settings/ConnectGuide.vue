<script setup lang="ts">
import { computed } from 'vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import { useText } from '@/i18n';
import FreshToken from './FreshToken.vue';

const props = defineProps<{ name: string; token: string; platform?: string }>();
const { t } = useText();
const variables = computed(() => `MONITOR_SERVER=${window.location.origin}\nMONITOR_TOKEN=${props.token}`);
</script>

<template>
    <FreshToken :title="t('connect.title', { name })" :label="t('connect.token')" :token="token">
        <div class="max-w-2xl">
            <CopyValue :label="t('connect.variables')" :value="variables" />
            <p class="mt-2 max-w-prose text-sm text-ink-2">
                {{ t(platform === 'laravel' ? 'connect.laravel' : 'connect.other') }} {{ t('connect.next') }}
            </p>
        </div>
        <slot />
    </FreshToken>
</template>
