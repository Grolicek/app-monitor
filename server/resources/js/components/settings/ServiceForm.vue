<script setup lang="ts">
import type { Service } from '@/api/types';
import FieldError from '@/components/ui/FieldError.vue';
import FormShell from '@/components/ui/FormShell.vue';
import TextField from '@/components/ui/TextField.vue';
import { fieldId, useForm } from '@/composables/useForm';
import { useNotice } from '@/composables/useNotice';
import { useRefresh } from '@/composables/useRefresh';
import { useWorkspace } from '@/composables/useWorkspace';
import { useText } from '@/i18n';
import { missing } from '@/lib/rules';

const props = defineProps<{ service: Service; others: Service[] }>();
const emit = defineEmits<{ saved: []; remove: [] }>();
const { t } = useText();
const { api } = useWorkspace();
const { refresh } = useRefresh();
const { succeed } = useNotice();
const form = useForm({
    values: {
        name: props.service.name,
        expected: String(props.service.expectedEverySeconds ?? ''),
        dependsOn: props.service.dependsOn,
    },
    rules: {
        name: (values) => missing(values.name, t('service.missingName')),
        expectedEverySeconds: (values) =>
            values.expected.trim() === '' || /^[1-9]\d*$/.test(values.expected.trim())
                ? null
                : t('service.wrongExpected'),
    },
    save: async (values) => {
        await api.value.updateService(props.service.id, {
            name: values.name.trim(),
            expectedEverySeconds: values.expected.trim() === '' ? null : Number(values.expected),
            dependsOn: values.dependsOn,
        });
        await refresh('environment');
        succeed(t('service.saved'));
        emit('saved');
    },
});
</script>

<template>
    <FormShell :form="form" :action="t('common.save')">
        <TextField
            :id="fieldId(form.id, 'name')"
            v-model="form.values.name"
            :label="t('service.name')"
            autocomplete="off"
            :error="form.errors.name"
        />
        <TextField
            :id="fieldId(form.id, 'expectedEverySeconds')"
            v-model="form.values.expected"
            :label="t('service.expected')"
            :hint="t('service.expectedHint')"
            optional
            width="code"
            inputmode="numeric"
            autocomplete="off"
            :unit="t('unit.seconds')"
            :error="form.errors.expectedEverySeconds"
        />
        <fieldset v-if="others.length > 0" :aria-describedby="fieldId(form.id, 'dependsOn-hint')">
            <legend class="font-medium">{{ t('service.needs') }}</legend>
            <p :id="fieldId(form.id, 'dependsOn-hint')" class="text-sm text-ink-2">{{ t('service.needsHint') }}</p>
            <FieldError
                v-if="form.errors.dependsOn"
                :id="fieldId(form.id, 'dependsOn-error')"
                :text="form.errors.dependsOn"
            />
            <div class="mt-2 space-y-2">
                <div v-for="(other, index) in others" :key="other.id" class="flex gap-3">
                    <input
                        :id="index === 0 ? fieldId(form.id, 'dependsOn') : `${form.id}-needs-${other.id}`"
                        v-model="form.values.dependsOn"
                        type="checkbox"
                        :value="other.id"
                        class="mt-0.5 size-5 flex-none accent-ink"
                    />
                    <label :for="index === 0 ? fieldId(form.id, 'dependsOn') : `${form.id}-needs-${other.id}`">{{
                        other.name
                    }}</label>
                </div>
            </div>
        </fieldset>
        <template #secondary
            ><button type="button" class="btn btn-quiet text-critical" @click="emit('remove')">
                {{ t('service.delete') }}
            </button></template
        >
    </FormShell>
</template>
