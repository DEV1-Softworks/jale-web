const FOCUSABLE = "a, button, input:not([type='hidden']), textarea, select, details, [tabindex]:not([tabindex='-1'])";

/**
 * A modal dialog that opens and closes on the window events `open-modal` and
 * `close-modal`, and keeps the Tab key inside itself while it is open.
 *
 * It reads `data-name`, `data-show` ("1" to start open) and `data-focusable`
 * ("1" to focus its first field when it opens).
 */
export default () => ({
    show: false,
    name: '',

    init() {
        this.name = this.$el.dataset.name ?? '';
        this.show = this.$el.dataset.show === '1';

        const focusOnOpen = this.$el.dataset.focusable === '1';

        this.$watch('show', (open) => {
            document.body.classList.toggle('overflow-y-hidden', open);

            if (open && focusOnOpen) {
                setTimeout(() => this.firstFocusable()?.focus(), 100);
            }
        });
    },

    open(event) {
        if (event.detail === this.name) {
            this.show = true;
        }
    },

    close(event) {
        if (event.detail === this.name) {
            this.show = false;
        }
    },

    hide() {
        this.show = false;
    },

    focusables() {
        return [...this.$el.querySelectorAll(FOCUSABLE)].filter((element) => !element.hasAttribute('disabled'));
    },

    firstFocusable() {
        return this.focusables()[0];
    },

    focusNext() {
        const all = this.focusables();
        const next = all[(all.indexOf(document.activeElement) + 1) % (all.length + 1)] ?? all[0];

        next?.focus();
    },

    focusPrevious() {
        const all = this.focusables();
        const previous = all[Math.max(0, all.indexOf(document.activeElement)) - 1] ?? all[all.length - 1];

        previous?.focus();
    },
});
