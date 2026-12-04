const DISMISSED_KEY = 'jale:install-dismissed';
const ASK_AGAIN_AFTER_DAYS = 30;

// The browser says once that the app can be installed, possibly before Alpine
// starts, so the event is kept here and not in a component.
let installEvent = null;
const listeners = new Set();

function notify() {
    listeners.forEach((listener) => listener());
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installEvent = event;
    notify();
});

window.addEventListener('appinstalled', () => {
    installEvent = null;
    notify();
});

function dismissedRecently() {
    try {
        const days = (Date.now() - Number(localStorage.getItem(DISMISSED_KEY) ?? 0)) / 86_400_000;

        return days < ASK_AGAIN_AFTER_DAYS;
    } catch {
        return false;
    }
}

/**
 * The "Instala Jale" notice. It shows only when the browser offers to install
 * the app and the worker has not said "Ahora no" in the last 30 days.
 */
export default () => ({
    available: false,
    listener: null,

    init() {
        this.listener = () => {
            this.available = installEvent !== null && !dismissedRecently();
        };

        listeners.add(this.listener);
        this.listener();
    },

    destroy() {
        listeners.delete(this.listener);
    },

    async install() {
        const event = installEvent;

        if (event === null) {
            return;
        }

        // The browser allows one prompt per event.
        installEvent = null;
        this.available = false;

        await event.prompt();
    },

    dismiss() {
        this.available = false;

        try {
            localStorage.setItem(DISMISSED_KEY, String(Date.now()));
        } catch {
            // Without storage the notice comes back on the next visit.
        }
    },
});
