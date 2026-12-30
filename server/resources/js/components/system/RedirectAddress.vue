<script setup lang="ts">
import { computed } from 'vue';
import { systemApi } from '@/api/endpoints';
import CopyValue from '@/components/ui/CopyValue.vue';
import { useServerQuery } from '@/composables/useServerQuery';
import { useText } from '@/i18n';

/** The provider sends people back to this address and refuses every other one. */
const { t } = useText();
const general = useServerQuery({
    key: ['settings', 'general'],
    load: (signal) => systemApi.section('general', signal),
});
const address = computed(() => {
    const saved = general.data.value?.updatedAt ? general.data.value.values.url : null;
    const origin = typeof saved === 'string' && saved !== '' ? saved : window.location.origin;

    return `${origin.replace(/\/$/, '')}/auth/oidc/callback`;
});
</script>

<template>
    <div class="max-w-2xl">
        <CopyValue :label="t('system.redirect')" :value="address" />
        <p class="mt-2 max-w-prose text-sm text-ink-2">{{ t('system.redirectText') }}</p>
    </div>
</template>
