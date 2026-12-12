import { shallowRef, ref } from 'vue';

type Dialog = {
    message: string;
    initial?: string;
    resolve: (value: string | null) => void;
};

export const dialog = shallowRef<Dialog | null>(null);
export const notice = ref<{ message: string; error: boolean } | null>(null);
let toastTimer: ReturnType<typeof setTimeout>;

function ask(message: string, initial?: string) {
    if (dialog.value) return Promise.resolve(null);
    return new Promise<string | null>(resolve => { dialog.value = { message, initial, resolve }; });
}

export async function confirmAction(message: string) {
    return await ask(message) !== null;
}

export function editValue(label: string, initial: string) {
    return ask(label, initial);
}

export function finishDialog(value: string | null) {
    const current = dialog.value;
    dialog.value = null;
    current?.resolve(value);
}

export function notify(message: string, error = false) {
    notice.value = { message, error };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { notice.value = null; }, 6000);
}
