import { ref } from 'vue';
import { account } from '@/api/endpoints';
import { loadLanguage, setLocale, useText } from '@/i18n';
import type { Locale } from '@/i18n/languages';
import { failureText } from '@/lib/failure';
import { atVisiblePace } from '@/lib/pace';
import { useNotice } from './useNotice';
import { useSession } from './useSession';

/** Changes the language at once. It is kept in the account, or in the browser of a guest. */
export function useLanguage() {
    const { t, locale } = useText();
    const { session, user } = useSession();
    const { succeed, fail } = useNotice();
    const pending = ref<Locale | null>(null);

    async function save(language: Locale): Promise<void> {
        const person = user.value;

        if (person === null || session.value === null) {
            return;
        }

        await account.updateProfile({ name: person.name, email: person.email, locale: language });
        session.value = { ...session.value, user: { ...person, locale: language } };
    }

    async function choose(language: Locale): Promise<void> {
        if (pending.value !== null || language === locale.value) {
            return;
        }

        pending.value = language;

        try {
            await atVisiblePace(Promise.all([loadLanguage(language), save(language)]));
            await setLocale(language);

            if (user.value !== null) {
                succeed(t('language.saved'));
            }
        } catch (error) {
            fail(failureText(error, t('form.failed')));
        } finally {
            pending.value = null;
        }
    }

    return { locale, pending, choose };
}
