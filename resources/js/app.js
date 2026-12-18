import { employeeImportWizard } from './admin/employee-import-wizard';

// Komponen Alpine halaman: didaftarkan sebelum Livewire menjalankan Alpine.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('employeeImportWizard', employeeImportWizard);
    window.Alpine.data('rowMenu', () => ({
        menuOpen: false,
        panelStyle: '',
        items() {
            return Array.from(this.$refs.panel.querySelectorAll('[role=menuitem]'));
        },
        focusItem(index) {
            const items = this.items();
            if (items.length) {
                items[(index + items.length) % items.length].focus();
            }
        },
        show(focus = 'first') {
            this.menuOpen = true;
            this.panelStyle = 'visibility:hidden';
            this.$nextTick(() => {
                const rect = this.$refs.trigger.getBoundingClientRect();
                const height = this.$refs.panel.offsetHeight;
                const right = Math.max(8, window.innerWidth - rect.right);
                const below = window.innerHeight - rect.bottom - 8;
                const opensUp = below < height && rect.top - 8 > below;
                this.panelStyle = opensUp
                    ? `right:${right}px;bottom:${window.innerHeight - rect.top + 4}px`
                    : `right:${right}px;top:${rect.bottom + 4}px`;
                requestAnimationFrame(() => {
                    if (focus === 'first') {
                        this.focusItem(0);
                    }
                    if (focus === 'last') {
                        this.focusItem(-1);
                    }
                });
            });
        },
        toggle() {
            this.menuOpen ? this.close() : this.show('first');
        },
        close(returnFocus = false) {
            this.menuOpen = false;
            if (returnFocus) {
                this.$refs.trigger.focus();
            }
        },
        move(step) {
            this.focusItem(this.items().indexOf(document.activeElement) + step);
        },
    }));
});
