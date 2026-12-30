<script setup lang="ts">
import { nextTick } from 'vue';
import type { FormState } from '@/composables/useForm';
import { useLeaveGuard } from '@/composables/useLeaveGuard';
import { useText } from '@/i18n';

/** A page form is divided into sections, keeps its buttons in view and asks before unsaved changes are lost. */
const props = defineProps<{
    form: FormState;
    action: string;
    isPage?: boolean;
    /** Brings a field into view that a tab hides. */
    reveal?: (name: string) => void;
}>();
const { t } = useText();

async function focusField(name: string, target: string): Promise<void> {
    props.reveal?.(name);
    await nextTick();
    document.getElementById(target)?.focus();
}

function submit(): void {
    void props.form.submit();
}

useLeaveGuard(() => props.isPage && props.form.isDirty && !props.form.isSaving);
</script>

<template>
    <form novalidate :class="isPage ? 'card form-page' : 'space-y-6'" @submit.prevent="submit">
        <div
            v-if="form.problems.length > 0 || form.generalError"
            :id="form.summaryId"
            role="alert"
            tabindex="-1"
            class="form-summary"
        >
            <p class="font-semibold">{{ t('form.problemTitle') }}</p>
            <p v-if="form.generalError" class="mt-1">{{ form.generalError }}</p>
            <ul v-if="form.problems.length > 0" class="mt-1 space-y-1">
                <li v-for="problem in form.problems" :key="problem.name">
                    <a
                        :href="`#${problem.target}`"
                        class="link"
                        @click.prevent="focusField(problem.name, problem.target)"
                        >{{ problem.text }}</a
                    >
                </li>
            </ul>
        </div>
        <slot />
        <div class="form-actions">
            <button type="submit" class="btn btn-primary" :aria-busy="form.isSaving">{{ action }}</button>
            <button v-if="isPage && form.isDirty" type="button" class="btn btn-quiet" @click="form.discard">
                {{ t('form.discard') }}
            </button>
            <slot name="secondary" />
            <p v-if="isPage && form.isDirty" class="ml-auto text-sm text-ink-2" role="status">
                {{ t('form.unsaved') }}
            </p>
        </div>
    </form>
</template>
