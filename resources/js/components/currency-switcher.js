document.addEventListener('alpine:init', () => {
    Alpine.store('currency', {
        current: localStorage.getItem('currency') || 'USDT',

        set(code) {
            this.current = code;
            localStorage.setItem('currency', code);
            window.dispatchEvent(new CustomEvent('currency-changed', { detail: code }));
        },
    });
});
