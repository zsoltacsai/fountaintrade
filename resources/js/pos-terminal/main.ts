import '../../css/app.css';
import { createApp } from 'vue';
import App from './App.vue';
import DisplayApp from './DisplayApp.vue';

function registerWorker(): void {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        void navigator.serviceWorker
            .register('/pos-terminal/sw.js', { scope: '/pos-terminal' })
            .catch(() => undefined);
    });
}

const isDisplay = /^\/pos-terminal\/display\/?$/.test(window.location.pathname);

createApp(isDisplay ? DisplayApp : App).mount('#pos-terminal');
registerWorker();
