<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put, upload } from '@/api';
import { qs } from '../fmt';
import { toast, errMsg, confirmBox } from '../ui';
import Modal from '../components/Modal.vue';
import St from '../components/St.vue';

const rows = ref<any[]>([]);
const classes = ref<any[]>([]);
const q = ref('');
const status = ref('aktif');
const form = ref<any>(null);
const imp = ref<any>(null);
const file = ref<File | null>(null);
async function load() { rows.value = await get('students' + qs({ q: q.value, status: status.value })); }
onMounted(() => { load(); get('classrooms').then((r) => (classes.value = r)); });
function openNew() { form.value = { id: null, internal_code: '', display_name: '', status: 'aktif', classroom_id: '' }; }
function openEdit(s: any) { form.value = { id: s.id, internal_code: s.code, display_name: s.name, status: s.status, classroom_id: s.classroom_id || '', _orig: s.classroom_id || '' }; }
async function save() {
  const f = form.value;
  if (f.id && f._orig && f.classroom_id !== f._orig) {
    const ok = await confirmBox('Pindahkan siswa?', 'Keanggotaan di kelas lama ditutup per hari ini dan dibuka di kelas baru. Riwayat sesi lama tidak berubah.');
    if (!ok) return;
  }
  try {
    const body = { internal_code: f.internal_code, display_name: f.display_name, status: f.status, classroom_id: f.classroom_id || null };
    if (f.id) await put('students/' + f.id, body); else await post('students', body);
    toast('Data siswa disimpan.'); form.value = null; load();
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function preview(commit = false) {
  if (!file.value) return;
  const fd = new FormData(); fd.append('file', file.value); fd.append('commit', commit ? '1' : '0');
  try {
    const r = await upload('students/import', fd);
    if (r.saved) { toast(`Impor selesai: ${r.summary.baru} baru, ${r.summary.perbarui} diperbarui.`); imp.value = null; file.value = null; load(); }
    else imp.value = r;
  } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div class="page-head">
    <div><h1>Siswa</h1><p>Hanya nama tampilan dan ID internal sekolah yang disimpan (minimisasi data). Tidak perlu NIK, alamat, atau data orang tua.</p></div>
    <div class="row"><button class="btn" @click="imp = { rows: null }">⬆ Impor CSV</button><button class="btn primary" @click="openNew">＋ Siswa</button></div>
  </div>
  <div class="filters">
    <label>Cari<input v-model="q" placeholder="Nama atau ID" @keyup.enter="load" /></label>
    <label>Status<select v-model="status" @change="load"><option value="">Semua</option><option value="aktif">Aktif</option><option value="pindah">Pindah</option><option value="lulus">Lulus</option><option value="nonaktif">Nonaktif</option></select></label>
    <button class="btn sm primary" @click="load">Cari</button>
    <span class="small muted">{{ rows.length }} siswa</span>
  </div>
  <table class="tbl">
    <tr><th>Nama tampilan</th><th>ID internal</th><th>Kelas aktif</th><th>Status</th><th></th></tr>
    <tr v-for="s in rows" :key="s.id"><td><b>{{ s.name }}</b></td><td class="mono small">{{ s.code }}</td><td>{{ s.classroom || '–' }}</td><td><St :v="s.status" :text="s.status" /></td><td><button class="btn xs" @click="openEdit(s)">Ubah / pindah</button></td></tr>
  </table>
  <Modal v-if="form" :title="form.id ? 'Ubah siswa' : 'Siswa baru'" @close="form = null">
    <div class="grid2">
      <label class="field"><span>ID internal sekolah</span><input v-model="form.internal_code" /></label>
      <label class="field"><span>Nama tampilan</span><input v-model="form.display_name" /></label>
      <label class="field"><span>Kelas (tahun ajaran aktif)</span><select v-model="form.classroom_id"><option value="">Tanpa kelas</option><option v-for="c in classes" :key="c.id" :value="c.id">{{ c.name }}</option></select></label>
      <label class="field"><span>Status</span><select v-model="form.status"><option value="aktif">Aktif</option><option value="pindah">Pindah sekolah</option><option value="lulus">Lulus</option><option value="nonaktif">Nonaktif</option></select></label>
    </div>
    <div class="row end"><button class="btn" @click="form = null">Batal</button><button class="btn primary" @click="save">Simpan</button></div>
  </Modal>
  <Modal v-if="imp" title="Impor siswa dari CSV" wide @close="imp = null">
    <p class="small">Format kolom: <code>id_internal;nama_tampilan;kode_kelas</code> (pemisah titik koma atau koma, baris judul boleh ada). Kode kelas mengacu ke tahun ajaran aktif, mis. <code>4A</code>.</p>
    <div class="row"><input type="file" accept=".csv,text/csv" @change="file = ($event.target as HTMLInputElement).files?.[0] || null" /><button class="btn sm" :disabled="!file" @click="preview(false)">Pratinjau</button></div>
    <template v-if="imp.rows">
      <div class="row wrap gap-top"><span class="pill ok">{{ imp.summary.baru }} baru</span><span class="pill info">{{ imp.summary.perbarui }} diperbarui</span><span class="pill">{{ imp.summary.tetap }} tetap</span><span class="pill err">{{ imp.summary.galat }} galat</span></div>
      <div style="max-height: 340px; overflow: auto" class="gap-top">
        <table class="tbl"><tr><th>Baris</th><th>ID</th><th>Nama</th><th>Kelas</th><th>Tindakan</th><th>Keterangan</th></tr>
          <tr v-for="r in imp.rows" :key="r.line" :class="{ dim: r.action === 'tetap' }"><td>{{ r.line }}</td><td class="mono small">{{ r.code }}</td><td>{{ r.name }}</td><td>{{ r.class }}</td><td>{{ r.action || '–' }}</td><td class="small"><span v-for="e in r.errors" :key="e" class="pill err">{{ e }}</span> {{ r.notes.join('; ') }}</td></tr>
        </table>
      </div>
      <div class="row end gap-top"><button class="btn primary" :disabled="imp.summary.galat > 0" @click="preview(true)">Simpan impor</button></div>
      <p v-if="imp.summary.galat" class="hint">Perbaiki baris bergalat lalu unggah ulang. Tidak ada data yang disimpan sebelum semua baris valid.</p>
    </template>
  </Modal>
</template>
