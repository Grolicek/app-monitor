<script setup lang="ts">
import type { ModuleField, ModuleForm } from '@/api/types';
import ScopeField from '@/components/settings/ScopeField.vue';
import CheckField from '@/components/ui/CheckField.vue';
import PasswordField from '@/components/ui/PasswordField.vue';
import SelectField from '@/components/ui/SelectField.vue';
import TextareaField from '@/components/ui/TextareaField.vue';
import TextField from '@/components/ui/TextField.vue';
import type { FieldWidth } from '@/components/ui/fieldWidth';
import { fieldId } from '@/composables/useForm';
import { useText } from '@/i18n';
import type { ConfigDraft } from '@/lib/modules';
import { humanize } from '@/lib/words';

defineProps<{ formId: string; module: ModuleForm; errors: Record<string, string>; isNew: boolean }>();
const draft = defineModel<ConfigDraft>({ required: true });
const { t, te, known } = useText();

const labelOf = (field: ModuleField): string => known(`module.field.${field.name}`, humanize(field.name));

function hintOf(module: ModuleForm, field: ModuleField, isNew: boolean): string | undefined {
    if (field.type === 'secret' && !isNew) {
        return t('module.secretKept');
    }

    const specific = `module.hint.${module.key}_${field.name}`;
    const general = `module.hint.${field.name}`;

    return te(specific) ? t(specific) : te(general) ? t(general) : undefined;
}

function widthOf(field: ModuleField): FieldWidth {
    if (field.type === 'number') {
        return 'code';
    }

    return field.type === 'url' ? 'long' : 'medium';
}
</script>

<template>
    <div class="space-y-6">
        <template v-for="field in module.fields" :key="field.name">
            <CheckField
                v-if="field.type === 'boolean'"
                :id="fieldId(formId, `config.${field.name}`)"
                v-model="draft[field.name] as boolean"
                :label="labelOf(field)"
                :hint="hintOf(module, field, isNew)"
            />
            <ScopeField
                v-else-if="field.type === 'project_list' || field.type === 'environment_list'"
                :id="fieldId(formId, `config.${field.name}`)"
                v-model="draft[field.name] as number[] | null"
                :legend="labelOf(field)"
                :lists="field.type === 'project_list' ? 'projects' : 'environments'"
                :error="errors[`config.${field.name}`]"
            />
            <TextareaField
                v-else-if="field.type === 'email_list'"
                :id="fieldId(formId, `config.${field.name}`)"
                v-model="draft[field.name] as string"
                :label="labelOf(field)"
                :hint="hintOf(module, field, isNew)"
                :error="errors[`config.${field.name}`]"
                :rows="3"
            />
            <PasswordField
                v-else-if="field.type === 'secret'"
                :id="fieldId(formId, `config.${field.name}`)"
                v-model="draft[field.name] as string"
                :label="labelOf(field)"
                :hint="hintOf(module, field, isNew)"
                :error="errors[`config.${field.name}`]"
                :optional="!field.required"
                autocomplete="off"
            />
            <SelectField
                v-else-if="field.type === 'select'"
                :id="fieldId(formId, `config.${field.name}`)"
                v-model="draft[field.name] as string"
                :label="labelOf(field)"
                :hint="hintOf(module, field, isNew)"
                :error="errors[`config.${field.name}`]"
                :options="
                    (field.options ?? []).map((option) => ({
                        value: option,
                        label: known(`module.option.${option}`, humanize(option)),
                    }))
                "
            />
            <TextField
                v-else
                :id="fieldId(formId, `config.${field.name}`)"
                v-model="draft[field.name] as string"
                :label="labelOf(field)"
                :hint="hintOf(module, field, isNew)"
                :error="errors[`config.${field.name}`]"
                :optional="!field.required"
                :type="field.type === 'url' ? 'url' : 'text'"
                :inputmode="field.type === 'number' ? 'numeric' : undefined"
                :width="widthOf(field)"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
            />
        </template>
    </div>
</template>
