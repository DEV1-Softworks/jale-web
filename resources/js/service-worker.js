/**
 * Registers `public/sw.js`, which shows a page when there is no connection.
 * It waits for the page to load, so it never competes with it on a slow phone.
 */
export default function registerServiceWorker() {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js');
    });
}
