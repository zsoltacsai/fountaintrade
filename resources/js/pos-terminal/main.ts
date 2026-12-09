import '../../css/app.css';
import { createApp } from 'vue';
import App from './App.vue';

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

createApp(App).mount('#pos-terminal');
registerWorker();
