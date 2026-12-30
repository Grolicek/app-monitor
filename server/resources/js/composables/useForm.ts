import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { ApiError } from '@/api/client';
import { plainCopy } from '@/lib/plainCopy';
import { setTitleErrors } from './usePageTitle';

export type Rule<V> = (values: V) => string | null;
export type Rules<V> = Partial<Record<string, Rule<V>>>;

interface FormOptions<V extends object> {
    values: V;
    rules?: Rules<V>;
    save: (values: V) => Promise<void>;
    showsInTitle?: boolean;
}

const LIST_POSITION = /\.\d+$/;

let nextFormId = 1;

export function fieldId(formId: string, name: string): string {
    return `${formId}-${name.replaceAll('.', '-')}`;
}

export function useForm<V extends object>(options: FormOptions<V>) {
    const { t } = useI18n();
    const id = `form${nextFormId++}`;
    const values = reactive(plainCopy(options.values)) as V;
    const errors = ref<Record<string, string>>({});
    const generalError = ref<string | null>(null);
    const isSaving = ref(false);
    const summaryId = `${id}-summary`;

    const problems = computed(() =>
        Object.entries(errors.value).map(([name, text]) => ({ name, text, target: fieldId(id, name) })),
    );

    function check(): Record<string, string> {
        const found: Record<string, string> = {};

        for (const [name, rule] of Object.entries(options.rules ?? {})) {
            const text = rule?.(values) ?? null;

            if (text !== null) {
                found[name] = text;
            }
        }

        return found;
    }

    async function showProblems(): Promise<void> {
        if (options.showsInTitle === true) {
            setTitleErrors(problems.value.length);
        }

        await nextTick();
        document.getElementById(summaryId)?.focus();
    }

    function readServerProblem(error: unknown): void {
        if (!(error instanceof ApiError)) {
            throw error;
        }

        const fields = Object.entries(error.fields);

        if (fields.length > 0) {
            errors.value = Object.fromEntries(
                fields.reverse().map(([name, texts]) => [name.replace(LIST_POSITION, ''), texts[0] ?? '']),
            );

            return;
        }

        if (error.isUnreachable) {
            generalError.value = t('form.unreachable');
        } else if (error.status === 403) {
            generalError.value = t('form.forbidden');
        } else if (error.status === 429) {
            generalError.value = t('form.tooMany');
        } else {
            generalError.value = error.message === '' ? t('form.failed') : error.message;
        }
    }

    async function submit(): Promise<void> {
        if (isSaving.value) {
            return;
        }

        generalError.value = null;
        setTitleErrors(0);
        errors.value = check();

        if (problems.value.length > 0) {
            await showProblems();

            return;
        }

        isSaving.value = true;

        try {
            await options.save(values);
        } catch (error) {
            readServerProblem(error);
            await showProblems();
        } finally {
            isSaving.value = false;
        }
    }

    watch(
        () => JSON.stringify(values),
        () => {
            if (problems.value.length === 0) {
                return;
            }

            const current = check();
            const remaining: Record<string, string> = {};

            for (const name of Object.keys(errors.value)) {
                const text = current[name];

                if (text !== undefined) {
                    remaining[name] = text;
                }
            }

            errors.value = remaining;
        },
    );

    function reset(next: V): void {
        Object.assign(values, plainCopy(next));
        errors.value = {};
        generalError.value = null;
    }

    return reactive({ id, summaryId, values, errors, generalError, isSaving, problems, submit, reset });
}

export type FormState = Pick<
    ReturnType<typeof useForm<object>>,
    'id' | 'summaryId' | 'errors' | 'generalError' | 'isSaving' | 'problems' | 'submit'
>;
