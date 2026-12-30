<script setup lang="ts">
import { computed } from 'vue';
import CopyValue from '@/components/ui/CopyValue.vue';
import { useText } from '@/i18n';

const props = defineProps<{ token: string; platform?: string }>();
const emit = defineEmits<{ done: [] }>();
const { t } = useText();
const variables = computed(() => `MONITOR_SERVER=${window.location.origin}\nMONITOR_TOKEN=${props.token}`);
</script>

<template>
    <div class="space-y-6">
        <p class="rounded-md bg-accent-wash px-4 py-3 font-semibold">{{ t('connect.once') }}</p>
        <CopyValue :label="t('connect.token')" :value="token" />
        <div>
            <CopyValue :label="t('connect.variables')" :value="variables" />
            <p class="mt-2 max-w-prose text-sm text-ink-2">
                {{ t(platform === 'laravel' ? 'connect.laravel' : 'connect.other') }}
            </p>
        </div>
        <p class="max-w-prose">{{ t('connect.next') }}</p>
        <button type="button" class="btn btn-primary" @click="emit('done')">{{ t('connect.done') }}</button>
    </div>
</template>
