<script setup lang="ts">
import { useText } from '@/i18n';

defineProps<{ hasMore: boolean; isLoading: boolean }>();
const emit = defineEmits<{ more: [] }>();
const { t } = useText();
</script>

<template>
    <button v-if="hasMore" type="button" class="btn mt-6" :aria-busy="isLoading" @click="emit('more')">
        {{ isLoading ? t('common.loading') : t('common.more') }}
    </button>
</template>
