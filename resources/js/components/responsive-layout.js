document.addEventListener('alpine:init', () => {
    Alpine.store('layout', {
        sidebarOpen: false,

        toggleSidebar() {
            this.sidebarOpen = !this.sidebarOpen;
        },

        closeSidebar() {
            this.sidebarOpen = false;
        },
    });
});
