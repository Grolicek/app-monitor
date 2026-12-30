<script setup lang="ts">
import MessageState from './MessageState.vue';

defineProps<{ title: string; text?: string; isGood?: boolean }>();
</script>

<template>
    <MessageState :kind="isGood ? 'quiet' : 'empty'" :title="title" :text="text"><slot /></MessageState>
</template>
