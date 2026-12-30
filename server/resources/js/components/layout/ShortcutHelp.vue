<script setup lang="ts">
import AppDialog from '@/components/ui/AppDialog.vue';
import CheckField from '@/components/ui/CheckField.vue';
import { useShortcutSetting } from '@/composables/useHotkeys';
import { useText } from '@/i18n';

const isOpen = defineModel<boolean>('open', { required: true });
const { t } = useText();
const { isEnabled, choose } = useShortcutSetting();
const shortcuts = [
    { keys: ['j'], text: 'next' },
    { keys: ['k'], text: 'previous' },
    { keys: ['Enter'], text: 'open' },
    { keys: ['a'], text: 'acknowledge' },
    { keys: ['m'], text: 'mute' },
    { keys: ['r'], text: 'resolve' },
    { keys: ['/'], text: 'search' },
    { keys: ['Ctrl', 'K'], text: 'palette' },
    { keys: ['?'], text: 'help' },
];
</script>

<template>
    <AppDialog v-model:open="isOpen" :title="t('shortcuts.title')">
        <dl class="border-t border-line">
            <div
                v-for="shortcut in shortcuts"
                :key="shortcut.text"
                class="flex items-center justify-between gap-4 border-b border-line py-2.5"
            >
                <dt>{{ t(`shortcuts.${shortcut.text}`) }}</dt>
                <dd class="flex gap-1.5">
                    <kbd
                        v-for="key in shortcut.keys"
                        :key="key"
                        class="min-w-7 rounded-sm bg-sunken px-2 py-0.5 text-center font-sans text-sm font-semibold"
                        >{{ key }}</kbd
                    >
                </dd>
            </div>
        </dl>
        <CheckField
            id="letter-shortcuts"
            class="mt-5"
            :model-value="isEnabled"
            :label="t('shortcuts.setting')"
            :hint="t('shortcuts.settingHint')"
            @update:model-value="choose"
        />
    </AppDialog>
</template>
