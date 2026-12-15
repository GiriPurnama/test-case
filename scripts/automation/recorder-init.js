(function () {

    if (window.top !== window || window.__testflowRecorder) {
        return;
    }
    window.__testflowRecorder = true;

    const seen = [];

    function escapeValue(value) {
        return String(value).replace(/\\/g, '\\\\').replace(/"/g, '\\"');
    }

    function textOf(element) {
        const raw =
            element.getAttribute('aria-label') ||
            element.getAttribute('title') ||
            element.value ||
            element.innerText ||
            element.textContent ||
            '';
        return raw.trim().replace(/\s+/g, ' ').slice(0, 60);
    }

    function selectorFor(element) {
        if (!element || element.nodeType !== 1) {
            return null;
        }
        if (element.id) {
            return '#' + CSS.escape(element.id);
        }
        const testId = element.getAttribute('data-testid');
        if (testId) {
            return `[data-testid="${escapeValue(testId)}"]`;
        }
        const tag = element.tagName.toLowerCase();
        const name = element.getAttribute('name');
        if (name) {
            let selector = `${tag}[name="${escapeValue(name)}"]`;
            const type = element.getAttribute('type');
            if (tag === 'input' && type) {
                selector += `[type="${escapeValue(type)}"]`;
            }
            return selector;
        }
        const aria = element.getAttribute('aria-label');
        if (aria) {
            return `${tag}[aria-label="${escapeValue(aria)}"]`;
        }
        const placeholder = element.getAttribute('placeholder');
        if (placeholder) {
            return `${tag}[placeholder="${escapeValue(placeholder)}"]`;
        }
        if (tag === 'button' || tag === 'a' || element.getAttribute('role') === 'button') {
            const text = textOf(element);
            if (text) {
                return `${tag}:has-text("${escapeValue(text)}")`;
            }
        }
        const parts = [];
        let current = element;
        while (current && current.nodeType === 1 && current !== document.body) {
            let part = current.tagName.toLowerCase();
            if (current.id) {
                parts.unshift('#' + CSS.escape(current.id));
                break;
            }
            const parent = current.parentElement;
            if (parent) {
                const siblings = Array.from(parent.children).filter((child) => child.tagName === current.tagName);
                if (siblings.length > 1) {
                    part += `:nth-of-type(${siblings.indexOf(current) + 1})`;
                }
            }
            parts.unshift(part);
            current = current.parentElement;
        }
        return parts.join(' > ');
    }

    function send(step) {
        const key = JSON.stringify([step.action, step.selector, step.value ?? '', step.key ?? '']);
        if (seen.length && seen[seen.length - 1] === key) {
            return;
        }
        seen.push(key);
        step.url = location.href;
        if (typeof window.__testflowRecord === 'function') {
            window.__testflowRecord(step).catch(() => {});
        }
    }

    function fromRecorderUi(target) {
        return !!(target && target.closest && target.closest('[data-testflow-recorder]'));
    }

    document.addEventListener(
        'click',
        (event) => {
            const raw = event.target;
            if (!raw || !raw.closest || fromRecorderUi(raw)) {
                return;
            }
            if (raw.closest('select, option, label, datalist')) {
                return;
            }
            if (raw.matches && raw.matches('input[type="checkbox"], input[type="radio"], input[type="file"], input[type="hidden"]')) {
                return;
            }
            const target =
                raw.closest('button, a, [role="button"], input[type="submit"], input[type="button"]') || raw;
            const selector = selectorFor(target);
            if (!selector) {
                return;
            }
            send({ action: 'click', selector, text: textOf(target) });
        },
        true
    );

    document.addEventListener(
        'change',
        (event) => {
            const element = event.target;
            if (!element || !element.matches || fromRecorderUi(element)) {
                return;
            }
            if (element.matches('select')) {
                send({ action: 'select', selector: selectorFor(element), value: element.value });
            } else if (element.matches('input[type="checkbox"], input[type="radio"]')) {
                send({ action: element.checked ? 'check' : 'uncheck', selector: selectorFor(element) });
            } else if (
                element.matches(
                    'input:not([type="file"]):not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"]), textarea'
                )
            ) {
                const secret = element.matches('input[type="password"]');
                send({
                    action: 'fill',
                    selector: selectorFor(element),
                    value: element.value,
                    ...(secret ? { secret: true } : {}),
                });
            }
        },
        true
    );

    document.addEventListener(
        'keydown',
        (event) => {
            if (event.key !== 'Enter') {
                return;
            }
            const element = event.target;
            if (!element || !element.matches) {
                return;
            }
            if (!element.matches('input:not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"]), textarea')) {
                return;
            }
            // Jika form punya tombol submit, klik tombol itu yang direkam (bukan Enter).
            const form = element.closest('form');
            if (form && form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]')) {
                return;
            }
            send({ action: 'press', selector: selectorFor(element), key: 'Enter' });
        },
        true
    );

    function mountBar() {
        if (!document.body || document.getElementById('testflow-recorder-bar')) {
            return;
        }
        const bar = document.createElement('div');
        bar.id = 'testflow-recorder-bar';
        bar.setAttribute('data-testflow-recorder', '1');
        bar.style.cssText =
            'position:fixed;right:16px;bottom:16px;z-index:2147483647;display:flex;align-items:center;gap:10px;' +
            'background:#111827;color:#fff;padding:8px 12px;border-radius:10px;font:13px/1.4 system-ui,sans-serif;' +
            'box-shadow:0 8px 24px rgba(0,0,0,.3);';
        const dot = document.createElement('span');
        dot.textContent = '●';
        dot.style.cssText = 'color:#ef4444;font-size:12px;';
        const label = document.createElement('span');
        label.textContent = 'Merekam TestFlow';
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Selesai Rekam';
        button.style.cssText =
            'background:#2563eb;color:#fff;border:0;border-radius:6px;padding:5px 10px;font:inherit;cursor:pointer;';
        button.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            button.textContent = 'Menyimpan...';
            button.disabled = true;
            if (typeof window.__testflowFinish === 'function') {
                window.__testflowFinish();
            }
        });
        bar.append(dot, label, button);
        document.body.appendChild(bar);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountBar);
    } else {
        mountBar();
    }

})();
