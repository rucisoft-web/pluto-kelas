<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { get, upload } from '@/api';
import { me, sp, session } from '../session';
import { qs, size } from '../fmt';
import { toast, errMsg } from '../ui';
import Modal from '../components/Modal.vue';

const u = me();
const rows = ref<any[]>([]);
const q = ref('');
const jenjang = ref('');
const up = ref<any>(null);
const prog = ref(0);
const busy = ref(false);
async function load() { rows.value = await get('media' + qs(sp({ q: q.value, jenjang: jenjang.value }))); }
onMounted(load);
const latest = (m: any) => m.versions[m.versions.length - 1] || m.versions[0];
const srcText: Record<string, string> = { contoh: 'Contoh Pluto', unggah: 'Unggahan sekolah', studio: 'Pluto Studio', marketplace: 'Pluto Marketplace' };
async function doUpload() {
  if (!up.value.file) return;
  const fd = new FormData();
  fd.append('file', up.value.file); fd.append('source', up.value.source); fd.append('license_note', up.value.license_note || '');
  if (u.is_admin) fd.append('school_id', String(session.adminSchool));
  busy.value = true; prog.value = 0;
  try {
    const r = await upload('media', fd, (p) => (prog.value = p));
    toast(`${r.title} v${r.version} ${r.created ? 'ditambahkan' : 'sudah ada; hak pakai diperbarui'}.`);
    (r.warnings || []).forEach((w: any) => toast(w.message || w.text || String(w), 'info'));
    up.value = null; load();
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
const groups = computed(() => {
  const g: Record<string, any[]> = {};
  rows.value.forEach((m) => (g[m.jenjang + ' kelas ' + m.grade] ||= []).push(m));
  return Object.entries(g);
});
</script>
<template>
  <div class="page-head">
    <div><h1>Pustaka Media</h1><p>Pluto Media yang menjadi hak pakai sekolah. Setiap versi disimpan; sesi lama tetap merujuk versi yang dipakai saat itu.</p></div>
    <button v-if="u.is_operator || u.is_admin" class="btn primary" @click="up = { file: null, source: 'studio', license_note: '' }">⬆ Unggah .pluto</button>
  </div>
  <div class="notice">Ambil Pluto Media dari <a :href="session.me?.settings.studio_url" target="_blank">Pluto Studio</a> (Ekspor .pluto) atau unduhan pembelian di <a :href="session.me?.settings.marketplace_url" target="_blank">Pluto Marketplace</a>, lalu unggah di sini. Paket diverifikasi (manifest, hash, lisensi) sebelum disimpan.</div>
  <div class="filters">
    <label>Cari<input v-model="q" placeholder="Judul, mapel, topik" @keyup.enter="load" /></label>
    <label>Jenjang<select v-model="jenjang" @change="load"><option value="">Semua</option><option>SD</option><option>SMP</option><option>SMA</option><option>SMK</option></select></label>
    <button class="btn sm primary" @click="load">Cari</button>
  </div>
  <template v-for="[g, list] in groups" :key="g">
    <h3>{{ g }}</h3>
    <div class="cards">
      <RouterLink v-for="m in list" :key="m.id" :to="'/media/' + latest(m).id" class="mtile">
        <div class="row between"><span class="badge">{{ m.subject }}</span><span class="small muted">{{ m.versions.length > 1 ? m.versions.length + ' versi' : 'v' + latest(m).version }}</span></div>
        <h3>{{ m.title }}</h3>
        <div class="small muted">{{ m.topic }}</div>
        <div class="small">{{ latest(m).page_count }} layar · {{ latest(m).activity_count }} aktivitas · {{ size(latest(m).size) }}</div>
        <div class="row between small"><span class="muted">{{ m.right ? srcText[m.right.source] || m.right.source : 'Belum dibagikan' }}</span><span>{{ m.sessions }} sesi</span></div>
      </RouterLink>
    </div>
  </template>
  <div v-if="!rows.length" class="empty">Belum ada Pluto Media.</div>
  <Modal v-if="up" title="Unggah Pluto Media" @close="up = null">
    <label class="field"><span>Berkas .pluto</span><input type="file" accept=".pluto" @change="up.file = ($event.target as HTMLInputElement).files?.[0] || null" /></label>
    <label class="field"><span>Sumber</span><select v-model="up.source"><option value="studio">Ekspor Pluto Studio</option><option value="marketplace">Unduhan Pluto Marketplace</option><option value="unggah">Lainnya</option></select></label>
    <label class="field"><span>Catatan lisensi (opsional)</span><input v-model="up.license_note" placeholder="Mis. Lisensi sekolah, invoice MP-2026-…" /></label>
    <p v-if="u.is_admin" class="hint">Hak pakai diberikan ke sekolah yang dipilih di bilah atas.</p>
    <div v-if="busy" class="small">Mengunggah… {{ prog }}%</div>
    <div class="row end"><button class="btn" @click="up = null">Batal</button><button class="btn primary" :disabled="!up.file || busy" @click="doUpload">Unggah &amp; verifikasi</button></div>
  </Modal>
</template>
