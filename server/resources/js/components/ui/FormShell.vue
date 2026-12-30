<script setup lang="ts">
import { nextTick } from 'vue';
import type { FormState } from '@/composables/useForm';
import { useText } from '@/i18n';

const props = defineProps<{ form: FormState; action: string; reveal?: (name: string) => void }>();
const { t } = useText();

async function focusField(name: string, target: string): Promise<void> {
    props.reveal?.(name);
    await nextTick();
    document.getElementById(target)?.focus();
}

function submit(): void {
    void props.form.submit();
}
</script>

<template>
    <form novalidate class="space-y-6" @submit.prevent="submit">
        <div
            v-if="form.problems.length > 0 || form.generalError"
            :id="form.summaryId"
            role="alert"
            tabindex="-1"
            class="max-w-2xl rounded-md border border-critical bg-critical-wash px-4 py-3"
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
            <slot name="secondary" />
        </div>
    </form>
</template>
