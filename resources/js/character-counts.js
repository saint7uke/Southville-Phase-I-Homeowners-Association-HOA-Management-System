const limit = 255;
const fields = new WeakMap();
const selector = 'input[maxlength="255"], textarea[maxlength="255"], textarea[data-hoa-legacy-character-limit="255"]';

const characters = (value) => Array.from(value ?? '').length;

function selection(field) {
    try {
        const start = field.selectionStart;
        const end = field.selectionEnd;
        return start === null || end === null ? null : { start, end };
    } catch {
        return null;
    }
}

function announce(counter, field, maximum) {
    const count = characters(field.value);
    counter.textContent = `${count}/${maximum}`;
    const isFilipino = (document.documentElement.lang ?? '').toLowerCase().startsWith('fil');
    counter.setAttribute('aria-label', isFilipino
        ? `Bilang ng karakter: ${count} sa ${maximum}`
        : `Character count: ${count} of ${maximum}`);
}

function attach(field) {
    const maximum = Number(field.getAttribute('maxlength'));
    const state = fields.get(field);
    const legacy = field.dataset.hoaLegacyCharacterLimit === String(limit);

    if (state && maximum !== limit && maximum > limit && !legacy) {
        state.counter.remove();
        field.removeAttribute('data-hoa-character-limit');
        fields.delete(field);
        return;
    }

    if (!state && maximum !== limit && !legacy) return;

    const fieldLimit = state?.limit ?? limit;
    const container = field.closest('.fi-fo-field-wrp') ?? field.closest('label') ?? field.parentElement;
    if (!container) return;

    const counter = state?.counter ?? document.createElement('span');
    counter.className = 'hoa-character-count';
    counter.setAttribute('aria-live', 'off');
    counter.dataset.hoaCharacterCounter = '';
    if (!counter.isConnected || !container.contains(counter)) container.append(counter);

    if (maximum === limit) field.removeAttribute('maxlength');

    if (!state) {
        fields.set(field, { counter, limit: fieldLimit });
        field.dataset.hoaCharacterLimit = String(fieldLimit);

        // Native maxlength counts UTF-16 code units. Enforce the same user-facing
        // limit in Unicode code points instead, matching Laravel's mb_strlen.
        field.removeAttribute('maxlength');
        field.addEventListener('beforeinput', (event) => {
            if (preservesLegacy(field) || event.isComposing || !event.inputType.startsWith('insert') || typeof event.data !== 'string') return;
            // Let paste/drop and multi-character replacement insertions land;
            // the input handler trims them to the limit instead of discarding
            // the entire pasted value.
            if (characters(event.data) > 1) return;
            const range = selection(field);
            if (!range) return;
            const { start, end } = range;
            const next = field.value.slice(0, start) + event.data + field.value.slice(end);
            if (characters(next) > fieldLimit) event.preventDefault();
        });
        field.addEventListener('input', () => {
            if (eventIsComposing(field)) return;
            const value = Array.from(field.value);
            if (!preservesLegacy(field) && value.length > fieldLimit) {
                const range = selection(field);
                const start = range?.start ?? field.value.length;
                field.value = value.slice(0, fieldLimit).join('');
                if (range) {
                    const caret = Math.min(start, field.value.length);
                    try { field.setSelectionRange(caret, caret); } catch { /* Some input types do not expose text selection. */ }
                }
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }
            announce(counter, field, fieldLimit);
        });
        field.addEventListener('compositionend', () => {
            if (!preservesLegacy(field) && characters(field.value) > fieldLimit) {
                field.value = Array.from(field.value).slice(0, fieldLimit).join('');
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }
            announce(counter, field, fieldLimit);
        });
    }

    announce(counter, field, fieldLimit);
}

function preservesLegacy(field) {
    // Read the current attribute: Livewire may reuse the same textarea when
    // switching between a legacy edit and a new project's create modal.
    return field.dataset.hoaLegacyCharacterLimit === String(limit);
}

function eventIsComposing(field) {
    return field.matches(':focus') && field.dataset.hoaComposing === 'true';
}

function scan(root = document) {
    if (root instanceof Element && root.matches(selector)) attach(root);
    root.querySelectorAll?.(selector).forEach(attach);
}

scan();

new MutationObserver((mutations) => {
    for (const mutation of mutations) {
        if (mutation.type === 'attributes' && (mutation.target instanceof HTMLInputElement || mutation.target instanceof HTMLTextAreaElement)) {
            if (mutation.target.matches(selector) || fields.has(mutation.target)) attach(mutation.target);
        }
        mutation.addedNodes.forEach((node) => {
            if (node instanceof Element) scan(node);
        });
    }
}).observe(document.documentElement, { attributes: true, attributeFilter: ['maxlength', 'data-hoa-legacy-character-limit'], childList: true, subtree: true });

document.addEventListener('compositionstart', (event) => {
    if (event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement) event.target.dataset.hoaComposing = 'true';
});
document.addEventListener('compositionend', (event) => {
    if (event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement) delete event.target.dataset.hoaComposing;
});
