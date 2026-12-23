document.addEventListener('alpine:init', () => {
    Alpine.store('loader', {
        active: false,
        count: 0,

        show() {
            this.count++;
            this.active = true;
        },

        hide() {
            this.count = Math.max(0, this.count - 1);
            this.active = this.count > 0;
        },
    });
});
