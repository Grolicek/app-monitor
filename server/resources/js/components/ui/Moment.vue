<script setup lang="ts">
import { computed } from 'vue';
import { useNow } from '@/composables/useNow';
import { useText } from '@/i18n';

const props = withDefaults(defineProps<{ at: string | null; exact?: boolean }>(), { exact: false });
const now = useNow();
const { t, format } = useText();
const text = computed(() => {
    if (props.at === null) {
        return t('common.never');
    }

    return props.exact ? format.value.moment(props.at) : format.value.ago(props.at, now.value);
});
</script>

<template>
    <time v-if="at !== null" :datetime="at" :title="format.complete(at)">{{ text }}</time>
    <span v-else>{{ text }}</span>
</template>
