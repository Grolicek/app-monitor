<script setup lang="ts">
import { computed } from 'vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import CheckField from '@/components/ui/CheckField.vue';
import { shortcutsOf, useShortcutSetting } from '@/composables/useHotkeys';
import { useText } from '@/i18n';

const isOpen = defineModel<boolean>('open', { required: true });
const { t } = useText();
const { isEnabled, choose } = useShortcutSetting();
const areas = computed(() =>
    (['page', 'everywhere'] as const)
        .map((key) => ({ key, shortcuts: shortcutsOf(key) }))
        .filter((area) => area.shortcuts.length > 0),
);
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="t('shortcuts.title')">
        <section v-for="area in areas" :key="area.key" :aria-labelledby="`shortcuts-${area.key}`" class="mb-6">
            <h3 :id="`shortcuts-${area.key}`" class="mb-1 text-sm font-medium text-ink-2">
                {{ t(`shortcuts.${area.key}`) }}
            </h3>
            <dl>
                <div
                    v-for="shortcut in area.shortcuts"
                    :key="shortcut.text"
                    class="flex items-center justify-between gap-4 border-b border-line py-2"
                >
                    <dt>{{ t(`shortcuts.${shortcut.text}`) }}</dt>
                    <dd class="flex gap-1.5">
                        <kbd
                            v-for="key in shortcut.keys"
                            :key="key"
                            class="min-w-7 rounded-sm bg-sunken px-2 py-0.5 text-center font-sans text-sm font-semibold capitalize"
                            >{{ key }}</kbd
                        >
                    </dd>
                </div>
            </dl>
        </section>
        <CheckField
            id="letter-shortcuts"
            :model-value="isEnabled"
            :label="t('shortcuts.setting')"
            :hint="t('shortcuts.settingHint')"
            @update:model-value="choose"
        />
    </AppDialog>
</template>
