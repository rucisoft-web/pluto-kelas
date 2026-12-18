import { createApp } from 'vue';
import IfpApp from './ifp/IfpApp.vue';
import '../css/renderer.css';
import '../css/ifp.css';

createApp(IfpApp).mount('#ifp');

// Service worker: aplikasi IFP tetap terbuka tanpa internet.
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => navigator.serviceWorker.register('/ifp-sw.js', { scope: '/' }).catch(() => {}));
}
