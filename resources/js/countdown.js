/**
 * Counts down the time left to pay a charge, as "5:59". The server says how
 * many seconds are left; when they run out the page is asked again, and the
 * server decides what the charge is now.
 *
 *   <p x-data="countdown" data-seconds="360">Tiempo para pagar: <span x-text="label">6:00</span></p>
 */
export default () => ({
    label: '',
    deadline: 0,
    timer: null,

    init() {
        this.deadline = Date.now() + Number(this.$el.dataset.seconds) * 1000;
        this.tick();
        this.timer = setInterval(() => this.tick(), 1000);
    },

    destroy() {
        clearInterval(this.timer);
    },

    tick() {
        const left = Math.max(0, Math.ceil((this.deadline - Date.now()) / 1000));

        this.label = `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;

        if (left === 0) {
            clearInterval(this.timer);
            // A moment later, so the server's clock has passed the time too.
            setTimeout(() => window.location.reload(), 1500);
        }
    },
});
