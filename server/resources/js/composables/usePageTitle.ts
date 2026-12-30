import { computed, onScopeDispose, ref, watchEffect } from 'vue';
import { useI18n } from 'vue-i18n';
import type { Status } from '@/api/types';
import { useSession } from './useSession';

const title = ref('');
const errorCount = ref(0);
const urgentCount = ref(0);
const status = ref<Status>('ok');

export function setPageTitle(source: () => string): void {
    watchEffect(() => {
        title.value = source();
    });
    onScopeDispose(() => {
        errorCount.value = 0;
    });
}

export function setTitleErrors(count: number): void {
    errorCount.value = count;
}

export function setTabStatus(next: Status, urgent: number): void {
    status.value = next;
    urgentCount.value = urgent;
}

function iconFor(value: Status): string {
    if (value === 'critical' || value === 'silent') {
        return '/status/critical.svg';
    }

    return value === 'warning' ? '/status/warning.svg' : '/status/ok.svg';
}

export function useDocumentTitle(): void {
    const { t } = useI18n();
    const { productName } = useSession();
    const text = computed(() => {
        const page = [title.value, productName.value].filter((part) => part !== '').join(' | ');

        if (errorCount.value > 0) {
            return `(${t('form.errorCount', { n: errorCount.value }, errorCount.value)}) ${page}`;
        }

        return urgentCount.value > 0 ? `(${urgentCount.value}) ${page}` : page;
    });

    watchEffect(() => {
        document.title = text.value;
    });

    watchEffect(() => {
        document.querySelector('link[rel="icon"]')?.setAttribute('href', iconFor(status.value));
    });
}
