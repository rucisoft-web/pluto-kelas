import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './dash/App.vue';
import { loadMe, session } from './dash/session';
import '../css/renderer.css';
import '../css/app.css';
import '../css/kelas.css';

const V = (n: string) => () => import(`./dash/views/${n}.vue`);
const router = createRouter({
  history: createWebHistory('/app/'),
  routes: [
    { path: '/', component: V('Beranda') },
    { path: '/sesi', component: V('Sesi') },
    { path: '/sesi/:id', component: V('SesiDetail') },
    { path: '/rencana', component: V('Rencana') },
    { path: '/rencana/baru', component: V('RencanaForm') },
    { path: '/rencana/:id', component: V('RencanaDetail') },
    { path: '/rencana/:id/ubah', component: V('RencanaForm') },
    { path: '/tindak-lanjut', component: V('TindakLanjut') },
    { path: '/konflik', component: V('Konflik') },
    { path: '/laporan', component: V('Laporan') },
    { path: '/kelas', component: V('Kelas') },
    { path: '/kelas/:id', component: V('KelasDetail') },
    { path: '/siswa', component: V('Siswa') },
    { path: '/guru', component: V('Guru') },
    { path: '/perangkat', component: V('Perangkat') },
    { path: '/media', component: V('Media') },
    { path: '/media/:id', component: V('MediaDetail') },
    { path: '/pengaturan', component: V('Pengaturan') },
    { path: '/katalog', component: V('Katalog') },
    { path: '/admin/sekolah', component: V('AdminSekolah') },
    { path: '/sinkron', component: V('LogSinkron') },
    { path: '/audit', component: V('Audit') },
    { path: '/profil', component: V('Profil') },
    { path: '/panduan', component: V('Panduan') },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
  scrollBehavior: (_to, _from, saved) => saved || { top: 0 },
});

loadMe().then(() => createApp(App).use(router).mount('#app')).catch(() => { window.location.href = '/masuk'; });
void session;
