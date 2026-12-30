<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import { computed } from 'vue';
import ChoiceCards from '@/components/ui/ChoiceCards.vue';
import CheckField from '@/components/ui/CheckField.vue';
import FormSection from '@/components/ui/FormSection.vue';
import PageFrame from '@/components/ui/PageFrame.vue';
import { useShortcutSetting } from '@/composables/useHotkeys';
import { useTheme, type ThemeChoice } from '@/composables/useTheme';
import { useText } from '@/i18n';

const ICONS = { system: Monitor, light: Sun, dark: Moon };
const { t } = useText();
const { choice, choose } = useTheme();
const shortcuts = useShortcutSetting();
const themes = computed(() =>
    (['system', 'light', 'dark'] as const).map((value) => ({
        value,
        label: t(`theme.${value}`),
        hint: t(`theme.${value}Hint`),
        icon: ICONS[value],
    })),
);
</script>

<template>
    <PageFrame :title="t('section.account-appearance')" :text="t('account.themeHint')">
        <div class="card">
            <FormSection :title="t('account.theme')">
                <ChoiceCards
                    id="theme"
                    :model-value="choice"
                    :legend="t('account.theme')"
                    hides-legend
                    :choices="themes"
                    @update:model-value="choose($event as ThemeChoice)"
                />
            </FormSection>
            <FormSection :title="t('shortcuts.title')">
                <CheckField
                    id="shortcuts"
                    :model-value="shortcuts.isEnabled.value"
                    :label="t('shortcuts.setting')"
                    :hint="t('shortcuts.settingHint')"
                    @update:model-value="shortcuts.choose($event)"
                />
            </FormSection>
        </div>
    </PageFrame>
</template>
