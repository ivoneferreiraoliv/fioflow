import type { ObjectDirective } from 'vue';

const messages = new WeakMap<HTMLElement, HTMLElement>();
let sequence = 0;

function renderError(element: HTMLElement, message?: string) {
    const input = element.matches('input,textarea,select') ? element : element.querySelector<HTMLElement>('input,textarea,select');
    if (!input) return;
    let description = messages.get(input);
    if (!description && message) {
        description = document.createElement('span');
        description.id = `field-error-${++sequence}`;
        description.className = 'mt-1 block rounded-md bg-red-50 px-2 py-1 text-sm text-red-900';
        input.after(description);
        messages.set(input, description);
    }
    if (!description) return;
    description.textContent = message ?? '';
    description.hidden = !message;
    description.classList.toggle('hidden', !message);
    if (message) {
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-errormessage', description.id);
    } else {
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-errormessage');
    }
}

const fieldError: ObjectDirective<HTMLElement, string | undefined> = {
    mounted: (element, binding) => renderError(element, binding.value),
    updated: (element, binding) => renderError(element, binding.value),
    beforeUnmount(element) {
        const input = element.matches('input,textarea,select') ? element : element.querySelector<HTMLElement>('input,textarea,select');
        if (input) messages.get(input)?.remove();
    },
};

export function focusFirstError() {
    const activeDialog = Array.from(document.querySelectorAll('dialog[open]')).at(-1);
    const input = (activeDialog ?? document).querySelector<HTMLElement>('[aria-invalid="true"]');
    if (!input) return;
    const details = input.closest('details');
    if (details) details.open = true;
    input.focus();
}

export function showRequestErrors(scope: ParentNode, errors: Record<string, string[]> = {}) {
    scope.querySelectorAll<HTMLElement>('[data-field]').forEach(input => renderError(input, errors[input.dataset.field ?? '']?.[0]));
    focusFirstError();
}

export function failureMessage(response: Response, data: { message?: string }, fallback: string) {
    if (response.status === 419) return 'Sua sessão expirou. Entre novamente para continuar.';
    if (response.status >= 500 || response.status === 404) return fallback;
    return data.message || fallback;
}

export default fieldError;
