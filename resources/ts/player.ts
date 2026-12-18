import { createApp } from 'vue';
import PlayerApp from './player/PlayerApp.vue';
import '../css/renderer.css';
import '../css/player.css';

createApp(PlayerApp).mount('#app');

if ('serviceWorker' in navigator && location.protocol !== 'file:') {
  window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {}));
}
