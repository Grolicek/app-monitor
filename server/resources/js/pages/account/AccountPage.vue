<script setup lang="ts">
import EmailStatus from '@/components/settings/EmailStatus.vue';
import OwnNotifications from '@/components/settings/OwnNotifications.vue';
import PasswordForm from '@/components/settings/PasswordForm.vue';
import ProfileForm from '@/components/settings/ProfileForm.vue';
import TwoFactorPanel from '@/components/settings/TwoFactorPanel.vue';
import PageHead from '@/components/ui/PageHead.vue';
import ChoiceField from '@/components/ui/ChoiceField.vue';
import { setPageTitle } from '@/composables/usePageTitle';
import { useSession } from '@/composables/useSession';
import { useTheme, type ThemeChoice } from '@/composables/useTheme';
import { useText } from '@/i18n';

const { t } = useText();
const { workspaces } = useSession();
const { choice, choose } = useTheme();
const themes: ThemeChoice[] = ['system', 'light', 'dark'];
setPageTitle(() => t('nav.account'));
</script>

<template>
    <div class="page pt-6 pb-14 md:pt-8">
        <PageHead :title="t('nav.account')" />
        <div class="card-list mt-8">
            <section class="settings-section" aria-labelledby="profile">
                <h2 id="profile" class="text-xl font-semibold">{{ t('account.profile') }}</h2>
                <div>
                    <EmailStatus />
                    <ProfileForm />
                </div>
            </section>
            <section v-if="workspaces.length > 0" class="settings-section" aria-labelledby="notifications">
                <div>
                    <h2 id="notifications" class="text-xl font-semibold">{{ t('personal.title') }}</h2>
                    <p class="mt-1 text-sm text-ink-2">{{ t('personal.text') }}</p>
                </div>
                <div class="space-y-10">
                    <OwnNotifications
                        v-for="workspace in workspaces"
                        :key="workspace.slug"
                        :workspace="workspace"
                        :is-named="workspaces.length > 1"
                    />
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
