<script setup lang="ts">
import { X } from '@lucide/vue';
import {
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { ref } from 'vue';
import { useText } from '@/i18n';

withDefaults(defineProps<{ title: string; description?: string; width?: 'normal' | 'wide' }>(), { width: 'normal' });
const isOpen = defineModel<boolean>('open', { required: true });
const { t } = useText();
const body = ref<HTMLElement>();

function focusContent(event: Event): void {
    const target =
        body.value?.querySelector<HTMLElement>('input:checked, input, select, textarea') ??
        body.value?.querySelector<HTMLElement>('button, a[href]');

    if (target !== undefined && target !== null) {
        event.preventDefault();
        target.focus();
    }
}
</script>

<template>
    <DialogRoot v-model:open="isOpen">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-40 bg-[rgb(8_16_14/0.55)]" />
            <div class="pointer-events-none fixed inset-0 z-50 grid items-end sm:place-items-center sm:p-6">
                <DialogContent
                    class="appear-dialog pointer-events-auto max-h-[92dvh] w-full overflow-y-auto rounded-t-lg bg-sheet p-5 shadow-float sm:max-h-[85dvh] sm:rounded-lg sm:p-7"
                    :class="width === 'wide' ? 'sm:max-w-2xl' : 'sm:max-w-md'"
                    v-bind="description ? {} : { 'aria-describedby': undefined }"
                    @open-auto-focus="focusContent"
                >
                    <div class="flex items-start justify-between gap-4">
                        <DialogTitle class="text-xl font-semibold">{{ title }}</DialogTitle>
                        <DialogClose class="btn btn-quiet btn-icon -mt-1.5 -mr-2" :aria-label="t('common.close')">
                            <X :size="20" aria-hidden="true" />
                        </DialogClose>
                    </div>
                    <DialogDescription v-if="description" class="mt-1 text-ink-2">{{ description }}</DialogDescription>
                    <div ref="body" class="mt-5"><slot /></div>
                </DialogContent>
            </div>
        </DialogPortal>
    </DialogRoot>
</template>
