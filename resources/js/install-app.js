// "Install App": the browser's install prompt (Chrome, Edge, Android) or,
// on iPhone/iPad, how to add the site to the Home Screen.
let deferredPrompt = null;

const standalone = () =>
    window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

const isIos = () =>
    /iphone|ipad|ipod/i.test(navigator.userAgent) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

export function registerInstallApp(Alpine) {
    Alpine.store('installApp', {
        canPrompt: false,
        ios: isIos(),
        installed: standalone(),
        iosHelp: false,

        get available() {
            return !this.installed && (this.canPrompt || this.ios);
        },

        async install() {
            if (deferredPrompt) {
                deferredPrompt.prompt();
                const { outcome } = await deferredPrompt.userChoice;
                deferredPrompt = null;
                this.canPrompt = false;
                if (outcome === 'accepted') {
                    this.installed = true;
                }
            } else if (this.ios) {
                this.iosHelp = true;
            }
        },
    });

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredPrompt = event;
        Alpine.store('installApp').canPrompt = true;
    });

    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        Alpine.store('installApp').installed = true;
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
    }
}
