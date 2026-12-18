<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { session, setAdminSchool } from './session';
import { ui, prompt } from './ui';
import { PLUTO_EDUKASI_URL } from '@/pluto-edukasi';

const route = useRoute();
const open = ref(false);
watch(() => route.fullPath, () => (open.value = false));
const u = computed(() => session.me!.user);
const counts = computed(() => session.me!.counts || {});
type Item = { to: string; t: string; ic: string; cnt?: number };
const groups = computed<{ h: string; items: Item[] }[]>(() => {
  const x = u.value;
  const g: { h: string; items: Item[] }[] = [];
  const kerja: Item[] = [{ to: '/', t: 'Beranda', ic: '🏠' }];
  if (!x.is_admin) {
    kerja.push({ to: '/sesi', t: 'Riwayat sesi', ic: '📚' });
    if (x.is_teacher || x.is_operator) kerja.push({ to: '/rencana', t: 'Rencana sesi', ic: '🗓️' });
    kerja.push({ to: '/tindak-lanjut', t: 'Tindak lanjut', ic: '✅', cnt: counts.value.follow_ups || 0 });
    if (x.is_teacher || x.is_operator) kerja.push({ to: '/konflik', t: 'Konflik sinkron', ic: '⚠️', cnt: counts.value.conflicts || 0 });
    kerja.push({ to: '/laporan', t: 'Laporan', ic: '📊' });
  }
  g.push({ h: 'Pembelajaran', items: kerja });
  const sek: Item[] = [];
  if (x.is_operator || x.is_principal || x.is_admin) sek.push({ to: '/kelas', t: 'Kelas & rombel', ic: '🏫' });
  if (x.is_operator) sek.push({ to: '/siswa', t: 'Siswa', ic: '🧒' });
  if (x.is_operator || x.is_admin || x.is_principal) sek.push({ to: '/guru', t: x.is_operator ? 'Guru & penugasan' : 'Guru', ic: '👩‍🏫' });
  if (x.is_operator || x.is_admin || x.is_principal) sek.push({ to: '/perangkat', t: 'Perangkat IFP', ic: '🖥️' });
  if (x.is_teacher && !x.is_operator) sek.push({ to: '/kelas', t: 'Kelas saya', ic: '🏫' });
  sek.push({ to: '/media', t: 'Pustaka Media', ic: '🎞️' });
  if (x.is_operator || x.is_admin) sek.push({ to: '/pengaturan', t: 'Pengaturan sekolah', ic: '⚙️' });
  g.push({ h: 'Sekolah', items: sek });
  const adm: Item[] = [];
  if (x.is_admin) adm.push({ to: '/admin/sekolah', t: 'Daftar sekolah', ic: '🗂️' }, { to: '/katalog', t: 'Katalog jenjang & mapel', ic: '📖' });
  if (x.is_operator || x.is_admin) adm.push({ to: '/sinkron', t: 'Log sinkronisasi', ic: '🔄' });
  if (x.is_operator || x.is_principal || x.is_admin) adm.push({ to: '/audit', t: 'Jejak audit', ic: '🧾' });
  if (!x.is_admin && !x.is_operator) adm.push({ to: '/katalog', t: 'Katalog mapel', ic: '📖' });
  if (adm.length) g.push({ h: 'Administrasi', items: adm });
  g.push({ h: 'Bantuan', items: [{ to: '/panduan', t: 'Panduan', ic: '❓' }, { to: '/profil', t: 'Profil & sandi', ic: '👤' }] });
  return g;
});
const isOn = (to: string) => (to === '/' ? route.path === '/' : route.path === to || route.path.startsWith(to + '/'));
function pick(e: Event) {
  setAdminSchool(Number((e.target as HTMLSelectElement).value));
  window.location.reload();
}
function csrf() { return (document.querySelector('meta[name=csrf-token]') as HTMLMetaElement)?.content || ''; }
function okPrompt() {
  const b = prompt.box!;
  if (b.value.trim().length < b.min) return;
  b.resolve(b.value.trim());
  prompt.box = null;
}
function cancelPrompt() { prompt.box?.resolve(null); prompt.box = null; }
function answer(v: boolean) { ui.confirm?.resolve(v); ui.confirm = null; }
</script>

<template>
  <div class="app">
    <header class="topnav">
      <button class="btn ghost-light sm menu-btn" @click="open = !open">☰</button>
      <RouterLink to="/" class="brand"><img src="/pluto-icon.svg" alt="" width="28" height="28" /> PLUTO KELAS</RouterLink>
      <span v-if="u.school" class="navlink small">{{ u.school.name }}</span>
      <select v-if="u.is_admin" class="school-pick" :value="session.adminSchool" @change="pick" title="Lihat data sekolah">
        <option v-for="s in session.me!.schools" :key="s.id" :value="s.id">{{ s.name }}</option>
      </select>
      <span class="spacer" />
      <a href="/ifp" class="navlink small" target="_blank" title="Aplikasi kelas untuk IFP">🖥️ Aplikasi IFP</a>
      <RouterLink to="/profil" class="who">{{ u.name }} <span class="small">· {{ u.role_label }}</span></RouterLink>
      <form method="post" action="/keluar"><input type="hidden" name="_token" :value="csrf()" /><button class="btn ghost-light sm">Keluar</button></form>
    </header>
    <div class="shell">
      <aside class="side" :class="{ open }">
        <template v-for="g in groups" :key="g.h">
          <h6>{{ g.h }}</h6>
          <RouterLink v-for="i in g.items" :key="i.to + i.t" :to="i.to" :class="{ on: isOn(i.to) }">
            <span class="ic">{{ i.ic }}</span>{{ i.t }}<span v-if="i.cnt" class="cnt">{{ i.cnt }}</span>
          </RouterLink>
        </template>
        <h6>Tahun ajaran</h6>
        <div class="small" style="padding: 0 12px">{{ session.me!.active_year?.name || 'Belum ada tahun ajaran aktif' }}</div>
      </aside>
      <main class="page"><RouterView :key="route.fullPath" /></main>
    </div>
    <footer class="foot">Pluto Kelas · bagian dari <a :href="PLUTO_EDUKASI_URL" target="_blank" rel="noopener">Pluto Edukasi</a> (Perangkat LUnak Tutorial Online) · data kelas tetap milik sekolah</footer>

    <div class="toasts"><div v-for="t in ui.toasts" :key="t.id" class="toast" :class="t.kind">{{ t.text }}</div></div>
    <div v-if="ui.confirm" class="modal" @click.self="answer(false)">
      <div class="modal-box">
        <h3>{{ ui.confirm.title }}</h3>
        <p style="white-space: pre-line">{{ ui.confirm.text }}</p>
        <div class="row end"><button class="btn" @click="answer(false)">Batal</button><button class="btn" :class="ui.confirm.danger ? 'danger' : 'primary'" @click="answer(true)">{{ ui.confirm.ok }}</button></div>
      </div>
    </div>
    <div v-if="prompt.box" class="modal" @click.self="cancelPrompt">
      <div class="modal-box">
        <h3>{{ prompt.box.title }}</h3>
        <p class="muted" style="white-space: pre-line">{{ prompt.box.text }}</p>
        <textarea v-model="prompt.box.value" rows="3" :placeholder="prompt.box.placeholder" autofocus />
        <div class="hint">Minimal {{ prompt.box.min }} karakter. Alasan tersimpan di riwayat perubahan.</div>
        <div class="row end gap-top"><button class="btn" @click="cancelPrompt">Batal</button><button class="btn primary" :disabled="prompt.box.value.trim().length < prompt.box.min" @click="okPrompt">{{ prompt.box.ok }}</button></div>
      </div>
    </div>
  </div>
</template>
