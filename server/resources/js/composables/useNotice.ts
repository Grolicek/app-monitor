import { readonly, ref } from 'vue';

export interface Notice {
    id: number;
    text: string;
    tone: 'success' | 'problem';
}

const VISIBLE_MS = 7000;
const notices = ref<Notice[]>([]);
let nextId = 1;

function dismiss(id: number): void {
    notices.value = notices.value.filter((notice) => notice.id !== id);
}

function show(text: string, tone: Notice['tone']): void {
    const id = nextId++;
    notices.value = [...notices.value.slice(-2), { id, text, tone }];
    setTimeout(() => dismiss(id), VISIBLE_MS);
}

export function useNotice() {
    return {
        notices: readonly(notices),
        dismiss,
        succeed: (text: string) => show(text, 'success'),
        fail: (text: string) => show(text, 'problem'),
    };
}
