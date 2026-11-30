<?php
/* Global React-style Toast Notification Component & JS Helper */
$__toastQueue = [];
foreach (['success', 'error', 'warning', 'info'] as $__tType) {
    foreach (flash($__tType) as $__tMsg) {
        $__toastQueue[] = ['type' => $__tType, 'message' => $__tMsg];
    }
}
?>
<style>
    #appToastContainer {
        position: fixed;
        top: 1.25rem;
        right: 1.25rem;
        z-index: 99999;
        display: flex;
        flex-direction: column;
        gap: 0.625rem;
        width: calc(100vw - 2.5rem);
        max-width: 360px;
        pointer-events: none;
    }
    .app-toast {
        pointer-events: auto;
        position: relative;
        overflow: hidden;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 0.875rem;
        box-shadow: 0 14px 32px -6px rgba(15, 23, 42, 0.16), 0 4px 12px -2px rgba(15, 23, 42, 0.08);
        padding: 0.875rem 1rem;
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        opacity: 0;
        transform: translateX(24px) scale(0.96);
        transition: opacity 0.28s cubic-bezier(0.16, 1, 0.3, 1),
                    transform 0.28s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .app-toast.toast-enter {
        opacity: 1;
        transform: translateX(0) scale(1);
    }
    .app-toast.toast-exit {
        opacity: 0;
        transform: translateX(24px) scale(0.96);
    }
    .app-toast-progress {
        position: absolute;
        left: 0;
        bottom: 0;
        height: 3px;
        width: 100%;
        transform-origin: left;
        animation: toastProgress linear forwards;
    }
    .app-toast:hover .app-toast-progress {
        animation-play-state: paused;
    }
    @keyframes toastProgress {
        from { transform: scaleX(1); }
        to   { transform: scaleX(0); }
    }
</style>

<div id="appToastContainer" aria-live="polite" aria-atomic="true"></div>

<script>
(function () {
    const TOAST_STYLES = {
        success: {
            title: 'Success',
            iconBg: '#ecfdf5',
            iconColor: '#059669',
            barColor: '#10b981',
            svg: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>'
        },
        error: {
            title: 'Error',
            iconBg: '#fff1f2',
            iconColor: '#e11d48',
            barColor: '#f43f5e',
            svg: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>'
        },
        warning: {
            title: 'Warning',
            iconBg: '#fffbeb',
            iconColor: '#d97706',
            barColor: '#f59e0b',
            svg: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>'
        },
        info: {
            title: 'Notice',
            iconBg: '#eff6ff',
            iconColor: '#2563eb',
            barColor: '#3b82f6',
            svg: '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
        }
    };

    window.showToast = function (message, type = 'success', duration = 4500) {
        const container = document.getElementById('appToastContainer');
        if (!container || !message) return;

        const cfg = TOAST_STYLES[type] || TOAST_STYLES.info;
        const toast = document.createElement('div');
        toast.className = 'app-toast';
        toast.setAttribute('role', type === 'error' || type === 'warning' ? 'alert' : 'status');

        const iconWrap = document.createElement('div');
        iconWrap.style.cssText = 'width:32px;height:32px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;background:' + cfg.iconBg + ';color:' + cfg.iconColor + ';';
        iconWrap.innerHTML = cfg.svg;

        const body = document.createElement('div');
        body.style.cssText = 'flex:1;min-width:0;';
        const titleEl = document.createElement('div');
        titleEl.style.cssText = 'font-size:12px;font-weight:800;color:#0f172a;line-height:1.2;margin-bottom:2px;';
        titleEl.textContent = cfg.title;
        const msgEl = document.createElement('div');
        msgEl.style.cssText = 'font-size:12px;font-weight:500;color:#475569;line-height:1.4;word-break:break-word;';
        msgEl.textContent = message;
        body.appendChild(titleEl);
        body.appendChild(msgEl);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', 'Close notification');
        closeBtn.style.cssText = 'padding:4px;border:none;background:transparent;color:#94a3b8;cursor:pointer;border-radius:6px;line-height:1;flex-shrink:0;';
        closeBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

        const progress = document.createElement('div');
        progress.className = 'app-toast-progress';
        progress.style.background = cfg.barColor;
        progress.style.animationDuration = duration + 'ms';

        toast.appendChild(iconWrap);
        toast.appendChild(body);
        toast.appendChild(closeBtn);
        toast.appendChild(progress);
        container.appendChild(toast);

        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                toast.classList.add('toast-enter');
            });
        });

        let remaining = duration;
        let startedAt = Date.now();
        let timerId = setTimeout(dismiss, remaining);

        function dismiss() {
            clearTimeout(timerId);
            toast.classList.remove('toast-enter');
            toast.classList.add('toast-exit');
            setTimeout(function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 300);
        }

        toast.addEventListener('mouseenter', function () {
            clearTimeout(timerId);
            remaining -= (Date.now() - startedAt);
        });
        toast.addEventListener('mouseleave', function () {
            startedAt = Date.now();
            timerId = setTimeout(dismiss, Math.max(remaining, 600));
        });
        closeBtn.addEventListener('click', dismiss);
    };

    const initialToasts = <?= json_encode($__toastQueue, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (Array.isArray(initialToasts) && initialToasts.length) {
        initialToasts.forEach(function (item, idx) {
            setTimeout(function () {
                window.showToast(item.message, item.type);
            }, idx * 120);
        });
    }
})();
</script>
