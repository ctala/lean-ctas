(() => {
    'use strict';
    for (const block of document.querySelectorAll('[data-lean-test]')) {
        const {arms, end, pageOnly} = JSON.parse(block.dataset.leanTest);
        if (Date.now() >= end * 1000 || !window.crypto?.getRandomValues) continue;

        const allowed = () => navigator.globalPrivacyControl !== true &&
            navigator.doNotTrack !== '1' &&
            (pageOnly === true || window.wp_has_consent?.('statistics') === true);
        if (!allowed() || !window.IntersectionObserver) continue;
        const key = 'lean-cta:' + arms[0].token;
        let state;
        try {
            state = pageOnly ? null : JSON.parse(sessionStorage.getItem(key) || 'null');
            if (!state || !arms[state.index] || !Array.isArray(state.sent)) {
                state = {index:crypto.getRandomValues(new Uint8Array(1))[0] % arms.length, sent:[]};
                if (!pageOnly) sessionStorage.setItem(key, JSON.stringify(state));
            }
        } catch { continue; }
        const arm = arms[state.index];
        const fallback = block.innerHTML;
        block.innerHTML = arm.html;
        const emit = kind => {
            if (!allowed() || state.sent.includes(kind) || Date.now() >= end * 1000) return;
            state.sent.push(kind);
            try { if (!pageOnly) sessionStorage.setItem(key, JSON.stringify(state)); } catch { return; }
            document.dispatchEvent(new CustomEvent('lean_cta_' + kind, {detail:{utm_content:arm.token}}));
        };
        block.querySelector('a').addEventListener('click', () => { emit('view'); emit('click'); });
        let visible = false, timer, observer;
        const update = () => {
            clearTimeout(timer);
            if (visible && !document.hidden && !state.sent.includes('view')) {
                timer = setTimeout(() => { emit('view'); observer.disconnect(); }, 1000);
            }
        };
        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver(([entry]) => {
                visible = entry.intersectionRatio >= 0.5;
                update();
            }, {threshold:[0.5]});
            observer.observe(block);
            document.addEventListener('visibilitychange', update);
        }
        function expire() {
            const remaining = end * 1000 - Date.now();
            if (remaining > 0) return setTimeout(expire, Math.min(remaining, 2147483647));
            clearTimeout(timer);
            observer?.disconnect();
            document.removeEventListener('visibilitychange', update);
            block.innerHTML = fallback;
        }
        expire();
    }
})();
