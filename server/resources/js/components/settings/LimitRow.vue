<script setup lang="ts">
import { computed } from 'vue';
import FieldError from '@/components/ui/FieldError.vue';
import StatusGlyph from '@/components/ui/StatusGlyph.vue';
import { useText } from '@/i18n';
import { unitOf, type LimitField, type LimitRule } from '@/lib/limits';
import { humanize } from '@/lib/words';

const props = defineProps<{
    rule: LimitRule;
    defaults: Record<string, number>;
    isChanged: boolean;
    idOf: (name: string) => string;
    errors: Record<string, string>;
}>();
defineEmits<{ restore: [] }>();
const values = defineModel<Record<string, string>>({ required: true });
const { t, te, known, format } = useText();
const title = computed(() => known(`limits.rule.${props.rule.key}.title`, humanize(props.rule.key)));
const text = computed(() => {
    const key = `limits.rule.${props.rule.key}.text`;

    return te(key) ? t(key) : null;
});
const textId = computed(() => `${props.idOf(props.rule.key)}-text`);
const failures = computed(() =>
    props.rule.fields.filter((field) => props.errors[`limits.${field.name}`] !== undefined),
);
const standard = computed(() => props.rule.fields.map(standardOf).join(', '));

function unitLabel(name: string): string {
    const unit = unitOf(name);

    return unit === null ? '' : t(`unit.${unit}`);
}

function standardOf(field: LimitField): string {
    return `${format.value.number(props.defaults[field.name] ?? 0)} ${unitLabel(field.name)}`.trim();
}

function describedBy(field: LimitField): string | undefined {
    const ids = [
        text.value === null ? '' : textId.value,
        props.errors[`limits.${field.name}`] === undefined ? '' : `${props.idOf(field.name)}-error`,
    ].filter(Boolean);

    return ids.length === 0 ? undefined : ids.join(' ');
}
</script>

<template>
    <fieldset class="limit-row">
        <legend class="sr-only">{{ title }}</legend>
        <div class="min-w-0">
            <h3 class="font-medium" aria-hidden="true">{{ title }}</h3>
            <p v-if="text" :id="textId" class="max-w-prose text-sm text-ink-2">{{ text }}</p>
            <p v-if="isChanged" class="mt-1 flex flex-wrap items-baseline gap-x-2 text-sm text-ink-2">
                {{ t('limits.default', { n: standard }) }}
                <button type="button" class="link" @click="$emit('restore')">{{ t('limits.useDefault') }}</button>
            </p>
            <FieldError
                v-for="field in failures"
                :id="`${idOf(field.name)}-error`"
                :key="field.name"
                :text="errors[`limits.${field.name}`]!"
            />
        </div>
        <div class="limit-fields">
            <div v-for="field in rule.fields" :key="field.name" :data-slot="field.slot">
                <label :for="idOf(field.name)" class="flex items-center gap-1.5 text-sm text-ink-2">
                    <StatusGlyph
                        v-if="field.slot === 'warning' || field.slot === 'critical'"
                        :status="field.slot"
                        :size="14"
                    />
                    {{ t(`limits.slot.${field.slot}`) }}
                </label>
                <div class="control control-shell mt-1">
                    <input
                        :id="idOf(field.name)"
                        v-model="values[field.name]"
                        type="text"
                        class="control-input tnum"
                        inputmode="decimal"
                        autocomplete="off"
                        :aria-describedby="describedBy(field)"
                        :aria-invalid="errors[`limits.${field.name}`] ? true : undefined"
                    />
                    <span v-if="unitLabel(field.name)" class="control-unit">{{ unitLabel(field.name) }}</span>
                </div>
            </div>
        </div>
    </fieldset>
</template>
