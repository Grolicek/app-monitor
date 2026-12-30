<script setup lang="ts">
import { computed } from 'vue';
import { readNotes } from '@/lib/notes';

const props = defineProps<{ notes: string }>();
const blocks = computed(() => readNotes(props.notes));
</script>

<template>
    <div class="max-w-prose space-y-2">
        <template v-for="(block, index) in blocks" :key="index">
            <h3 v-if="block.kind === 'title'" class="pt-1 font-semibold">{{ block.text }}</h3>
            <ul v-else-if="block.kind === 'list'" class="list-disc space-y-1 pl-5 marker:text-ink-3">
                <li v-for="item in block.items" :key="item">{{ item }}</li>
            </ul>
            <p v-else>{{ block.text }}</p>
        </template>
    </div>
</template>
