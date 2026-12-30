<script setup lang="ts">
import { ConfigProvider } from 'reka-ui';
import Notices from './components/ui/Notices.vue';
import { useDocumentTitle } from './composables/usePageTitle';
import { useTheme } from './composables/useTheme';
import { isPageLoading } from './lib/pageLoading';

const nonce = document.querySelector<HTMLMetaElement>('meta[property="csp-nonce"]')?.nonce;
useDocumentTitle();
useTheme();
</script>

<template>
    <ConfigProvider :nonce="nonce">
        <div v-if="isPageLoading" class="page-strip" aria-hidden="true" />
        <RouterView />
        <Notices />
    </ConfigProvider>
</template>
