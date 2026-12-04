/**
 * A short confirmation, such as "Guardado.", that hides itself after two
 * seconds.
 */
export default () => ({
    show: true,

    init() {
        setTimeout(() => {
            this.show = false;
        }, 2000);
    },
});
