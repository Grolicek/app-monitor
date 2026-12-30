<script setup lang="ts">
import { computed } from 'vue';

/** One box for each key. Apple keyboards show their own sign for the control key. */
const props = defineProps<{ keys: string[] }>();
const isApple = /mac|iphone|ipad/i.test(navigator.userAgent);
const shown = computed(() => props.keys.map((key) => (key === 'Ctrl' && isApple ? '⌘' : key)));
</script>

<template>
    <kbd class="inline-flex flex-none items-center gap-1 font-sans">
        <kbd v-for="key in shown" :key="key" class="key-cap">{{ key }}</kbd>
    </kbd>
</template>
