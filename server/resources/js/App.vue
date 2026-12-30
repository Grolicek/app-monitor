<script setup lang="ts">
import { ConfigProvider } from 'reka-ui';
import Notices from './components/ui/Notices.vue';
import { useDocumentTitle } from './composables/usePageTitle';
import { useTheme } from './composables/useTheme';

const nonce = document.querySelector<HTMLMetaElement>('meta[property="csp-nonce"]')?.nonce;
useDocumentTitle();
useTheme();
</script>

<template>
    <ConfigProvider :nonce="nonce">
        <RouterView />
        <Notices />
    </ConfigProvider>
</template>
