(function () {

    if (window.top !== window || window.__testflowRecorder) {
        return;
    }
    window.__testflowRecorder = true;

    const seen = [];
    const pendingFills = new Map();
    const fillTimers = new Map();
    const pendingPromises = new Set();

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

    function isUnique(selector) {
        try {
            return document.querySelectorAll(selector).length === 1;
        } catch (error) {
            return false;
        }
    }

    const UTILITY_CLASS = /^(is-|has-|ng-|v-|active$|open$|show$|shown$|selected$|hover$|focus$|disabled$|collapsed$|expanded$|loading$|hidden$|sr-only$|visually-hidden$)/;

    function stableClasses(element) {
        return Array.from(element.classList || []).filter((name) => name && !UTILITY_CLASS.test(name));
    }

    function classSelector(element, tag) {
        const classes = stableClasses(element).slice(0, 2);
        if (!classes.length) {
            return null;
        }
        return tag + '.' + classes.map((name) => CSS.escape(name)).join('.');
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
        const type = element.getAttribute('type');

        // Utamakan selector berbasis nama class agar mudah dikenali dan diedit.
        const classSel = classSelector(element, tag);
        if (classSel) {
            let candidate = classSel;
            if (tag === 'input' && type) {
                candidate += `[type="${escapeValue(type)}"]`;
            }
            if (name) {
                candidate += `[name="${escapeValue(name)}"]`;
            }
            if (isUnique(candidate)) {
                return candidate;
            }
            if (isUnique(classSel)) {
                return classSel;
            }
        }

        if (name) {
            let selector = `${tag}[name="${escapeValue(name)}"]`;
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
                if (classSel) {
                    const byClassText = `${classSel}:has-text("${escapeValue(text)}")`;
                    if (isUnique(byClassText)) {
                        return byClassText;
                    }
                }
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
            const cls = stableClasses(current).slice(0, 1)[0];
            if (cls) {
                part += '.' + CSS.escape(cls);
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
            return Promise.resolve();
        }
        seen.push(key);
        step.url = location.href;
        if (typeof window.__testflowRecord === 'function') {
            const result = window.__testflowRecord(step);
            if (result && typeof result.then === 'function') {
                pendingPromises.add(result);
                const cleanup = () => pendingPromises.delete(result);
                result.then(cleanup, cleanup);
            }
            return result;
        }
        return Promise.resolve();
    }

    function fromRecorderUi(target) {
        return !!(target && target.closest && target.closest('[data-testflow-recorder]'));
    }

    let picking = false;
    let pickingButton = null;

    function assertTextOf(element) {
        if (element.matches && element.matches('input, textarea, select')) {
            return (element.getAttribute('aria-label') || element.getAttribute('placeholder') || '').trim().slice(0, 120);
        }
        const raw = element.innerText || element.textContent || element.getAttribute('aria-label') || '';
        return raw.trim().replace(/\s+/g, ' ').slice(0, 120);
    }

    function setPicking(next) {
        picking = next;
        if (document.body) {
            document.body.style.cursor = picking ? 'crosshair' : '';
        }
        if (pickingButton) {
            pickingButton.textContent = picking ? 'Klik elemen di halaman...' : 'Tandai Pengecekan';
            pickingButton.style.background = picking ? '#059669' : '#334155';
        }
    }

    function captureAssertion(target) {
        const selector = selectorFor(target);
        const payload = { expected_url: location.pathname + location.search };
        const text = assertTextOf(target);
        if (text) {
            payload.expected_text = text;
        }
        if (selector) {
            payload.expected_selector = selector;
        }
        setPicking(false);
        const bar = document.getElementById('testflow-recorder-bar');
        const status = bar ? bar.querySelector('[data-testflow-recorder-status]') : null;
        if (status) {
            status.textContent = 'Menyimpan pengecekan...';
        }
        if (typeof window.__testflowAssert === 'function') {
            Promise.resolve(window.__testflowAssert(payload))
                .then((result) => {
                    if (status) {
                        status.textContent = result ? `Pengecekan tersimpan: ${selector || '-'}` : 'Gagal menyimpan pengecekan.';
                    }
                })
                .catch(() => {
                    if (status) {
                        status.textContent = 'Gagal menyimpan pengecekan.';
                    }
                });
        }
    }

    function isTextInput(element) {
        return (
            !!element.matches &&
            element.matches(
                'input:not([type="file"]):not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="checkbox"]):not([type="radio"]), textarea'
            )
        );
    }

    function queueFill(element, immediate) {
        const selector = selectorFor(element);
        if (!selector) {
            return;
        }
        const secret = element.matches('input[type="password"]');
        const step = {
            action: 'fill',
            selector,
            value: element.value,
            ...(secret ? { secret: true } : {}),
        };
        pendingFills.set(selector, step);
        clearTimeout(fillTimers.get(selector));
        fillTimers.delete(selector);
        if (immediate) {
            flushSelector(selector);
            return;
        }
        // Kolom password hanya dikirim saat blur / selesai rekam.
        if (secret) {
            return;
        }
        fillTimers.set(
            selector,
            setTimeout(() => {
                fillTimers.delete(selector);
                flushSelector(selector);
            }, 500)
        );
    }

    function flushSelector(selector) {
        const step = pendingFills.get(selector);
        if (!step) {
            return;
        }
        pendingFills.delete(selector);
        clearTimeout(fillTimers.get(selector));
        fillTimers.delete(selector);
        send(step);
    }

    // Dipanggil skrip Node sebelum menutup jendela perekam, agar isian terakhir ikut tersimpan.
    window.__testflowFlush = function () {
        for (const selector of Array.from(pendingFills.keys())) {
            flushSelector(selector);
        }
        return Promise.all(Array.from(pendingPromises)).catch(() => {});
    };

    document.addEventListener(
        'input',
        (event) => {
            const element = event.target;
            if (!element || !element.matches || fromRecorderUi(element)) {
                return;
            }
            if (isTextInput(element)) {
                queueFill(element, false);
            }
        },
        true
    );

    document.addEventListener(
        'click',
        (event) => {
            const raw = event.target;
            if (!raw || !raw.closest) {
                return;
            }
            if (picking) {
                if (fromRecorderUi(raw)) {
                    return;
                }
                event.preventDefault();
                event.stopPropagation();
                event.stopImmediatePropagation();
                captureAssertion(raw.closest('button, a, [role="button"], input, select, textarea, label') || raw);
                return;
            }
            if (fromRecorderUi(raw)) {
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
            } else if (isTextInput(element)) {
                queueFill(element, true);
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
        const status = document.createElement('span');
        status.setAttribute('data-testflow-recorder-status', '1');
        status.style.cssText = 'color:#a7f3d0;font-size:12px;max-width:240px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;';
        const pickButton = document.createElement('button');
        pickButton.type = 'button';
        pickButton.textContent = 'Tandai Pengecekan';
        pickButton.style.cssText =
            'background:#334155;color:#fff;border:0;border-radius:6px;padding:5px 10px;font:inherit;cursor:pointer;';
        pickButton.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();
            setPicking(!picking);
            if (!picking && status) {
                status.textContent = '';
            }
        });
        pickingButton = pickButton;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Selesai Rekam';
        button.style.cssText =
            'background:#2563eb;color:#fff;border:0;border-radius:6px;padding:5px 10px;font:inherit;cursor:pointer;';
        button.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();
            button.textContent = 'Menyimpan...';
            button.disabled = true;
            if (typeof window.__testflowFlush === 'function') {
                try {
                    await window.__testflowFlush();
                } catch (error) {
                    // lanjutkan proses selesai
                }
            }
            if (typeof window.__testflowFinish === 'function') {
                window.__testflowFinish();
            }
        });
        bar.append(dot, label, status, pickButton, button);
        document.body.appendChild(bar);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mountBar);
    } else {
        mountBar();
    }

})();
