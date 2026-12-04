/**
 * Keeps a page about a charge up to date: every 4 seconds it asks the server
 * for a fingerprint of the quote's state and reloads the page when it is not
 * the one the page was drawn with. The server draws everything; nothing is
 * computed here.
 *
 * It stops when the server says nothing more can change, and while the tab
 * is hidden.
 *
 *   <section x-data="paymentStatus" data-url="…" data-state="…">
 */
const EVERY_MS = 4000;

export default () => ({
    timer: null,
    url: '',
    state: '',

    init() {
        this.url = this.$el.dataset.url;
        this.state = this.$el.dataset.state;

        this.onVisibility = () => {
            if (document.hidden) {
                this.stop();
            } else {
                this.check();
                this.start();
            }
        };

        document.addEventListener('visibilitychange', this.onVisibility);

        if (!document.hidden) {
            this.start();
        }
    },

    destroy() {
        this.stop();
        document.removeEventListener('visibilitychange', this.onVisibility);
    },

    start() {
        if (this.timer === null) {
            this.timer = setInterval(() => this.check(), EVERY_MS);
        }
    },

    stop() {
        clearInterval(this.timer);
        this.timer = null;
    },

    async check() {
        let answer;

        try {
            const response = await fetch(this.url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            answer = await response.json();
        } catch {
            // No connection right now: the next round tries again.
            return;
        }

        if (answer.state !== this.state) {
            this.finish();
            window.location.reload();
        } else if (!answer.open) {
            this.finish();
        }
    },

    finish() {
        this.stop();
        document.removeEventListener('visibilitychange', this.onVisibility);
    },
});
