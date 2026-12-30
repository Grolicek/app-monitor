<script setup lang="ts">
defineProps<{ id: string; text: string }>();
</script>

<template>
    <p :id="id" class="mt-0.5 flex items-start gap-2 text-sm font-medium text-critical">
        <svg class="mt-0.5 flex-none" width="16" height="16" viewBox="0 0 16 16" aria-hidden="true">
            <path
                d="M8 .4 15.6 8 8 15.6.4 8zM7.1 4.3h1.8v4.6H7.1zm0 5.7h1.8v1.7H7.1z"
                fill="currentColor"
                fill-rule="evenodd"
            />
        </svg>
        <span>{{ text }}</span>
    </p>
</template>
