<script setup lang="ts">
import EmailStatus from '@/components/settings/EmailStatus.vue';
import PasswordForm from '@/components/settings/PasswordForm.vue';
import ProfileForm from '@/components/settings/ProfileForm.vue';
import TwoFactorPanel from '@/components/settings/TwoFactorPanel.vue';
import PageHead from '@/components/ui/PageHead.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { useTheme, type ThemeChoice } from '@/composables/useTheme';
import { useText } from '@/i18n';

const { t } = useText();
const { choice, choose } = useTheme();
const themes: ThemeChoice[] = ['system', 'light', 'dark'];
setPageTitle(() => t('nav.account'));
</script>

<template>
    <div class="page pt-9 pb-16 md:pt-12">
        <PageHead :title="t('nav.account')" />
        <div class="mt-8 border-t border-line-strong">
            <section class="settings-section" aria-labelledby="profile">
                <h2 id="profile" class="text-xl font-semibold">{{ t('account.profile') }}</h2>
                <div>
                    <EmailStatus />
                    <ProfileForm />
                </div>
            </section>
            <section class="settings-section" aria-labelledby="password">
                <h2 id="password" class="text-xl font-semibold">{{ t('account.password') }}</h2>
                <PasswordForm />
            </section>
            <section class="settings-section" aria-labelledby="two-factor">
                <h2 id="two-factor" class="text-xl font-semibold">{{ t('account.twoFactor') }}</h2>
                <TwoFactorPanel />
            </section>
            <section class="settings-section" aria-labelledby="appearance">
                <h2 id="appearance" class="text-xl font-semibold">{{ t('account.appearance') }}</h2>
                <ChoiceField
                    id="theme"
                    :model-value="choice"
                    :legend="t('account.theme')"
                    :hint="t('account.themeHint')"
                    :choices="themes.map((value) => ({ value, label: t(`theme.${value}`) }))"
                    @update:model-value="choose($event as ThemeChoice)"
                />
            </section>
        </div>
    </div>
</template>
