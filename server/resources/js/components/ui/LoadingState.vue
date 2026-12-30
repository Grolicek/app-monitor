<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useText } from '@/i18n';

withDefaults(defineProps<{ lines?: number }>(), { lines: 5 });

const VISIBLE_AFTER_MS = 200;
const { t } = useText();
const isVisible = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

onMounted(() => {
    timer = setTimeout(() => {
        isVisible.value = true;
    }, VISIBLE_AFTER_MS);
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="min-h-40 py-4" role="status">
        <template v-if="isVisible">
            <span class="sr-only">{{ t('common.loading') }}</span>
            <div
                v-for="line in lines"
                :key="line"
                class="flex items-center gap-6 border-b border-line py-4"
                aria-hidden="true"
            >
                <span class="h-3 flex-none rounded-sm bg-sunken" :class="line % 2 === 0 ? 'w-2/5' : 'w-1/2'" />
                <span class="ml-auto h-3 w-16 rounded-sm bg-sunken" />
            </div>
        </template>
    </div>
</template>
