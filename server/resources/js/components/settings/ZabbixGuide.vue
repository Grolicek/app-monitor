<script setup lang="ts">
import httpTemplate from '../../../zabbix/template-http.yaml?url';
import pushTemplate from '../../../zabbix/template-push.yaml?url';
import CopyValue from '@/components/ui/CopyValue.vue';
import { useText } from '@/i18n';

defineProps<{ token: string | null; isPushed: boolean }>();
const emit = defineEmits<{ done: [] }>();
const { t } = useText();
const address = window.location.origin;
</script>

<template>
    <div class="space-y-6">
        <template v-if="token">
            <p class="rounded-md bg-accent-wash px-4 py-3 font-semibold">{{ t('connect.once') }}</p>
            <CopyValue :label="t('zabbix.token')" :value="token" />
        </template>
        <ol class="list-decimal space-y-3 pl-5 marker:font-semibold">
            <li>
                <a
                    :href="isPushed ? pushTemplate : httpTemplate"
                    :download="isPushed ? 'template-push.yaml' : 'template-http.yaml'"
                    class="link"
                    >{{ t('zabbix.download') }}</a
                >
                {{ t('zabbix.import') }}
            </li>
            <li>{{ t('zabbix.host') }}</li>
            <template v-if="!isPushed">
                <li>{{ t('zabbix.macros') }}</li>
            </template>
            <li v-else>{{ t('zabbix.push') }}</li>
            <li>{{ t('zabbix.wait') }}</li>
        </ol>
        <CopyValue v-if="!isPushed" :label="t('zabbix.address')" :value="address" />
        <p class="max-w-prose text-sm text-ink-2">{{ t('zabbix.private') }}</p>
        <button type="button" class="btn btn-primary" @click="emit('done')">{{ t('connect.done') }}</button>
    </div>
</template>
