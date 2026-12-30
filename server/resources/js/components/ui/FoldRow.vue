<script setup lang="ts">
import { ref, useId } from 'vue';

/** The one way to open and close content in place. The outer box shrinks to nothing, spacing belongs to the content. */
const props = defineProps<{ startsOpen?: boolean }>();
const id = useId();
const isOpen = ref(props.startsOpen);
</script>

<template>
    <div>
        <button
            type="button"
            class="flex min-h-10 w-full items-start gap-2.5 text-left"
            :aria-expanded="isOpen"
            :aria-controls="isOpen ? id : undefined"
            @click="isOpen = !isOpen"
        >
            <svg
                width="10"
                height="10"
                viewBox="0 0 10 10"
                aria-hidden="true"
                class="fold-arrow"
                :class="isOpen ? 'rotate-90' : undefined"
            >
                <path d="M3 1l4 4-4 4" fill="none" stroke="currentColor" stroke-width="1.75" />
            </svg>
            <slot name="summary" />
        </button>
        <Transition name="fold">
            <div v-if="isOpen" :id="id" class="fold">
                <div class="fold-clip"><slot /></div>
            </div>
        </Transition>
    </div>
</template>
