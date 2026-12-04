// Reusable Bottom-Right Toast Notification System
(function () {
    const ICONS = {
        success: '<svg class="w-4 h-4 text-emerald-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>',
        error: '<svg class="w-4 h-4 text-red-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
        warning: '<svg class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>',
        info: '<svg class="w-4 h-4 text-brand-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>',
    };

    const MAX_TOASTS = 5;

    function getContainer() {
        let el = document.getElementById('sphp-toaster');
        if (!el) {
            el = document.createElement('div');
            el.id = 'sphp-toaster';
            el.setAttribute('aria-live', 'polite');
            el.className = 'fixed bottom-5 right-5 z-50 flex flex-col gap-2.5 w-[340px] max-w-[calc(100vw-2.5rem)] pointer-events-none';
            document.body.appendChild(el);
        }
        return el;
    }

    function dismiss(node) {
        if (!node || node.dataset.closing) return;
        node.dataset.closing = '1';
        node.classList.add('opacity-0', 'translate-y-2');
        node.classList.remove('opacity-100', 'translate-y-0');
        setTimeout(() => node.remove(), 200);
    }

    function showToast(message, type = 'info', duration = 4000) {
        if (!message) return;
        const run = () => {
            const container = getContainer();
            while (container.children.length >= MAX_TOASTS) {
                dismiss(container.firstElementChild);
            }

            const kind = ICONS[type] ? type : 'info';
            const card = document.createElement('div');
            card.setAttribute('role', kind === 'error' ? 'alert' : 'status');
            card.className = 'pointer-events-auto flex items-start gap-3 px-4 py-3 rounded-2xl bg-white dark:bg-[#16161d] border border-neutral-200/90 dark:border-white/10 shadow-[0_14px_36px_-10px_rgba(15,23,42,0.18)] dark:shadow-[0_18px_44px_-10px_rgba(0,0,0,0.75)] opacity-0 translate-y-2 transition-all duration-200 ease-out';

            card.innerHTML = ICONS[kind];

            const text = document.createElement('p');
            text.className = 'flex-1 text-[13px] leading-snug text-neutral-800 dark:text-neutral-100 break-words';
            text.textContent = String(message);
            card.appendChild(text);

            const closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.setAttribute('aria-label', 'Dismiss');
            closeBtn.className = 'text-neutral-400 hover:text-neutral-700 dark:hover:text-white transition-colors cursor-pointer bg-transparent border-0 p-0.5 -mr-1 shrink-0';
            closeBtn.innerHTML = '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>';
            closeBtn.addEventListener('click', () => dismiss(card));
            card.appendChild(closeBtn);

            container.appendChild(card);
            requestAnimationFrame(() => {
                card.classList.remove('opacity-0', 'translate-y-2');
                card.classList.add('opacity-100', 'translate-y-0');
            });

            if (duration > 0) {
                let timer = setTimeout(() => dismiss(card), duration);
                card.addEventListener('mouseenter', () => clearTimeout(timer));
                card.addEventListener('mouseleave', () => {
                    timer = setTimeout(() => dismiss(card), 1800);
                });
            }
        };

        if (document.body) {
            run();
        } else {
            document.addEventListener('DOMContentLoaded', run, { once: true });
        }
    }

    showToast.success = (msg, ms) => showToast(msg, 'success', ms);
    showToast.error = (msg, ms) => showToast(msg, 'error', ms);
    showToast.warning = (msg, ms) => showToast(msg, 'warning', ms);
    showToast.info = (msg, ms) => showToast(msg, 'info', ms);

    window.toast = showToast;
})();
