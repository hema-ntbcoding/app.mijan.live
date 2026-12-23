document.addEventListener('alpine:init', () => {
    Alpine.store('popup', {
        registry: {},

        open(name) {
            this.registry = { ...this.registry, [name]: true };
            document.body.style.overflow = 'hidden';
        },

        close(name) {
            this.registry = { ...this.registry, [name]: false };

            if (!Object.values(this.registry).some(Boolean)) {
                document.body.style.overflow = '';
            }

            window.dispatchEvent(new CustomEvent('popup-closed', { detail: name }));
        },

        toggle(name) {
            if (this.registry[name]) {
                this.close(name);
            } else {
                this.open(name);
            }
        },

        closeAll() {
            this.registry = {};
            document.body.style.overflow = '';
        },

        isOpen(name) {
            return !!this.registry[name];
        },
    });
});
