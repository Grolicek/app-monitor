<script setup lang="ts">
import httpTemplate from '../../../zabbix/template-http.yaml?url';
import pushTemplate from '../../../zabbix/template-push.yaml?url';
import CopyValue from '@/components/ui/CopyValue.vue';
import { useText } from '@/i18n';

defineProps<{ isPushed: boolean }>();
const { t } = useText();
const address = window.location.origin;
</script>

<template>
    <ol class="max-w-prose list-decimal space-y-3 pl-5 marker:font-medium marker:text-ink-2">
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
        <li>{{ t(isPushed ? 'zabbix.push' : 'zabbix.macros') }}</li>
        <li>{{ t('zabbix.wait') }}</li>
    </ol>
    <CopyValue v-if="!isPushed" class="max-w-2xl" :label="t('zabbix.address')" :value="address" />
</template>
