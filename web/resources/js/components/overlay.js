/*
 | Shared helpers of modals and drawers: focus trap and page scroll lock.
 */

const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    'summary',
    '[tabindex]:not([tabindex="-1"])',
].join(',');

export function focusables(root) {
    return [...root.querySelectorAll(FOCUSABLE)].filter((element) => element.getClientRects().length > 0);
}

/**
 * Move focus into an overlay: the element marked [data-autofocus], else the panel
 * itself (tabindex="-1"), so a screen reader starts at the dialog title and a phone
 * does not pop up its keyboard before the visitor chose a field.
 */
export function focusInto(root) {
    if (!root) {
        return;
    }

    const target = root.querySelector('[data-autofocus]') || (root.hasAttribute('tabindex') ? root : focusables(root)[0] || root);

    target.focus({ preventScroll: true });
}

/** Keep Tab / Shift+Tab inside `root`. Call from a keydown handler. */
export function trapTab(event, root) {
    if (event.key !== 'Tab' || !root) {
        return;
    }

    const items = focusables(root);

    if (items.length === 0) {
        event.preventDefault();

        return;
    }

    const first = items[0];
    const last = items[items.length - 1];
    const current = document.activeElement;

    if (!root.contains(current)) {
        event.preventDefault();
        first.focus();
    } else if (event.shiftKey && current === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && current === last) {
        event.preventDefault();
        first.focus();
    }
}

let locks = 0;

export function lockScroll() {
    if (locks++ > 0) {
        return;
    }

    const root = document.documentElement;
    const scrollbar = window.innerWidth - root.clientWidth;

    root.style.overflow = 'hidden';

    if (scrollbar > 0) {
        root.style.paddingRight = `${scrollbar}px`;
    }
}

export function unlockScroll() {
    if (locks === 0 || --locks > 0) {
        return;
    }

    document.documentElement.style.overflow = '';
    document.documentElement.style.paddingRight = '';
}
