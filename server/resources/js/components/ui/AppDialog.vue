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
            <DialogOverlay class="veil fixed inset-0 z-40 bg-(--veil)" />
            <div class="pointer-events-none fixed inset-0 z-50 grid items-end sm:place-items-center sm:p-6">
                <DialogContent
                    class="panel pointer-events-auto max-h-[92dvh] w-full overflow-y-auto rounded-t-xl bg-sheet shadow-float sm:max-h-[85dvh] sm:rounded-xl"
                    :class="width === 'wide' ? 'sm:max-w-3xl' : 'sm:max-w-xl'"
                    v-bind="description ? {} : { 'aria-describedby': undefined }"
                    @open-auto-focus="focusContent"
                >
                    <div class="panel-head flex items-start justify-between gap-4">
                        <DialogTitle class="text-xl font-semibold">{{ title }}</DialogTitle>
                        <DialogClose class="btn btn-quiet btn-icon -mt-1.5 -mr-2" :aria-label="t('common.close')">
                            <X :size="20" aria-hidden="true" />
                        </DialogClose>
                    </div>
                    <DialogDescription v-if="description" class="text-ink-2">{{ description }}</DialogDescription>
                    <div ref="body" :class="description ? 'mt-6' : 'mt-3'"><slot /></div>
                </DialogContent>
            </div>
        </DialogPortal>
    </DialogRoot>
</template>
