import '../../css/components/toast.css';

const ICONS = {
    success: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>',
    info: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 11v5M12 8h.01" /></svg>',
    error: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 8v5M12 16h.01" /></svg>',
};

function getStack() {
    let stack = document.querySelector('.toast-stack');

    if (!stack) {
        stack = document.createElement('div');
        stack.className = 'toast-stack';
        stack.setAttribute('role', 'status');
        stack.setAttribute('aria-live', 'polite');
        document.body.appendChild(stack);
    }

    return stack;
}

function isFocusable(el) {
    if (!el || !el.isConnected || el === document.body || el === document.documentElement) {
        return false;
    }
    if (el.disabled || el.getAttribute?.('aria-disabled') === 'true') {
        return false;
    }
    if (el.closest?.('[hidden], [aria-hidden="true"]')) {
        return false;
    }
    if (typeof el.getClientRects === 'function' && el.getClientRects().length === 0) {
        return false;
    }
    if (typeof window !== 'undefined' && typeof window.getComputedStyle === 'function') {
        const style = window.getComputedStyle(el);
        if (style.display === 'none' || style.visibility === 'hidden') {
            return false;
        }
    }
    return typeof el.focus === 'function';
}

function findFallbackFocusTarget(stack) {
    if (typeof document.querySelectorAll !== 'function') {
        return null;
    }
    const selector = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
    const candidates = document.querySelectorAll(selector);
    for (const el of candidates) {
        if ((!stack || !stack.contains(el)) && isFocusable(el)) {
            return el;
        }
    }
    return null;
}

function restoreFocus(preferred, stack) {
    const target = isFocusable(preferred) ? preferred : findFallbackFocusTarget(stack);
    if (target) {
        try {
            target.focus({ preventScroll: true });
        } catch {
            target.focus();
        }
    }
}

export function showToast({ title, text = '', duration = 3500, type = 'success' }) {
    const stack = getStack();
    const initialActive = typeof document !== 'undefined' ? document.activeElement : null;
    let returnFocusTo = !stack.contains(initialActive) && isFocusable(initialActive) ? initialActive : null;

    const toast = document.createElement('div');
    toast.className = type === 'info' || type === 'error' ? `toast toast-${type}` : 'toast';
    if (type === 'error') {
        toast.setAttribute('role', 'alert');
    }

    const icon = document.createElement('span');
    icon.className = 'toast-icon';
    icon.innerHTML = ICONS[type] ?? ICONS.success;

    const body = document.createElement('div');
    const titleEl = document.createElement('p');
    titleEl.className = 'toast-title';
    titleEl.textContent = title;
    body.appendChild(titleEl);

    if (text) {
        const textEl = document.createElement('p');
        textEl.className = 'toast-text';
        textEl.textContent = text;
        body.appendChild(textEl);
    }

    let timerId = null;
    let focusInside = false;
    let closed = false;
    let lastInteractionKeyboard = false;

    const clearTimer = () => {
        if (timerId !== null) {
            clearTimeout(timerId);
            timerId = null;
        }
    };

    const closeToast = (shouldRestoreFocus = false) => {
        if (closed) {
            return;
        }
        closed = true;
        clearTimer();
        toast.remove();
        if (shouldRestoreFocus) {
            restoreFocus(returnFocusTo, stack);
        }
    };

    const scheduleClose = () => {
        clearTimer();
        if (duration > 0 && !focusInside && !closed) {
            timerId = setTimeout(() => closeToast(false), duration);
        }
    };

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.setAttribute('aria-label', 'Tutup notifikasi');
    close.textContent = '×';
    close.addEventListener('pointerdown', () => {
        lastInteractionKeyboard = false;
    });
    close.addEventListener('mousedown', () => {
        lastInteractionKeyboard = false;
    });
    close.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
            lastInteractionKeyboard = true;
        }
    });
    close.addEventListener('click', (event) => {
        const viaKeyboard = lastInteractionKeyboard || event.detail === 0;
        lastInteractionKeyboard = false;
        closeToast(viaKeyboard);
    });

    toast.addEventListener('focusin', (event) => {
        focusInside = true;
        clearTimer();
        if (event.relatedTarget && !stack.contains(event.relatedTarget) && isFocusable(event.relatedTarget)) {
            returnFocusTo = event.relatedTarget;
        }
    });

    toast.addEventListener('focusout', (event) => {
        if (event.relatedTarget && toast.contains(event.relatedTarget)) {
            return;
        }
        focusInside = false;
        scheduleClose();
    });

    toast.append(icon, body, close);
    stack.appendChild(toast);
    scheduleClose();

    return toast;
}
